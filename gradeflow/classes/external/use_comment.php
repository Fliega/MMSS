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
 * Web service: Count the use of a comment bank snippet.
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
 * Count the use of a comment bank snippet.
 *
 * @package    local_gradeflow
 */
class use_comment extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the assignment'),
            'id' => new external_value(PARAM_INT, 'Snippet id'),
        ]);
    }

    /**
     * Run.
     *
     * @param int $cmid Course module id
     * @param int $id Snippet id
     * @return array
     */
    public static function execute(int $cmid, int $id): array {
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'id' => $id]);
        $assignment = new \local_gradeflow\assignment($params['cmid']);
        self::validate_context($assignment->context);
        $assignment->require_grader();
        global $USER;
        $visible = array_column(\local_gradeflow\comment_bank::list((int)$USER->id, (int)$assignment->course->id, '', 1000), 'id');
        if (in_array($params['id'], $visible, true)) {
            \local_gradeflow\comment_bank::used($params['id']);
        }
        return ['counted' => in_array($params['id'], $visible, true)];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['counted' => new external_value(PARAM_BOOL, 'Counted')]);
    }
}
