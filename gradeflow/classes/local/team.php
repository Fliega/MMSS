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
 * Submissions and grades of assignments that groups hand in together.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_gradeflow\local;

/**
 * Finds out which members of a team have submitted and graded work. Moodle keeps the submission in a row of the group
 * and a row of their own only for members who took part, so the rows of the members do not tell.
 *
 * @package    local_gradeflow
 */
final class team {
    /**
     * Members whose team has submitted, and members with a grade for the current attempt of their team.
     *
     * @param \stdClass $assign Row of assign.
     * @param int[] $userids
     * @return array{submitted: array<int, true>, graded: array<int, true>} Both by user id.
     */
    public static function state(\stdClass $assign, array $userids): array {
        global $DB;
        $submissions = [];
        $rows = $DB->get_records(
            'assign_submission',
            ['assignment' => $assign->id, 'userid' => 0],
            'attemptnumber',
            'id, groupid, status, attemptnumber'
        );
        foreach ($rows as $row) {
            $submissions[(int)$row->groupid] = $row;
        }
        $memberships = [];
        $groups = groups_get_all_groups($assign->course, 0, (int)$assign->teamsubmissiongroupingid, 'g.id', true, true);
        foreach ($groups as $group) {
            foreach (array_keys($group->members) as $userid) {
                $memberships[$userid][] = (int)$group->id;
            }
        }
        $grades = $DB->get_records_sql_menu("SELECT userid, MAX(attemptnumber)
                                               FROM {assign_grades}
                                              WHERE assignment = ? AND grade >= 0
                                           GROUP BY userid", [$assign->id]);
        $state = ['submitted' => [], 'graded' => []];
        foreach ($userids as $userid) {
            // Like the assignment itself: people in no group or in several groups hand in as the default group 0.
            $own = $memberships[$userid] ?? [];
            $submission = $submissions[count($own) === 1 ? $own[0] : 0] ?? null;
            if ($submission && $submission->status === 'submitted') {
                $state['submitted'][$userid] = true;
            }
            if (isset($grades[$userid]) && (int)$grades[$userid] >= (int)($submission->attemptnumber ?? 0)) {
                $state['graded'][$userid] = true;
            }
        }
        return $state;
    }
}
