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
 * Tests of the GradeFlow comment bank and observers.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_gradeflow;

#[\PHPUnit\Framework\Attributes\CoversClass(comment_bank::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(observer::class)]
/**
 * Seeding from rubrics, CourseForge integration and cleanup observers.
 *
 * @package    local_gradeflow
 * @covers     \local_gradeflow\comment_bank
 * @covers     \local_gradeflow\observer
 */
final class comment_bank_test extends \advanced_testcase {
    /**
     * Rubric level descriptions become course snippets once.
     */
    public function test_seed_from_rubrics(): void {
        global $DB;
        $this->resetAfterTest();
        $s = $this->getDataGenerator()->get_plugin_generator('local_gradeflow')->create_scenario();
        $this->setAdminUser();
        $sink = $this->redirectEvents();
        $this->assertSame(6, comment_bank::seed_from_rubrics((int)$s->course->id, [(int)$s->cm->id]));
        $this->assertSame(0, comment_bank::seed_from_rubrics((int)$s->course->id, [(int)$s->cm->id]));
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof event\comment_bank_seeded);
        $sink->close();
        $this->assertCount(1, $events);
        $this->assertSame(6, $DB->count_records(
            'local_gradeflow_comments',
            ['courseid' => $s->course->id, 'scope' => 'course', 'source' => 'courseforge']
        ));
    }

    /**
     * The CourseForge contract event seeds the bank when CourseForge is installed.
     */
    public function test_blueprint_forged_observer(): void {
        global $DB;
        if (!class_exists(\local_courseforge\event\blueprint_forged::class)) {
            $this->markTestSkipped('CourseForge is not installed.');
        }
        $this->resetAfterTest();
        $s = $this->getDataGenerator()->get_plugin_generator('local_gradeflow')->create_scenario();
        $this->setAdminUser();
        \local_courseforge\event\blueprint_forged::create([
            'context' => \context_course::instance($s->course->id),
            'objectid' => 1,
            'other' => ['sections' => 1, 'activities' => 1, 'questions' => 0, 'assigncmids' => [(int)$s->cm->id],
                'categoryids' => [], 'bloom' => ['evaluate' => 1]],
        ])->trigger();
        $this->assertSame(6, $DB->count_records('local_gradeflow_comments', ['courseid' => $s->course->id]));
    }

    /**
     * Deleting users and activities removes their data.
     */
    public function test_cleanup_observers(): void {
        global $DB;
        $this->resetAfterTest();
        $s = $this->getDataGenerator()->get_plugin_generator('local_gradeflow')->create_scenario(false);
        $this->setUser($s->teacher);
        $assignment = new assignment((int)$s->cm->id);
        annotation_manager::create($assignment, (int)$s->students[0]->id, 1, 'issue', 'Rechnung prüfen');
        comment_bank::create((int)$s->course->id, 'Persönlich', 'personal');
        comment_bank::create((int)$s->course->id, 'Für alle', 'course');
        prefs::save((int)$s->teacher->id, true, 'warm', 2);
        $this->setAdminUser();

        delete_user($s->teacher);
        $this->assertSame(0, $DB->count_records('local_gradeflow_prefs'));
        $this->assertSame(1, $DB->count_records('local_gradeflow_comments'));
        $this->assertSame(0, (int)$DB->get_field('local_gradeflow_annotations', 'graderid', []));

        if (method_exists(\core_courseformat\local\cmactions::class, 'delete')) {
            \core_courseformat\formatactions::cm($s->course->id)->delete((int)$s->cm->id);
        } else {
            course_delete_module($s->cm->id);
        }
        $this->assertSame(0, $DB->count_records('local_gradeflow_annotations'));
        delete_course($s->course, false);
        $this->assertSame(0, $DB->count_records('local_gradeflow_comments'));
    }

    /**
     * The AI prompt never contains the student's name.
     */
    public function test_prompt_has_no_name(): void {
        $this->resetAfterTest();
        $student = $this->getDataGenerator()->create_user(['firstname' => 'Lena', 'lastname' => 'Müller']);
        $criteria = [['id' => 1, 'description' => 'Argumentation', 'maxscore' => 4.0,
            'levels' => [['id' => 10, 'definition' => 'Compelling', 'score' => 4.0]]]];
        $prompt = ai_feedback_drafter::build_prompt(
            $criteria,
            [1 => 10],
            'Lena Müller argues well, Lena cites Fisher.',
            [],
            'warm',
            $student
        );
        $this->assertStringContainsString('Compelling', $prompt);
        $this->assertStringNotContainsString('Lena', $prompt);
        $this->assertStringNotContainsString('Müller', $prompt);
    }
}
