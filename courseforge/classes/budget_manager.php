<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Role based daily AI allowances. Public API for the suite.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge;

/**
 * Enforces daily AI allowances and records usage.
 *
 * This class is the public API other suite plugins use to share the allowances and the audit
 * ledger: GradeFlow calls assert_within_allowance() and record_usage() when CourseForge is
 * installed. The signatures are kept stable; see UPGRADING.md.
 *
 * @package    local_courseforge
 */
final class budget_manager {
    /**
     * Currency code configured for the site.
     *
     * @return string
     */
    public static function currency(): string {
        return (string)(get_config('local_courseforge', 'currency') ?: 'CHF');
    }

    /**
     * Rough token estimate for text (about 4 characters per token for European languages).
     *
     * @param string $text
     * @return int
     */
    public static function estimate_tokens(string $text): int {
        return (int)ceil(strlen($text) / 4);
    }

    /**
     * Cost of a call. A model on a server of the institution has no price per token.
     *
     * @param int $prompttokens
     * @param int $completiontokens
     * @return float
     */
    public static function cost(int $prompttokens, int $completiontokens): float {
        if (ai_orchestrator::routing_is_local_only()) {
            return 0.0;
        }
        // A negative price would hand out allowance with every call.
        $in = max(0, (float)get_config('local_courseforge', 'costperkprompt'));
        $out = max(0, (float)get_config('local_courseforge', 'costperkcompletion'));
        return round($prompttokens / 1000 * $in + $completiontokens / 1000 * $out, 4);
    }

    /**
     * Allowance of a user in a context.
     *
     * @param int $userid
     * @param \context $context
     * @return array Keys: unlimited (bool), cap (float), itemcap (int), allowexternal (bool), spent (float),
     *     remaining (float|null), items (int).
     */
    public static function get_allowance(int $userid, \context $context): array {
        global $DB;
        $spent = self::spent_today($userid);
        $items = self::items_today($userid);
        if (has_capability('local/courseforge:bypassquota', $context, $userid)) {
            return ['unlimited' => true, 'cap' => 0.0, 'itemcap' => 0, 'allowexternal' => true, 'spent' => $spent,
                'remaining' => null, 'items' => $items];
        }
        $roleids = array_unique(array_map(fn($r) => (int)$r->roleid, get_user_roles($context, $userid, true)));
        $quotas = [];
        if ($roleids) {
            [$insql, $params] = $DB->get_in_or_equal($roleids);
            $quotas = $DB->get_records_select('local_courseforge_quotas', "roleid $insql", $params);
        }
        if (!$quotas) {
            $cap = (float)get_config('local_courseforge', 'defaultdailycap');
            $itemcap = 0;
            $external = true;
        } else {
            // A user with several roles gets the most generous allowance among them.
            $cap = max(array_map(fn($q) => (float)$q->dailycostcap, $quotas));
            $itemcaps = array_map(fn($q) => (int)$q->dailyitemcap, $quotas);
            $itemcap = in_array(0, $itemcaps, true) ? 0 : max($itemcaps);
            $external = (bool)array_filter($quotas, fn($q) => (int)$q->allowexternalai === 1);
        }
        return ['unlimited' => false, 'cap' => $cap, 'itemcap' => $itemcap, 'allowexternal' => $external,
            'spent' => $spent, 'remaining' => max(0.0, round($cap - $spent, 4)), 'items' => $items];
    }

    /**
     * Throw when an AI call would exceed the allowance.
     *
     * @param int $userid
     * @param \context $context
     * @param float $estimate Estimated cost of the call.
     * @throws \moodle_exception
     */
    public static function assert_within_allowance(int $userid, \context $context, float $estimate = 0.0): void {
        $allowance = self::get_allowance($userid, $context);
        if ($allowance['unlimited']) {
            return;
        }
        if ($allowance['cap'] <= 0) {
            throw new \moodle_exception('error:aiblocked', 'local_courseforge');
        }
        if ($allowance['spent'] + $estimate > $allowance['cap']) {
            throw new \moodle_exception('error:quotaexceeded', 'local_courseforge', '', (object)[
                'remaining' => format_float($allowance['remaining'], 2) . ' ' . self::currency(),
            ]);
        }
    }

    /**
     * Throw when forging would exceed the daily item allowance.
     *
     * @param int $userid
     * @param \context $context
     * @param int $count Items about to be created.
     * @throws \moodle_exception
     */
    public static function assert_item_allowance(int $userid, \context $context, int $count): void {
        $allowance = self::get_allowance($userid, $context);
        if ($allowance['unlimited'] || $allowance['itemcap'] === 0) {
            return;
        }
        if ($allowance['items'] + $count > $allowance['itemcap']) {
            throw new \moodle_exception('error:itemquota', 'local_courseforge', '', (object)[
                'left' => max(0, $allowance['itemcap'] - $allowance['items']), 'count' => $count]);
        }
    }

    /**
     * Record an AI call or a forge run in the ledger and update the spend counter.
     *
     * @param int $userid Acting user, 0 for automatic work.
     * @param \context $context
     * @param string $component Suite component that used the allowance.
     * @param string $action Short action code (generate, regenerate, forge, feedback).
     * @param array $responsedata core_ai response data (prompttokens, completiontokens, model).
     * @param array $extra Extra ledger values (blueprintid, providername, piiredacted, status, itemcount).
     * @return \stdClass Ledger row.
     */
    public static function record_usage(
        int $userid,
        \context $context,
        string $component,
        string $action,
        array $responsedata = [],
        array $extra = []
    ): \stdClass {
        $prompt = (int)($responsedata['prompttokens'] ?? 0);
        $completion = (int)($responsedata['completiontokens'] ?? 0);
        $coursecontext = $context->get_course_context(false);
        $row = audit_ledger::append(array_merge([
            'userid' => $userid,
            'courseid' => $coursecontext ? (int)$coursecontext->instanceid : 0,
            'contextid' => (int)$context->id,
            'component' => clean_param($component, PARAM_COMPONENT),
            'action' => clean_param($action, PARAM_ALPHANUMEXT),
            'modelname' => isset($responsedata['model']) ? \core_text::substr((string)$responsedata['model'], 0, 100) : null,
            'prompttokens' => $prompt,
            'completiontokens' => $completion,
            'costamount' => self::cost($prompt, $completion),
        ], $extra));
        \cache::make('local_courseforge', 'daily_spend')->delete(self::cache_key($userid));
        return $row;
    }

    /**
     * Spend of a user since midnight.
     *
     * @param int $userid
     * @return float
     */
    public static function spent_today(int $userid): float {
        return self::today($userid)['cost'];
    }

    /**
     * Items forged by a user since midnight.
     *
     * @param int $userid
     * @return int
     */
    public static function items_today(int $userid): int {
        return self::today($userid)['items'];
    }

    /**
     * Today's totals, cached per user and day.
     *
     * @param int $userid
     * @return array{cost: float, items: int}
     */
    private static function today(int $userid): array {
        global $DB;
        $cache = \cache::make('local_courseforge', 'daily_spend');
        $key = self::cache_key($userid);
        $value = $cache->get($key);
        if ($value === false) {
            $row = $DB->get_record_sql("SELECT COALESCE(SUM(costamount), 0) AS cost, COALESCE(SUM(itemcount), 0) AS items
                                          FROM {local_courseforge_audit}
                                         WHERE userid = ? AND timecreated >= ?", [$userid, self::day_start()]);
            $value = ['cost' => round((float)$row->cost, 4), 'items' => (int)$row->items];
            $cache->set($key, $value);
        }
        return $value;
    }

    /**
     * Midnight in the time zone of the server. With the one in the profile, a new time zone would start a new allowance.
     *
     * @return int
     */
    private static function day_start(): int {
        return usergetmidnight(time(), \core_date::get_server_timezone());
    }

    /**
     * Cache key for a user and today.
     *
     * @param int $userid
     * @return string
     */
    private static function cache_key(int $userid): string {
        return 'u' . $userid . '_' . self::day_start();
    }
}
