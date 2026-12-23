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
 * Backup and restore tests of PulseBoard.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_pulseboard;

#[\PHPUnit\Framework\Attributes\CoversClass(\backup_local_pulseboard_plugin::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_local_pulseboard_plugin::class)]
/**
 * Mastery and nudges in course backups with user data.
 *
 * @package    local_pulseboard
 * @covers     \backup_local_pulseboard_plugin
 * @covers     \restore_local_pulseboard_plugin
 */
final class backup_restore_test extends \advanced_testcase {
    /**
     * Mastery points at the restored activity.
     */
    public function test_backup_restore(): void {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $s = $this->getDataGenerator()->get_plugin_generator('local_pulseboard')->create_course_with_students(1);
        $page = $this->getDataGenerator()->create_module('page', ['course' => $s->course->id]);
        mastery_service::record((int)$s->course->id, (int)$s->students[0]->id, (int)$page->cmid, 'understand', 'activity', 1, 1);
        $DB->insert_record('local_pulseboard_nudges', (object)['courseid' => $s->course->id, 'userid' => $s->students[0]->id,
            'senderid' => $s->teacher->id, 'riskscore' => 61, 'timecreated' => time()]);

        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $s->course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $bc->destroy();
        $backupid = 'pulseboard_' . random_string(6);
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), make_backup_temp_directory($backupid));
        $newcourseid = \restore_dbops::create_new_course('Restored', 'R1', 1);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $rc->execute_precheck();
        $rc->execute_plan();
        $rc->destroy();

        $newcmid = (int)$DB->get_field_sql("SELECT cm.id FROM {course_modules} cm JOIN {modules} m ON m.id = cm.module
                                             WHERE m.name = 'page' AND cm.course = ?", [$newcourseid]);
        $row = $DB->get_record('local_pulseboard_mastery', ['courseid' => $newcourseid]);
        $this->assertSame($newcmid, (int)$row->cmid);
        $this->assertSame('understand', $row->bloomlevel);
        $this->assertSame(1, $DB->count_records('local_pulseboard_nudges', ['courseid' => $newcourseid]));
    }
}
