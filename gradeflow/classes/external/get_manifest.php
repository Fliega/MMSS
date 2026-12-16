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
 * Web service: Cohort list of an assignment for the grading workspace.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_gradeflow\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Cohort list of an assignment for the grading workspace.
 *
 * @package    local_gradeflow
 */
class get_manifest extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the assignment'),
        ]);
    }

    /**
     * Run.
     *
     * @param int $cmid Course module id
     * @return array
     */
    public static function execute(int $cmid): array {
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid]);
        $assignment = new \local_gradeflow\assignment($params['cmid']);
        self::validate_context($assignment->context);
        $assignment->require_grader();
        $manifest = $assignment->manifest();
        return $manifest;
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'students' => new external_multiple_structure(new external_single_structure([
                'userid' => new external_value(PARAM_INT, 'Student id'),
                'label' => new external_value(PARAM_TEXT, 'Name or blind participant label'),
                'submitted' => new external_value(PARAM_BOOL, 'Has a submitted submission'),
                'graded' => new external_value(PARAM_BOOL, 'Has a grade'),
            ])),
            'graded' => new external_value(PARAM_INT, 'Number graded'),
            'total' => new external_value(PARAM_INT, 'Number of participants'),
        ]);
    }
}
