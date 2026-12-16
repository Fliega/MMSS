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
 * Course backup of CourseForge blueprints.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Adds the blueprints of a course, with their source files, to course backups.
 *
 * The audit ledger and role allowances are site records and are not part of course backups.
 *
 * @package    local_courseforge
 */
class backup_local_courseforge_plugin extends backup_local_plugin {
    /**
     * Course level structure.
     *
     * @return backup_plugin_element
     */
    protected function define_course_plugin_structure() {
        $plugin = $this->get_plugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $blueprints = new backup_nested_element('blueprints');
        $blueprint = new backup_nested_element('blueprint', ['id'], [
            'userid', 'title', 'instructions', 'pedagogymodel', 'difficulty', 'sectioncount', 'questionspersection',
            'outputs', 'restricted', 'sourcefilename', 'sourcehash', 'blueprintjson', 'status', 'forgedsummary',
            'timecreated', 'timemodified', 'timeforged',
        ]);
        $plugin->add_child($wrapper);
        $wrapper->add_child($blueprints);
        $blueprints->add_child($blueprint);
        $blueprint->set_source_table('local_courseforge_blueprints', ['courseid' => backup::VAR_COURSEID]);
        $blueprint->annotate_ids('user', 'userid');
        $blueprint->annotate_files('local_courseforge', 'source', 'id');
        return $plugin;
    }
}
