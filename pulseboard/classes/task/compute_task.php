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
 * Scheduled task: mastery and early-warning scores.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_pulseboard\task;

use local_pulseboard\dashboard;
use local_pulseboard\mastery_service;
use local_pulseboard\risk_scorer;

/**
 * Rebuilds Bloom mastery and early-warning scores of courses with recent activity, and tells
 * teachers about students who moved into the high band.
 *
 * @package    local_pulseboard
 */
class compute_task extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task_compute', 'local_pulseboard');
    }

    /**
     * Run.
     */
    public function execute() {
        global $DB;
        if (!get_config('local_pulseboard', 'enabled')) {
            mtrace('PulseBoard is disabled.');
            return;
        }
        $start = microtime(true);
        $since = time() - 30 * DAYSECS;
        // Only courses that are visible, have started and had activity recently; old courses keep their last scores.
        $courseids = $DB->get_fieldset_sql("SELECT DISTINCT d.courseid
                                              FROM {local_pulseboard_daily} d
                                              JOIN {course} c ON c.id = d.courseid AND c.visible = 1 AND c.startdate <= ?
                                             WHERE d.daystart >= ?", [time(), $since]);
        $students = 0;
        $alerts = 0;
        foreach ($courseids as $courseid) {
            $courseid = (int)$courseid;
            try {
                mastery_service::rebuild_course($courseid);
                $result = risk_scorer::compute_course($courseid);
                $students += $result['students'];
                if ($result['newlyhigh'] && get_config('local_pulseboard', 'riskalerts')) {
                    $alerts += self::alert($courseid, $result['newlyhigh']);
                }
                \cache::make('local_pulseboard', 'course_heatmaps')->delete($courseid);
            } catch (\Throwable $e) {
                mtrace("Course $courseid failed: " . $e->getMessage());
                if ($DB->is_transaction_started()) {
                    // An open transaction would stop all courses that follow.
                    $DB->force_transaction_rollback();
                }
            }
        }
        \cache::make('local_pulseboard', 'department_rollups')->purge();
        mtrace(sprintf(
            'Scored %d students in %d courses, %d alerts, in %.1f s.',
            $students,
            count($courseids),
            $alerts,
            microtime(true) - $start
        ));
    }

    /**
     * Notify teachers who can see the watchlist. Each message counts only the students its recipient may see,
     * and a teacher who may see none of them gets no message.
     *
     * @param int $courseid
     * @param int[] $userids Students newly in the high band.
     * @return int Messages sent.
     */
    private static function alert(int $courseid, array $userids): int {
        $context = \context_course::instance($courseid);
        $course = get_course($courseid);
        $url = new \moodle_url('/local/pulseboard/index.php', ['courseid' => $courseid]);
        $sent = 0;
        foreach (get_enrolled_users($context, 'local/pulseboard:viewwatchlist', 0, 'u.*', null, 0, 0, true) as $teacher) {
            $count = count(dashboard::visible_high_students($context, $userids, (int)$teacher->id));
            if (!$count) {
                continue;
            }
            // Everybody reads the alert in the own language, not in the one of the scheduled task.
            $before = force_current_language($teacher->lang);
            try {
                $name = format_string($course->fullname, true, ['context' => $context, 'escape' => false]);
                $message = new \core\message\message();
                $message->component = 'local_pulseboard';
                $message->name = 'riskalert';
                $message->userfrom = \core_user::get_noreply_user();
                $message->userto = $teacher;
                $message->subject = get_string('riskalert_subject', 'local_pulseboard', $name);
                $message->fullmessage = get_string('riskalert_body', 'local_pulseboard', ['count' => $count, 'course' => $name])
                    . "\n\n" . $url->out(false);
                $message->fullmessageformat = FORMAT_PLAIN;
                $message->fullmessagehtml = text_to_html(s($message->fullmessage), false, false, true);
                $message->smallmessage = $message->subject;
                $message->notification = 1;
                $message->courseid = $courseid;
                $message->contexturl = $url->out(false);
                $message->contexturlname = get_string('pluginname', 'local_pulseboard');
            } finally {
                force_current_language($before);
            }
            $sent += message_send($message) ? 1 : 0;
        }
        return $sent;
    }
}
