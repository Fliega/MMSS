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
 * Creates course sections from a blueprint.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge\builders;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/course/lib.php');

/**
 * Appends sections to a course through the core course API.
 *
 * @package    local_courseforge
 */
final class section_builder {
    /**
     * Append a section at the end of the course.
     *
     * @param \stdClass $course
     * @param string $title
     * @param string $summary Clean HTML.
     * @return \stdClass Section record with id and section number.
     */
    public static function create(\stdClass $course, string $title, string $summary): \stdClass {
        $section = course_create_section($course, 0);
        course_update_section($course, $section, [
            'name' => $title,
            'summary' => $summary,
            'summaryformat' => FORMAT_HTML,
        ]);
        $section->name = $title;
        return $section;
    }
}
