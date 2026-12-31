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
 * Weekly digests of dashboards.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_pulseboard;

use local_pulseboard\event\digest_sent;
use local_pulseboard\event\digest_subscribed;
use local_pulseboard\event\digest_unsubscribed;

/**
 * Subscriptions to a weekly, fortnightly or monthly summary of a course, category or site dashboard,
 * sent by digest_task on Monday mornings. Digests carry aggregated figures only, never names;
 * category and site digests come with the board pack PDF attached to the email.
 *
 * @package    local_pulseboard
 */
final class digest_service {
    /** @var int[] Days between digests per frequency. */
    public const FREQUENCIES = ['weekly' => 7, 'biweekly' => 14, 'monthly' => 28];

    /**
     * Whether the current user may follow the dashboard of a context.
     *
     * @param \context $context
     * @return bool
     */
    public static function can_subscribe(\context $context): bool {
        return has_capability(self::capability($context), $context);
    }

    /**
     * Capability needed to follow the dashboard of a context.
     *
     * @param \context $context
     * @return string
     */
    public static function capability(\context $context): string {
        if ($context->contextlevel == CONTEXT_COURSE) {
            return 'local/pulseboard:receivedigest';
        }
        return $context->contextlevel == CONTEXT_SYSTEM ? 'local/pulseboard:viewsite' : 'local/pulseboard:viewdepartment';
    }

    /**
     * Frequency the current user follows a context with, or an empty string.
     *
     * @param \context $context
     * @return string
     */
    public static function frequency(\context $context): string {
        global $DB, $USER;
        return (string)$DB->get_field('local_pulseboard_digests', 'frequency', ['userid' => $USER->id,
            'contextid' => $context->id]);
    }

    /**
     * Whether the current user follows a context.
     *
     * @param \context $context
     * @return bool
     */
    public static function is_subscribed(\context $context): bool {
        return self::frequency($context) !== '';
    }

    /**
     * Template options of the digest selector.
     *
     * @param \context $context
     * @return array
     */
    public static function options(\context $context): array {
        $current = self::frequency($context);
        $options = [['value' => 'off', 'label' => get_string('digest_freq_off', 'local_pulseboard'),
            'selected' => $current === '']];
        foreach (array_keys(self::FREQUENCIES) as $f) {
            $options[] = ['value' => $f, 'label' => get_string('digest_freq_' . $f, 'local_pulseboard'),
                'selected' => $current === $f];
        }
        return $options;
    }

    /**
     * Subscribe, change the frequency or unsubscribe the current user.
     *
     * @param \context $context
     * @param string $frequency weekly, biweekly, monthly or off
     */
    public static function set(\context $context, string $frequency): void {
        global $DB, $USER;
        $record = $DB->get_record('local_pulseboard_digests', ['userid' => $USER->id, 'contextid' => $context->id]);
        $enabled = isset(self::FREQUENCIES[$frequency]);
        if ($enabled && !self::can_subscribe($context)) {
            throw new \required_capability_exception($context, self::capability($context), 'nopermissions', '');
        }
        if ($enabled && !$record) {
            $id = $DB->insert_record('local_pulseboard_digests', (object)['userid' => $USER->id, 'contextid' => $context->id,
                'frequency' => $frequency, 'lastsent' => 0, 'timecreated' => time()]);
            digest_subscribed::fire($context, $id, ['frequency' => $frequency]);
        } else if ($enabled && $record->frequency !== $frequency) {
            $DB->set_field('local_pulseboard_digests', 'frequency', $frequency, ['id' => $record->id]);
            digest_subscribed::fire($context, (int)$record->id, ['frequency' => $frequency]);
        } else if (!$enabled && $record) {
            $DB->delete_records('local_pulseboard_digests', ['id' => $record->id]);
            digest_unsubscribed::fire($context, (int)$record->id, [], null, $record);
        }
    }

    /**
     * Plain text body of a digest.
     *
     * @param \context $context
     * @param int|null $userid Recipient, the current user by default.
     * @return array{subject: string, text: string, url: \moodle_url}
     */
    public static function compose(\context $context, ?int $userid = null): array {
        if ($context->contextlevel == CONTEXT_COURSE) {
            $course = get_course($context->instanceid);
            $f = dashboard::visible_figures((int)$course->id, $userid);
            // Names stay plain here, the HTML version of the message is escaped as a whole.
            $name = format_string($course->fullname, true, ['context' => $context, 'escape' => false]);
            $text = get_string('digest_course', 'local_pulseboard', [
                'name' => $name, 'students' => $f['students'], 'active' => $f['active7'], 'high' => $f['high'],
                'medium' => $f['medium'], 'mastery' => dashboard::pct($f['mastery']),
            ]);
        } else {
            $categoryid = $context->contextlevel == CONTEXT_COURSECAT ? (int)$context->instanceid : 0;
            $r = dashboard::rollup($categoryid);
            $name = $categoryid ? $context->get_context_name(false, false, false)
                : format_string(get_site()->fullname, true, ['escape' => false]);
            $text = get_string('digest_category', 'local_pulseboard', [
                'name' => $name, 'courses' => count($r['courses']), 'students' => $r['totals']['students'],
                'active' => $r['totals']['active7'], 'high' => $r['totals']['high'], 'hidden' => $r['hidden'],
            ]);
        }
        $url = suite::entry_url('pulseboard', $context);
        return ['subject' => get_string('digest_subject', 'local_pulseboard', $name),
            'text' => $text . "\n\n" . $url->out(false), 'url' => $url];
    }

    /**
     * Send all due digests.
     *
     * @param int $now
     * @return int Digests sent.
     */
    public static function send_due(int $now): int {
        global $DB;
        $sent = 0;
        $rs = $DB->get_recordset_select('local_pulseboard_digests', 'lastsent < ?', [$now - 6 * DAYSECS]);
        foreach ($rs as $sub) {
            // A day of slack, so a task that runs a little late does not skip a week.
            $interval = self::FREQUENCIES[$sub->frequency] ?? 7;
            if ($sub->lastsent > $now - ($interval - 1) * DAYSECS) {
                continue;
            }
            // Everybody reads the digest in the own language, not in the one of the scheduled task.
            $language = force_current_language((string)$DB->get_field('user', 'lang', ['id' => $sub->userid]));
            try {
                $sent += self::send_one($sub, $now) ? 1 : 0;
            } catch (\Throwable $e) {
                // One digest that cannot be built must not hold back all others.
                mtrace('Digest ' . $sub->id . ' failed: ' . $e->getMessage());
            } finally {
                force_current_language($language);
            }
        }
        $rs->close();
        return $sent;
    }

    /**
     * Send one digest.
     *
     * @param \stdClass $sub Subscription.
     * @param int $now
     * @return bool Whether it was sent.
     */
    private static function send_one(\stdClass $sub, int $now): bool {
        global $DB;
        $context = \context::instance_by_id((int)$sub->contextid, IGNORE_MISSING);
        $user = \core_user::get_user((int)$sub->userid);
        if (!$context || !$user || $user->deleted || $user->suspended) {
            $DB->delete_records('local_pulseboard_digests', ['id' => $sub->id]);
            return false;
        }
        if (!has_capability(self::capability($context), $context, $user)) {
            return false;
        }
        // A role assignment can outlive the enrolment, so the user must still be able to open the course.
        if (
            $context->contextlevel == CONTEXT_COURSE
                && !can_access_course(get_course($context->instanceid), $user, '', true)
        ) {
            return false;
        }
        $body = self::compose($context, (int)$user->id);
        $message = new \core\message\message();
        $message->component = 'local_pulseboard';
        $message->name = 'digest';
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->subject = $body['subject'];
        $message->fullmessage = $body['text'];
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = text_to_html(s($body['text']), false, false, true);
        $message->smallmessage = $body['subject'];
        $message->notification = 1;
        $message->contexturl = $body['url']->out(false);
        $message->contexturlname = get_string('pluginname', 'local_pulseboard');
        $attachment = null;
        if ($context->contextlevel == CONTEXT_COURSE) {
            $message->courseid = $context->instanceid;
        } else {
            // Faculty and site digests carry the board pack, for the weekly board or dean's meeting.
            $categoryid = $context->contextlevel == CONTEXT_COURSECAT ? (int)$context->instanceid : 0;
            // Left over when sending failed the last time.
            $usercontextid = \context_user::instance($user->id)->id;
            get_file_storage()->delete_area_files($usercontextid, 'local_pulseboard', 'boardpack', (int)$sub->id);
            $attachment = get_file_storage()->create_file_from_string([
                'contextid' => $usercontextid, 'component' => 'local_pulseboard',
                'filearea' => 'boardpack', 'itemid' => (int)$sub->id, 'filepath' => '/',
                'filename' => 'boardpack-' . date('Y-m-d', $now) . '.pdf',
            ], boardpack::pdf($categoryid));
            $message->attachment = $attachment;
            $message->attachname = $attachment->get_filename();
        }
        $ok = message_send($message);
        if ($attachment) {
            get_file_storage()->delete_area_files(
                $attachment->get_contextid(),
                'local_pulseboard',
                'boardpack',
                (int)$sub->id
            );
        }
        if ($ok) {
            $DB->set_field('local_pulseboard_digests', 'lastsent', $now, ['id' => $sub->id]);
            digest_sent::fire($context, null, [], (int)$user->id);
        }
        return (bool)$ok;
    }
}
