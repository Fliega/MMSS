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
 * Backup of PulseBoard data.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Bloom mastery and the nudge history of a course go into course backups with user data.
 *
 * Daily activity rows and risk scores are not backed up: they are derived from the standard log
 * and the gradebook of the course they were computed in, and the nightly task recomputes them in
 * the restored course from its own data. Digest subscriptions are personal and stay on the site.
 *
 * @package    local_pulseboard
 */
class backup_local_pulseboard_plugin extends backup_local_plugin {
    /**
     * Course level structure.
     *
     * @return backup_plugin_element
     */
    protected function define_course_plugin_structure() {
        $plugin = $this->get_plugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $masteries = new backup_nested_element('masteries');
        $mastery = new backup_nested_element('mastery', ['id'], [
            'userid', 'cmid', 'bloomlevel', 'source', 'score', 'weight', 'timemodified',
        ]);
        $nudges = new backup_nested_element('nudges');
        $nudge = new backup_nested_element('nudge', ['id'], ['userid', 'senderid', 'riskscore', 'timecreated']);
        $plugin->add_child($wrapper);
        $wrapper->add_child($masteries);
        $masteries->add_child($mastery);
        $wrapper->add_child($nudges);
        $nudges->add_child($nudge);
        if ($this->get_setting_value('users')) {
            $mastery->set_source_table('local_pulseboard_mastery', ['courseid' => backup::VAR_COURSEID]);
            $nudge->set_source_table('local_pulseboard_nudges', ['courseid' => backup::VAR_COURSEID]);
        }
        $mastery->annotate_ids('user', 'userid');
        $nudge->annotate_ids('user', 'userid');
        $nudge->annotate_ids('user', 'senderid');
        return $plugin;
    }
}
