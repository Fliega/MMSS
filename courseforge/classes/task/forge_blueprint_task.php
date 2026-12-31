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
 * Ad hoc task that forges large blueprints in the background.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge\task;

use local_courseforge\blueprint_manager;
use local_courseforge\forge_service;

/**
 * Forges a queued blueprint and notifies its author.
 *
 * @package    local_courseforge
 */
class forge_blueprint_task extends \core\task\adhoc_task {
    /**
     * Run the task.
     */
    public function execute() {
        global $DB;
        $data = $this->get_custom_data();
        $record = $DB->get_record('local_courseforge_blueprints', ['id' => (int)$data->blueprintid]);
        if (!$record || $record->status !== 'queued') {
            mtrace('CourseForge: blueprint ' . (int)$data->blueprintid . ' is no longer queued, skipped.');
            return;
        }
        $record = blueprint_manager::cast($record);
        $userid = (int)($this->get_userid() ?: $record->userid);
        $start = microtime(true);
        try {
            $summary = forge_service::forge_queued((int)$record->id, $userid);
        } catch (\Throwable $e) {
            if ($e instanceof \moodle_exception && $e->errorcode === 'error:busy') {
                // Another forge of the same user is running, so the task is tried again later.
                throw $e;
            }
            // Back to draft so the author can fix the blueprint and try again.
            $DB->set_field('local_courseforge_blueprints', 'status', 'draft', ['id' => $record->id]);
            self::notify($record, $userid, false, self::reason($e));
            mtrace('CourseForge: forging blueprint ' . $record->id . ' failed: ' . $e->getMessage());
            return;
        }
        if ($summary === null) {
            mtrace('CourseForge: blueprint ' . $record->id . ' is no longer queued, skipped.');
            return;
        }
        self::notify($record, $userid, true, '');
        mtrace(sprintf(
            'CourseForge: forged blueprint %d (%d sections, %d activities, %d questions) in %.1fs.',
            $record->id,
            count($summary['sections']),
            count($summary['activities']),
            $summary['questions'],
            microtime(true) - $start
        ));
    }

    /**
     * Why it failed, in words for the author. A fault of the database or of another plugin only goes to the log.
     *
     * @param \Throwable $e
     * @return string
     */
    private static function reason(\Throwable $e): string {
        $known = $e instanceof \required_capability_exception
            || ($e instanceof \moodle_exception && $e->module === 'local_courseforge');
        return $known ? rtrim($e->getMessage(), '.') : get_string('error:forgefailed', 'local_courseforge');
    }

    /**
     * Tell the author, and whoever started it, how it went.
     *
     * @param \stdClass $record
     * @param int $userid Person who started it.
     * @param bool $success
     * @param string $error
     */
    private static function notify(\stdClass $record, int $userid, bool $success, string $error): void {
        $url = new \moodle_url('/local/courseforge/studio.php', ['id' => $record->id]);
        foreach (array_unique([(int)$record->userid, $userid]) as $recipient) {
            $user = \core_user::get_user($recipient);
            if (!$user || $user->deleted || $user->suspended) {
                continue;
            }
            $language = force_current_language($user->lang);
            try {
                // Plain text here, the HTML version is escaped below.
                $params = (object)['title' => blueprint_manager::title($record), 'error' => $error];
                $message = new \core\message\message();
                $message->component = 'local_courseforge';
                $message->name = 'forgecomplete';
                $message->userfrom = \core_user::get_noreply_user();
                $message->userto = $user;
                $message->courseid = $record->courseid;
                $message->subject = get_string($success ? 'msgforgedsubject' : 'msgfailedsubject', 'local_courseforge', $params);
                $message->fullmessage = get_string($success ? 'msgforgedbody' : 'msgfailedbody', 'local_courseforge', $params);
                $message->fullmessageformat = FORMAT_PLAIN;
                $message->fullmessagehtml = '<p>' . s($message->fullmessage) . '</p>';
                $message->smallmessage = $message->subject;
                $message->notification = 1;
                $message->contexturl = $url->out(false);
                $message->contexturlname = $params->title;
            } finally {
                force_current_language($language);
            }
            message_send($message);
        }
    }
}
