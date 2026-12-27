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
 * Creates a course with learners, groups and assignments for the GradeFlow part of the test plan.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/pdflib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/mod/assign/locallib.php');

[$options, $unrecognised] = cli_get_params(['help' => false, 'password' => '', 'learners' => 240], ['h' => 'help']);
if ($options['help'] || $unrecognised || $options['password'] === '') {
    cli_writeln('Creates a course with separate groups and six assignments for the test plan.');
    cli_writeln('Options: --password=<for all new users> [--learners=240]');
    exit($options['help'] ? 0 : 1);
}
if (!$CFG->debugdeveloper) {
    cli_error('This script is for test sites only. Set debugging to DEVELOPER first.');
}

\core\session\manager::set_user(get_admin());
$generator = new testing_data_generator();
$assigngenerator = $generator->get_plugin_generator('mod_assign');
$run = userdate(time(), '%y%m%d%H%M%S');
$course = $generator->create_course(['fullname' => 'Statistics A & B ' . $run, 'shortname' => 'GRADE' . $run,
    'groupmode' => SEPARATEGROUPS, 'enablecompletion' => 1]);
$people = [];
$roles = ['teacher' => 'editingteacher', 'second' => 'editingteacher', 'tutor' => 'teacher', 'nogroup' => 'teacher'];
foreach ($roles as $name => $role) {
    $people[$name] = $generator->create_user(['username' => $name . $run, 'firstname' => ucfirst($name), 'lastname' => 'Grader',
        'password' => $options['password']]);
    $generator->enrol_user($people[$name]->id, $course->id, $role);
}
$groups = [];
foreach (['Lab 1', 'Lab "B" & co', 'Lab 3', 'Lab 4', 'Lab 5', 'Lab 6'] as $name) {
    $groups[] = $generator->create_group(['courseid' => $course->id, 'name' => $name]);
}
$generator->create_group_member(['groupid' => $groups[0]->id, 'userid' => $people['tutor']->id]);
$firstnames = ['Max', 'Søren', 'Οδυσσέας', 'Мария', '王', 'Aïcha', 'Ann "Nan" & co', 'Jürgen'];
$lastnames = ["O'Brien", 'Şahin', 'Nguyễn', 'Müller-Lüdenscheidt', 'al-Khatib', 'Петрова'];
$learners = [];
for ($i = 1; $i <= (int)$options['learners']; $i++) {
    $learner = $generator->create_user(['username' => 'g' . $i . 'x' . $run, 'firstname' => $firstnames[$i % 8],
        'lastname' => $lastnames[$i % 6] . ' ' . $i, 'password' => $options['password']]);
    $generator->enrol_user($learner->id, $course->id, 'student');
    $generator->create_group_member(['groupid' => $groups[$i % 6]->id, 'userid' => $learner->id]);
    $learners[] = $learner;
}

// The rubric has criteria with Bloom marks and level texts with comparisons.
$rubric = [
    'Uses the right test [bloom:apply]' => ['No test' => 0, 'A test, but n<30 is ignored' => 3, 'Right test for n<30' => 6],
    'Explains p<0.05 [bloom:analyze]' => ['Not explained' => 0, 'Partly' => 4, 'Fully' => 8],
    'Language & form' => ['Hard to read' => 0, 'Readable' => 3, 'Clear' => 6],
];
$common = ['course' => $course->id, 'assignsubmission_onlinetext_enabled' => 1, 'assignsubmission_file_enabled' => 1,
    'assignsubmission_file_maxfiles' => 3, 'assignsubmission_file_maxsizebytes' => 1048576,
    'assignfeedback_comments_enabled' => 1, 'submissiondrafts' => 0, 'grade' => 20,
    'groupmode' => SEPARATEGROUPS];
$make = static fn(string $name, array $more = []) => $assigngenerator->create_instance(['name' => $name] + $more + $common);
$assigns = [
    'rubric' => $make('Report with rubric: n<30 & more'),
    'blind' => $make('Report, blind marking', ['blindmarking' => 1]),
    'workflow' => $make('Report, marking workflow', ['markingworkflow' => 1]),
    'team' => $make('Report of the lab', ['teamsubmission' => 1]),
    'scale' => $make('Report with a scale', ['grade' => -$generator->create_scale(['courseid' => $course->id,
        'scale' => 'Not yet,Pass,Pass with distinction'])->id]),
    'offline' => $make('Talk without submission', ['assignsubmission_onlinetext_enabled' => 0,
        'assignsubmission_file_enabled' => 0]),
];
foreach (['rubric', 'blind'] as $key) {
    $manager = get_grading_manager(context_module::instance($assigns[$key]->cmid), 'mod_assign', 'submissions');
    $manager->set_active_method('rubric');
    $definition = ['criteria' => [], 'options' => ['sortlevelsasc' => 1, 'lockzeropoints' => 1, 'showdescriptionteacher' => 1,
        'showdescriptionstudent' => 1, 'showscoreteacher' => 1, 'showscorestudent' => 1, 'enableremarks' => 1,
        'showremarksstudent' => 1]];
    foreach (array_keys($rubric) as $c => $description) {
        $levels = [];
        foreach (array_keys($rubric[$description]) as $l => $text) {
            $levels['NEWID' . ($l + 1)] = ['definition' => $text, 'score' => $rubric[$description][$text]];
        }
        $definition['criteria']['NEWID' . ($c + 1)] = ['sortorder' => $c + 1, 'description' => $description, 'levels' => $levels];
    }
    $manager->get_controller('rubric')->update_definition((object)['name' => 'Report', 'rubric' => $definition,
        'description_editor' => ['text' => '', 'format' => FORMAT_HTML],
        'status' => gradingform_controller::DEFINITION_STATUS_READY]);
}

$pdf = static function (int $number): string {
    $document = new pdf();
    $document->setPrintHeader(false);
    for ($page = 1; $page <= 3; $page++) {
        $document->AddPage();
        $document->Write(8, "Report $number, page $page. The sample is small because n<30, and p<0.05.");
    }
    return $document->Output('', 'S');
};
foreach ($learners as $i => $learner) {
    \core\session\manager::set_user($learner);
    foreach (['rubric', 'blind', 'workflow', 'scale'] as $key) {
        // Every twelfth learner hands in nothing.
        if ($i % 12 === 11) {
            continue;
        }
        $data = ['userid' => $learner->id, 'cmid' => $assigns[$key]->cmid,
            'onlinetext' => '<p>Report ' . ($i + 1) . '. The sample is small because n&lt;30, and p&lt;0.05.</p>'];
        $assigngenerator->create_submission($data);
        if ($key === 'rubric') {
            $assign = new assign(context_module::instance($assigns[$key]->cmid), null, null);
            $submission = $assign->get_user_submission($learner->id, false);
            get_file_storage()->create_file_from_string(['contextid' => $assign->get_context()->id,
                'component' => 'assignsubmission_file', 'filearea' => 'submission_files', 'itemid' => $submission->id,
                'filepath' => '/', 'filename' => 'Report ' . ($i + 1) . ' & more.pdf', 'userid' => $learner->id], $pdf($i + 1));
            $DB->insert_record('assignsubmission_file', ['assignment' => $assigns[$key]->id, 'submission' => $submission->id,
                'numfiles' => 1]);
        }
    }
    // One member hands in for the whole lab.
    if ($i < 5) {
        $assigngenerator->create_submission(['userid' => $learner->id, 'cmid' => $assigns['team']->cmid,
            'onlinetext' => '<p>Report of lab ' . ($i + 2) . '</p>']);
    }
}
\core\session\manager::set_user(get_admin());

cli_writeln('Course ' . $course->id . ' "' . $course->fullname . '", ' . count($learners) . ' learners.');
cli_writeln('Users: ' . implode(', ', array_column($people, 'username')) . ', ' . $learners[0]->username . ' to '
    . end($learners)->username);
foreach ($assigns as $key => $assign) {
    cli_writeln('Assignment ' . $key . ': /local/gradeflow/grade.php?cmid=' . $assign->cmid);
}
