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

namespace local_gradeflow;

/**
 * Reacts to suite and core events.
 *
 * @package    local_gradeflow
 */
final class observer {
    /**
     * When CourseForge creates assignments with rubrics, seed the course comment bank with the
     * rubric level descriptors so graders have course specific snippets from the first submission.
     *
     * @param \core\event\base $event \local_courseforge\event\blueprint_forged
     */
    public static function blueprint_forged(\core\event\base $event): void {
        if (!get_config('local_gradeflow', 'enabled') || !get_config('local_gradeflow', 'seedfromcourseforge')) {
            return;
        }
        $cmids = array_map('intval', (array)($event->other['assigncmids'] ?? []));
        if ($cmids && $event->courseid) {
            comment_bank::seed_from_rubrics((int)$event->courseid, $cmids);
        }
    }

    /**
     * Remove notes of a deleted activity.
     *
     * @param \core\event\course_module_deleted $event
     */
    public static function course_module_deleted(\core\event\course_module_deleted $event): void {
        global $DB;
        $DB->delete_records('local_gradeflow_annotations', ['cmid' => $event->objectid]);
    }

    /**
     * Remove notes of the activities that were deleted together with the content of their course.
     *
     * @param \core\event\course_content_deleted $event
     */
    public static function course_content_deleted(\core\event\course_content_deleted $event): void {
        global $DB;
        $DB->delete_records_select('local_gradeflow_annotations', 'cmid NOT IN (SELECT id FROM {course_modules})');
    }

    /**
     * Remove course snippets of a deleted course. Notes go with the content of the course.
     *
     * @param \core\event\course_deleted $event
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        global $DB;
        $DB->delete_records('local_gradeflow_comments', ['courseid' => $event->objectid, 'scope' => 'course']);
    }

    /**
     * Remove the notes of a course whose submissions were deleted by a reset.
     *
     * @param \core\event\course_reset_ended $event
     */
    public static function course_reset(\core\event\course_reset_ended $event): void {
        global $DB;
        if (empty($event->other['reset_options']['reset_assign_submissions'])) {
            return;
        }
        $DB->delete_records_select(
            'local_gradeflow_annotations',
            "cmid IN (SELECT cm.id FROM {course_modules} cm JOIN {modules} m ON m.id = cm.module
                       WHERE m.name = 'assign' AND cm.course = ?)",
            [$event->courseid]
        );
    }

    /**
     * Remove the data of a deleted user. Shared snippets stay and lose their author.
     *
     * @param \core\event\user_deleted $event
     */
    public static function user_deleted(\core\event\user_deleted $event): void {
        global $DB;
        $userid = (int)$event->objectid;
        $DB->delete_records('local_gradeflow_prefs', ['userid' => $userid]);
        $DB->delete_records('local_gradeflow_comments', ['userid' => $userid, 'scope' => 'personal']);
        $DB->set_field('local_gradeflow_comments', 'userid', 0, ['userid' => $userid]);
        $DB->delete_records('local_gradeflow_annotations', ['userid' => $userid]);
        $DB->set_field('local_gradeflow_annotations', 'graderid', 0, ['graderid' => $userid]);
    }
}
