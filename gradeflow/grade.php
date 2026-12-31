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
 * Grading workspace of one assignment.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/assign/locallib.php');

use local_gradeflow\ai_feedback_drafter;
use local_gradeflow\assignment;
use local_gradeflow\prefs;
use local_gradeflow\suite;

$cmid = required_param('cmid', PARAM_INT);
$userid = optional_param('userid', 0, PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'assign');
require_login($course, false, $cm);
$assignment = new assignment($cm->id);
$context = $assignment->context;

$PAGE->set_url(new moodle_url('/local/gradeflow/grade.php', ['cmid' => $cm->id]));
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('workspace', 'local_gradeflow') . ': ' . $cm->get_formatted_name());
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));
$PAGE->add_body_class('local-gradeflow');

if (!get_config('local_gradeflow', 'enabled')) {
    echo $OUTPUT->header();
    echo $OUTPUT->notification(get_string('error:disabled', 'local_gradeflow'), 'warning');
    echo $OUTPUT->footer();
    exit;
}
$assignment->require_grader();

$rubric = $assignment->rubric();
$prefs = prefs::get((int)$USER->id);
$config = [
    'cmid' => (int)$cm->id,
    'userid' => $userid,
    'maxgrade' => $assignment->max_grade(),
    'hasrubric' => $rubric !== null,
    'blind' => $assignment->is_blind(),
    'ai' => ai_feedback_drafter::is_available($context),
    'canshare' => has_capability('local/gradeflow:sharecomments', context_course::instance($course->id)),
    'sitecomments' => (bool)get_config('local_gradeflow', 'allowsitecomments')
        && has_capability('moodle/site:config', context_system::instance()),
    'prefs' => $prefs,
    'prefetchmax' => (int)(get_config('local_gradeflow', 'prefetchmax') ?: 5),
];
\local_gradeflow\event\workspace_viewed::fire($context);

$PAGE->navbar->add(get_string('workspace', 'local_gradeflow'));
$PAGE->requires->js_call_amd('local_gradeflow/grader', 'init');

echo $OUTPUT->header();
if ($reason = $assignment->unsupported()) {
    $grader = new moodle_url('/mod/assign/view.php', ['id' => $cm->id, 'action' => 'grading']);
    echo $OUTPUT->notification(get_string($reason, 'local_gradeflow') . ' '
        . html_writer::link($grader, get_string('coregrading', 'local_gradeflow')), 'warning', false);
}
// Somebody who teaches two groups could only reach the one that was opened last.
groups_print_activity_menu($cm, $PAGE->url);
echo $OUTPUT->render_from_template('local_gradeflow/workspace', [
    'name' => $cm->get_formatted_name(['escape' => false]),
    'config' => json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
    'blind' => $config['blind'],
    'hasrubric' => $config['hasrubric'],
    'ai' => $config['ai'],
    'canshare' => $config['canshare'],
    'sitecomments' => $config['sitecomments'],
    'prefs' => $prefs,
    'tones' => array_map(fn($t) => ['value' => $t, 'label' => get_string('tone_' . $t, 'local_gradeflow'),
        'selected' => $t === $prefs['aitone']], prefs::TONES),
    'prefetchmax' => $config['prefetchmax'],
    'assignurl' => (new moodle_url('/mod/assign/view.php', ['id' => $cm->id, 'action' => 'grading']))->out(false),
    'calibrationurl' => has_capability('local/gradeflow:calibrate', $context)
        ? (new moodle_url('/local/gradeflow/calibration.php', ['cmid' => $cm->id]))->out(false) : null,
    'pulseboardurl' => suite::is_available('pulseboard')
        && suite::can_open('pulseboard', context_course::instance($course->id))
        ? suite::entry_url('pulseboard', context_course::instance($course->id))->out(false) : null,
]);
echo $OUTPUT->footer();
