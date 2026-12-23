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
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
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
}
