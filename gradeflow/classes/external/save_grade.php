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
 * Web service: Save a grade, rubric selection and feedback.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link http://fliega.com}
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
 * Save a grade, rubric selection and feedback.
 *
 * @package    local_gradeflow
 */
class save_grade extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the assignment'),
            'userid' => new external_value(PARAM_INT, 'Student id'),
            'grade' => new external_value(PARAM_RAW, 'Direct grade, empty when a rubric is used', VALUE_DEFAULT, ''),
            'levels' => new external_value(PARAM_RAW, 'JSON object criterionid => levelid', VALUE_DEFAULT, '{}'),
            'feedback' => new external_value(PARAM_RAW, 'Feedback as plain text', VALUE_DEFAULT, ''),
            'gradetime' => new external_value(
                PARAM_INT,
                'Value of get_submission. Saving stops when somebody else saved since then. -1 saves in any case',
                VALUE_DEFAULT,
                -1
            ),
            'wholeteam' => new external_value(PARAM_BOOL, 'Save for all members of the team', VALUE_DEFAULT, false),
            'members' => new external_multiple_structure(
                new external_value(PARAM_INT, 'Student id'),
                'With wholeteam: the members the grader has seen. Nothing is saved when the team is another one by now',
                VALUE_DEFAULT,
                []
            ),
            'replace' => new external_multiple_structure(
                new external_single_structure([
                    'userid' => new external_value(PARAM_INT, 'Student id'),
                    'token' => new external_value(PARAM_ALPHANUM, 'Token of the conflict'),
                ]),
                'With wholeteam: conflicts of an earlier answer that the grader agreed to replace',
                VALUE_DEFAULT,
                []
            ),
        ]);
    }

    /**
     * Run.
     *
     * @param int $cmid Course module id
     * @param int $userid Student id
     * @param string $grade Direct grade
     * @param string $levels Rubric selection
     * @param string $feedback Feedback
     * @param int $gradetime When the grade was last saved, as the grader knows it
     * @param bool $wholeteam Save for all members of the team
     * @param array $members Members the grader has seen
     * @param array $replace Conflicts the grader agreed to replace
     * @return array
     */
    public static function execute(
        int $cmid,
        int $userid,
        string $grade,
        string $levels,
        string $feedback,
        int $gradetime = -1,
        bool $wholeteam = false,
        array $members = [],
        array $replace = []
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'userid' => $userid,
            'grade' => $grade, 'levels' => $levels, 'feedback' => $feedback, 'gradetime' => $gradetime,
            'wholeteam' => $wholeteam, 'members' => $members, 'replace' => $replace]);
        $assignment = new \local_gradeflow\assignment($params['cmid']);
        self::validate_context($assignment->context);
        $assignment->require_grader();
        $assignment->require_participant($params['userid']);
        $levels = json_decode($params['levels'], true);
        if (!is_array($levels)) {
            throw new \invalid_parameter_exception('levels must be a JSON object');
        }
        $levels = array_map('intval', $levels);
        // Same rule as in the form: a decimal comma is fine in every language.
        $grade = str_replace(',', '.', trim($params['grade']));
        if ($grade !== '' && !is_numeric($grade)) {
            throw new \invalid_parameter_exception('grade must be a number');
        }
        $grade = $grade === '' ? null : (float)$grade;
        $result = \local_gradeflow\grading_service::save(
            $assignment,
            $params['userid'],
            $grade,
            $levels,
            $params['feedback'],
            $params['gradetime'] >= 0 ? $params['gradetime'] : null,
            $params['wholeteam'] ? ['members' => $params['members'],
                'replace' => array_column($params['replace'], 'token', 'userid')] : null
        );
        $manifest = $assignment->manifest();
        $team = \local_gradeflow\local\teammates::find($assignment, $params['userid']);
        return $result + ['gradedcount' => $manifest['graded'], 'total' => $manifest['total']]
            + ($team ? ['team' => $team->export()] : []);
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'grade' => new external_value(PARAM_FLOAT, 'Saved grade', VALUE_DEFAULT, null, NULL_ALLOWED),
            'graded' => new external_value(PARAM_BOOL, 'Whether a grade is now set'),
            'gradetime' => new external_value(PARAM_INT, 'When grade and feedback were saved'),
            'gradedcount' => new external_value(PARAM_INT, 'Graded participants'),
            'total' => new external_value(PARAM_INT, 'Participants'),
            'refused' => new external_value(
                PARAM_ALPHA,
                'Empty when saved. "changed": the team is another one by now. "different": see conflicts. Nothing is saved then'
            ),
            'conflicts' => new external_multiple_structure(new external_single_structure([
                'userid' => new external_value(PARAM_INT, 'Student id'),
                'label' => new external_value(PARAM_RAW, 'Name or blind participant label'),
                'grade' => new external_value(PARAM_RAW, 'Current grade as text'),
                'token' => new external_value(PARAM_ALPHANUM, 'Send it back in replace to replace this grade'),
            ]), 'Members with a different grade or feedback'),
            'team' => get_submission::team_structure(),
        ]);
    }
}
