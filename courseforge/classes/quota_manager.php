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
 * Role allowance configuration for the governance console.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge;

use local_courseforge\event\quota_updated;

/**
 * Reads and writes the per-role daily allowances.
 *
 * @package    local_courseforge
 */
final class quota_manager {
    /**
     * Roles that can be assigned in courses, with their allowance.
     *
     * @return array Template rows.
     */
    public static function export_rows(): array {
        global $DB;
        $quotas = $DB->get_records('local_courseforge_quotas', null, '', 'roleid, dailycostcap, dailyitemcap, allowexternalai');
        $rows = [];
        foreach (get_roles_for_contextlevels(CONTEXT_COURSE) as $roleid) {
            $role = $DB->get_record('role', ['id' => $roleid]);
            if (!$role) {
                continue;
            }
            $q = $quotas[$roleid] ?? null;
            $rows[] = [
                'roleid' => (int)$roleid,
                'name' => role_get_name($role),
                'configured' => (bool)$q,
                'cap' => $q ? format_float((float)$q->dailycostcap, 2) : '',
                'itemcap' => $q ? (int)$q->dailyitemcap : '',
                'external' => $q ? (bool)$q->allowexternalai : true,
            ];
        }
        return $rows;
    }

    /**
     * Save allowances from the console form.
     *
     * @param array $caps roleid => cap ('' removes the row)
     * @param array $itemcaps roleid => item cap
     * @param array $external roleid => 1
     * @return int Number of changed roles.
     */
    public static function save(array $caps, array $itemcaps, array $external): int {
        global $DB;
        $changed = 0;
        $valid = array_flip(get_roles_for_contextlevels(CONTEXT_COURSE));
        foreach ($caps as $roleid => $cap) {
            $roleid = (int)$roleid;
            if (!isset($valid[$roleid])) {
                continue;
            }
            $existing = $DB->get_record('local_courseforge_quotas', ['roleid' => $roleid]);
            $cap = trim((string)$cap);
            if ($cap === '') {
                if ($existing) {
                    $DB->delete_records('local_courseforge_quotas', ['id' => $existing->id]);
                    quota_updated::fire(\context_system::instance(), (int)$existing->id, ['roleid' => $roleid]);
                    $changed++;
                }
                continue;
            }
            $amount = unformat_float($cap, true);
            if ($amount === false) {
                // A typing error must not switch AI off for the role: the stored allowance stays.
                continue;
            }
            $record = (object)[
                'roleid' => $roleid,
                'dailycostcap' => min(9999999, max(0, round($amount, 2))),
                'dailyitemcap' => min(9999999, max(0, (int)($itemcaps[$roleid] ?? 0))),
                'allowexternalai' => empty($external[$roleid]) ? 0 : 1,
                'timemodified' => time(),
            ];
            if ($existing) {
                if (
                    (float)$existing->dailycostcap == $record->dailycostcap
                        && (int)$existing->dailyitemcap === $record->dailyitemcap
                        && (int)$existing->allowexternalai === $record->allowexternalai
                ) {
                    continue;
                }
                $record->id = $existing->id;
                $DB->update_record('local_courseforge_quotas', $record);
            } else {
                $record->id = $DB->insert_record('local_courseforge_quotas', $record);
            }
            quota_updated::fire(\context_system::instance(), (int)$record->id, ['roleid' => $roleid]);
            $changed++;
        }
        if ($changed) {
            \cache::make('local_courseforge', 'daily_spend')->purge();
        }
        return $changed;
    }

    /**
     * Default allowances created on install: students blocked, teachers limited.
     */
    public static function install_defaults(): void {
        global $DB;
        $defaults = ['student' => [0, 0, 0], 'teacher' => [5, 50, 1], 'editingteacher' => [15, 200, 1],
            'manager' => [50, 0, 1]];
        foreach ($defaults as $archetype => [$cap, $items, $external]) {
            foreach (get_archetype_roles($archetype) as $role) {
                if ($DB->record_exists('local_courseforge_quotas', ['roleid' => $role->id])) {
                    continue;
                }
                $DB->insert_record('local_courseforge_quotas', (object)['roleid' => $role->id, 'dailycostcap' => $cap,
                    'dailyitemcap' => $items, 'allowexternalai' => $external, 'timemodified' => time()]);
            }
        }
    }
}
