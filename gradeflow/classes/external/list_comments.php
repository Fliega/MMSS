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
 * Web service: Comment bank snippets for the grader, most used first.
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
 * Comment bank snippets for the grader, most used first.
 *
 * @package    local_gradeflow
 */
class list_comments extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the assignment'),
            'query' => new external_value(PARAM_TEXT, 'Search text', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Run.
     *
     * @param int $cmid Course module id
     * @param string $query Search text
     * @return array
     */
    public static function execute(int $cmid, string $query): array {
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'query' => $query]);
        $assignment = new \local_gradeflow\assignment($params['cmid']);
        self::validate_context($assignment->context);
        $assignment->require_grader();
        global $USER;
        return ['comments' => \local_gradeflow\comment_bank::list((int)$USER->id, (int)$assignment->course->id, $params['query'])];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'comments' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Snippet id'),
                'text' => new external_value(PARAM_TEXT, 'Text'),
                'scope' => new external_value(PARAM_ALPHA, 'Scope'),
                'hint' => new external_value(PARAM_TEXT, 'Criterion hint'),
                'usage' => new external_value(PARAM_INT, 'Times used'),
                'own' => new external_value(PARAM_BOOL, 'Created by the current user'),
                'source' => new external_value(PARAM_ALPHA, 'manual or courseforge'),
            ])),
        ]);
    }
}
