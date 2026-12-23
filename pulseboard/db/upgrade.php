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
 * Upgrade steps of PulseBoard.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the plugin.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_local_pulseboard_upgrade($oldversion) {
    global $DB;
    if ($oldversion < 2026121300) {
        // An earlier build of a plugin with this name may exist with another schema.
        \local_pulseboard\local\schema_guard::reconcile();
        upgrade_plugin_savepoint(true, 2026121300, 'local', 'pulseboard');
    }
    if ($oldversion < 2026122300) {
        // Rubric scores of assignments that are still marked without names must not be linked to students.
        $DB->delete_records_select(
            'local_pulseboard_mastery',
            "source = 'rubric' AND cmid IN (SELECT cm.id
                                              FROM {course_modules} cm
                                              JOIN {modules} m ON m.id = cm.module AND m.name = 'assign'
                                              JOIN {assign} a ON a.id = cm.instance
                                             WHERE a.blindmarking = 1 AND a.revealidentities = 0)"
        );
        upgrade_plugin_savepoint(true, 2026122300, 'local', 'pulseboard');
    }
    return true;
}
