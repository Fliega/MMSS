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
 * Shared helpers for the CourseForge web services.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge\external;

use local_courseforge\blueprint_manager;
use local_courseforge\output\canvas;

/**
 * Loads blueprints with the right checks and renders the canvas context.
 *
 * @package    local_courseforge
 */
final class helper {
    /**
     * Load a blueprint, validate the context and check a capability.
     *
     * @param int $blueprintid
     * @param string $capability
     * @return \stdClass
     */
    public static function load(int $blueprintid, string $capability): \stdClass {
        $record = blueprint_manager::get($blueprintid);
        $context = \context_course::instance($record->courseid);
        \core_external\external_api::validate_context($context);
        if (!get_config('local_courseforge', 'enabled')) {
            throw new \moodle_exception('error:disabled', 'local_courseforge');
        }
        require_capability($capability, $context);
        return $record;
    }

    /**
     * Canvas context as JSON for the JavaScript.
     *
     * @param \stdClass $record
     * @return string
     */
    public static function canvas_json(\stdClass $record): string {
        global $PAGE;
        $context = \context_course::instance($record->courseid);
        $output = $PAGE->get_renderer('core');
        $canvas = new canvas($record, has_capability('local/courseforge:use', $context));
        return json_encode($canvas->export_for_template($output), JSON_UNESCAPED_UNICODE);
    }
}
