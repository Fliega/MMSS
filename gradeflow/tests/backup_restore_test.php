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
 * Backup and restore tests of GradeFlow.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_gradeflow;

#[\PHPUnit\Framework\Attributes\CoversClass(\backup_local_gradeflow_plugin::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_local_gradeflow_plugin::class)]
/**
 * Course snippets and notes in course backups.
 *
 * @package    local_gradeflow
 * @covers     \backup_local_gradeflow_plugin
 * @covers     \restore_local_gradeflow_plugin
 */
final class backup_restore_test extends \advanced_testcase {
    /**
     * Back up a course and restore it into a new one.
     *
     * @param int $courseid
     * @param bool $users Include user data.
     * @return int New course id.
     */
    private function duplicate(int $courseid, bool $users): int {
        global $CFG, $USER;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $courseid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value($users);
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $bc->destroy();
        $backupid = 'gradeflow_' . (int)$users . '_' . random_string(6);
        $file->extract_to_pathname(
            get_file_packer('application/vnd.moodle.backup'),
            make_backup_temp_directory($backupid)
        );
        $newcourseid = \restore_dbops::create_new_course('Restored', 'R' . (int)$users, 1);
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
        return $newcourseid;
    }

    /**
     * Snippets always, notes only with user data.
     */
    public function test_backup_restore(): void {
        global $DB;
        $this->resetAfterTest();
        $s = $this->getDataGenerator()->get_plugin_generator('local_gradeflow')->create_scenario(false);
        $this->setUser($s->teacher);
        comment_bank::create((int)$s->course->id, 'Bitte Quellen nach APA angeben.', 'course');
        comment_bank::create((int)$s->course->id, 'Nur für mich', 'personal');
        annotation_manager::create(new assignment((int)$s->cm->id), (int)$s->students[0]->id, 3, 'issue', 'Formel prüfen');
        $this->setAdminUser();

        $withusers = $this->duplicate((int)$s->course->id, true);
        $this->assertSame(1, $DB->count_records('local_gradeflow_comments', ['courseid' => $withusers]));
        $newcm = get_coursemodule_from_instance(
            'assign',
            $DB->get_field('assign', 'id', ['course' => $withusers]),
            $withusers
        );
        $note = $DB->get_record('local_gradeflow_annotations', ['cmid' => $newcm->id]);
        $this->assertSame(3, (int)$note->pagenum);
        $this->assertSame((int)$s->students[0]->id, (int)$note->userid);

        $nousers = $this->duplicate((int)$s->course->id, false);
        $this->assertSame(1, $DB->count_records('local_gradeflow_comments', ['courseid' => $nousers]));
        $newcm = get_coursemodule_from_instance('assign', $DB->get_field('assign', 'id', ['course' => $nousers]), $nousers);
        $this->assertSame(0, $DB->count_records('local_gradeflow_annotations', ['cmid' => $newcm->id]));
    }
}
