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
 * Sends prompts through the Moodle AI subsystem with governance applied.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge;

use core_ai\aiactions\generate_text;
use core_ai\manager;

/**
 * Runs AI calls through \core_ai\manager. CourseForge has no HTTP client of its own: providers,
 * keys, data residency and provider order (and so failover to an on-premise model such as an
 * Ollama provider) are configured in Site administration > AI.
 *
 * Every call passes the same gates in this order: AI available, user policy accepted, routing
 * rules for restricted sources, daily allowance, personal data redaction. Every call, failed or
 * not, is written to the audit ledger.
 *
 * @package    local_courseforge
 */
final class ai_orchestrator {
    /** @var int Completion tokens assumed when estimating the cost before a call. */
    public const EXPECTEDCOMPLETION = 3000;

    /** @var int Seconds a call waits for another call of the same user. */
    private const LOCKWAIT = 60;

    /** @var int Seconds one answer may take. A local model needs minutes for a blueprint. */
    public const TIMELIMIT = 600;

    /**
     * Whether text generation is available on this site.
     *
     * @return bool
     */
    public static function is_available(): bool {
        if (!class_exists(manager::class) || !class_exists(generate_text::class)) {
            return false;
        }
        return \core\di::get(manager::class)->is_action_available(generate_text::class);
    }

    /**
     * Component names of the enabled providers that can generate text, in the order core tries them.
     *
     * @return string[]
     */
    public static function provider_names(): array {
        if (!class_exists(manager::class)) {
            return [];
        }
        $providers = \core\di::get(manager::class)->get_providers_for_actions([generate_text::class], true);
        return array_values(array_map(fn($p) => $p->get_name(), $providers[generate_text::class] ?? []));
    }

    /**
     * Providers the admin marked as on-premise.
     *
     * @return string[]
     */
    public static function local_provider_names(): array {
        $list = (string)get_config('local_courseforge', 'localproviders');
        return array_values(array_filter(array_map('trim', explode(',', $list))));
    }

    /**
     * Whether every provider core may use is on-premise.
     *
     * @return bool
     */
    public static function routing_is_local_only(): bool {
        $names = self::provider_names();
        return $names && !array_diff($names, self::local_provider_names());
    }

    /**
     * Whether the user accepted the AI policy in this context.
     *
     * @param int $userid
     * @param \context $context
     * @return bool
     */
    public static function policy_accepted(int $userid, \context $context): bool {
        return manager::get_user_policy_status($userid);
    }

    /**
     * Generate text.
     *
     * @param \context $context Context of the call (course or module).
     * @param int $userid User making the call.
     * @param string $systemprompt Instructions.
     * @param string $payload Source material, redacted before sending.
     * @param array $options component, action, blueprintid, restricted, courseid
     * @return array{text: string, model: ?string, provider: ?string, redacted: int}
     * @throws \moodle_exception
     */
    public static function generate(
        \context $context,
        int $userid,
        string $systemprompt,
        string $payload,
        array $options = []
    ): array {
        $component = $options['component'] ?? 'local_courseforge';
        $actioncode = $options['action'] ?? 'generate';
        $blueprintid = (int)($options['blueprintid'] ?? 0);
        $restricted = !empty($options['restricted']);
        $coursecontext = $context->get_course_context(false);
        $courseid = $coursecontext ? (int)$coursecontext->instanceid : 0;

        if (!self::is_available()) {
            throw new \moodle_exception('error:noai', 'local_courseforge');
        }
        if (!self::policy_accepted($userid, $context)) {
            throw new \moodle_exception('error:policy', 'local_courseforge');
        }
        $localonly = self::routing_is_local_only();
        if ($restricted && get_config('local_courseforge', 'restrictedlocalonly') && !$localonly) {
            throw new \moodle_exception('error:restrictedrouting', 'local_courseforge');
        }
        // One call per user at a time, so parallel requests cannot all pass the allowance check before the first is charged.
        return local\mutex::run('ai' . $userid, self::LOCKWAIT, function () use (
            $context,
            $userid,
            $systemprompt,
            $payload,
            $component,
            $actioncode,
            $blueprintid,
            $courseid,
            $localonly
        ) {
            $allowance = budget_manager::get_allowance($userid, $context);
            if (!$allowance['allowexternal'] && !$localonly) {
                throw new \moodle_exception('error:externalnotallowed', 'local_courseforge');
            }

            // Author instructions and templates are redacted too: they can quote student data.
            [$prompt, $redacted] = pii_redactor::sanitize(trim($systemprompt . "\n\n" . $payload), $courseid);
            $estimate = budget_manager::cost(budget_manager::estimate_tokens($prompt), self::EXPECTEDCOMPLETION);
            budget_manager::assert_within_allowance($userid, $context, $estimate);

            $aiaction = new generate_text(contextid: (int)$context->id, userid: $userid, prompttext: $prompt);
            $provider = self::provider_names()[0] ?? null;
            $response = null;
            $error = get_string('serverconnection', 'error');
            // The AI subsystem has no time limit of its own: a server that never answers would hold the page for ever.
            $client = \core\di::get(\core\http_client::class);
            $options = ['timeout' => self::TIMELIMIT, 'connect_timeout' => 10] + $client->getConfig();
            \core\di::set(\core\http_client::class, new \core\http_client($options));
            \core_php_time_limit::raise(self::TIMELIMIT + 60);
            try {
                $response = \core\di::get(manager::class)->process_action($aiaction);
                $error = (string)$response->get_errormessage();
                if (preg_match('~://|curl error~i', $error)) {
                    // Some providers pass on the message of the connection, which holds the address of the server.
                    debugging('CourseForge AI request failed: ' . $error, DEBUG_DEVELOPER);
                    $error = get_string('serverconnection', 'error');
                }
            } catch (\Throwable $e) {
                // Providers throw when the server cannot be reached. The message holds its address, so it is not shown.
                debugging('CourseForge AI request failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            } finally {
                \core\di::set(\core\http_client::class, $client);
            }

            if (!$response || !$response->get_success()) {
                budget_manager::record_usage($userid, $context, $component, $actioncode, [], [
                    'blueprintid' => $blueprintid, 'piiredacted' => $redacted, 'status' => 'failed',
                    'providername' => $provider,
                ]);
                throw new \moodle_exception('error:aifailed', 'local_courseforge', '', s($error));
            }
            $data = $response->get_response_data();
            // Providers that do not report tokens are charged by estimate, so allowances still work.
            if (empty($data['prompttokens'])) {
                $data['prompttokens'] = budget_manager::estimate_tokens($prompt);
            }
            if (empty($data['completiontokens'])) {
                $data['completiontokens'] = budget_manager::estimate_tokens((string)($data['generatedcontent'] ?? ''));
            }
            budget_manager::record_usage($userid, $context, $component, $actioncode, $data, [
                'blueprintid' => $blueprintid, 'piiredacted' => $redacted, 'providername' => $provider,
            ]);
            return [
                'text' => (string)($data['generatedcontent'] ?? ''),
                'model' => $data['model'] ?? null,
                'provider' => $provider,
                'redacted' => $redacted,
            ];
        });
    }
}
