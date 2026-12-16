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
 * Web service: Save the grader preferences.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_gradeflow\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Save the grader preferences.
 *
 * @package    local_gradeflow
 */
class save_prefs extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'autoadvance' => new external_value(PARAM_BOOL, 'Move to the next student after saving'),
            'aitone' => new external_value(PARAM_ALPHA, 'warm, neutral or concise'),
            'prefetchcount' => new external_value(PARAM_INT, 'Students to load ahead'),
        ]);
    }

    /**
     * Run.
     *
     * @param bool $autoadvance Auto advance
     * @param string $aitone Tone
     * @param int $prefetchcount Prefetch count
     * @return array
     */
    public static function execute(bool $autoadvance, string $aitone, int $prefetchcount): array {
        $params = self::validate_parameters(self::execute_parameters(), ['autoadvance' => $autoadvance, 'aitone' => $aitone,
            'prefetchcount' => $prefetchcount]);
        global $USER;
        $context = \context_user::instance((int)$USER->id);
        self::validate_context($context);
        \local_gradeflow\prefs::save((int)$USER->id, $params['autoadvance'], $params['aitone'], $params['prefetchcount']);
        return \local_gradeflow\prefs::get((int)$USER->id);
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'autoadvance' => new external_value(PARAM_BOOL, 'Auto advance'),
            'aitone' => new external_value(PARAM_ALPHA, 'Tone'),
            'prefetchcount' => new external_value(PARAM_INT, 'Prefetch count'),
        ]);
    }
}
