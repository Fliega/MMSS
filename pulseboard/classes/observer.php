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
 * Event observers of PulseBoard.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_pulseboard;

use local_pulseboard\event\mastery_updated;

/**
 * Feeds mastery from suite and core events and removes data with its course, activity or user.
 * Observers stay light: quiz attempts are processed by an ad hoc task.
 *
 * @package    local_pulseboard
 */
final class observer {
    /**
     * GradeFlow suite contract: per-criterion scores with Bloom levels. Scores of an assignment with blind
     * marking are ignored; the rebuild of the course picks them up once the identities are revealed.
     *
     * @param \core\event\base $event \local_gradeflow\event\rubric_graded
     */
    public static function rubric_graded(\core\event\base $event): void {
        if (!get_config('local_pulseboard', 'enabled') || empty($event->relateduserid)) {
            return;
        }
        if ($event->anonymous || mastery_service::is_blind_assignment((int)$event->contextinstanceid)) {
            return;
        }
        $rows = mastery_service::from_criterion_scores(
            (int)$event->courseid,
            (int)$event->contextinstanceid,
            (int)$event->relateduserid,
            (array)($event->other['criterion_scores'] ?? [])
        );
        if ($rows) {
            \cache::make('local_pulseboard', 'course_heatmaps')->delete((int)$event->courseid);
            mastery_updated::fire($event->get_context(), null, ['source' => 'rubric', 'rows' => $rows]);
        }
    }

    /**
     * CourseForge suite contract: new Bloom-tagged content changes the coverage of the course.
     *
     * @param \core\event\base $event \local_courseforge\event\blueprint_forged
     */
    public static function blueprint_forged(\core\event\base $event): void {
        if ($event->courseid) {
            \cache::make('local_pulseboard', 'course_heatmaps')->delete((int)$event->courseid);
        }
    }

    /**
     * Queue mastery for a submitted quiz attempt.
     *
     * @param \mod_quiz\event\attempt_submitted $event
     */
    public static function quiz_attempt_submitted(\mod_quiz\event\attempt_submitted $event): void {
        if (!get_config('local_pulseboard', 'enabled')) {
            return;
        }
        $task = new task\quiz_mastery_task();
        $task->set_custom_data(['attemptid' => (int)$event->objectid]);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * Remove the data of a deleted course.
     *
     * @param \core\event\course_deleted $event
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        global $DB;
        $courseid = (int)$event->objectid;
        foreach (['daily', 'mastery', 'risk', 'nudges'] as $table) {
            $DB->delete_records('local_pulseboard_' . $table, ['courseid' => $courseid]);
        }
        $DB->delete_records('local_pulseboard_digests', ['contextid' => $event->contextid]);
    }

    /**
     * Remove mastery of a deleted activity.
     *
     * @param \core\event\course_module_deleted $event
     */
    public static function course_module_deleted(\core\event\course_module_deleted $event): void {
        global $DB;
        $DB->delete_records('local_pulseboard_mastery', ['cmid' => $event->objectid]);
    }

    /**
     * Remove the data of people who were unenrolled by a course reset.
     *
     * @param \core\event\course_reset_ended $event
     */
    public static function course_reset(\core\event\course_reset_ended $event): void {
        global $DB;
        $courseid = (int)$event->courseid;
        foreach (['daily', 'mastery', 'risk', 'nudges'] as $table) {
            $DB->delete_records_select(
                'local_pulseboard_' . $table,
                'courseid = ? AND userid NOT IN (SELECT ue.userid FROM {user_enrolments} ue
                                                   JOIN {enrol} e ON e.id = ue.enrolid WHERE e.courseid = ?)',
                [$courseid, $courseid]
            );
        }
        \cache::make('local_pulseboard', 'course_heatmaps')->delete($courseid);
    }

    /**
     * Remove the data of a deleted user.
     *
     * @param \core\event\user_deleted $event
     */
    public static function user_deleted(\core\event\user_deleted $event): void {
        global $DB;
        $userid = (int)$event->objectid;
        foreach (['daily', 'mastery', 'risk', 'nudges', 'digests'] as $table) {
            $DB->delete_records('local_pulseboard_' . $table, ['userid' => $userid]);
        }
        $DB->set_field('local_pulseboard_nudges', 'senderid', 0, ['senderid' => $userid]);
    }
}
