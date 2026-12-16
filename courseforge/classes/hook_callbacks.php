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
 * Hook callbacks of CourseForge.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge;

/**
 * Adds CourseForge to the course navigation.
 *
 * @package    local_courseforge
 */
final class hook_callbacks {
    /**
     * Add a "CourseForge" tab to the course secondary navigation.
     *
     * @param \core\hook\navigation\secondary_extend $hook
     */
    public static function extend_secondary_navigation(\core\hook\navigation\secondary_extend $hook): void {
        global $PAGE;
        if (!get_config('local_courseforge', 'enabled') || during_initial_install()) {
            return;
        }
        $context = $PAGE->context;
        if ($context->contextlevel != CONTEXT_COURSE || $context->instanceid == SITEID) {
            return;
        }
        if (!has_capability('local/courseforge:use', $context)) {
            return;
        }
        $view = $hook->get_secondaryview();
        $url = new \moodle_url('/local/courseforge/studio.php', ['courseid' => $context->instanceid]);
        $view->add(
            get_string('pluginname', 'local_courseforge'),
            $url,
            \navigation_node::TYPE_CUSTOM,
            null,
            'local_courseforge',
            new \pix_icon('i/course', '')
        );
    }
}
