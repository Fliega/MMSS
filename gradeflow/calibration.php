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
 * Inter-rater calibration report of an assignment.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/assign/locallib.php');

use local_gradeflow\assignment;

$cmid = required_param('cmid', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'assign');
require_login($course, false, $cm);
$assignment = new assignment($cm->id);
$context = $assignment->context;
require_capability('local/gradeflow:calibrate', $context);

$PAGE->set_url(new moodle_url('/local/gradeflow/calibration.php', ['cmid' => $cm->id]));
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('calibration', 'local_gradeflow'));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));
$PAGE->add_body_class('local-gradeflow');
$PAGE->navbar->add(get_string('calibration', 'local_gradeflow'));

$data = \local_gradeflow\calibration::export($assignment);
$data['workspaceurl'] = (new moodle_url('/local/gradeflow/grade.php', ['cmid' => $cm->id]))->out(false);
$data['threshold'] = (int)(get_config('local_gradeflow', 'calibrationgap') ?: 15);
\local_gradeflow\event\calibration_viewed::fire($context);

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_gradeflow/calibration', $data);
echo $OUTPUT->footer();
