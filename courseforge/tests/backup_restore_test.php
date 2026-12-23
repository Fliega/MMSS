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
 * Backup and restore tests of CourseForge.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge;

#[\PHPUnit\Framework\Attributes\CoversClass(\backup_local_courseforge_plugin::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_local_courseforge_plugin::class)]
/**
 * Backup and restore of blueprints.
 *
 * @package    local_courseforge
 * @covers     \backup_local_courseforge_plugin
 * @covers     \restore_local_courseforge_plugin
 */
final class backup_restore_test extends \advanced_testcase {
    /**
     * Blueprints and their source files are copied into the new course.
     */
    public function test_backup_restore(): void {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_courseforge');
        $draft = $generator->create_blueprint(['courseid' => $course->id, 'title' => 'Draft one']);
        $generator->create_blueprint(['courseid' => $course->id, 'title' => 'Forged one', 'status' => 'forged']);
        $context = \context_course::instance($course->id);
        get_file_storage()->create_file_from_string(['contextid' => $context->id, 'component' => 'local_courseforge',
            'filearea' => 'source', 'itemid' => $draft->id, 'filepath' => '/', 'filename' => 'syllabus.txt'], 'Syllabus');

        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id
        );
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();

        $newcourseid = \restore_dbops::create_new_course('Restored', 'R1', $course->category);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $rc->execute_precheck();
        $rc->execute_plan();
        $rc->destroy();

        $restored = $DB->get_records('local_courseforge_blueprints', ['courseid' => $newcourseid], 'title');
        $this->assertCount(2, $restored);
        $byname = array_column($restored, 'status', 'title');
        $this->assertSame('draft', $byname['Draft one']);
        $this->assertSame('archived', $byname['Forged one']);
        $newdraft = array_values(array_filter($restored, fn($r) => $r->title === 'Draft one'))[0];
        $files = get_file_storage()->get_area_files(
            \context_course::instance($newcourseid)->id,
            'local_courseforge',
            'source',
            $newdraft->id,
            '',
            false
        );
        $this->assertCount(1, $files);
    }
}
