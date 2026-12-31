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
 * Supportive messages from teachers to students.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_pulseboard;

use local_pulseboard\event\nudge_sent;

/**
 * Sends nudges through the Moodle messaging API. A student gets at most one nudge per course within
 * the cool-down period, whoever sends it, so a busy watchlist cannot flood a student's inbox.
 *
 * @package    local_pulseboard
 */
final class nudge_service {
    /**
     * Send a nudge to students of a course.
     *
     * @param int $courseid
     * @param int[] $userids Student ids. A sender who only sees pseudonyms passes the numbers of the dashboard,
     *     see dashboard::student_ref(), and gets the same numbers back.
     * @param string $text Plain text written by the teacher.
     * @return array{sent: int[], skipped: int[]}
     */
    public static function send(int $courseid, array $userids, string $text): array {
        global $DB, $USER;
        $context = \context_course::instance($courseid);
        require_capability('local/pulseboard:intervene', $context);
        $text = trim($text);
        if ($text === '' || \core_text::strlen($text) > 2000) {
            throw new \moodle_exception('error:nudgelength', 'local_pulseboard');
        }
        $identities = has_capability('local/pulseboard:viewidentities', $context);
        $students = [];
        foreach (risk_scorer::visible_students($context) as $id) {
            $students[dashboard::student_ref($courseid, $id, $identities)] = $id;
        }
        $configured = get_config('local_pulseboard', 'nudgecooldown');
        $cooldown = $configured === false ? 7 : (int)$configured;
        $since = time() - $cooldown * DAYSECS;
        $course = get_course($courseid);
        // One after the other, so that two teachers who press the button at once do not both reach a student.
        $lock = \core\lock\lock_config::get_lock_factory('local_pulseboard')->get_lock('nudge' . $courseid, 30);
        if (!$lock) {
            throw new \moodle_exception('error:busy', 'local_pulseboard');
        }
        try {
            return self::deliver($course, $context, $students, $userids, $text, $cooldown > 0 ? $since : null);
        } finally {
            $lock->release();
        }
    }

    /**
     * Send the messages to those who got none lately.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @param int[] $students Number on the page => user id.
     * @param int[] $refs Numbers of the chosen students.
     * @param string $text
     * @param int|null $since Start of the cool-down period, null without one.
     * @return array{sent: int[], skipped: int[]}
     */
    private static function deliver(
        \stdClass $course,
        \context_course $context,
        array $students,
        array $refs,
        string $text,
        ?int $since
    ): array {
        global $DB, $USER;
        $courseid = (int)$course->id;
        $coursename = format_string($course->fullname, true, ['context' => $context, 'escape' => false]);
        $result = ['sent' => [], 'skipped' => []];
        foreach (array_unique(array_map('intval', $refs)) as $ref) {
            $userid = $students[$ref] ?? 0;
            if (
                !$userid || ($since !== null && $DB->record_exists_select(
                    'local_pulseboard_nudges',
                    'courseid = ? AND userid = ? AND timecreated > ?',
                    [$courseid, $userid, $since]
                ))
            ) {
                $result['skipped'][] = $ref;
                continue;
            }
            $message = new \core\message\message();
            $message->component = 'local_pulseboard';
            $message->name = 'nudge';
            $message->userfrom = $USER;
            $message->userto = \core_user::get_user($userid);
            $message->subject = get_string('nudge_subject', 'local_pulseboard', $coursename);
            $message->fullmessage = $text;
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = text_to_html(s($text), false, false, true);
            // Not shorten_text(), which reads HTML and takes the sign out of "n<30".
            $message->smallmessage = \core_text::strlen($text) > 120 ? \core_text::substr($text, 0, 117) . '...' : $text;
            // Plugin providers are notifications; the teacher stays the visible sender.
            $message->notification = 1;
            $message->courseid = $courseid;
            $message->contexturl = (new \moodle_url('/course/view.php', ['id' => $courseid]))->out(false);
            $message->contexturlname = $coursename;
            if (!message_send($message)) {
                $result['skipped'][] = $ref;
                continue;
            }
            $score = (int)$DB->get_field('local_pulseboard_risk', 'score', ['courseid' => $courseid, 'userid' => $userid]);
            $id = $DB->insert_record('local_pulseboard_nudges', (object)['courseid' => $courseid, 'userid' => $userid,
                'senderid' => (int)$USER->id, 'riskscore' => $score, 'timecreated' => time()]);
            nudge_sent::fire($context, $id, [], $userid);
            $result['sent'][] = $ref;
        }
        return $result;
    }
}
