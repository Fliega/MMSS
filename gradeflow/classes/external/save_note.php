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
 * Web service: Add a page anchored note to a submission.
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
 * Add a page anchored note to a submission.
 *
 * @package    local_gradeflow
 */
class save_note extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the assignment'),
            'userid' => new external_value(PARAM_INT, 'Student id'),
            'page' => new external_value(PARAM_INT, 'Page, 0 for the whole submission', VALUE_DEFAULT, 0),
            'type' => new external_value(PARAM_ALPHA, 'note, praise or issue', VALUE_DEFAULT, 'note'),
            'text' => new external_value(PARAM_TEXT, 'Note text'),
        ]);
    }

    /**
     * Run.
     *
     * @param int $cmid Course module id
     * @param int $userid Student id
     * @param int $page Page
     * @param string $type Type
     * @param string $text Note text
     * @return array
     */
    public static function execute(int $cmid, int $userid, int $page, string $type, string $text): array {
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'userid' => $userid,
            'page' => $page, 'type' => $type, 'text' => $text]);
        $assignment = new \local_gradeflow\assignment($params['cmid']);
        self::validate_context($assignment->context);
        $assignment->require_grader();
        if (!array_filter($assignment->manifest()['students'], fn($s) => $s['userid'] === $params['userid'])) {
            throw new \moodle_exception('error:notparticipant', 'local_gradeflow');
        }
        $id = \local_gradeflow\annotation_manager::create(
            $assignment,
            $params['userid'],
            $params['page'],
            $params['type'],
            $params['text']
        );
        return ['id' => $id, 'notes' => \local_gradeflow\annotation_manager::list((int)$assignment->cm->id, $params['userid'])];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Note id'),
            'notes' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Note id'),
                'page' => new external_value(PARAM_INT, 'Page'),
                'type' => new external_value(PARAM_ALPHA, 'Type'),
                'text' => new external_value(PARAM_TEXT, 'Text'),
            ])),
        ]);
    }
}
