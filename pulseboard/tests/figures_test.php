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

namespace local_pulseboard;

use local_pulseboard\local\milestones;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(milestones::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(risk_scorer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(mastery_service::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(digest_service::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(boardpack::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(task\compute_task::class)]
/**
 * Cases in which the figures were wrong: work of groups, extensions, hidden activities, new students and old attempts.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_pulseboard\local\milestones
 * @covers     \local_pulseboard\risk_scorer
 * @covers     \local_pulseboard\mastery_service
 * @covers     \local_pulseboard\digest_service
 * @covers     \local_pulseboard\boardpack
 * @covers     \local_pulseboard\task\compute_task
 */
final class figures_test extends \advanced_testcase {
    /**
     * Assignment that was due yesterday.
     *
     * @param \stdClass $course
     * @param array $more
     * @return \stdClass
     */
    private function due_assignment(\stdClass $course, array $more = []): \stdClass {
        return $this->getDataGenerator()->create_module('assign', $more + ['course' => $course->id,
            'duedate' => time() - DAYSECS, 'assignsubmission_onlinetext_enabled' => 1, 'submissiondrafts' => 0]);
    }

    /**
     * One member hands in for the whole group.
     */
    public function test_team_submission(): void {
        $this->resetAfterTest();
        $dg = $this->getDataGenerator();
        $s = $dg->get_plugin_generator('local_pulseboard')->create_course_with_students(4);
        [$writer, $partner, $other, $alone] = array_map(fn($u) => (int)$u->id, $s->students);
        foreach ([[$writer, $partner], [$other]] as $members) {
            $group = $dg->create_group(['courseid' => $s->course->id]);
            foreach ($members as $member) {
                $dg->create_group_member(['groupid' => $group->id, 'userid' => $member]);
            }
        }
        $assign = $this->due_assignment($s->course, ['teamsubmission' => 1]);
        $this->setUser($writer);
        $dg->get_plugin_generator('mod_assign')->create_submission(['userid' => $writer, 'cmid' => $assign->cmid,
            'onlinetext' => 'From both of us']);
        $result = (new milestones((int)$s->course->id, [$writer, $partner, $other, $alone], time()))->count();
        $this->assertSame(1, $result['due']);
        $this->assertEquals([$writer => 1, $partner => 1], $result['done']);
        $this->assertSame([], $result['excused']);
    }

    /**
     * A group that is not for participation, such as a reading list, does not take a student out of the team.
     */
    public function test_team_submission_with_other_group(): void {
        $this->resetAfterTest();
        $dg = $this->getDataGenerator();
        $s = $dg->get_plugin_generator('local_pulseboard')->create_course_with_students(2);
        [$writer, $partner] = array_map(fn($u) => (int)$u->id, $s->students);
        $team = $dg->create_group(['courseid' => $s->course->id]);
        $reading = $dg->create_group(['courseid' => $s->course->id, 'participation' => 0]);
        foreach ([[$team, $writer], [$team, $partner], [$reading, $partner]] as [$group, $userid]) {
            $dg->create_group_member(['groupid' => $group->id, 'userid' => $userid]);
        }
        $assign = $this->due_assignment($s->course, ['teamsubmission' => 1]);
        $this->setUser($writer);
        $dg->get_plugin_generator('mod_assign')->create_submission(['userid' => $writer, 'cmid' => $assign->cmid,
            'onlinetext' => 'From both of us']);
        $result = (new milestones((int)$s->course->id, [$writer, $partner], time()))->count();
        $this->assertEquals([$writer => 1, $partner => 1], $result['done']);
    }

    /**
     * Hidden work is not due, and extensions, exceptions and restrictions excuse the students they are for.
     */
    public function test_later_dates_and_hidden_work(): void {
        global $DB;
        $this->resetAfterTest();
        $dg = $this->getDataGenerator();
        $s = $dg->get_plugin_generator('local_pulseboard')->create_course_with_students(3);
        [$first, $second, $third] = array_map(fn($u) => (int)$u->id, $s->students);
        $courseid = (int)$s->course->id;
        $group = $dg->create_group(['courseid' => $courseid]);
        $dg->create_group_member(['groupid' => $group->id, 'userid' => $second]);
        $this->due_assignment($s->course, ['visible' => 0]);
        $assign = $this->due_assignment($s->course);
        $this->due_assignment($s->course, ['availability' => json_encode(\core_availability\tree::get_root_json(
            [\availability_group\condition::get_json($group->id)]
        ))]);
        $quiz = $dg->create_module('quiz', ['course' => $courseid, 'timeclose' => time() - DAYSECS]);
        $later = time() + WEEKSECS;
        $DB->insert_record('assign_user_flags', ['assignment' => $assign->id, 'userid' => $first, 'extensionduedate' => $later]);
        $DB->insert_record('quiz_overrides', ['quiz' => $quiz->id, 'groupid' => $group->id, 'timeclose' => $later]);
        $DB->insert_record('assign_overrides', ['assignid' => $assign->id, 'userid' => $third, 'duedate' => time() - 2 * DAYSECS]);

        $result = (new milestones($courseid, [$first, $second, $third], time()))->count();
        // Assignment, restricted assignment and quiz.
        $this->assertSame(3, $result['due']);
        $this->assertSame([], $result['done']);
        // The first has an extension and no access to the second assignment, the third only no access.
        $this->assertEquals([$first => 2, $second => 1, $third => 1], $result['excused']);

        risk_scorer::compute_course($courseid);
        $factors = json_decode($DB->get_field('local_pulseboard_risk', 'factorsjson', ['userid' => $first]), true);
        $this->assertSame([1, 1], [$factors['milestones']['value'], $factors['milestones']['due']]);
    }

    /**
     * Somebody who enrolled yesterday is not a warning, somebody who never came in two months is.
     */
    public function test_new_students(): void {
        global $DB;
        $this->resetAfterTest();
        $s = $this->getDataGenerator()->get_plugin_generator('local_pulseboard')->create_course_with_students(1);
        $new = $this->getDataGenerator()->create_and_enrol($s->course, 'student', [], 'manual', time() - DAYSECS);
        $result = risk_scorer::compute_course((int)$s->course->id);
        $this->assertSame([(int)$s->students[0]->id], $result['newlyhigh']);
        $this->assertSame(0, (int)$DB->get_field('local_pulseboard_risk', 'score', ['userid' => $new->id]));
    }

    /**
     * A course that has not started yet is not scored, and its teachers get no message.
     */
    public function test_course_before_its_start(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator()->get_plugin_generator('local_pulseboard');
        $s = $gen->create_course_with_students(2);
        $gen->add_activity((int)$s->course->id, (int)$s->teacher->id, 1, 10);
        $DB->set_field('course', 'startdate', time() + WEEKSECS, ['id' => $s->course->id]);
        $messages = $this->redirectMessages();
        $this->expectOutputRegex('/Scored 0 students in 0 courses/');
        (new task\compute_task())->execute();
        $this->assertCount(0, $messages->get_messages());
        $this->assertSame(0, $DB->count_records('local_pulseboard_risk'));
    }

    /**
     * After a second attempt only its rubric counts, and a grade that is gone takes its mastery with it.
     */
    public function test_latest_rubric_counts(): void {
        global $DB;
        $this->resetAfterTest();
        $dg = $this->getDataGenerator();
        $s = $dg->get_plugin_generator('local_pulseboard')->create_course_with_students(1);
        $courseid = (int)$s->course->id;
        $student = (int)$s->students[0]->id;
        $module = $this->due_assignment($s->course, ['grade' => 100, 'attemptreopenmethod' => 'manual', 'maxattempts' => -1]);
        $context = \context_module::instance($module->cmid);
        $this->setUser($s->teacher);
        $rubric = $dg->get_plugin_generator('gradingform_rubric');
        $controller = $rubric->create_instance(
            $context,
            'mod_assign',
            'submissions',
            'Essay',
            '',
            ['Argument [bloom:evaluate]' => ['Weak' => 0, 'Good' => 4]]
        );
        foreach ([0 => 0, 1 => 4] as $attempt => $score) {
            $gradeid = $DB->insert_record('assign_grades', ['assignment' => $module->id, 'userid' => $student,
                'timecreated' => time(), 'timemodified' => time(), 'grader' => $s->teacher->id, 'grade' => $score,
                'attemptnumber' => $attempt]);
            $data = $rubric->get_submitted_form_data(
                $controller,
                $gradeid,
                ['Argument [bloom:evaluate]' => ['score' => $score, 'remark' => '']]
            );
            $controller->get_or_create_instance(0, $s->teacher->id, $gradeid)->submit_and_get_grade($data, $gradeid);
        }
        mastery_service::rebuild_course($courseid);
        $row = $DB->get_record('local_pulseboard_mastery', ['userid' => $student], '*', MUST_EXIST);
        $this->assertEqualsWithDelta(1.0, (float)$row->score, 0.001);
        $this->assertEqualsWithDelta(4.0, (float)$row->weight, 0.001);

        $DB->set_field('local_pulseboard_mastery', 'timemodified', time() - DAYSECS);
        $DB->delete_records('assign_grades', ['assignment' => $module->id]);
        mastery_service::rebuild_course($courseid);
        $this->assertSame(0, $DB->count_records('local_pulseboard_mastery'));
    }

    /**
     * A course reset that unenrols students removes what was kept about them.
     */
    public function test_course_reset(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator()->get_plugin_generator('local_pulseboard');
        $s = $gen->create_course_with_students(1);
        $courseid = (int)$s->course->id;
        foreach ([$s->students[0], $s->teacher] as $user) {
            $gen->add_activity($courseid, (int)$user->id, 1, 5);
        }
        mastery_service::record($courseid, (int)$s->students[0]->id, 1, 'apply', 'quiz', 1, 1);
        risk_scorer::compute_course($courseid);
        $role = $DB->get_field('role', 'id', ['shortname' => 'student']);
        reset_course_userdata((object)['courseid' => $courseid, 'id' => $courseid, 'unenrol_users' => [$role]]);
        $this->assertEquals([$s->teacher->id], $DB->get_fieldset_select('local_pulseboard_daily', 'userid', '1 = 1'));
        $this->assertSame(0, $DB->count_records('local_pulseboard_mastery'));
        $this->assertSame(0, $DB->count_records('local_pulseboard_risk'));
    }

    /**
     * A digest that fails does not hold back the others.
     */
    public function test_one_failing_digest(): void {
        global $DB;
        $this->resetAfterTest();
        $s = $this->getDataGenerator()->get_plugin_generator('local_pulseboard')->create_course_with_students(2);
        $manager = $this->getDataGenerator()->create_user();
        role_assign($DB->get_field('role', 'id', ['shortname' => 'manager']), $manager->id, \context_system::instance());
        $gone = $this->getDataGenerator()->create_category();
        foreach ([\context_coursecat::instance($gone->id), \context_course::instance($s->course->id)] as $context) {
            $user = $context->contextlevel == CONTEXT_COURSE ? $s->teacher : $manager;
            $DB->insert_record('local_pulseboard_digests', ['userid' => $user->id, 'contextid' => $context->id,
                'frequency' => 'weekly', 'lastsent' => 0, 'timecreated' => time()]);
        }
        // A category that disappeared without its context, as after a broken deletion.
        $DB->delete_records('course_categories', ['id' => $gone->id]);
        \cache_helper::purge_by_event('changesincoursecat');
        $messages = $this->redirectMessages();
        $this->expectOutputRegex('/Digest \d+ failed/');
        $this->assertSame(1, digest_service::send_due(time()));
        $this->assertCount(1, $messages->get_messages());
        $this->assertEquals($s->teacher->id, $messages->get_messages()[0]->useridto);
    }

    /**
     * The board pack uses a font that has the letters of the course names.
     */
    public function test_board_pack_scripts(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('kanonymity', 1, 'local_pulseboard');
        $gen = $this->getDataGenerator()->get_plugin_generator('local_pulseboard');
        $names = ['Введение' => 'FreeSans', 'مقدمة في الإحصاء' => 'FreeSerif', "生物统计学 \u{1F600}" => 'FreeSans'];
        foreach ($names as $name => $font) {
            $category = $this->getDataGenerator()->create_category();
            $gen->create_course_with_students(1, ['category' => $category->id, 'fullname' => $name]);
            $pdf = boardpack::pdf((int)$category->id);
            $this->assertStringContainsString($font, $pdf, $name);
        }
        $this->assertDebuggingNotCalled();
    }
}
