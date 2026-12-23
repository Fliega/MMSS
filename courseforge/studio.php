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
 * CourseForge studio: blueprint list and staging workspace.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_courseforge\ai_orchestrator;
use local_courseforge\blueprint_manager;
use local_courseforge\budget_manager;
use local_courseforge\event\studio_viewed;
use local_courseforge\output\canvas;
use local_courseforge\schema_validator;
use local_courseforge\suite;

$id = optional_param('id', 0, PARAM_INT);
$courseid = optional_param('courseid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$record = null;
if ($id) {
    $record = blueprint_manager::get($id);
    $courseid = $record->courseid;
}
$course = get_course($courseid);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/courseforge:use', $context);

$baseurl = new moodle_url('/local/courseforge/studio.php', $record ? ['id' => $record->id] : ['courseid' => $course->id]);
$PAGE->set_url($baseurl);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('studio', 'local_courseforge'));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));
$PAGE->add_body_class('local-courseforge');

if (!get_config('local_courseforge', 'enabled')) {
    echo $OUTPUT->header();
    echo $OUTPUT->notification(get_string('error:disabled', 'local_courseforge'), 'warning');
    echo $OUTPUT->footer();
    exit;
}

$listurl = new moodle_url('/local/courseforge/studio.php', ['courseid' => $course->id]);
if ($record && in_array($action, ['delete', 'archive'], true)) {
    if ((int)$record->userid !== (int)$USER->id) {
        require_capability('local/courseforge:forge', $context);
    }
    if (optional_param('confirm', 0, PARAM_BOOL) && confirm_sesskey()) {
        if ($action === 'delete') {
            blueprint_manager::delete($record);
            redirect(
                $listurl,
                get_string('blueprintdeleted', 'local_courseforge'),
                null,
                \core\output\notification::NOTIFY_SUCCESS
            );
        }
        blueprint_manager::archive($record);
        redirect($listurl, get_string('blueprintarchived', 'local_courseforge'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('confirm' . $action, 'local_courseforge', format_string($record->title)),
        new moodle_url($baseurl, ['action' => $action, 'confirm' => 1, 'sesskey' => sesskey()]),
        $listurl
    );
    echo $OUTPUT->footer();
    exit;
}

if (!$record) {
    $form = new \local_courseforge\form\blueprint_form(null, ['courseid' => $course->id]);
    if ($form->is_cancelled()) {
        redirect($listurl);
    }
    if ($data = $form->get_data()) {
        $data->outputs = array_keys(array_filter((array)$data->outputs));
        $created = blueprint_manager::create($course->id, $data);
        redirect(new moodle_url('/local/courseforge/studio.php', ['id' => $created->id]));
    }
    studio_viewed::fire($context);

    $rows = [];
    $records = $DB->get_records('local_courseforge_blueprints', ['courseid' => $course->id], 'timemodified DESC');
    $canmanage = has_capability('local/courseforge:forge', $context);
    foreach ($records as $r) {
        $r = blueprint_manager::cast($r);
        $doc = blueprint_manager::document($r);
        $own = (int)$r->userid === (int)$USER->id;
        $counts = $doc ? schema_validator::count_items($doc) : ['total' => 0];
        $rows[] = [
            'title' => format_string($r->title),
            'url' => (new moodle_url('/local/courseforge/studio.php', ['id' => $r->id]))->out(false),
            'status' => get_string('status_' . $r->status, 'local_courseforge'),
            'statuscode' => $r->status,
            'items' => $counts['total'],
            'modified' => userdate($r->timemodified, get_string('strftimedatetimeshort', 'core_langconfig')),
            'deleteurl' => !$own && !$canmanage ? null
                : (new moodle_url('/local/courseforge/studio.php', ['id' => $r->id, 'action' => 'delete']))->out(false),
            'archiveurl' => $r->status === 'archived' || (!$own && !$canmanage) ? null
                : (new moodle_url('/local/courseforge/studio.php', ['id' => $r->id, 'action' => 'archive']))->out(false),
        ];
    }
    echo $OUTPUT->header();
    echo $OUTPUT->render_from_template('local_courseforge/blueprint_list', [
        'rows' => $rows,
        'hasrows' => !empty($rows),
        'aiavailable' => ai_orchestrator::is_available(),
        'aiconfigurl' => has_capability('moodle/site:config', context_system::instance())
            ? (new moodle_url('/admin/settings.php', ['section' => 'aiprovider']))->out(false) : null,
    ]);
    echo $OUTPUT->heading(get_string('newblueprint', 'local_courseforge'), 3, 'mt-4');
    $form->display();
    echo suite::render_panel($context, true);
    echo $OUTPUT->footer();
    exit;
}

// Workspace of one blueprint.
$allowance = budget_manager::get_allowance((int)$USER->id, $context);
$pages = [];
$sourceerror = false;
try {
    $pages = blueprint_manager::source_pages($record);
} catch (Throwable $e) {
    $sourceerror = true;
}
$maxchars = (int)get_config('local_courseforge', 'promptmaxchars') ?: 60000;
$sourcechars = min($maxchars, array_sum(array_map('strlen', $pages)));
$currency = budget_manager::currency();
$canvas = new canvas($record, true);
$policyaccepted = ai_orchestrator::policy_accepted((int)$USER->id, $context);
$templatecontext = [
    'blueprintid' => $record->id,
    'contextid' => $context->id,
    'title' => format_string($record->title),
    'status' => get_string('status_' . $record->status, 'local_courseforge'),
    'isdraft' => $record->status === 'draft',
    'isqueued' => $record->status === 'queued',
    'isforged' => $record->status === 'forged',
    'model' => get_string('model_' . $record->pedagogymodel, 'local_courseforge'),
    'difficulty' => get_string('difficulty_' . $record->difficulty, 'local_courseforge'),
    'sectioncount' => $record->sectioncount,
    'questionspersection' => $record->questionspersection,
    'outputs' => implode(', ', array_map(
        fn($o) => get_string('output_' . $o, 'local_courseforge'),
        array_filter(explode(',', $record->outputs))
    )),
    'restricted' => (bool)$record->restricted,
    'sourcefilename' => $record->sourcefilename,
    'sourcepages' => count($pages),
    'sourceerror' => $sourceerror || ($record->sourcefilename && !$pages),
    'sourcetokens' => budget_manager::estimate_tokens(str_repeat(' ', $sourcechars)),
    'instructions' => $record->instructions,
    'estimate' => format_float(budget_manager::cost(
        budget_manager::estimate_tokens(str_repeat(' ', $sourcechars + 3000)),
        ai_orchestrator::EXPECTEDCOMPLETION
    ), 2),
    'currency' => $currency,
    'costperkprompt' => (float)get_config('local_courseforge', 'costperkprompt'),
    'costperkcompletion' => (float)get_config('local_courseforge', 'costperkcompletion'),
    'unlimited' => $allowance['unlimited'],
    'remaining' => $allowance['remaining'] !== null ? format_float($allowance['remaining'], 2) : '',
    'cap' => format_float($allowance['cap'], 2),
    'aiavailable' => ai_orchestrator::is_available(),
    'policyaccepted' => $policyaccepted,
    'canforge' => has_all_capabilities(
        \local_courseforge\forge_service::required_capabilities(blueprint_manager::document($record) ?? []),
        $context
    ),
    'exporturl' => (new moodle_url('/local/courseforge/export.php', ['id' => $record->id]))->out(false),
    'listurl' => $listurl->out(false),
    'canvas' => $canvas->export_for_template($OUTPUT),
    'summary' => $record->status === 'forged' ? \local_courseforge\forge_service::export_summary($record) : null,
];
$PAGE->navbar->add(get_string('studio', 'local_courseforge'), $listurl);
$PAGE->navbar->add(format_string($record->title));
$PAGE->requires->js_call_amd('local_courseforge/studio', 'init');

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_courseforge/studio', $templatecontext);
echo suite::render_panel($context, true);
echo $OUTPUT->footer();
