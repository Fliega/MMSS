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
 * Restore of PulseBoard data.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restores mastery rows and nudges. Mastery points at activities, which are restored after the
 * course level data, so the rows are parked in the backup id table and written once every activity
 * exists, in after_restore_course().
 *
 * @package    local_pulseboard
 */
class restore_local_pulseboard_plugin extends restore_local_plugin {
    /**
     * Course level paths.
     *
     * @return restore_path_element[]
     */
    protected function define_course_plugin_structure() {
        return [
            new restore_path_element('local_pulseboard_mastery', $this->get_pathfor('/masteries/mastery')),
            new restore_path_element('local_pulseboard_nudge', $this->get_pathfor('/nudges/nudge')),
        ];
    }

    /**
     * Park a mastery row until the activities exist.
     *
     * @param array $data
     */
    public function process_local_pulseboard_mastery($data) {
        restore_dbops::set_backup_ids_record(
            $this->get_restoreid(),
            'local_pulseboard_mastery',
            (int)$data['id'],
            0,
            null,
            (object)$data
        );
    }

    /**
     * Restore a nudge of a student who is part of the restore.
     *
     * @param array $data
     */
    public function process_local_pulseboard_nudge($data) {
        global $DB;
        $data = (object)$data;
        $userid = $this->get_mappingid('user', $data->userid);
        if (!$userid) {
            return;
        }
        $DB->insert_record('local_pulseboard_nudges', (object)[
            'courseid' => $this->task->get_courseid(),
            'userid' => $userid,
            'senderid' => $this->get_mappingid('user', $data->senderid, 0),
            'riskscore' => (int)$data->riskscore,
            'timecreated' => (int)$data->timecreated,
        ]);
    }

    /**
     * Write the parked mastery rows with the new activity and user ids.
     */
    public function after_restore_course() {
        global $DB;
        $courseid = $this->task->get_courseid();
        $rs = $DB->get_recordset('backup_ids_temp', ['backupid' => $this->get_restoreid(),
            'itemname' => 'local_pulseboard_mastery'], '', 'itemid');
        foreach ($rs as $rec) {
            $info = restore_dbops::get_backup_ids_record(
                $this->get_restoreid(),
                'local_pulseboard_mastery',
                $rec->itemid
            )->info;
            $userid = $this->get_mappingid('user', $info->userid);
            $cmid = $this->get_mappingid('course_module', $info->cmid);
            if (
                !$userid || !$cmid || $DB->record_exists(
                    'local_pulseboard_mastery',
                    ['courseid' => $courseid, 'userid' => $userid, 'cmid' => $cmid, 'bloomlevel' => $info->bloomlevel]
                )
            ) {
                continue;
            }
            $DB->insert_record('local_pulseboard_mastery', (object)[
                'courseid' => $courseid, 'userid' => $userid, 'cmid' => $cmid, 'bloomlevel' => $info->bloomlevel,
                'source' => $info->source, 'score' => $info->score, 'weight' => $info->weight,
                'timemodified' => (int)$info->timemodified,
            ]);
        }
        $rs->close();
    }
}
