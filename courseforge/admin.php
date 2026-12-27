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
 * AI governance and allowance console.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_courseforge\ai_orchestrator;
use local_courseforge\audit_ledger;
use local_courseforge\budget_manager;
use local_courseforge\quota_manager;
use local_courseforge\suite;

$action = optional_param('action', '', PARAM_ALPHA);
$page = optional_param('page', 0, PARAM_INT);
$perpage = 25;

require_login();
$context = context_system::instance();
require_capability('local/courseforge:govern', $context);

$url = new moodle_url('/local/courseforge/admin.php');
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('governance', 'local_courseforge'));
$PAGE->set_heading(get_string('governance', 'local_courseforge'));
$canconfig = has_capability('moodle/site:config', $context);
if ($canconfig) {
    admin_externalpage_setup('local_courseforge_governance');
}

if ($action === 'export' && confirm_sesskey()) {
    \local_courseforge\event\audit_exported::fire($context);
    audit_ledger::export_csv(optional_param('from', 0, PARAM_INT));
    exit;
}
$verification = null;
if ($action === 'verify' && confirm_sesskey()) {
    $verification = audit_ledger::verify();
    \local_courseforge\event\audit_verified::fire($context, null, ['checked' => $verification['checked'],
        'intact' => $verification['brokenid'] === null]);
}
if ($action === 'savequotas' && confirm_sesskey()) {
    $changed = quota_manager::save(
        optional_param_array('cap', [], PARAM_RAW_TRIMMED),
        optional_param_array('itemcap', [], PARAM_INT),
        optional_param_array('external', [], PARAM_BOOL)
    );
    redirect($url, get_string('quotassaved', 'local_courseforge', $changed), null, \core\output\notification::NOTIFY_SUCCESS);
}

\local_courseforge\event\governance_viewed::fire($context);

$monthstart = make_timestamp((int)date('Y'), (int)date('n'), 1);
$month = $DB->get_record_sql("SELECT COALESCE(SUM(costamount), 0) AS cost, COUNT(id) AS calls
                                FROM {local_courseforge_audit}
                               WHERE timecreated >= ? AND action <> 'forge'", [$monthstart]);
$forged = $DB->get_record_sql("SELECT COUNT(id) AS runs, COALESCE(SUM(itemcount), 0) AS items
                                 FROM {local_courseforge_audit} WHERE action = 'forge'");
$blueprints = $DB->count_records('local_courseforge_blueprints');
$monthlycap = (float)get_config('local_courseforge', 'monthlycap');
$currency = budget_manager::currency();
$providers = ai_orchestrator::provider_names();
$local = ai_orchestrator::local_provider_names();

$total = $DB->count_records('local_courseforge_audit');
$ledger = [];
$sql = "SELECT a.*, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename
          FROM {local_courseforge_audit} a
     LEFT JOIN {user} u ON u.id = a.userid
      ORDER BY a.id DESC";
foreach ($DB->get_records_sql($sql, [], $page * $perpage, $perpage) as $row) {
    $ledger[] = [
        'time' => userdate($row->timecreated, get_string('strftimedatetimeshort', 'core_langconfig')),
        'user' => $row->userid ? fullname($row) : get_string('automatic', 'local_courseforge'),
        'courseid' => $row->courseid ?: '',
        'component' => $row->component,
        'action' => $row->action,
        'model' => $row->modelname ?? $row->providername ?? '',
        'tokens' => (int)$row->prompttokens + (int)$row->completiontokens,
        'items' => (int)$row->itemcount,
        'cost' => format_float((float)$row->costamount, 4) . ' ' . $row->currency,
        'redacted' => (int)$row->piiredacted,
        'status' => $row->status,
        'failed' => $row->status !== 'success',
        'hash' => substr($row->rowhash, 0, 12),
    ];
}
$departments = [];
foreach (audit_ledger::spend_by_category($monthstart) as $d) {
    $departments[] = ['name' => format_string($d->name, true, ['escape' => false]),
        'cost' => format_float((float)$d->cost, 2), 'calls' => (int)$d->calls,
        'pct' => $month->cost > 0 ? round((float)$d->cost / (float)$month->cost * 100) : 0];
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_courseforge/governance', [
    'sesskey' => sesskey(),
    'actionurl' => $url->out(false),
    'monthspend' => format_float((float)$month->cost, 2),
    'monthcap' => $monthlycap > 0 ? format_float($monthlycap, 2) : null,
    'monthpct' => $monthlycap > 0 ? min(100, round((float)$month->cost / $monthlycap * 100)) : null,
    'currency' => $currency,
    'calls' => (int)$month->calls,
    'blueprints' => $blueprints,
    'forgeruns' => (int)$forged->runs,
    'forgeditems' => (int)$forged->items,
    'aiavailable' => ai_orchestrator::is_available(),
    'providers' => array_map(fn($p) => ['name' => get_string('pluginname', $p), 'local' => in_array($p, $local)], $providers),
    'hasproviders' => !empty($providers),
    'localonly' => ai_orchestrator::routing_is_local_only(),
    'piiredaction' => (bool)get_config('local_courseforge', 'piiredaction'),
    'restrictedlocalonly' => (bool)get_config('local_courseforge', 'restrictedlocalonly'),
    // Managers may govern, but only administrators can open the settings.
    'aisettingsurl' => $canconfig ? (new moodle_url('/admin/settings.php', ['section' => 'aiprovider']))->out(false) : null,
    'settingsurl' => $canconfig ? (new moodle_url('/admin/settings.php', ['section' => 'local_courseforge']))->out(false) : null,
    'quotas' => quota_manager::export_rows(),
    'departments' => $departments,
    'hasdepartments' => !empty($departments),
    'ledger' => $ledger,
    'hasledger' => !empty($ledger),
    'verification' => $verification ? [
        'checked' => $verification['checked'],
        'intact' => $verification['brokenid'] === null,
        'brokenid' => $verification['brokenid'],
    ] : null,
]);
echo $OUTPUT->paging_bar($total, $page, $perpage, $url);
echo suite::render_panel($context);
echo $OUTPUT->footer();
