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
 * Web service: Submission, current grade, rubric state and notes of one student.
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
 * Submission, current grade, rubric state and notes of one student.
 *
 * @package    local_gradeflow
 */
class get_submission extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the assignment'),
            'userid' => new external_value(PARAM_INT, 'Student id'),
        ]);
    }

    /**
     * Run.
     *
     * @param int $cmid Course module id
     * @param int $userid Student id
     * @return array
     */
    public static function execute(int $cmid, int $userid): array {
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'userid' => $userid]);
        $assignment = new \local_gradeflow\assignment($params['cmid']);
        self::validate_context($assignment->context);
        $assignment->require_grader();
        if (!array_filter($assignment->manifest()['students'], fn($s) => $s['userid'] === $params['userid'])) {
            throw new \moodle_exception('error:notparticipant', 'local_gradeflow');
        }
        return $assignment->submission($params['userid']);
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'userid' => new external_value(PARAM_INT, 'Student id'),
            'label' => new external_value(PARAM_TEXT, 'Name or blind participant label'),
            'status' => new external_value(PARAM_ALPHA, 'Submission status'),
            'submitted' => new external_value(PARAM_BOOL, 'Submitted for grading'),
            'timemodified' => new external_value(PARAM_INT, 'Last change of the submission'),
            'files' => new external_multiple_structure(new external_single_structure([
                'name' => new external_value(PARAM_TEXT, 'Display name'),
                'url' => new external_value(PARAM_URL, 'File URL'),
                'mimetype' => new external_value(PARAM_RAW, 'Mime type'),
                'ispdf' => new external_value(PARAM_BOOL, 'PDF'),
                'isimage' => new external_value(PARAM_BOOL, 'Image'),
                'size' => new external_value(PARAM_TEXT, 'Size'),
            ])),
            'onlinetext' => new external_value(PARAM_RAW, 'Formatted online text'),
            'grade' => new external_value(PARAM_FLOAT, 'Current grade', VALUE_DEFAULT, null, NULL_ALLOWED),
            'feedback' => new external_value(PARAM_RAW, 'Current feedback as text'),
            'gradetime' => new external_value(PARAM_INT, 'When grade or feedback were last saved, 0 for never'),
            'criteria' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Criterion id'),
                'description' => new external_value(PARAM_RAW, 'Formatted description'),
                'bloom' => new external_value(PARAM_ALPHA, 'Bloom level', VALUE_OPTIONAL),
                'maxscore' => new external_value(PARAM_FLOAT, 'Maximum points'),
                'levels' => new external_multiple_structure(new external_single_structure([
                    'id' => new external_value(PARAM_INT, 'Level id'),
                    'definition' => new external_value(PARAM_RAW, 'Formatted definition'),
                    'score' => new external_value(PARAM_FLOAT, 'Points'),
                    'selected' => new external_value(PARAM_BOOL, 'Currently selected'),
                ])),
            ])),
            'notes' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Note id'),
                'page' => new external_value(PARAM_INT, 'Page'),
                'type' => new external_value(PARAM_ALPHA, 'Type'),
                'text' => new external_value(PARAM_RAW, 'Text'),
            ])),
        ]);
    }
}
