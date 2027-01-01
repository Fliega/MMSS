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
 * Tests of one grade for a whole team.
 *
 * @package    local_gradeflow
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_gradeflow;

use core_external\external_api;
use local_gradeflow\local\teammates;

#[\PHPUnit\Framework\Attributes\CoversClass(teammates::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(grading_service::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(calibration::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_gradeflow\external\save_grade::class)]
/**
 * Who belongs to a team, what everybody gets, and when nobody gets anything.
 *
 * @package    local_gradeflow
 * @covers     \local_gradeflow\local\teammates
 * @covers     \local_gradeflow\grading_service
 * @covers     \local_gradeflow\calibration
 * @covers     \local_gradeflow\external\save_grade
 */
final class team_grade_test extends \advanced_testcase {
    /**
     * A team assignment. Lena, Tobias and Jonas are Lab 1 and have handed in, Mia is Lab 2.
     *
     * @param bool $rubric
     * @param array $settings Fields of assign.
     * @return \stdClass As create_scenario(), with team, other, lena, tobias, jonas and mia (user ids).
     */
    private function lab(bool $rubric = false, array $settings = []): \stdClass {
        global $DB;
        $this->resetAfterTest();
        $dg = $this->getDataGenerator();
        $s = $dg->get_plugin_generator('local_gradeflow')->create_scenario($rubric);
        $DB->update_record('assign', (object)(['id' => $s->cm->instance, 'teamsubmission' => 1] + $settings));
        [$s->lena, $s->tobias] = array_map(static fn($student) => (int)$student->id, $s->students);
        $s->jonas = (int)$dg->create_and_enrol($s->course, 'student', ['firstname' => 'Jonas', 'lastname' => 'Weber'])->id;
        $s->mia = (int)$dg->create_and_enrol($s->course, 'student', ['firstname' => 'Mia', 'lastname' => 'Wolf'])->id;
        $s->team = (int)$dg->create_group(['courseid' => $s->course->id, 'name' => 'Lab 1 & more'])->id;
        $s->other = (int)$dg->create_group(['courseid' => $s->course->id, 'name' => 'Lab 2'])->id;
        foreach ([$s->lena, $s->tobias, $s->jonas] as $userid) {
            groups_add_member($s->team, $userid);
        }
        groups_add_member($s->other, $s->mia);
        $this->hand_in($s, $s->lena);
        $this->setUser($s->teacher);
        return $s;
    }

    /**
     * Hand in a report.
     *
     * @param \stdClass $s
     * @param int $userid
     */
    private function hand_in(\stdClass $s, int $userid): void {
        $this->getDataGenerator()->get_plugin_generator('mod_assign')->create_submission([
            'userid' => $userid, 'cmid' => $s->cm->id, 'onlinetext' => 'Report of the team']);
    }

    /**
     * Save as the page does it, with a fresh assignment each time.
     *
     * @param \stdClass $s
     * @param int $userid
     * @param float|null $grade
     * @param string $feedback
     * @param array|null $members Null for this learner only.
     * @param array $replace
     * @param array $levels
     * @return array
     */
    private function save(
        \stdClass $s,
        int $userid,
        ?float $grade,
        string $feedback = '',
        ?array $members = null,
        array $replace = [],
        array $levels = []
    ): array {
        $team = $members === null ? null : ['members' => $members, 'replace' => $replace];
        return grading_service::save(new assignment((int)$s->cm->id), $userid, $grade, $levels, $feedback, null, $team);
    }

    /**
     * Grades of all people who have one.
     *
     * @param \stdClass $s
     * @return array User id => grade.
     */
    private function grades(\stdClass $s): array {
        global $DB;
        $grades = $DB->get_records_select_menu(
            'assign_grades',
            'assignment = ? AND grade >= 0',
            [$s->cm->instance],
            'userid',
            'userid, grade'
        );
        return array_map('floatval', $grades);
    }

    /**
     * Grades in the gradebook.
     *
     * @param \stdClass $s
     * @return \grade_item
     */
    private function item(\stdClass $s): \grade_item {
        return \grade_item::fetch(['courseid' => $s->course->id, 'itemmodule' => 'assign', 'iteminstance' => $s->cm->instance]);
    }

    /**
     * What the page shows about the team of a learner.
     *
     * @param \stdClass $s
     * @param int $userid
     * @return array|null
     */
    private function team(\stdClass $s, int $userid): ?array {
        return (new assignment((int)$s->cm->id))->submission($userid)['team'] ?? null;
    }

    /**
     * Everybody gets grade, rubric and feedback, has a place in the gradebook and an entry in the log, and waits for a message.
     */
    public function test_whole_team(): void {
        global $DB;
        $s = $this->lab(true);
        $members = [$s->lena, $s->tobias, $s->jonas];
        // One of them has more time. That changes nothing about the grade.
        $this->getDataGenerator()->get_plugin_generator('mod_assign')->create_override([
            'assignid' => $s->cm->instance, 'userid' => $s->tobias, 'duedate' => time() + WEEKSECS]);
        $before = $this->team($s, $s->tobias);
        $this->assertTrue($before['whole']);
        $this->assertSame('Lab 1 & more', $before['name']);
        $this->assertSame(['Lena Müller', 'Tobias Schneider', 'Jonas Weber'], array_column($before['members'], 'label'));

        $levels = [];
        foreach ((new assignment((int)$s->cm->id))->submission($s->lena)['criteria'] as $criterion) {
            $levels[$criterion['id']] = $criterion['levels'][1]['id'];
        }
        $sink = $this->redirectEvents();
        $result = $this->save($s, $s->lena, null, 'Good, but p<0.05 & n?', $members, [], $levels);
        $events = $sink->get_events();
        $sink->close();

        $this->assertSame('', $result['refused']);
        $this->assertEqualsWithDelta(50.0, $result['grade'], 0.01);
        sort($members);
        $this->assertSame($members, array_keys($this->grades($s)));
        foreach ($members as $userid) {
            $state = (new assignment((int)$s->cm->id))->submission($userid);
            $this->assertEqualsWithDelta(50.0, $state['grade'], 0.01);
            $this->assertSame('Good, but p<0.05 & n?', trim($state['feedback']));
            foreach ($state['criteria'] as $criterion) {
                $chosen = array_column(array_filter($criterion['levels'], fn($level) => $level['selected']), 'id');
                $this->assertSame([$levels[$criterion['id']]], $chosen);
            }
            $book = \grade_grade::fetch(['itemid' => $this->item($s)->id, 'userid' => $userid]);
            $this->assertEqualsWithDelta(50.0, (float)$book->finalgrade, 0.01);
            $this->assertStringContainsString('p&lt;0.05', $book->feedback);
            $this->assertEquals(0, $DB->get_field('assign_user_flags', 'mailed', ['userid' => $userid]));
        }
        foreach ([event\rubric_graded::class, \mod_assign\event\submission_graded::class] as $class) {
            $logged = array_filter($events, fn($event) => $event instanceof $class);
            $people = array_map(fn($event) => (int)$event->relateduserid, array_values($logged));
            sort($people);
            $this->assertSame($members, $people, $class);
            foreach ($logged as $event) {
                $this->assertEquals($event->relateduserid, $DB->get_field('assign_grades', 'userid', ['id' => $event->objectid]));
                $this->assertEquals($s->teacher->id, $event->userid);
            }
        }
    }

    /**
     * A member with an own grade is no longer part of "everybody has the same". Nothing is replaced without asking.
     */
    public function test_different_grade(): void {
        $s = $this->lab();
        $members = [$s->lena, $s->tobias, $s->jonas];
        $this->save($s, $s->tobias, 80.0, 'Did most of the work');
        $team = $this->team($s, $s->lena);
        $this->assertFalse($team['whole']);
        $different = array_values(array_filter($team['members'], fn($member) => $member['different']));
        $this->assertSame([[$s->tobias, 'Tobias Schneider', '80.00']], array_map(
            fn($member) => [$member['userid'], $member['label'], $member['grade']],
            $different
        ));

        $sink = $this->redirectEvents();
        $refused = $this->save($s, $s->lena, 60.0, 'Good', $members);
        $this->assertSame([], $sink->get_events());
        $sink->close();
        $this->assertSame('different', $refused['refused']);
        $this->assertSame(['Tobias Schneider', '80.00'], [$refused['conflicts'][0]['label'], $refused['conflicts'][0]['grade']]);
        $this->assertCount(1, $refused['conflicts']);
        $this->assertSame([$s->tobias => 80.0], $this->grades($s));

        // The answer is about the grade the grader has read. Another change in between asks again.
        $agreed = [$s->tobias => $refused['conflicts'][0]['token']];
        $this->save($s, $s->tobias, 85.0, 'Did most of the work');
        $again = $this->save($s, $s->lena, 60.0, 'Good', $members, $agreed);
        $this->assertSame('85.00', $again['conflicts'][0]['grade']);
        $this->assertSame([$s->tobias => 85.0], $this->grades($s));

        $agreed = [$s->tobias => $again['conflicts'][0]['token']];
        $this->assertSame('', $this->save($s, $s->lena, 60.0, 'Good', $members, $agreed)['refused']);
        $this->assertSame([60.0, 60.0, 60.0], array_values($this->grades($s)));
        // The same once more, as after a lost answer, and a correction of the grade that everybody has: no question.
        $this->assertSame('', $this->save($s, $s->lena, 60.0, 'Good', $members)['refused']);
        $this->assertSame('', $this->save($s, $s->jonas, 65.0, 'Good', $members)['refused']);
        $this->assertSame([65.0, 65.0, 65.0], array_values($this->grades($s)));
        $this->assertTrue($this->team($s, $s->lena)['whole']);
        // Who already has exactly this loses nothing, although the learner who is open has something else.
        $this->save($s, $s->tobias, 90.0, 'Good');
        $this->assertSame('', $this->save($s, $s->lena, 90.0, 'Good', $members)['refused']);
    }

    /**
     * Words for one member are lost as easily as a grade. So are remarks in a rubric, which the workspace does not show.
     */
    public function test_different_feedback(): void {
        global $DB;
        $s = $this->lab(true);
        $members = [$s->lena, $s->tobias, $s->jonas];
        $levels = [];
        foreach ((new assignment((int)$s->cm->id))->submission($s->lena)['criteria'] as $criterion) {
            $levels[$criterion['id']] = $criterion['levels'][1]['id'];
        }
        $this->save($s, $s->lena, null, 'Good', $members, [], $levels);
        $this->save($s, $s->tobias, null, 'Good, and a clear chart', null, [], $levels);
        $refused = $this->save($s, $s->lena, null, 'Good work', $members, [], $levels);
        $this->assertSame([$s->tobias], array_column($refused['conflicts'], 'userid'));

        $this->save($s, $s->tobias, null, 'Good', null, [], $levels);
        $this->assertTrue($this->team($s, $s->lena)['whole']);
        $gradeid = $DB->get_field('assign_grades', 'id', ['userid' => $s->jonas]);
        $instance = $DB->get_field('grading_instances', 'id', ['itemid' => $gradeid,
            'status' => \gradingform_instance::INSTANCE_STATUS_ACTIVE]);
        $DB->set_field('gradingform_rubric_fillings', 'remark', 'See page 4', ['instanceid' => $instance]);
        $this->assertFalse($this->team($s, $s->lena)['whole']);
        $refused = $this->save($s, $s->lena, null, 'Good', $members, [], $levels);
        $this->assertSame([$s->jonas], array_column($refused['conflicts'], 'userid'));
    }

    /**
     * One locked, overridden or released grade stops the whole team, and the message says whose it is.
     *
     * @dataProvider locked_provider
     * @param string $how
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('locked_provider')]
    public function test_locked_member(string $how): void {
        $s = $this->lab(false, $how === 'released' ? ['markingworkflow' => 1] : []);
        $members = [$s->lena, $s->tobias, $s->jonas];
        $this->save($s, $s->lena, 50.0, '', $members);
        if ($how === 'released') {
            // Older versions of Moodle stop only graders who may not release.
            $s->teacher = $this->getDataGenerator()->create_and_enrol($s->course, 'teacher');
            $assign = (new assignment((int)$s->cm->id))->assign;
            $flags = $assign->get_user_flags($s->jonas, true);
            $flags->workflowstate = ASSIGN_MARKING_WORKFLOW_STATE_RELEASED;
            $assign->update_user_flags($flags);
            assign_capability(
                'mod/assign:releasegrades',
                CAP_PROHIBIT,
                $GLOBALS['DB']->get_field('role', 'id', ['shortname' => 'teacher']),
                $s->context->id,
                true
            );
            $this->setUser($s->teacher);
        } else {
            $grade = \grade_grade::fetch(['itemid' => $this->item($s)->id, 'userid' => $s->jonas]);
            $how === 'locked' ? $grade->set_locked(time(), false, false) : $grade->set_overridden(true, false);
        }
        $team = $this->team($s, $s->lena);
        if (!(new assignment((int)$s->cm->id))->is_locked($s->jonas)) {
            // Moodle 4.5 does not protect released grades at all. Then they are no obstacle for a team either.
            $this->assertSame(['released', true], [$how, $team['whole']]);
            $this->assertFalse(method_exists(\assign::class, 'grading_locked'));
            return;
        }
        $this->assertFalse($team['whole']);
        $this->assertSame([$s->jonas], array_column(array_filter($team['members'], fn($m) => $m['locked']), 'userid'));
        try {
            $this->save($s, $s->lena, 70.0, '', $members);
            $this->fail('A grade that cannot be changed has to stop the others too.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:teamlocked', $e->errorcode);
            $this->assertStringContainsString('Jonas Weber', $e->getMessage());
            $this->assertStringNotContainsString('Lena', $e->getMessage());
        }
        $this->assertSame([50.0, 50.0, 50.0], array_values($this->grades($s)));
        // New words with the same grade are possible, as for one person.
        $this->assertSame('', $this->save($s, $s->lena, 50.0, 'Well done', $members)['refused']);
    }

    /**
     * Ways to lock a grade.
     *
     * @return array
     */
    public static function locked_provider(): array {
        return ['locked' => ['locked'], 'overridden' => ['overridden'], 'released' => ['released']];
    }

    /**
     * With separate groups, a tutor who sees a part of the team cannot grade the rest, and learns no names.
     */
    public function test_members_out_of_sight(): void {
        global $DB;
        $s = $this->lab();
        $dg = $this->getDataGenerator();
        $labs = $dg->create_grouping(['courseid' => $s->course->id]);
        groups_assign_grouping($labs->id, $s->team);
        groups_assign_grouping($labs->id, $s->other);
        $DB->set_field('assign', 'teamsubmissiongroupingid', $labs->id, ['id' => $s->cm->instance]);
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $s->cm->id]);
        $monday = (int)$dg->create_group(['courseid' => $s->course->id, 'name' => 'Monday'])->id;
        $tutor = $dg->create_and_enrol($s->course, 'teacher');
        foreach ([$tutor->id, $s->lena, $s->tobias] as $userid) {
            groups_add_member($monday, $userid);
        }
        rebuild_course_cache($s->course->id, true);
        $this->setUser($tutor);
        $team = $this->team($s, $s->lena);
        $this->assertSame([1, false], [$team['hidden'], $team['whole']]);
        $this->assertStringNotContainsString('Jonas', json_encode($team));
        try {
            $this->save($s, $s->lena, 70.0, '', [$s->lena, $s->tobias]);
            $this->fail('A part of the team is not the team.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:teamhidden', $e->errorcode);
            $this->assertStringNotContainsString('Jonas', $e->getMessage());
        }
        $this->assertSame([], $this->grades($s));
        $this->save($s, $s->lena, 70.0);
        $this->assertSame([$s->lena => 70.0], $this->grades($s));
        groups_add_member($monday, $s->jonas);
        $this->save($s, $s->lena, 70.0, '', [$s->lena, $s->tobias, $s->jonas]);
        $this->assertCount(3, $this->grades($s));
    }

    /**
     * Moodle leaves out members of another marker without a word. Here the team is refused.
     */
    public function test_members_of_another_marker(): void {
        global $DB;
        $s = $this->lab(false, ['markingworkflow' => 1, 'markingallocation' => 1]);
        $marker = $this->getDataGenerator()->create_and_enrol($s->course, 'teacher');
        foreach ([$s->lena, $s->tobias] as $userid) {
            // From Moodle 5.2 on, a learner can have several markers, and they moved to a table of their own.
            if ($DB->get_manager()->table_exists('assign_allocated_marker')) {
                $DB->insert_record('assign_allocated_marker', (object)['assignment' => $s->cm->instance, 'student' => $userid,
                    'marker' => $marker->id]);
            } else {
                $assign = (new assignment((int)$s->cm->id))->assign;
                $flags = $assign->get_user_flags($userid, true);
                $flags->allocatedmarker = $marker->id;
                $assign->update_user_flags($flags);
            }
        }
        $this->setUser($marker);
        $this->assertSame(1, $this->team($s, $s->lena)['hidden']);
        $this->expectExceptionMessage(get_string('error:teamhidden', 'local_gradeflow', 1));
        $this->save($s, $s->lena, 70.0, '', [$s->lena, $s->tobias]);
    }

    /**
     * Who left the team after it handed in gets nothing, and who joined is no surprise: the grader sees the list first.
     */
    public function test_team_that_changes(): void {
        $s = $this->lab();
        $seen = array_column($this->team($s, $s->lena)['members'], 'userid');
        $this->assertCount(3, $seen);
        groups_remove_member($s->team, $s->jonas);
        $refused = $this->save($s, $s->lena, 70.0, 'Good', $seen);
        $this->assertSame(['changed', []], [$refused['refused'], $this->grades($s)]);
        $seen = array_column($this->team($s, $s->lena)['members'], 'userid');
        $this->assertSame([$s->lena, $s->tobias], $seen);

        groups_remove_member($s->other, $s->mia);
        groups_add_member($s->team, $s->mia);
        $this->assertSame('changed', $this->save($s, $s->lena, 70.0, 'Good', $seen)['refused']);
        $this->assertSame('', $this->save($s, $s->lena, 70.0, 'Good', [...$seen, $s->mia])['refused']);
        $this->assertArrayNotHasKey($s->jonas, $this->grades($s));

        // The last one has nobody to share with.
        groups_remove_member($s->team, $s->mia);
        groups_remove_member($s->team, $s->tobias);
        $this->assertNull($this->team($s, $s->lena));
        $this->assertSame('changed', $this->save($s, $s->lena, 75.0, 'Good', $seen)['refused']);
    }

    /**
     * When one grade cannot be written after all, nobody keeps a new one.
     */
    public function test_all_or_nobody(): void {
        $this->preventResetByRollback();
        $s = $this->lab();
        $members = [$s->lena, $s->tobias, $s->jonas];
        $this->save($s, $s->lena, 50.0, 'First', $members);
        // Somebody locks the gradebook in the moment between the first member and the others.
        $observer = ['eventname' => \mod_assign\event\submission_graded::class, 'internal' => true,
            'callback' => function ($event) use ($s) {
                $others = array_diff([$s->lena, $s->tobias, $s->jonas], [(int)$event->relateduserid]);
                foreach ($others as $userid) {
                    \grade_grade::fetch(['itemid' => $this->item($s)->id, 'userid' => $userid])->set_locked(time(), false, false);
                }
            }];
        \core\event\manager::phpunit_replace_observers([$observer]);
        try {
            $this->save($s, $s->lena, 70.0, 'Second', $members);
            $this->fail('Moodle skips locked grades in silence. This has to be noticed.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:teamnotsaved', $e->errorcode);
        } finally {
            \core\event\manager::phpunit_reset();
        }
        $this->assertSame([50.0, 50.0, 50.0], array_values($this->grades($s)));
        $this->assertSame('First', trim((new assignment((int)$s->cm->id))->submission($s->lena)['feedback']));
    }

    /**
     * A grade that opens the next attempt still belongs to the attempt before, for everybody.
     */
    public function test_next_attempt(): void {
        global $DB;
        $s = $this->lab(true, ['attemptreopenmethod' => ASSIGN_ATTEMPT_REOPEN_METHOD_UNTILPASS, 'maxattempts' => 3]);
        $item = $this->item($s);
        $item->gradepass = 60;
        $item->update();
        $levels = [];
        foreach ((new assignment((int)$s->cm->id))->submission($s->lena)['criteria'] as $criterion) {
            $levels[$criterion['id']] = $criterion['levels'][1]['id'];
        }
        $members = [$s->lena, $s->tobias, $s->jonas];
        $sink = $this->redirectEvents();
        $this->save($s, $s->lena, null, '', $members, [], $levels);
        $graded = array_filter($sink->get_events(), fn($event) => $event instanceof event\rubric_graded);
        $sink->close();
        $this->assertCount(3, $graded);
        foreach ($members as $userid) {
            $this->assertSame([0 => 0], array_map('intval', $DB->get_records_select_menu(
                'assign_grades',
                'userid = ? AND grade >= 0',
                [$userid],
                '',
                'attemptnumber, attemptnumber AS number'
            )));
            $book = \grade_grade::fetch(['itemid' => $item->id, 'userid' => $userid]);
            $this->assertEqualsWithDelta(50.0, (float)$book->finalgrade, 0.01, 'The gradebook has the grade of everybody');
        }
        $rows = $DB->get_records('assign_submission', ['groupid' => $s->team, 'userid' => 0], 'attemptnumber');
        $this->assertSame([0, 1], array_map('intval', array_column($rows, 'attemptnumber')), 'One new attempt for the team');
    }

    /**
     * People without a team hand in together as the default group of Moodle. Before that they share nothing.
     */
    public function test_people_without_a_team(): void {
        global $DB;
        $s = $this->lab();
        $dg = $this->getDataGenerator();
        $emma = (int)$dg->create_and_enrol($s->course, 'student', ['firstname' => 'Emma', 'lastname' => 'Fischer'])->id;
        $noah = (int)$dg->create_and_enrol($s->course, 'student', ['firstname' => 'Noah', 'lastname' => 'Meyer'])->id;
        $this->assertNull($this->team($s, $emma));
        $this->hand_in($s, $emma);
        $team = $this->team($s, $noah);
        $this->assertSame(get_string('defaultteam', 'assign'), $team['name']);
        $this->assertSame([$emma, $noah], array_column($team['members'], 'userid'));
        $this->save($s, $noah, 40.0, '', [$emma, $noah]);
        $this->assertSame([$emma => 40.0, $noah => 40.0], $this->grades($s));

        // In two teams is like in none.
        groups_add_member($s->other, $s->jonas);
        $this->assertContains($s->jonas, array_column($this->team($s, $emma)['members'], 'userid'));
        $this->assertNotContains($s->jonas, array_column($this->team($s, $s->lena)['members'], 'userid'));

        $DB->set_field('assign', 'preventsubmissionnotingroup', 1, ['id' => $s->cm->instance]);
        $this->assertNull($this->team($s, $emma));
        $this->assertNotNull($this->team($s, $s->lena));
    }

    /**
     * When everybody has to submit, the page says who did not. The grade is still for all, as in Moodle.
     */
    public function test_everybody_has_to_submit(): void {
        $s = $this->lab(false, ['requireallteammemberssubmit' => 1, 'submissiondrafts' => 1]);
        $this->setUser($s->tobias);
        $notices = [];
        (new \assign($s->context, null, null))->submit_for_grading((object)['userid' => $s->tobias], $notices);
        $this->setUser($s->teacher);
        $team = $this->team($s, $s->lena);
        $missing = array_column(array_filter($team['members'], fn($member) => $member['missing']), 'userid');
        $this->assertSame([$s->lena, $s->jonas], $missing);
        $this->assertTrue($team['whole']);
        $this->save($s, $s->lena, 70.0, '', [$s->lena, $s->tobias, $s->jonas]);
        $this->assertCount(3, $this->grades($s));
    }

    /**
     * Blind marking: numbers instead of names, everywhere the team appears.
     */
    public function test_blind_marking(): void {
        $s = $this->lab(false, ['blindmarking' => 1]);
        $tutor = $this->getDataGenerator()->create_and_enrol($s->course, 'teacher');
        $this->setUser($tutor);
        $this->save($s, $s->tobias, 80.0);
        $team = $this->team($s, $s->lena);
        $this->assertSame('', $team['name']);
        $refused = $this->save($s, $s->lena, 60.0, '', [$s->lena, $s->tobias, $s->jonas]);
        $this->assertSame('different', $refused['refused']);
        foreach ([...$team['members'], ...$refused['conflicts']] as $member) {
            $this->assertMatchesRegularExpression('/^Participant \d+$/', $member['label']);
        }
        $all = json_encode([$team, $refused]);
        foreach (['Lena', 'Tobias', 'Schneider', 'Jonas', 'Lab 1'] as $name) {
            $this->assertStringNotContainsString($name, $all);
        }
        $numbers = array_map(fn($member) => (int)substr($member['label'], strlen('Participant ')), $team['members']);
        $sorted = $numbers;
        sort($sorted);
        $this->assertSame($sorted, $numbers, 'The order must not follow the names');
        // The gradebook of a blind assignment knows no grade yet, so the lock comes from the item.
        $this->item($s)->set_locked(1, false, false);
        try {
            $this->save($s, $s->lena, 60.0, '', [$s->lena, $s->tobias, $s->jonas]);
            $this->fail('The gradebook is locked.');
        } catch (\moodle_exception $e) {
            $this->assertStringNotContainsString('Jonas', $e->getMessage());
        }
    }

    /**
     * One decision counts once in the comparison of graders, whatever the size of the team. Different grades count each.
     */
    public function test_calibration_counts_a_team_once(): void {
        $s = $this->lab(true);
        $criteria = (new assignment((int)$s->cm->id))->submission($s->lena)['criteria'];
        $level = fn(int $i) => array_combine(
            array_column($criteria, 'id'),
            array_map(fn($criterion) => $criterion['levels'][$i]['id'], $criteria)
        );
        $this->save($s, $s->lena, null, '', [$s->lena, $s->tobias, $s->jonas], [], $level(2));
        $this->save($s, $s->mia, null, '', null, [], $level(0));
        $report = calibration::export(new assignment((int)$s->cm->id));
        $this->assertSame([2, '50.00'], [$report['graders'][0]['count'], $report['graders'][0]['mean']]);
        $this->assertSame('2.0', $report['criteria'][0]['cells'][0]['value']);
        $this->save($s, $s->jonas, null, '', null, [], $level(1));
        $this->assertSame(3, calibration::export(new assignment((int)$s->cm->id))['graders'][0]['count']);
    }

    /**
     * Feedback from the page of Moodle keeps its formatting and its pictures for every member.
     */
    public function test_picture_in_feedback(): void {
        global $DB;
        $s = $this->lab();
        $members = [$s->lena, $s->tobias, $s->jonas];
        $this->save($s, $s->lena, 50.0, 'Look');
        $gradeid = (int)$DB->get_field('assign_grades', 'id', ['userid' => $s->lena]);
        $html = '<p><strong>Look</strong> <img src="@@PLUGINFILE@@/chart.png" alt=""></p>';
        $DB->set_field('assignfeedback_comments', 'commenttext', $html, ['grade' => $gradeid]);
        get_file_storage()->create_file_from_string(['contextid' => $s->context->id, 'component' => 'assignfeedback_comments',
            'filearea' => 'feedback', 'itemid' => $gradeid, 'filepath' => '/', 'filename' => 'chart.png'], 'picture');
        $shown = (new assignment((int)$s->cm->id))->submission($s->lena)['feedback'];
        $this->save($s, $s->lena, 60.0, $shown, $members);
        foreach ($members as $userid) {
            $gradeid = (int)$DB->get_field('assign_grades', 'id', ['userid' => $userid]);
            $this->assertSame($html, $DB->get_field('assignfeedback_comments', 'commenttext', ['grade' => $gradeid]));
            $area = [$s->context->id, 'assignfeedback_comments', 'feedback', $gradeid];
            $files = get_file_storage()->get_area_files(...[...$area, 'id', false]);
            $this->assertSame(['picture'], array_values(array_map(fn($file) => $file->get_content(), $files)));
        }
    }

    /**
     * A grade for the team and one for a member wait for each other. Without teams every learner has an own lock.
     */
    public function test_locks(): void {
        global $CFG;
        require_once(__DIR__ . '/fixtures/noting_lock_factory.php');
        $s = $this->lab();
        $CFG->lock_factory = noting_lock_factory::class;
        noting_lock_factory::$keys = [];
        $this->save($s, $s->lena, 50.0, '', [$s->lena, $s->tobias, $s->jonas]);
        $this->save($s, $s->tobias, 50.0);
        $this->save($s, $s->mia, 50.0);
        $keys = array_values(array_filter(noting_lock_factory::$keys, fn($key) => str_starts_with($key, 'grade_')));
        $this->assertCount(3, $keys);
        $this->assertSame($keys[0], $keys[1]);
        $this->assertNotSame($keys[0], $keys[2]);
    }

    /**
     * The web service: calls without the new parameters save for one person, and the question goes back and forth.
     */
    public function test_web_service(): void {
        $s = $this->lab();
        $_POST['sesskey'] = sesskey();
        $ws = function (array $args) use ($s): array {
            $result = external_api::call_external_function('local_gradeflow_save_grade', ['cmid' => (int)$s->cm->id] + $args);
            $this->assertFalse($result['error'], json_encode($result['exception'] ?? null));
            return $result['data'];
        };
        $saved = $ws(['userid' => $s->tobias, 'grade' => '80']);
        $this->assertSame([$s->tobias => 80.0], $this->grades($s));
        $this->assertSame([1, ''], [$saved['gradedcount'], $saved['refused']]);
        $this->assertFalse($saved['team']['whole']);

        $args = ['userid' => $s->lena, 'grade' => '60', 'wholeteam' => true,
            'members' => array_column($saved['team']['members'], 'userid')];
        // Without the members, nobody can know who is meant.
        $this->assertSame('changed', $ws(array_diff_key($args, ['members' => 1]))['refused']);
        $asked = $ws($args);
        $this->assertSame(['different', false], [$asked['refused'], $asked['graded']]);
        $replace = array_map(fn($conflict) => array_intersect_key($conflict, ['userid' => 1, 'token' => 1]), $asked['conflicts']);
        $done = $ws($args + ['replace' => $replace]);
        $this->assertSame(['', 3, true], [$done['refused'], $done['gradedcount'], $done['team']['whole']]);
        // People without a team get an answer without one.
        $this->assertArrayNotHasKey('team', $ws(['userid' => $s->mia, 'grade' => '30']));
    }
}
