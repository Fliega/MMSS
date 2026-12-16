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
 * Course restore of CourseForge blueprints.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restores blueprints into the target course.
 *
 * Forged blueprints come back as archived: their items were restored with the course, so
 * forging them again would duplicate content.
 *
 * @package    local_courseforge
 */
class restore_local_courseforge_plugin extends restore_local_plugin {
    /**
     * Course level paths.
     *
     * @return restore_path_element[]
     */
    protected function define_course_plugin_structure() {
        return [new restore_path_element('local_courseforge_blueprint', $this->get_pathfor('/blueprints/blueprint'))];
    }

    /**
     * Restore one blueprint.
     *
     * @param array $data
     */
    public function process_local_courseforge_blueprint($data) {
        global $DB, $USER;
        $data = (object)$data;
        $oldid = $data->id;
        $data->courseid = $this->task->get_courseid();
        $data->userid = $this->get_mappingid('user', $data->userid, $USER->id);
        $data->templateid = 0;
        if ($data->status === 'forged' || $data->status === 'queued') {
            $data->status = $data->status === 'forged' ? 'archived' : 'draft';
        }
        unset($data->id);
        $newid = $DB->insert_record('local_courseforge_blueprints', $data);
        $this->set_mapping('local_courseforge_blueprint', $oldid, $newid, true);
    }

    /**
     * Restore source files once all blueprints exist.
     */
    public function after_execute_course() {
        $this->add_related_files('local_courseforge', 'source', 'local_courseforge_blueprint');
    }
}
