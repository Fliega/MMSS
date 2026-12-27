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
 * Creates a course with four weeks of activity on a test site, for the test plan.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/mod/assign/locallib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

[$options, $unrecognised] = cli_get_params(
    ['help' => false, 'password' => '', 'students' => 300, 'logrows' => 60000],
    ['h' => 'help']
);
if ($options['help'] || $unrecognised || $options['password'] === '') {
    cli_writeln('Creates a course with separate groups, four weeks of log entries, a quiz, assignments and tagged pages.');
    cli_writeln('Options: --password=<for all new users> [--students=300] [--logrows=60000]');
    exit($options['help'] ? 0 : 1);
}
if (!$CFG->debugdeveloper) {
    cli_error('This script is for test sites only. Set debugging to DEVELOPER first.');
}

// The sample questions of Moodle need the developer packages (composer install).
$autoload = file_exists($CFG->dirroot . '/vendor/autoload.php') ? $CFG->dirroot : dirname($CFG->dirroot);
if (!file_exists($autoload . '/vendor/autoload.php')) {
    cli_error('Run "composer install" in the folder of Moodle first.');
}
require_once($autoload . '/vendor/autoload.php');

\core\session\manager::set_user(get_admin());
$generator = new testing_data_generator();
$run = userdate(time(), '%y%m%d%H%M%S');
$now = time();
$category = $generator->create_category(['name' => 'Health & "Life" sciences ' . $run]);
$course = $generator->create_course(['fullname' => 'Biostatistics A & B ' . $run, 'shortname' => 'PULSE' . $run,
    'category' => $category->id, 'groupmode' => SEPARATEGROUPS, 'enablecompletion' => 1, 'startdate' => $now - 40 * DAYSECS]);
// Courses with names in other scripts, for the board pack.
$names = ['مقدمة في الإحصاء الحيوي', '生物统计学导论', '생물통계학 입문', 'ชีวสถิติเบื้องต้น', 'Введение в биостатистику',
    'உயிர் புள்ளியியல்'];
$other = [];
foreach ($names as $i => $name) {
    $other[] = $generator->create_course(['fullname' => $name, 'shortname' => 'PB' . $i . $run, 'category' => $category->id]);
}
$people = [];
$roles = ['teacher' => 'editingteacher', 'second' => 'editingteacher', 'tutor' => 'teacher', 'nogroup' => 'teacher'];
foreach ($roles as $name => $role) {
    $people[$name] = $generator->create_user(['username' => 'pb' . $name . $run, 'firstname' => ucfirst($name),
        'lastname' => 'Pulse', 'password' => $options['password']]);
    $generator->enrol_user($people[$name]->id, $course->id, $role);
}
$groups = [];
for ($i = 1; $i <= 6; $i++) {
    $groups[] = $generator->create_group(['courseid' => $course->id, 'name' => "Lab $i"]);
}
$generator->create_group_member(['groupid' => $groups[0]->id, 'userid' => $people['tutor']->id]);
$firstnames = ['Max', 'Søren', 'Οδυσσέας', 'Мария', '王', 'Aïcha', 'Ann "Nan" & co', 'Jürgen'];
$lastnames = ["O'Brien", 'Şahin', 'Nguyễn', 'Müller-Lüdenscheidt', 'al-Khatib', 'Петрова'];
$students = [];
for ($i = 1; $i <= (int)$options['students']; $i++) {
    $student = $generator->create_user(['username' => 'p' . $i . 'x' . $run, 'firstname' => $firstnames[$i % 8],
        'lastname' => $lastnames[$i % 6] . ' ' . $i, 'password' => $options['password']]);
    $generator->enrol_user($student->id, $course->id, 'student', 'manual', $now - 40 * DAYSECS);
    $generator->create_group_member(['groupid' => $groups[$i % 6]->id, 'userid' => $student->id]);
    if ($i <= 5) {
        foreach ($other as $o) {
            $generator->enrol_user($student->id, $o->id, 'student');
        }
    }
    $students[$i] = $student;
}

// Work that was due: one assignment for each, one for the whole lab, one hidden, one with later dates for some.
$assigngenerator = $generator->get_plugin_generator('mod_assign');
$common = ['course' => $course->id, 'assignsubmission_onlinetext_enabled' => 1, 'submissiondrafts' => 0, 'grade' => 20,
    'duedate' => $now - 7 * DAYSECS];
$single = $assigngenerator->create_instance(['name' => 'Report: n<30 & more'] + $common);
$team = $assigngenerator->create_instance(['name' => 'Report of the lab', 'teamsubmission' => 1] + $common);
$hidden = $assigngenerator->create_instance(['name' => 'Report of last year', 'visible' => 0] + $common);
$quiz = $generator->get_plugin_generator('mod_quiz')->create_instance(['course' => $course->id, 'name' => 'Quiz: p<0.05',
    'timeclose' => $now + DAYSECS, 'sumgrades' => 4, 'grade' => 100]);
$questiongenerator = $generator->get_plugin_generator('core_question');
$questions = $questiongenerator->create_question_category(['contextid' => context_module::instance($quiz->cmid)->id]);
foreach (['bloom:remember', 'bloom:apply', 'bloom:apply', 'bloom:analyze'] as $q => $tag) {
    $question = $questiongenerator->create_question('truefalse', null, ['category' => $questions->id, 'name' => "Question $q"]);
    core_tag_tag::set_item_tags('core_question', 'question', $question->id, context_module::instance($quiz->cmid), [$tag]);
    quiz_add_quiz_question($question->id, $quiz, 0, 1);
}
$page = $generator->create_module('page', ['course' => $course->id, 'name' => 'Reading', 'completion' => COMPLETION_TRACKING_MANUAL,
    'completionexpected' => $now - 5 * DAYSECS]);
core_tag_tag::set_item_tags('core', 'course_modules', $page->cmid, context_module::instance($page->cmid), ['bloom:understand']);

$settings = \mod_quiz\quiz_settings::create($quiz->id);
$completion = new completion_info(get_course($course->id));
foreach ($students as $i => $student) {
    \core\session\manager::set_user($student);
    if ($i % 4) {
        $assigngenerator->create_submission(['userid' => $student->id, 'cmid' => $single->cmid, 'onlinetext' => "Report $i"]);
        $completion->update_state(get_coursemodule_from_id('page', $page->cmid), COMPLETION_COMPLETE, $student->id);
    }
    // The first member of each lab except the last hands in for everybody.
    if ($i <= 5) {
        $assigngenerator->create_submission(['userid' => $student->id, 'cmid' => $team->cmid, 'onlinetext' => "Lab $i"]);
    }
    if ($i % 5) {
        $usage = question_engine::make_questions_usage_by_activity('mod_quiz', $settings->get_context());
        $usage->set_preferred_behaviour($settings->get_quiz()->preferredbehaviour);
        $attempt = quiz_create_attempt($settings, 1, false, $now, false, $student->id);
        quiz_start_new_attempt($settings, $usage, $attempt, 1, $now);
        quiz_attempt_save_started($settings, $usage, $attempt);
        $answers = [];
        foreach ([1, 2, 3, 4] as $slot) {
            $answers[$slot] = ['answer' => (int)($i % ($slot + 1) > 0)];
        }
        $attemptobj = \mod_quiz\quiz_attempt::create($attempt->id);
        $attemptobj->process_submitted_actions($now, false, $answers);
        if (method_exists($attemptobj, 'process_submit')) {
            $attemptobj->process_submit($now, false);
            $attemptobj->process_grade_submission($now);
        } else {
            $attemptobj->process_finish($now, false);
        }
    }
}
\core\session\manager::set_user(get_admin());

// Four weeks of page views. Every tenth student stopped two weeks ago, every fiftieth never came.
$context = context_course::instance($course->id);
$rows = [];
$last = [];
for ($r = 0; $r < (int)$options['logrows']; $r++) {
    $i = $r % count($students) + 1;
    if ($i % 50 === 0) {
        continue;
    }
    $newest = $i % 10 ? 0 : 15 * DAYSECS;
    $time = $now - $newest - ($r * 7919) % (28 * DAYSECS - $newest);
    $last[$i] = max($last[$i] ?? 0, $time);
    $rows[] = ['eventname' => '\core\event\course_viewed', 'component' => 'core', 'action' => 'viewed', 'target' => 'course',
        'crud' => 'r', 'edulevel' => \core\event\base::LEVEL_PARTICIPATING, 'contextid' => $context->id,
        'contextlevel' => CONTEXT_COURSE, 'contextinstanceid' => $course->id, 'userid' => $students[$i]->id,
        'courseid' => $course->id, 'anonymous' => 0, 'timecreated' => $time, 'origin' => 'web', 'other' => 'null'];
}
$DB->insert_records('logstore_standard_log', $rows);
foreach ($last as $i => $time) {
    $DB->insert_record('user_lastaccess', ['userid' => $students[$i]->id, 'courseid' => $course->id, 'timeaccess' => $time]);
}

cli_writeln('Category ' . $category->id . ', course ' . $course->id . ' "' . $course->fullname . '", ' . count($students)
    . ' students, ' . count($rows) . ' log entries.');
cli_writeln('Users: ' . implode(', ', array_column($people, 'username')) . ', ' . $students[1]->username . ' to '
    . end($students)->username);
cli_writeln('Dashboards: /local/pulseboard/index.php?courseid=' . $course->id . ' and ?categoryid=' . $category->id);
