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
 * Prompt Library management.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_courseforge\schema_validator;
use local_courseforge\template_manager;

$id = optional_param('id', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

require_login();
$context = context_system::instance();
require_capability('local/courseforge:managetemplates', $context);
$cangovern = has_capability('local/courseforge:govern', $context);

$url = new moodle_url('/local/courseforge/templates.php');
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('promptlibrary', 'local_courseforge'));
$PAGE->set_heading(get_string('promptlibrary', 'local_courseforge'));
if (has_capability('moodle/site:config', $context)) {
    admin_externalpage_setup('local_courseforge_templates');
}

$template = $id ? $DB->get_record('local_courseforge_templates', ['id' => $id], '*', MUST_EXIST) : null;
if ($template && !template_manager::can_edit($template, (int)$USER->id)) {
    throw new required_capability_exception($context, 'local/courseforge:govern', 'nopermissions', '');
}

if ($template && $action === 'delete') {
    if (optional_param('confirm', 0, PARAM_BOOL) && confirm_sesskey()) {
        template_manager::delete((int)$template->id);
        redirect($url, get_string('templatedeleted', 'local_courseforge'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('confirmdeletetemplate', 'local_courseforge', s(schema_validator::text($template->name, 255))),
        new moodle_url($url, ['id' => $id, 'action' => 'delete', 'confirm' => 1, 'sesskey' => sesskey()]),
        $url
    );
    echo $OUTPUT->footer();
    exit;
}

if ($template || $action === 'add') {
    $form = new \local_courseforge\form\template_form(new moodle_url($url, ['action' => 'add']), ['cansystem' => $cangovern]);
    if ($template) {
        $form->set_data($template);
    }
    if ($form->is_cancelled()) {
        redirect($url);
    }
    if ($data = $form->get_data()) {
        if (!$cangovern) {
            $data->visibility = 'private';
        }
        template_manager::save($data);
        redirect($url, get_string('templatesaved', 'local_courseforge'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo $OUTPUT->header();
    $form->display();
    echo $OUTPUT->footer();
    exit;
}

$rows = [];
foreach (template_manager::list((int)$USER->id, $cangovern) as $t) {
    $editable = template_manager::can_edit($t, (int)$USER->id);
    $rows[] = [
        'name' => schema_validator::text($t->name, 255),
        'category' => schema_validator::text($t->category, 100),
        'model' => get_string('model_' . $t->pedagogymodel, 'local_courseforge'),
        'visibility' => get_string('visibility_' . $t->visibility, 'local_courseforge'),
        'usage' => (int)$t->usagecount,
        'editurl' => $editable ? (new moodle_url($url, ['id' => $t->id]))->out(false) : null,
        'deleteurl' => $editable ? (new moodle_url($url, ['id' => $t->id, 'action' => 'delete']))->out(false) : null,
    ];
}
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_courseforge/template_list', [
    'rows' => $rows,
    'hasrows' => !empty($rows),
    'addurl' => (new moodle_url($url, ['action' => 'add']))->out(false),
]);
echo $OUTPUT->footer();
