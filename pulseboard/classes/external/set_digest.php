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
 * Web service: Subscribe to or unsubscribe from the weekly digest of a dashboard.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_pulseboard\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Subscribe to or unsubscribe from the weekly digest of a dashboard.
 *
 * @package    local_pulseboard
 */
class set_digest extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Course, category or system context id'),
            'frequency' => new external_value(PARAM_ALPHA, 'weekly, biweekly, monthly or off'),
        ]);
    }

    /**
     * Run.
     *
     * @param int $contextid Context id
     * @param string $frequency Frequency
     * @return array
     */
    public static function execute(int $contextid, string $frequency): array {
        $params = self::validate_parameters(self::execute_parameters(), ['contextid' => $contextid, 'frequency' => $frequency]);
        $context = \context::instance_by_id($params['contextid']);
        self::validate_context($context);
        if (!in_array($context->contextlevel, [CONTEXT_COURSE, CONTEXT_COURSECAT, CONTEXT_SYSTEM])) {
            throw new \invalid_parameter_exception('Unsupported context');
        }
        \local_pulseboard\digest_service::set($context, $params['frequency']);
        return ['subscribed' => \local_pulseboard\digest_service::is_subscribed($context)];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['subscribed' => new external_value(PARAM_BOOL, 'Subscribed')]);
    }
}
