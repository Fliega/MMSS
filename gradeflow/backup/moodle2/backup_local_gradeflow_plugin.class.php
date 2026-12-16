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
 * Backup of GradeFlow data.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Course snippets of the comment bank go with the course; notes on submissions go with their
 * assignment and only when user data is included. Personal and site snippets and preferences
 * belong to users, not courses, and stay out of course backups.
 *
 * @package    local_gradeflow
 */
class backup_local_gradeflow_plugin extends backup_local_plugin {
    /**
     * Course level structure.
     *
     * @return backup_plugin_element
     */
    protected function define_course_plugin_structure() {
        $plugin = $this->get_plugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $comments = new backup_nested_element('comments');
        $comment = new backup_nested_element('comment', ['id'], [
            'userid', 'criterionhint', 'snippettext', 'source', 'usagecount', 'timecreated', 'timemodified',
        ]);
        $plugin->add_child($wrapper);
        $wrapper->add_child($comments);
        $comments->add_child($comment);
        $comment->set_source_table('local_gradeflow_comments', ['courseid' => backup::VAR_COURSEID,
            'scope' => backup_helper::is_sqlparam('course')]);
        $comment->annotate_ids('user', 'userid');
        return $plugin;
    }

    /**
     * Module level structure, for assignments with user data.
     *
     * @return backup_plugin_element|null
     */
    protected function define_module_plugin_structure() {
        $plugin = $this->get_plugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $notes = new backup_nested_element('notes');
        $note = new backup_nested_element('note', ['id'], [
            'userid', 'graderid', 'pagenum', 'annotationtype', 'payloadjson', 'timecreated', 'timemodified',
        ]);
        $plugin->add_child($wrapper);
        $wrapper->add_child($notes);
        $notes->add_child($note);
        if ($this->get_setting_value('userinfo')) {
            $note->set_source_table('local_gradeflow_annotations', ['cmid' => backup::VAR_MODID]);
        }
        $note->annotate_ids('user', 'userid');
        $note->annotate_ids('user', 'graderid');
        return $plugin;
    }
}
