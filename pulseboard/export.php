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
 * Board pack download.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/filelib.php');

$categoryid = optional_param('categoryid', 0, PARAM_INT);
$format = required_param('format', PARAM_ALPHA);
require_login();
$context = $categoryid ? context_coursecat::instance($categoryid) : context_system::instance();
require_capability('local/pulseboard:export', $context);
require_capability($categoryid ? 'local/pulseboard:viewdepartment' : 'local/pulseboard:viewsite', $context);
if (!get_config('local_pulseboard', 'enabled')) {
    throw new moodle_exception('error:disabled', 'local_pulseboard');
}
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/pulseboard/export.php', ['categoryid' => $categoryid, 'format' => $format]));

\local_pulseboard\event\boardpack_exported::fire($context, null, ['format' => $format === 'csv' ? 'csv' : 'pdf']);
\core\session\manager::write_close();
if ($format === 'csv') {
    \local_pulseboard\boardpack::send_csv($categoryid);
    die();
}
$filename = clean_filename('pulseboard-' . ($categoryid ?: 'site') . '-' . date('Y-m-d') . '.pdf');
send_file(\local_pulseboard\boardpack::pdf($categoryid), $filename, 0, 0, true, true, 'application/pdf');
