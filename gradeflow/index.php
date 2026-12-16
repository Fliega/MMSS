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
 * Assignments of a course with grading progress.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_gradeflow\suite;

$courseid = required_param('courseid', PARAM_INT);
$course = get_course($courseid);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/gradeflow:grade', $context);

$PAGE->set_url(new moodle_url('/local/gradeflow/index.php', ['courseid' => $course->id]));
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('pluginname', 'local_gradeflow'));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));
$PAGE->add_body_class('local-gradeflow');

echo $OUTPUT->header();
if (!get_config('local_gradeflow', 'enabled')) {
    echo $OUTPUT->notification(get_string('error:disabled', 'local_gradeflow'), 'warning');
    echo $OUTPUT->footer();
    exit;
}

$modinfo = get_fast_modinfo($course);
$cms = [];
foreach ($modinfo->get_instances_of('assign') as $cm) {
    $cmcontext = context_module::instance($cm->id);
    if ($cm->uservisible && has_all_capabilities(['mod/assign:grade', 'local/gradeflow:grade'], $cmcontext)) {
        $cms[(int)$cm->instance] = $cm;
    }
}

$rows = [];
if ($cms) {
    // Two grouped queries for all assignments instead of one per row.
    [$insql, $params] = $DB->get_in_or_equal(array_keys($cms));
    $submitted = $DB->get_records_sql_menu("SELECT assignment, COUNT(DISTINCT userid)
                                              FROM {assign_submission}
                                             WHERE assignment $insql AND latest = 1 AND status = 'submitted'
                                          GROUP BY assignment", $params);
    $graded = $DB->get_records_sql_menu("SELECT assignment, COUNT(DISTINCT userid)
                                           FROM {assign_grades}
                                          WHERE assignment $insql AND grade >= 0
                                       GROUP BY assignment", $params);
    $rubrics = $DB->get_records_sql_menu("SELECT cm.instance, 1
                                            FROM {course_modules} cm
                                            JOIN {modules} m ON m.id = cm.module AND m.name = 'assign'
                                            JOIN {context} ctx ON ctx.instanceid = cm.id
                                                 AND ctx.contextlevel = " . CONTEXT_MODULE . "
                                            JOIN {grading_areas} ga ON ga.contextid = ctx.id AND ga.component = 'mod_assign'
                                                 AND ga.areaname = 'submissions' AND ga.activemethod = 'rubric'
                                           WHERE cm.instance $insql AND cm.course = " . (int)$course->id, $params);
    foreach ($cms as $instance => $cm) {
        $s = (int)($submitted[$instance] ?? 0);
        $g = (int)($graded[$instance] ?? 0);
        $rows[] = [
            'name' => $cm->get_formatted_name(),
            'url' => (new moodle_url('/local/gradeflow/grade.php', ['cmid' => $cm->id]))->out(false),
            'calibrationurl' => has_capability('local/gradeflow:calibrate', context_module::instance($cm->id))
                ? (new moodle_url('/local/gradeflow/calibration.php', ['cmid' => $cm->id]))->out(false) : null,
            'submitted' => $s,
            'graded' => $g,
            'pending' => max(0, $s - $g),
            'percent' => $s ? min(100, (int)round($g / $s * 100)) : 0,
            'rubric' => isset($rubrics[$instance]),
        ];
    }
}
\local_gradeflow\event\workspace_viewed::fire($context);

echo $OUTPUT->render_from_template('local_gradeflow/index', [
    'rows' => $rows,
    'hasrows' => !empty($rows),
]);
echo suite::render_panel($context, true);
echo $OUTPUT->footer();
