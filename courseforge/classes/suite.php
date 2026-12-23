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
 * Runtime awareness of the other Modular Studio Suite plugins.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge;

/**
 * Detects the sibling plugins of the Moodle Modular Studio Suite (MMSS) at runtime.
 *
 * The suite has three plugins that each work on their own: CourseForge (design and build),
 * GradeFlow (grade and give feedback) and PulseBoard (measure and intervene). There is no
 * version.php dependency between them. This class finds the others through core_component
 * and the plugin configuration, and builds the links and the suite panel shown on every
 * main page and on the settings page.
 *
 * @package    local_courseforge
 */
final class suite {
    /** @var string Project page of the suite. */
    public const PROJECTURL = 'https://github.com/Fliega/mmss';

    /** @var string[] Short names of the suite members, in lifecycle order. */
    public const MEMBERS = ['courseforge', 'gradeflow', 'pulseboard'];

    /**
     * Whether a suite member is installed (code present and installed in the database).
     *
     * @param string $name Short name such as 'gradeflow'.
     * @return bool
     */
    public static function is_installed(string $name): bool {
        if (!in_array($name, self::MEMBERS, true)) {
            return false;
        }
        return \core_component::get_plugin_directory('local', $name) !== null
            && get_config('local_' . $name, 'version') !== false;
    }

    /**
     * Whether a suite member is installed and switched on.
     *
     * @param string $name Short name such as 'gradeflow'.
     * @return bool
     */
    public static function is_available(string $name): bool {
        return self::is_installed($name) && (bool)get_config('local_' . $name, 'enabled');
    }

    /**
     * Main entry point of a suite member for the given context, if any.
     *
     * @param string $name Short name.
     * @param \context $context Context the user is working in.
     * @return \moodle_url|null
     */
    public static function entry_url(string $name, \context $context): ?\moodle_url {
        $coursecontext = $context->get_course_context(false);
        switch ($name) {
            case 'courseforge':
                if ($coursecontext && $coursecontext->instanceid != SITEID) {
                    return new \moodle_url('/local/courseforge/studio.php', ['courseid' => $coursecontext->instanceid]);
                }
                return new \moodle_url('/local/courseforge/admin.php');
            case 'gradeflow':
                if ($context->contextlevel == CONTEXT_MODULE) {
                    $cm = get_coursemodule_from_id('', $context->instanceid, 0, false, IGNORE_MISSING);
                    if ($cm && $cm->modname === 'assign') {
                        return new \moodle_url('/local/gradeflow/grade.php', ['cmid' => $cm->id]);
                    }
                }
                if ($coursecontext && $coursecontext->instanceid != SITEID) {
                    return new \moodle_url('/local/gradeflow/index.php', ['courseid' => $coursecontext->instanceid]);
                }
                return null;
            case 'pulseboard':
                if ($coursecontext && $coursecontext->instanceid != SITEID) {
                    return new \moodle_url('/local/pulseboard/index.php', ['courseid' => $coursecontext->instanceid]);
                }
                if ($context->contextlevel == CONTEXT_COURSECAT) {
                    return new \moodle_url('/local/pulseboard/index.php', ['categoryid' => $context->instanceid]);
                }
                return new \moodle_url('/local/pulseboard/index.php');
        }
        return null;
    }

    /**
     * Whether the current user may open the page entry_url() leads to.
     *
     * @param string $name Short name of an available suite member.
     * @param \context $context Context the user is working in.
     * @return bool
     */
    public static function can_open(string $name, \context $context): bool {
        $coursecontext = $context->get_course_context(false);
        if ($coursecontext && $coursecontext->instanceid == SITEID) {
            $coursecontext = null;
        }
        switch ($name) {
            case 'courseforge':
                return $coursecontext ? has_capability('local/courseforge:use', $coursecontext)
                    : has_capability('local/courseforge:govern', \context_system::instance());
            case 'gradeflow':
                if ($context->contextlevel == CONTEXT_MODULE) {
                    $cm = get_coursemodule_from_id('', $context->instanceid, 0, false, IGNORE_MISSING);
                    if ($cm && $cm->modname === 'assign') {
                        return has_all_capabilities(['mod/assign:grade', 'local/gradeflow:grade'], $context);
                    }
                }
                return $coursecontext && has_capability('local/gradeflow:grade', $coursecontext);
            case 'pulseboard':
                if ($coursecontext) {
                    return has_capability('local/pulseboard:viewcourse', $coursecontext);
                }
                return $context->contextlevel == CONTEXT_COURSECAT
                    ? has_capability('local/pulseboard:viewdepartment', $context)
                    : has_capability('local/pulseboard:viewsite', \context_system::instance());
        }
        return false;
    }

    /**
     * Template context describing all suite members.
     *
     * @param \context $context Context the links are built for.
     * @return array
     */
    public static function export_members(\context $context): array {
        $self = substr(__NAMESPACE__, strlen('local_'));
        $members = [];
        foreach (self::MEMBERS as $index => $name) {
            $installed = self::is_installed($name);
            $available = $installed && self::is_available($name);
            $url = $available && self::can_open($name, $context) ? self::entry_url($name, $context) : null;
            $members[] = [
                'name' => get_string('suite_name_' . $name, 'local_' . $self),
                'step' => $index + 1,
                'role' => get_string('suite_role_' . $name, 'local_' . $self),
                'description' => get_string('suite_desc_' . $name, 'local_' . $self),
                'component' => 'local_' . $name,
                'isself' => $name === $self,
                'installed' => $installed,
                'available' => $available,
                'disabled' => $installed && !$available,
                'url' => $url ? $url->out(false) : null,
            ];
        }
        return $members;
    }

    /**
     * Render the suite panel.
     *
     * @param \context $context Context the links are built for.
     * @param bool $compact Compact footer variant.
     * @return string HTML
     */
    public static function render_panel(\context $context, bool $compact = false): string {
        global $OUTPUT;
        $self = substr(__NAMESPACE__, strlen('local_'));
        $members = self::export_members($context);
        $missing = count(array_filter($members, fn($m) => !$m['installed']));
        return $OUTPUT->render_from_template('local_' . $self . '/suite_panel', [
            'compact' => $compact,
            'members' => $members,
            'hasmissing' => $missing > 0,
            'projecturl' => self::PROJECTURL,
        ]);
    }
}
