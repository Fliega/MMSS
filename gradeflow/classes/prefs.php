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
 * Grader preferences.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_gradeflow;

use local_gradeflow\event\prefs_updated;

/**
 * Per grader settings of the workspace.
 *
 * @package    local_gradeflow
 */
final class prefs {
    /** @var string[] Feedback tones for the AI drafter. */
    public const TONES = ['warm', 'neutral', 'concise'];

    /**
     * Preferences of a user, with defaults.
     *
     * @param int $userid
     * @return array{autoadvance: bool, aitone: string, prefetchcount: int}
     */
    public static function get(int $userid): array {
        global $DB;
        $r = $DB->get_record('local_gradeflow_prefs', ['userid' => $userid]);
        return [
            'autoadvance' => $r ? (bool)$r->autoadvance : true,
            'aitone' => $r ? $r->aitone : (string)(get_config('local_gradeflow', 'aitone') ?: 'warm'),
            'prefetchcount' => $r ? (int)$r->prefetchcount : (int)(get_config('local_gradeflow', 'prefetchdefault') ?: 2),
        ];
    }

    /**
     * Save preferences.
     *
     * @param int $userid
     * @param bool $autoadvance
     * @param string $aitone
     * @param int $prefetchcount
     */
    public static function save(int $userid, bool $autoadvance, string $aitone, int $prefetchcount): void {
        global $DB;
        $record = (object)[
            'userid' => $userid,
            'autoadvance' => $autoadvance ? 1 : 0,
            'aitone' => in_array($aitone, self::TONES, true) ? $aitone : 'warm',
            'prefetchcount' => max(0, min((int)(get_config('local_gradeflow', 'prefetchmax') ?: 5), $prefetchcount)),
            'timemodified' => time(),
        ];
        if ($id = $DB->get_field('local_gradeflow_prefs', 'id', ['userid' => $userid])) {
            $record->id = $id;
            $DB->update_record('local_gradeflow_prefs', $record);
        } else {
            $record->id = $DB->insert_record('local_gradeflow_prefs', $record);
        }
        prefs_updated::fire(\context_user::instance($userid), (int)$record->id, [], $userid);
    }
}
