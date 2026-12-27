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
 * Test data generator for PulseBoard.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Courses with students, activity rows and Bloom-tagged quizzes for tests.
 *
 * @package    local_pulseboard
 */
class local_pulseboard_generator extends component_generator_base {
    /**
     * Course with a teacher and students.
     *
     * @param int $students
     * @param array $course Course record overrides.
     * @return stdClass course, teacher, students
     */
    public function create_course_with_students(int $students = 3, array $course = []): stdClass {
        $dg = \testing_util::get_data_generator();
        $names = [['Lena', 'Müller'], ['Jonas', 'Weber'], ['Aylin', 'Yilmaz'], ['James', 'Carter'], ['Sofia', 'Rossi'],
            ['Tobias', 'Schneider'], ['Emma', 'Fischer']];
        // Everybody has been in the course for a while, else missing activity says nothing.
        $since = time() - 60 * DAYSECS;
        $c = $dg->create_course($course + ['fullname' => 'Advanced Networking', 'startdate' => $since]);
        $teacher = $dg->create_and_enrol($c, 'editingteacher', ['firstname' => 'Petra', 'lastname' => 'Keller']);
        $list = [];
        for ($i = 0; $i < $students; $i++) {
            [$first, $last] = $names[$i % count($names)];
            $list[] = $dg->create_and_enrol($c, 'student', ['firstname' => $first, 'lastname' => $last], 'manual', $since);
        }
        return (object)['course' => $c, 'teacher' => $teacher, 'students' => $list];
    }

    /**
     * Daily activity row.
     *
     * @param int $courseid
     * @param int $userid
     * @param int $daysago
     * @param int $events
     */
    public function add_activity(int $courseid, int $userid, int $daysago, int $events): void {
        global $DB;
        $DB->insert_record('local_pulseboard_daily', (object)['courseid' => $courseid, 'userid' => $userid,
            'daystart' => usergetmidnight(time() - $daysago * DAYSECS), 'events' => $events, 'views' => $events,
            'contributions' => 0, 'timemodified' => time()]);
    }

    /**
     * Quiz with two true/false questions tagged bloom:remember and bloom:apply.
     *
     * @param stdClass $course
     * @return stdClass quiz record with cmid
     */
    public function create_bloom_quiz(stdClass $course): stdClass {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $dg = \testing_util::get_data_generator();
        $quiz = $dg->create_module('quiz', ['course' => $course->id, 'name' => 'Quiz: Subnetting', 'sumgrades' => 2]);
        $helper = '\core_question\local\bank\question_bank_helper';
        if (class_exists($helper) && method_exists($helper, 'get_default_open_instance_system_type')) {
            $bank = $helper::get_default_open_instance_system_type($course, true);
            $context = \context_module::instance($bank->id);
        } else {
            $context = \context_course::instance($course->id);
        }
        $qgen = $dg->get_plugin_generator('core_question');
        $category = $qgen->create_question_category(['contextid' => $context->id]);
        foreach (['remember', 'apply'] as $level) {
            $q = $qgen->create_question('truefalse', null, ['category' => $category->id, 'name' => 'TF ' . $level]);
            \core_tag_tag::set_item_tags('core_question', 'question', $q->id, $context, ['bloom:' . $level]);
            quiz_add_quiz_question($q->id, $quiz);
        }
        return $quiz;
    }
}
