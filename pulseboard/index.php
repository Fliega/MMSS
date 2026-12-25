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
 * PulseBoard dashboards: course, category and site.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_pulseboard\dashboard;
use local_pulseboard\event\dashboard_viewed;
use local_pulseboard\suite;

$courseid = optional_param('courseid', 0, PARAM_INT);
$categoryid = optional_param('categoryid', 0, PARAM_INT);

if ($courseid) {
    $course = get_course($courseid);
    require_login($course);
    $context = context_course::instance($course->id);
    require_capability('local/pulseboard:viewcourse', $context);
    $PAGE->set_url(new moodle_url('/local/pulseboard/index.php', ['courseid' => $course->id]));
    $PAGE->set_pagelayout('incourse');
    $PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));
    $PAGE->set_context($context);
    $scope = 'course';
} else {
    require_login();
    if ($categoryid) {
        $context = context_coursecat::instance($categoryid);
        $PAGE->set_context($context);
        $PAGE->set_url(new moodle_url('/local/pulseboard/index.php', ['categoryid' => $categoryid]));
        $PAGE->set_heading($context->get_context_name(false));
        $scope = 'category';
    } else {
        $context = context_system::instance();
        $PAGE->set_context($context);
        $PAGE->set_url(new moodle_url('/local/pulseboard/index.php'));
        $PAGE->set_heading(format_string($SITE->fullname));
        $scope = 'site';
    }
    require_capability($scope === 'site' ? 'local/pulseboard:viewsite' : 'local/pulseboard:viewdepartment', $context);
    $PAGE->set_pagelayout('report');
}
$PAGE->set_title(get_string('pluginname', 'local_pulseboard'));
$PAGE->add_body_class('local-pulseboard');

echo $OUTPUT->header();
if (!get_config('local_pulseboard', 'enabled')) {
    echo $OUTPUT->notification(get_string('error:disabled', 'local_pulseboard'), 'warning');
    echo $OUTPUT->footer();
    exit;
}
if (!\local_pulseboard\stats_aggregator::logstore_available()) {
    echo $OUTPUT->notification(get_string('nologstore', 'local_pulseboard'), 'info');
}

if ($scope === 'course') {
    $data = dashboard::course($course);
    $template = 'local_pulseboard/course';
} else {
    $data = dashboard::category($categoryid);
    $data['scopelabel'] = get_string('scope_' . $scope, 'local_pulseboard');
    // Drill-down: child categories the user may open.
    $children = [];
    $parent = $categoryid ? core_course_category::get($categoryid) : core_course_category::top();
    foreach ($parent->get_children() as $child) {
        if (has_capability('local/pulseboard:viewdepartment', context_coursecat::instance($child->id))) {
            $children[] = ['name' => $child->get_formatted_name(['escape' => false]),
                'url' => (new moodle_url('/local/pulseboard/index.php', ['categoryid' => $child->id]))->out(false)];
        }
    }
    $data['children'] = $children;
    $data['haschildren'] = !empty($children);
    $template = 'local_pulseboard/rollup';
}
dashboard_viewed::fire($context, null, ['scope' => $scope]);

$PAGE->requires->js_call_amd('local_pulseboard/dashboard', 'init');
echo $OUTPUT->render_from_template($template, $data);
echo suite::render_panel($context, true);
echo $OUTPUT->footer();
