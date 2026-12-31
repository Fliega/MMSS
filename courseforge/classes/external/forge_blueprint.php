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
 * Web service: Forge a blueprint into the live course.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Forge a blueprint into the live course.
 *
 * @package    local_courseforge
 */
class forge_blueprint extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'blueprintid' => new external_value(PARAM_INT, 'Blueprint id'),
            'version' => new external_value(PARAM_ALPHANUM, 'Version of the document on the page', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Run.
     *
     * @param int $blueprintid
     * @param string $version
     * @return array
     */
    public static function execute(int $blueprintid, string $version = ''): array {
        global $USER;
        ['blueprintid' => $blueprintid, 'version' => $version] = self::validate_parameters(
            self::execute_parameters(),
            ['blueprintid' => $blueprintid, 'version' => $version]
        );
        $record = helper::load($blueprintid, 'local/courseforge:forge');
        \local_courseforge\blueprint_manager::require_version($record, $version);
        $result = \local_courseforge\forge_service::forge($record, (int)$USER->id);
        $record = \local_courseforge\blueprint_manager::get($blueprintid);
        return [
            'status' => $record->status,
            'queued' => $result['queued'],
            'summary' => $record->status === 'forged'
                ? json_encode(\local_courseforge\forge_service::export_summary($record)) : '',
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'status' => new external_value(PARAM_ALPHA, 'Blueprint status'),
            'queued' => new external_value(PARAM_BOOL, 'Whether the forge runs in the background'),
            'summary' => new external_value(PARAM_RAW, 'Forge summary template context as JSON, empty while queued'),
        ]);
    }
}
