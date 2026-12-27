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
 * Web service: Draft feedback from the rubric selection with the Moodle AI subsystem.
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
 * Draft feedback from the rubric selection with the Moodle AI subsystem.
 *
 * @package    local_gradeflow
 */
class draft_feedback extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the assignment'),
            'userid' => new external_value(PARAM_INT, 'Student id'),
            'levels' => new external_value(PARAM_RAW, 'JSON object criterionid => levelid', VALUE_DEFAULT, '{}'),
            'notes' => new external_value(PARAM_RAW, 'Grader notes', VALUE_DEFAULT, ''),
            'snippets' => new external_value(PARAM_RAW, 'JSON list of chosen snippet texts', VALUE_DEFAULT, '[]'),
        ]);
    }

    /**
     * Run.
     *
     * @param int $cmid Course module id
     * @param int $userid Student id
     * @param string $levels Rubric selection
     * @param string $notes Notes
     * @param string $snippets Snippets
     * @return array
     */
    public static function execute(int $cmid, int $userid, string $levels, string $notes, string $snippets): array {
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'userid' => $userid,
            'levels' => $levels, 'notes' => $notes, 'snippets' => $snippets]);
        $assignment = new \local_gradeflow\assignment($params['cmid']);
        self::validate_context($assignment->context);
        $assignment->require_grader();
        if (!array_filter($assignment->manifest()['students'], fn($s) => $s['userid'] === $params['userid'])) {
            throw new \moodle_exception('error:notparticipant', 'local_gradeflow');
        }
        $levels = json_decode($params['levels'], true);
        $snippets = json_decode($params['snippets'], true);
        if (!is_array($levels) || !is_array($snippets)) {
            throw new \invalid_parameter_exception('levels and snippets must be JSON');
        }
        // The model can take minutes. Other pages of this person must not wait for it.
        \core\session\manager::write_close();
        $snippets = array_slice(array_values(array_filter($snippets, 'is_string')), 0, 20);
        $text = \local_gradeflow\ai_feedback_drafter::draft(
            $assignment,
            $params['userid'],
            array_map('intval', $levels),
            $params['notes'],
            $snippets
        );
        return ['text' => $text];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['text' => new external_value(PARAM_RAW, 'Draft feedback')]);
    }
}
