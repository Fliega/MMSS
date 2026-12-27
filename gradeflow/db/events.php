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
 * Event observers of GradeFlow.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    // Present only when CourseForge is installed; core ignores observers of unknown events.
    [
        'eventname' => '\local_courseforge\event\blueprint_forged',
        'callback' => [\local_gradeflow\observer::class, 'blueprint_forged'],
    ],
    [
        'eventname' => '\core\event\course_module_deleted',
        'callback' => [\local_gradeflow\observer::class, 'course_module_deleted'],
    ],
    // Core deletes the activities of a course without an event for each of them.
    [
        'eventname' => '\core\event\course_content_deleted',
        'callback' => [\local_gradeflow\observer::class, 'course_content_deleted'],
    ],
    [
        'eventname' => '\core\event\course_deleted',
        'callback' => [\local_gradeflow\observer::class, 'course_deleted'],
    ],
    [
        'eventname' => '\core\event\course_reset_ended',
        'callback' => [\local_gradeflow\observer::class, 'course_reset'],
    ],
    [
        'eventname' => '\core\event\user_deleted',
        'callback' => [\local_gradeflow\observer::class, 'user_deleted'],
    ],
];
