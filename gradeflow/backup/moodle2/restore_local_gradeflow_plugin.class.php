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
 * Restore of GradeFlow data.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restores course snippets and submission notes.
 *
 * @package    local_gradeflow
 */
class restore_local_gradeflow_plugin extends restore_local_plugin {
    /**
     * Course level paths.
     *
     * @return restore_path_element[]
     */
    protected function define_course_plugin_structure() {
        return [new restore_path_element('local_gradeflow_comment', $this->get_pathfor('/comments/comment'))];
    }

    /**
     * Module level paths.
     *
     * @return restore_path_element[]
     */
    protected function define_module_plugin_structure() {
        return [new restore_path_element('local_gradeflow_note', $this->get_pathfor('/notes/note'))];
    }

    /**
     * Restore one course snippet, unless the target course has the same text already (merge restores).
     *
     * @param array $data
     */
    public function process_local_gradeflow_comment($data) {
        global $DB;
        $data = (object)$data;
        $courseid = $this->task->get_courseid();
        if (
            $DB->record_exists_select(
                'local_gradeflow_comments',
                "courseid = ? AND scope = 'course' AND " . $DB->sql_compare_text('snippettext') . ' = '
                    . $DB->sql_compare_text('?'),
                [$courseid, $data->snippettext]
            )
        ) {
            return;
        }
        unset($data->id);
        $data->courseid = $courseid;
        $data->scope = 'course';
        $data->userid = $this->get_mappingid('user', $data->userid, 0);
        $DB->insert_record('local_gradeflow_comments', $data);
    }

    /**
     * Restore one note. Notes about students that are not part of the restore are skipped.
     *
     * @param array $data
     */
    public function process_local_gradeflow_note($data) {
        global $DB;
        $data = (object)$data;
        $userid = $this->get_mappingid('user', $data->userid);
        if (!$userid) {
            return;
        }
        unset($data->id);
        $data->cmid = $this->task->get_moduleid();
        $data->userid = $userid;
        $data->graderid = $this->get_mappingid('user', $data->graderid, 0);
        $DB->insert_record('local_gradeflow_annotations', $data);
    }
}
