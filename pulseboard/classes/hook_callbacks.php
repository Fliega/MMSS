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
 * Hook callbacks of PulseBoard.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_pulseboard;

/**
 * Adds PulseBoard to the course and category navigation.
 *
 * @package    local_pulseboard
 */
final class hook_callbacks {
    /**
     * A "PulseBoard" tab in the secondary navigation of courses and categories.
     *
     * @param \core\hook\navigation\secondary_extend $hook
     */
    public static function extend_secondary_navigation(\core\hook\navigation\secondary_extend $hook): void {
        global $PAGE;
        if (during_initial_install() || !get_config('local_pulseboard', 'enabled')) {
            return;
        }
        $context = $PAGE->context;
        if ($context->contextlevel == CONTEXT_COURSECAT) {
            // Category pages get the faculty dashboard of that category.
            if (!has_capability('local/pulseboard:viewdepartment', $context)) {
                return;
            }
            $url = new \moodle_url('/local/pulseboard/index.php', ['categoryid' => $context->instanceid]);
        } else if ($context->contextlevel == CONTEXT_COURSE && $context->instanceid != SITEID) {
            if (!has_capability('local/pulseboard:viewcourse', $context)) {
                return;
            }
            $url = new \moodle_url('/local/pulseboard/index.php', ['courseid' => $context->instanceid]);
        } else {
            return;
        }
        $hook->get_secondaryview()->add(
            get_string('pluginname', 'local_pulseboard'),
            $url,
            \navigation_node::TYPE_CUSTOM,
            null,
            'local_pulseboard',
            new \pix_icon('i/report', '')
        );
    }
}
