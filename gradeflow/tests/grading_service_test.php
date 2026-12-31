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
 * Tests of grading in GradeFlow.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_gradeflow;

#[\PHPUnit\Framework\Attributes\CoversClass(grading_service::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(assignment::class)]
/**
 * Grading through assign::save_grade and the rubric_graded suite event.
 *
 * @package    local_gradeflow
 * @covers     \local_gradeflow\grading_service
 * @covers     \local_gradeflow\assignment
 */
final class grading_service_test extends \advanced_testcase {
    /**
     * Rubric grading stores the grade in mod_assign and fires the suite event with Bloom levels.
     */
    public function test_rubric_grade(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator()->get_plugin_generator('local_gradeflow');
        $s = $gen->create_scenario();
        $gen->submit($s->cm, $s->students[0]);
        $this->setUser($s->teacher);

        $assignment = new assignment((int)$s->cm->id);
        $manifest = $assignment->manifest();
        $this->assertSame(2, $manifest['total']);
        $this->assertSame((int)$s->students[0]->id, $manifest['students'][0]['userid']);
        $this->assertTrue($manifest['students'][0]['submitted']);

        $submission = $assignment->submission((int)$s->students[0]->id);
        $this->assertStringContainsString('Nullhypothese', $submission['onlinetext']);
        $this->assertCount(2, $submission['criteria']);
        $levels = [];
        $blooms = [];
        foreach ($submission['criteria'] as $c) {
            $levels[$c['id']] = end($c['levels'])['id'];
            $blooms[] = $c['bloom'];
            $this->assertStringNotContainsString('[bloom', $c['description']);
        }
        sort($blooms);
        $this->assertSame(['apply', 'evaluate'], $blooms);

        $sink = $this->redirectEvents();
        $result = grading_service::save($assignment, (int)$s->students[0]->id, null, $levels, 'Gut belegt & klar.');
        $events = array_values(array_filter($sink->get_events(), fn($e) => $e instanceof event\rubric_graded));
        $sink->close();

        $this->assertTrue($result['graded']);
        $this->assertEqualsWithDelta(100.0, $result['grade'], 0.01);
        $grade = $DB->get_record('assign_grades', ['userid' => $s->students[0]->id]);
        $this->assertEqualsWithDelta(100.0, (float)$grade->grade, 0.01);
        $this->assertStringContainsString(
            'Gut belegt &amp; klar.',
            $DB->get_field('assignfeedback_comments', 'commenttext', ['grade' => $grade->id])
        );

        $this->assertCount(1, $events);
        $event = $events[0];
        $this->assertSame((int)$s->students[0]->id, (int)$event->relateduserid);
        $this->assertSame((int)$grade->id, (int)$event->objectid);
        $this->assertEquals($s->context, $event->get_context());
        $this->assertCount(2, $event->other['criterion_scores']);
        $this->assertContains('evaluate', array_column($event->other['criterion_scores'], 'bloom'));
        $this->assertNotEmpty($event->get_description());
        $this->assertInstanceOf(\moodle_url::class, $event->get_url());

        $again = $assignment->submission((int)$s->students[0]->id);
        $this->assertTrue((bool)array_filter($again['criteria'][0]['levels'], fn($l) => $l['selected']));
        $this->assertSame('Gut belegt & klar.', trim($again['feedback']));
    }

    /**
     * Every criterion needs a level.
     */
    public function test_incomplete_rubric(): void {
        $this->resetAfterTest();
        $s = $this->getDataGenerator()->get_plugin_generator('local_gradeflow')->create_scenario();
        $this->setUser($s->teacher);
        $assignment = new assignment((int)$s->cm->id);
        $criteria = $assignment->submission((int)$s->students[0]->id)['criteria'];
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error:rubricincomplete', 'local_gradeflow'));
        grading_service::save(
            $assignment,
            (int)$s->students[0]->id,
            null,
            [$criteria[0]['id'] => $criteria[0]['levels'][0]['id']],
            ''
        );
    }

    /**
     * Direct grades are range checked.
     */
    public function test_direct_grade(): void {
        global $DB;
        $this->resetAfterTest();
        $s = $this->getDataGenerator()->get_plugin_generator('local_gradeflow')->create_scenario(false);
        $this->setUser($s->teacher);
        $assignment = new assignment((int)$s->cm->id);
        $this->assertNull($assignment->rubric());
        grading_service::save($assignment, (int)$s->students[1]->id, 72.5, [], '');
        $this->assertEqualsWithDelta(72.5, (float)$DB->get_field(
            'assign_grades',
            'grade',
            ['userid' => $s->students[1]->id]
        ), 0.01);
        $this->expectException(\moodle_exception::class);
        grading_service::save($assignment, (int)$s->students[1]->id, 120.0, [], '');
    }

    /**
     * Students cannot use the workspace.
     */
    public function test_requires_grader(): void {
        $this->resetAfterTest();
        $s = $this->getDataGenerator()->get_plugin_generator('local_gradeflow')->create_scenario(false);
        $this->setUser($s->students[0]);
        $this->expectException(\required_capability_exception::class);
        (new assignment((int)$s->cm->id))->require_grader();
    }

    /**
     * Calibration compares graders.
     */
    public function test_calibration(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator()->get_plugin_generator('local_gradeflow');
        $s = $gen->create_scenario();
        $second = $this->getDataGenerator()->create_and_enrol($s->course, 'editingteacher', ['firstname' => 'Aylin']);
        $assignment = new assignment((int)$s->cm->id);
        $this->setUser($s->teacher);
        $criteria = $assignment->submission((int)$s->students[0]->id)['criteria'];
        $high = array_combine(array_column($criteria, 'id'), array_map(fn($c) => end($c['levels'])['id'], $criteria));
        $low = array_combine(array_column($criteria, 'id'), array_map(fn($c) => $c['levels'][0]['id'], $criteria));
        grading_service::save($assignment, (int)$s->students[0]->id, null, $high, '');
        $this->setUser($second);
        grading_service::save($assignment, (int)$s->students[1]->id, null, $low, '');
        $report = calibration::export($assignment);
        $this->assertCount(2, $report['graders']);
        $this->assertCount(2, $report['criteria']);
        $this->assertTrue($report['criteria'][0]['flag']);
    }

    /**
     * Saving again keeps the rubric remarks and the formatting that the workspace does not show.
     */
    public function test_remarks_and_formatting_are_kept(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator()->get_plugin_generator('local_gradeflow');
        $s = $gen->create_scenario();
        $gen->submit($s->cm, $s->students[0]);
        $this->setUser($s->teacher);
        $userid = (int)$s->students[0]->id;
        $assignment = new assignment((int)$s->cm->id);
        $levels = [];
        foreach ($assignment->submission($userid)['criteria'] as $criterion) {
            $levels[$criterion['id']] = $criterion['levels'][0]['id'];
        }
        grading_service::save($assignment, $userid, null, $levels, 'Gut');
        $html = '<p>Siehe <a href="https://example.org/">Quelle</a></p><ul><li>Punkt</li></ul>';
        $DB->set_field('gradingform_rubric_fillings', 'remark', 'Mehr Belege');
        $DB->set_field('assignfeedback_comments', 'commenttext', $html);

        $assignment = new assignment((int)$s->cm->id);
        $shown = $assignment->submission($userid)['feedback'];
        grading_service::save($assignment, $userid, null, $levels, $shown);
        $this->assertSame($html, $DB->get_field('assignfeedback_comments', 'commenttext', []));
        $active = $DB->get_field('grading_instances', 'id', ['status' => \gradingform_instance::INSTANCE_STATUS_ACTIVE]);
        $this->assertSame(
            ['Mehr Belege', 'Mehr Belege'],
            $DB->get_fieldset_select('gradingform_rubric_fillings', 'remark', 'instanceid = ?', [$active])
        );

        // Changed feedback replaces the old one.
        grading_service::save($assignment, $userid, null, $levels, 'Neu');
        $this->assertStringContainsString('Neu', $DB->get_field('assignfeedback_comments', 'commenttext', []));
        $this->assertStringNotContainsString('Quelle', $DB->get_field('assignfeedback_comments', 'commenttext', []));
    }

    /**
     * Feedback is refused when the assignment has no feedback comments. It used to be lost without a word.
     */
    public function test_feedback_without_comments_plugin(): void {
        global $DB;
        $this->resetAfterTest();
        $s = $this->getDataGenerator()->get_plugin_generator('local_gradeflow')->create_scenario(false);
        $DB->set_field('assign_plugin_config', 'value', 0, ['assignment' => $s->cm->instance, 'plugin' => 'comments',
            'subtype' => 'assignfeedback', 'name' => 'enabled']);
        $this->setUser($s->teacher);
        $assignment = new assignment((int)$s->cm->id);
        $this->expectExceptionMessage(get_string('error:nofeedback', 'local_gradeflow'));
        grading_service::save($assignment, (int)$s->students[0]->id, 50.0, [], 'Gut');
    }

    /**
     * A reopened attempt counts as not graded.
     */
    public function test_reopened_attempt(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator()->get_plugin_generator('local_gradeflow');
        $s = $gen->create_scenario(false);
        $gen->submit($s->cm, $s->students[0]);
        $this->setUser($s->teacher);
        $userid = (int)$s->students[0]->id;
        $assignment = new assignment((int)$s->cm->id);
        grading_service::save($assignment, $userid, 40.0, [], '');
        $this->assertSame(1, $assignment->manifest()['graded']);

        $first = $DB->get_record('assign_submission', ['userid' => $userid, 'latest' => 1]);
        $DB->set_field('assign_submission', 'latest', 0, ['id' => $first->id]);
        unset($first->id);
        $first->attemptnumber++;
        $first->latest = 1;
        $DB->insert_record('assign_submission', $first);
        $this->assertSame(0, (new assignment((int)$s->cm->id))->manifest()['graded']);
    }

    /**
     * A second grader does not replace the grade of the first without knowing it.
     */
    public function test_two_graders(): void {
        $this->resetAfterTest();
        $s = $this->getDataGenerator()->get_plugin_generator('local_gradeflow')->create_scenario(false);
        $second = $this->getDataGenerator()->create_and_enrol($s->course, 'editingteacher');
        $student = (int)$s->students[0]->id;
        $assignment = new assignment((int)$s->cm->id);
        $this->setUser($second);
        $seen = $assignment->submission($student)['gradetime'];
        $this->assertSame(0, $seen);
        $this->setUser($s->teacher);
        $first = grading_service::save($assignment, $student, 60.0, [], 'First', $seen);
        $this->assertGreaterThan(0, $first['gradetime']);

        $this->setUser($second);
        try {
            grading_service::save($assignment, $student, 30.0, [], 'Second', $seen);
            $this->fail('The second grader must hear about the first.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:gradechanged', $e->errorcode);
            $this->assertStringContainsString('60.00', $e->getMessage());
            $this->assertStringContainsString('James Carter', $e->getMessage());
        }
        $this->assertEquals(60, $assignment->submission($student)['grade']);
        // Saving again, now that the other grade is known, works.
        $this->assertEquals(30, grading_service::save($assignment, $student, 30.0, [], 'Second', $first['gradetime'])['grade']);
    }

    /**
     * A grade that Moodle would not change is an error and not "saved". Feedback alone can still be changed.
     */
    public function test_locked_grade(): void {
        $this->resetAfterTest();
        $s = $this->getDataGenerator()->get_plugin_generator('local_gradeflow')->create_scenario(false);
        $this->setUser($s->teacher);
        $student = (int)$s->students[0]->id;
        $assignment = new assignment((int)$s->cm->id);
        grading_service::save($assignment, $student, 60.0, [], '');
        $item = \grade_item::fetch(['courseid' => $s->course->id, 'itemmodule' => 'assign', 'iteminstance' => $s->cm->instance]);
        \grade_grade::fetch(['itemid' => $item->id, 'userid' => $student])->set_locked(time(), false, false);

        grading_service::save($assignment, $student, 60.0, [], 'Only the text is new');
        $this->assertSame('Only the text is new', trim($assignment->submission($student)['feedback']));
        $this->expectExceptionMessage(get_string('error:gradelocked', 'local_gradeflow'));
        grading_service::save($assignment, $student, 80.0, [], '');
    }

    /**
     * An empty field takes a grade back.
     */
    public function test_clear_grade(): void {
        $this->resetAfterTest();
        $s = $this->getDataGenerator()->get_plugin_generator('local_gradeflow')->create_scenario(false);
        $this->setUser($s->teacher);
        $assignment = new assignment((int)$s->cm->id);
        grading_service::save($assignment, (int)$s->students[0]->id, 60.0, [], '');
        $this->assertSame(1, $assignment->manifest()['graded']);
        $this->assertFalse(grading_service::save($assignment, (int)$s->students[0]->id, null, [], '')['graded']);
        $this->assertSame(0, $assignment->manifest()['graded']);
    }

    /**
     * Scales and other grading methods are refused instead of keeping the old grade in silence.
     */
    public function test_unsupported_methods(): void {
        global $DB;
        $this->resetAfterTest();
        $s = $this->getDataGenerator()->get_plugin_generator('local_gradeflow')->create_scenario(false);
        $this->setUser($s->teacher);
        $this->assertNull((new assignment((int)$s->cm->id))->unsupported());
        get_grading_manager($s->context, 'mod_assign', 'submissions')->set_active_method('guide');
        $this->assertSame('error:method', (new assignment((int)$s->cm->id))->unsupported());
        get_grading_manager($s->context, 'mod_assign', 'submissions')->set_active_method('');
        $scale = $this->getDataGenerator()->create_scale();
        $DB->set_field('assign', 'grade', -$scale->id, ['id' => $s->cm->instance]);
        $this->expectExceptionMessage(get_string('error:scale', 'local_gradeflow'));
        grading_service::save(new assignment((int)$s->cm->id), (int)$s->students[0]->id, 2.0, [], '');
    }

    /**
     * Every member of a team shows the work of the team.
     */
    public function test_team_submission(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_gradeflow');
        $s = $generator->create_scenario(false);
        $DB->set_field('assign', 'teamsubmission', 1, ['id' => $s->cm->instance]);
        $group = $this->getDataGenerator()->create_group(['courseid' => $s->course->id]);
        foreach ($s->students as $student) {
            $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $student->id]);
        }
        $this->getDataGenerator()->get_plugin_generator('mod_assign')->create_submission([
            'userid' => $s->students[0]->id, 'cmid' => $s->cm->id, 'onlinetext' => 'Report of the team']);
        $this->setUser($s->teacher);
        $assignment = new assignment((int)$s->cm->id);
        foreach ($s->students as $student) {
            $this->assertStringContainsString('Report of the team', $assignment->submission((int)$student->id)['onlinetext']);
        }
        $counts = local\progress::counts([$s->cm->instance => get_fast_modinfo($s->course)->get_cm($s->cm->id)]);
        $this->assertSame(['submitted' => 2, 'graded' => 0, 'pending' => 2], $counts[$s->cm->instance]);
    }

    /**
     * Work that one member handed in waits for a grade for every member, also when Moodle keeps no row for the others.
     */
    public function test_team_members_wait_for_a_grade(): void {
        global $DB;
        $this->resetAfterTest();
        $dg = $this->getDataGenerator();
        $s = $dg->get_plugin_generator('local_gradeflow')->create_scenario(false);
        $DB->set_field('assign', 'teamsubmission', 1, ['id' => $s->cm->instance]);
        $DB->set_field('assign', 'submissiondrafts', 1, ['id' => $s->cm->instance]);
        [$writer, $partner] = array_map(fn($student) => (int)$student->id, $s->students);
        $other = (int)$dg->create_and_enrol($s->course, 'student')->id;
        $alone = (int)$dg->create_and_enrol($s->course, 'student')->id;
        $team = $dg->create_group(['courseid' => $s->course->id]);
        $second = $dg->create_group(['courseid' => $s->course->id]);
        $reading = $dg->create_group(['courseid' => $s->course->id, 'participation' => 0]);
        foreach ([[$team, $writer], [$team, $partner], [$reading, $partner], [$second, $other]] as [$group, $userid]) {
            $dg->create_group_member(['groupid' => $group->id, 'userid' => $userid]);
        }
        $this->setUser($writer);
        $assign = new \assign($s->context, null, null);
        $notices = [];
        $assign->save_submission((object)['userid' => $writer, 'onlinetext_editor' => ['text' => 'Report', 'format' => FORMAT_HTML,
            'itemid' => file_get_unused_draft_itemid()]], $notices);
        $assign->submit_for_grading((object)['userid' => $writer], $notices);

        $this->setUser($s->teacher);
        $cms = [$s->cm->instance => get_fast_modinfo($s->course)->get_cm($s->cm->id)];
        $state = function (string $key) use ($s): array {
            $students = array_filter((new assignment((int)$s->cm->id))->manifest()['students'], fn($student) => $student[$key]);
            $ids = array_column($students, 'userid');
            sort($ids);
            return $ids;
        };
        $this->assertSame([$writer, $partner], $state('submitted'));
        $this->assertSame(['submitted' => 2, 'graded' => 0, 'pending' => 2], local\progress::counts($cms)[$s->cm->instance]);
        grading_service::save(new assignment((int)$s->cm->id), $writer, 70.0, [], '');
        $this->assertSame([$writer], $state('graded'));
        $this->assertSame(['submitted' => 2, 'graded' => 1, 'pending' => 1], local\progress::counts($cms)[$s->cm->instance]);

        // The team gets another attempt, which one member hands in again.
        $first = $DB->get_record('assign_submission', ['assignment' => $s->cm->instance, 'groupid' => $team->id, 'userid' => 0]);
        $DB->set_field('assign_submission', 'latest', 0, ['id' => $first->id]);
        unset($first->id);
        $DB->insert_record('assign_submission', (object)(['attemptnumber' => 1, 'latest' => 1] + (array)$first));
        $this->assertSame([], $state('graded'));
        $this->assertSame(['submitted' => 2, 'graded' => 0, 'pending' => 2], local\progress::counts($cms)[$s->cm->instance]);
        $this->assertNotContains($alone, $state('submitted'));
    }

    /**
     * Moodle turns the points of a rubric into an item of the scale. That works, so the workspace allows it.
     */
    public function test_rubric_with_scale(): void {
        global $DB;
        $this->resetAfterTest();
        $s = $this->getDataGenerator()->get_plugin_generator('local_gradeflow')->create_scenario();
        $scale = $this->getDataGenerator()->create_scale(['scale' => 'Not yet,Pass,Pass with distinction']);
        $DB->set_field('assign', 'grade', -$scale->id, ['id' => $s->cm->instance]);
        $second = $this->getDataGenerator()->create_and_enrol($s->course, 'editingteacher');
        $student = (int)$s->students[0]->id;
        $this->setUser($s->teacher);
        $assignment = new assignment((int)$s->cm->id);
        $this->assertNull($assignment->unsupported());
        $levels = [];
        foreach ($assignment->rubric_state($assignment->rubric(), 0) as $criterion) {
            $levels[$criterion['id']] = end($criterion['levels'])['id'];
        }
        $this->assertEquals(3, grading_service::save($assignment, $student, null, $levels, 'Well done', 0)['grade']);
        $state = $assignment->submission($student);
        $this->assertEquals(3, $state['grade']);
        foreach ($state['criteria'] as $criterion) {
            $chosen = array_filter($criterion['levels'], fn($level) => $level['selected']);
            $this->assertSame([$levels[$criterion['id']]], array_column($chosen, 'id'));
        }
        $this->assertSame(1, $assignment->manifest()['graded']);

        $this->setUser($second);
        $this->expectExceptionMessage('Pass with distinction');
        grading_service::save($assignment, $student, null, $levels, 'Second', 0);
    }

    /**
     * The message about another grader does not invent a grade of zero when that grader took the grade back.
     */
    public function test_two_graders_and_no_grade(): void {
        $this->resetAfterTest();
        $s = $this->getDataGenerator()->get_plugin_generator('local_gradeflow')->create_scenario(false);
        $second = $this->getDataGenerator()->create_and_enrol($s->course, 'editingteacher');
        $student = (int)$s->students[0]->id;
        $assignment = new assignment((int)$s->cm->id);
        $this->setUser($s->teacher);
        grading_service::save($assignment, $student, 60.0, [], 'First');
        grading_service::save($assignment, $student, null, [], 'Please hand in again');
        $this->setUser($second);
        $this->expectExceptionMessage('The grade is now -, given by James Carter.');
        grading_service::save($assignment, $student, 30.0, [], 'Second', 0);
    }

    /**
     * Grades without a submission do not hide work that waits, and suspended people are not counted.
     */
    public function test_pending_count(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_gradeflow');
        $s = $generator->create_scenario(false);
        $gone = $this->getDataGenerator()->create_and_enrol($s->course, 'student');
        $generator->submit($s->cm, $s->students[0]);
        $generator->submit($s->cm, $gone);
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $gone->id]);
        $this->setUser($s->teacher);
        grading_service::save(new assignment((int)$s->cm->id), (int)$s->students[1]->id, 50.0, [], '');
        $counts = local\progress::counts([$s->cm->instance => get_fast_modinfo($s->course)->get_cm($s->cm->id)]);
        $this->assertSame(['submitted' => 1, 'graded' => 1, 'pending' => 1], $counts[$s->cm->instance]);
    }

    /**
     * An answer that was lost on its way is no conflict: the same grade and text can be saved again. A change still is one.
     *
     * @dataProvider rubric_provider
     * @param bool $rubric
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('rubric_provider')]
    public function test_saving_the_same_again(bool $rubric): void {
        $this->resetAfterTest();
        $s = $this->getDataGenerator()->get_plugin_generator('local_gradeflow')->create_scenario($rubric);
        $this->setUser($s->teacher);
        $userid = (int)$s->students[0]->id;
        $assignment = new assignment((int)$s->cm->id);
        $levels = [];
        foreach ($rubric ? $assignment->rubric_state($assignment->rubric(), 0) : [] as $criterion) {
            $levels[$criterion['id']] = $criterion['levels'][1]['id'];
        }
        $grade = $rubric ? null : 71.5;
        $first = grading_service::save($assignment, $userid, $grade, $levels, "Good :-)\np<0.05 is not explained.", 0);
        $again = grading_service::save($assignment, $userid, $grade, $levels, "Good :-)\np<0.05 is not explained.", 0);
        $this->assertSame($first['grade'], $again['grade']);
        try {
            grading_service::save($assignment, $userid, $grade, $levels, 'Something else', 0);
            $this->fail('The feedback of somebody else must not be replaced without a word.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:gradechanged', $e->errorcode);
        }
        $this->assertStringContainsString('p<0.05', $assignment->submission($userid)['feedback']);
    }

    /**
     * Assignments with and without a rubric.
     *
     * @return array
     */
    public static function rubric_provider(): array {
        return ['number' => [false], 'rubric' => [true]];
    }

    /**
     * Filters such as the one for smileys do not change the text that the grader gets back into the form.
     */
    public function test_feedback_without_filters(): void {
        global $DB;
        $this->resetAfterTest();
        filter_set_global_state('emoticon', TEXTFILTER_ON);
        set_config('formats', '1,4,0', 'filter_emoticon');
        $s = $this->getDataGenerator()->get_plugin_generator('local_gradeflow')->create_scenario(false);
        $this->setUser($s->teacher);
        $userid = (int)$s->students[0]->id;
        $assignment = new assignment((int)$s->cm->id);
        $text = 'Well done :-) See https://example.org/a_b for more.';
        grading_service::save($assignment, $userid, 80.0, [], $text);
        $stored = $DB->get_field('assignfeedback_comments', 'commenttext', []);
        $this->assertStringContainsString('<img', format_text($stored, FORMAT_HTML));
        $state = $assignment->submission($userid);
        $this->assertSame($text, $state['feedback']);
        grading_service::save($assignment, $userid, 85.0, [], $state['feedback'], $state['gradetime']);
        $this->assertSame($text, $assignment->submission($userid)['feedback']);
    }

    /**
     * Grades of somebody who may no longer mark, or for somebody who has left the course, are refused.
     */
    public function test_rights_that_end(): void {
        global $DB;
        $this->resetAfterTest();
        $s = $this->getDataGenerator()->get_plugin_generator('local_gradeflow')->create_scenario(false);
        $this->setUser($s->teacher);
        $_POST['sesskey'] = sesskey();
        $args = ['cmid' => (int)$s->cm->id, 'userid' => (int)$s->students[0]->id, 'grade' => '50'];
        $plugin = enrol_get_plugin('manual');
        $instance = $DB->get_record('enrol', ['courseid' => $s->course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        $plugin->update_user_enrol($instance, $s->students[0]->id, ENROL_USER_SUSPENDED);
        $result = \core_external\external_api::call_external_function('local_gradeflow_save_grade', $args);
        $this->assertSame('error:notparticipant', $result['exception']->errorcode);

        $args['userid'] = (int)$s->students[1]->id;
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('mod/assign:grade', CAP_PROHIBIT, $roleid, $s->context);
        $result = \core_external\external_api::call_external_function('local_gradeflow_save_grade', $args);
        $this->assertSame('nopermissions', $result['exception']->errorcode);
        $this->assertSame(0, $DB->count_records('assign_grades'));
    }
}
