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
 * Web service: Generate a blueprint with the AI subsystem.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Generate a blueprint with the AI subsystem.
 *
 * @package    local_courseforge
 */
class generate_blueprint extends external_api {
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
        $record = helper::load($blueprintid, 'local/courseforge:use');
        \local_courseforge\blueprint_manager::require_version($record, $version);
        // The model can take minutes. Other pages of this person must not wait for it.
        \core\session\manager::write_close();
        $record = \local_courseforge\blueprint_manager::generate($record, (int)$USER->id, $dropped);
        return ['status' => $record->status, 'canvas' => helper::canvas_json($record), 'dropped' => array_slice($dropped, 0, 20)];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'status' => new external_value(PARAM_ALPHA, 'Blueprint status'),
            'canvas' => new external_value(PARAM_RAW, 'Canvas template context as JSON'),
            'dropped' => new external_multiple_structure(
                new external_value(PARAM_RAW, 'Why a part of the answer was left out')
            ),
        ]);
    }
}
