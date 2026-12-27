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
     * Notes go with the submissions when a course is reset, and stay otherwise.
     */
    public function test_course_reset(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        $this->resetAfterTest();
        $s = $this->getDataGenerator()->get_plugin_generator('local_gradeflow')->create_scenario(false);
        $this->setUser($s->teacher);
        annotation_manager::create(new assignment((int)$s->cm->id), (int)$s->students[0]->id, 1, 'issue', 'Check n<30');
        $this->setAdminUser();
        $data = ['courseid' => $s->course->id, 'id' => $s->course->id];
        reset_course_userdata((object)$data);
        $this->assertSame(1, $DB->count_records('local_gradeflow_annotations'));
        reset_course_userdata((object)($data + ['reset_assign_submissions' => 1]));
        $this->assertSame(0, $DB->count_records('local_gradeflow_annotations'));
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
     * Core deletes the activities of a course without telling. Notes of other courses stay.
     */
    public function test_course_deletion(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_gradeflow');
        $courses = [];
        $cmids = [];
        foreach (['deleted', 'emptied', 'kept'] as $name) {
            $s = $generator->create_scenario(false);
            $this->setUser($s->teacher);
            annotation_manager::create(new assignment((int)$s->cm->id), (int)$s->students[0]->id, 1, 'issue', 'Check n<30');
            $courses[$name] = $s->course;
            $cmids[$name] = (int)$s->cm->id;
        }
        $this->setAdminUser();
        $this->assertSame(3, $DB->count_records('local_gradeflow_annotations'));

        delete_course($courses['deleted'], false);
        $this->assertEqualsCanonicalizing(
            [$cmids['emptied'], $cmids['kept']],
            array_map('intval', $DB->get_fieldset_select('local_gradeflow_annotations', 'cmid', '1 = 1'))
        );
        // A restore that replaces the content of a course.
        remove_course_contents($courses['emptied']->id, false);
        $this->assertSame([$cmids['kept']], array_map(
            'intval',
            $DB->get_fieldset_select('local_gradeflow_annotations', 'cmid', '1 = 1')
        ));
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

    /**
     * Names are taken out as whole words, so other words and the task itself stay as they are.
     */
    public function test_prompt_keeps_other_words(): void {
        $this->resetAfterTest();
        $prompt = fn(string $first, string $last, string $notes) => ai_feedback_drafter::build_prompt(
            [],
            [],
            $notes,
            [],
            'warm',
            $this->getDataGenerator()->create_user(['firstname' => $first, 'lastname' => $last])
        );
        $text = $prompt('Ann', 'Will', "Ann's planning of n<30 is good. Anns plan, ANN. Willing to read.");
        $this->assertStringContainsString("the student's planning of n<30 is good. the students plan, the student. Willing", $text);
        $this->assertStringContainsString('at most 180 words', $prompt('Most', 'Words', 'x'));
        $this->assertStringEndsWith('the student and Limits', $prompt('Li', 'Bo', 'Li and Limits'));
        $this->assertStringNotContainsString('王', $prompt('小明', '王芳', '王芳写得好'));
    }
}
