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
 * Web service: Add a snippet to the comment bank.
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
 * Add a snippet to the comment bank.
 *
 * @package    local_gradeflow
 */
class save_comment extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the assignment'),
            'text' => new external_value(PARAM_TEXT, 'Snippet text'),
            'scope' => new external_value(PARAM_ALPHA, 'personal, course or site', VALUE_DEFAULT, 'personal'),
            'hint' => new external_value(PARAM_TEXT, 'Criterion hint', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Run.
     *
     * @param int $cmid Course module id
     * @param string $text Snippet text
     * @param string $scope Scope
     * @param string $hint Criterion hint
     * @return array
     */
    public static function execute(int $cmid, string $text, string $scope, string $hint): array {
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'text' => $text, 'scope' => $scope,
            'hint' => $hint]);
        $assignment = new \local_gradeflow\assignment($params['cmid']);
        self::validate_context($assignment->context);
        $assignment->require_grader();
        $id = \local_gradeflow\comment_bank::create(
            (int)$assignment->course->id,
            $params['text'],
            $params['scope'],
            $params['hint']
        );
        return ['id' => $id];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['id' => new external_value(PARAM_INT, 'Snippet id')]);
    }
}
