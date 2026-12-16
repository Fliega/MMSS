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
 * Hook callbacks of GradeFlow.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_gradeflow;

/**
 * Adds GradeFlow to the course and assignment navigation.
 *
 * @package    local_gradeflow
 */
final class hook_callbacks {
    /**
     * A "GradeFlow" tab in the course secondary navigation and in assignments with grading rights.
     *
     * @param \core\hook\navigation\secondary_extend $hook
     */
    public static function extend_secondary_navigation(\core\hook\navigation\secondary_extend $hook): void {
        global $PAGE;
        if (during_initial_install() || !get_config('local_gradeflow', 'enabled')) {
            return;
        }
        $context = $PAGE->context;
        $url = null;
        if ($context->contextlevel == CONTEXT_COURSE && $context->instanceid != SITEID) {
            if (has_capability('local/gradeflow:grade', $context)) {
                $url = new \moodle_url('/local/gradeflow/index.php', ['courseid' => $context->instanceid]);
            }
        } else if ($context->contextlevel == CONTEXT_MODULE && $PAGE->cm && $PAGE->cm->modname === 'assign') {
            if (has_capability('local/gradeflow:grade', $context) && has_capability('mod/assign:grade', $context)) {
                $url = new \moodle_url('/local/gradeflow/grade.php', ['cmid' => $context->instanceid]);
            }
        }
        if ($url) {
            $hook->get_secondaryview()->add(
                get_string('pluginname', 'local_gradeflow'),
                $url,
                \navigation_node::TYPE_CUSTOM,
                null,
                'local_gradeflow',
                new \pix_icon('i/grades', '')
            );
        }
    }
}
