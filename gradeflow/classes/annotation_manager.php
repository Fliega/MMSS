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
 * Page anchored grader notes.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_gradeflow;

use local_gradeflow\event\annotation_created;
use local_gradeflow\event\annotation_deleted;

/**
 * Notes a grader keeps on a submission, anchored to a page of the submitted file. They are
 * private to graders and can be pulled into the AI feedback draft.
 *
 * @package    local_gradeflow
 */
final class annotation_manager {
    /** @var string[] Note types. */
    public const TYPES = ['note', 'praise', 'issue'];

    /**
     * Notes on a student's submission.
     *
     * @param int $cmid
     * @param int $userid
     * @return array
     */
    public static function list(int $cmid, int $userid): array {
        global $DB;
        $out = [];
        foreach ($DB->get_records('local_gradeflow_annotations', ['cmid' => $cmid, 'userid' => $userid], 'pagenum, id') as $r) {
            $payload = json_decode($r->payloadjson, true) ?: [];
            $out[] = [
                'id' => (int)$r->id,
                'page' => (int)$r->pagenum,
                'type' => $r->annotationtype,
                'text' => (string)($payload['text'] ?? ''),
            ];
        }
        return $out;
    }

    /**
     * Add a note.
     *
     * @param assignment $assignment
     * @param int $userid Student.
     * @param int $page Page number, 0 for the whole submission.
     * @param string $type
     * @param string $text
     * @return int
     */
    public static function create(assignment $assignment, int $userid, int $page, string $type, string $text): int {
        global $DB, $USER;
        $assignment->require_grader();
        $text = trim($text);
        if ($text === '' || \core_text::strlen($text) > 1000) {
            throw new \moodle_exception('error:notelength', 'local_gradeflow');
        }
        $now = time();
        $id = $DB->insert_record('local_gradeflow_annotations', (object)[
            'cmid' => $assignment->cm->id,
            'userid' => $userid,
            'graderid' => (int)$USER->id,
            'pagenum' => max(0, min(9999, $page)),
            'annotationtype' => in_array($type, self::TYPES, true) ? $type : 'note',
            'payloadjson' => json_encode(['text' => $text]),
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        annotation_created::fire($assignment->context, $id, [], $userid);
        return $id;
    }

    /**
     * Delete a note.
     *
     * @param assignment $assignment
     * @param int $id
     */
    public static function delete(assignment $assignment, int $id): void {
        global $DB;
        $assignment->require_grader();
        $record = $DB->get_record('local_gradeflow_annotations', ['id' => $id, 'cmid' => $assignment->cm->id], '*', MUST_EXIST);
        $assignment->require_participant((int)$record->userid);
        $DB->delete_records('local_gradeflow_annotations', ['id' => $id]);
        annotation_deleted::fire($assignment->context, $id, [], (int)$record->userid, $record);
    }
}
