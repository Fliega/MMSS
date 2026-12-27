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
 * Web service: Send a supportive message to students of a course.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_pulseboard\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Send a supportive message to students of a course.
 *
 * @package    local_pulseboard
 */
class send_nudge extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'userids' => new external_multiple_structure(
                new external_value(PARAM_INT, 'Student id, or the dashboard number for users who only see pseudonyms')
            ),
            'message' => new external_value(PARAM_RAW, 'Message as plain text'),
        ]);
    }

    /**
     * Run.
     *
     * @param int $courseid Course id
     * @param array $userids Students
     * @param string $message Message
     * @return array
     */
    public static function execute(int $courseid, array $userids, string $message): array {
        $params = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid, 'userids' => $userids,
            'message' => $message]);
        $context = \context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('local/pulseboard:intervene', $context);
        if (!get_config('local_pulseboard', 'enabled')) {
            throw new \moodle_exception('error:disabled', 'local_pulseboard');
        }
        if (count($params['userids']) > 200) {
            throw new \invalid_parameter_exception('At most 200 students per call');
        }
        // Sending many emails takes a while, and other pages of the teacher must not wait for it.
        \core\session\manager::write_close();
        return \local_pulseboard\nudge_service::send($params['courseid'], $params['userids'], $params['message']);
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'sent' => new external_multiple_structure(new external_value(PARAM_INT, 'Student as passed in')),
            'skipped' => new external_multiple_structure(new external_value(PARAM_INT, 'Student as passed in')),
        ]);
    }
}
