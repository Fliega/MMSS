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
 * Upgrade steps of GradeFlow.
 *
 * @package    local_gradeflow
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
function xmldb_local_gradeflow_upgrade($oldversion) {
    global $DB;

    if ($oldversion < 2026121300) {
        // An earlier build of a plugin with this name may exist with another schema.
        \local_gradeflow\local\schema_guard::reconcile();
        upgrade_plugin_savepoint(true, 2026121300, 'local', 'gradeflow');
    }
    if ($oldversion < 2026122601) {
        // Notes stayed when a whole course was deleted. Those of existing activities are kept.
        $DB->delete_records_select('local_gradeflow_annotations', 'cmid NOT IN (SELECT id FROM {course_modules})');
        upgrade_plugin_savepoint(true, 2026122601, 'local', 'gradeflow');
    }
    return true;
}
