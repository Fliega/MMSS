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
 * Test data generator for GradeFlow.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Creates assignments with rubrics, submissions and snippets for tests.
 *
 * @package    local_gradeflow
 */
class local_gradeflow_generator extends component_generator_base {
    /**
     * Course with a teacher, two students and an assignment that uses a Bloom-tagged rubric.
     *
     * @param bool $rubric Whether the assignment uses a rubric.
     * @return stdClass course, teacher, students, cm, context
     */
    public function create_scenario(bool $rubric = true): stdClass {
        global $CFG;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        $dg = \testing_util::get_data_generator();
        $course = $dg->create_course(['fullname' => 'Grundlagen der Statistik']);
        $teacher = $dg->create_and_enrol($course, 'editingteacher', ['firstname' => 'James', 'lastname' => 'Carter']);
        $students = [
            $dg->create_and_enrol($course, 'student', ['firstname' => 'Lena', 'lastname' => 'Müller']),
            $dg->create_and_enrol($course, 'student', ['firstname' => 'Tobias', 'lastname' => 'Schneider']),
        ];
        $assign = $dg->create_module('assign', [
            'course' => $course->id,
            'name' => 'Essay: Hypothesentests',
            'grade' => 100,
            'assignsubmission_onlinetext_enabled' => 1,
            'assignsubmission_file_enabled' => 1,
            'assignsubmission_file_maxfiles' => 2,
            'assignsubmission_file_maxsizebytes' => 1048576,
            'assignfeedback_comments_enabled' => 1,
            'submissiondrafts' => 0,
        ]);
        $cm = get_coursemodule_from_instance('assign', $assign->id);
        $context = \context_module::instance($cm->id);
        if ($rubric) {
            \core\session\manager::set_user($teacher);
            $dg->get_plugin_generator('gradingform_rubric')->create_instance(
                $context,
                'mod_assign',
                'submissions',
                'Essay rubric',
                '',
                [
                    'Argumentation [bloom:evaluate]' => ['Thesis unclear' => 0, 'Thesis supported' => 2, 'Compelling' => 4],
                    'Use of sources [bloom:apply]' => ['No sources' => 0, 'Some sources' => 1, 'Well sourced' => 2],
                ]
            );
        }
        return (object)['course' => $course, 'teacher' => $teacher, 'students' => $students, 'cm' => $cm,
            'context' => $context];
    }

    /**
     * Submit online text for a student.
     *
     * @param stdClass $cm
     * @param stdClass $student
     * @param string $text
     */
    public function submit(stdClass $cm, stdClass $student, string $text = 'Die Nullhypothese wird verworfen.'): void {
        global $USER;
        $previous = $USER;
        \core\session\manager::set_user($student);
        $context = \context_module::instance($cm->id);
        $assign = new \assign($context, $cm, get_course($cm->course));
        $submission = $assign->get_user_submission($student->id, true);
        $data = (object)['onlinetext_editor' => ['itemid' => file_get_unused_draft_itemid(), 'text' => $text,
            'format' => FORMAT_HTML]];
        $plugin = $assign->get_submission_plugin_by_type('onlinetext');
        $plugin->save($submission, $data);
        $assign->submit_for_grading((object)['submissionstatement' => 1], []);
        \core\session\manager::set_user($previous);
    }
}
