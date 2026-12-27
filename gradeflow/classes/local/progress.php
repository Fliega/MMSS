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
 * Progress of the assignments of a course.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_gradeflow\local;

/**
 * Counts submitted and graded work for the assignment list.
 *
 * @package    local_gradeflow
 */
final class progress {
    /**
     * Counts per assignment, limited to the students the current user may see with separate groups.
     *
     * @param \cm_info[] $cms Assignment modules of one course by instance id.
     * @return array instance id => [submitted, graded, pending]
     */
    public static function counts(array $cms): array {
        $counts = array_fill_keys(array_keys($cms), ['submitted' => 0, 'graded' => 0, 'pending' => 0]);
        if (!$cms) {
            return $counts;
        }
        $context = \context_course::instance(reset($cms)->course);
        $open = [];
        foreach ($cms as $instance => $cm) {
            if (
                groups_get_activity_groupmode($cm) == SEPARATEGROUPS
                && !has_capability('moodle/site:accessallgroups', \context_module::instance($cm->id))
            ) {
                $groupids = array_keys(groups_get_activity_allowed_groups($cm));
                // Without a group of your own there is nobody to count.
                if ($groupids) {
                    $counts = self::query($context, [$instance], $groupids) + $counts;
                }
            } else {
                $open[] = $instance;
            }
        }
        return ($open ? self::query($context, $open, []) : []) + $counts;
    }

    /**
     * Run the counting queries for people who are enrolled and not suspended, the same people as in the workspace.
     *
     * @param \context_course $context
     * @param int[] $instances
     * @param int[] $groupids Empty for everybody.
     * @return array
     */
    private static function query(\context_course $context, array $instances, array $groupids): array {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal($instances, SQL_PARAMS_NAMED, 'inst');
        [$enrolled, $enrolparams] = get_enrolled_sql($context, 'mod/assign:submit', 0, true);
        $group = "AND x.userid IN ($enrolled)";
        $params += $enrolparams;
        if ($groupids) {
            [$groupsql, $groupparams] = $DB->get_in_or_equal($groupids, SQL_PARAMS_NAMED, 'grp');
            $group .= " AND x.userid IN (SELECT userid FROM {groups_members} WHERE groupid $groupsql)";
            $params += $groupparams;
        }
        $submitted = $DB->get_records_sql_menu("SELECT x.assignment, COUNT(DISTINCT x.userid)
                                                  FROM {assign_submission} x
                                                 WHERE x.assignment $insql AND x.latest = 1 AND x.status = 'submitted' $group
                                              GROUP BY x.assignment", $params);
        $pending = $DB->get_records_sql_menu("SELECT x.assignment, COUNT(DISTINCT x.userid)
                                                FROM {assign_submission} x
                                               WHERE x.assignment $insql AND x.latest = 1 AND x.status = 'submitted' $group
                                                     AND NOT EXISTS (SELECT 1
                                                                       FROM {assign_grades} g
                                                                      WHERE g.assignment = x.assignment AND g.userid = x.userid
                                                                            AND g.attemptnumber = x.attemptnumber AND g.grade >= 0)
                                            GROUP BY x.assignment", $params);
        $newer = \local_gradeflow\assignment::NEWERATTEMPT;
        $graded = $DB->get_records_sql_menu("SELECT x.assignment, COUNT(DISTINCT x.userid)
                                               FROM {assign_grades} x
                                              WHERE x.assignment $insql AND x.grade >= 0 AND $newer $group
                                           GROUP BY x.assignment", $params);
        $out = [];
        foreach ($instances as $instance) {
            $out[$instance] = ['submitted' => (int)($submitted[$instance] ?? 0), 'graded' => (int)($graded[$instance] ?? 0),
                'pending' => (int)($pending[$instance] ?? 0)];
        }
        $fields = 'id, course, teamsubmissiongroupingid';
        $teams = $DB->get_records_select('assign', "id $insql AND teamsubmission = 1", $params, '', $fields);
        if ($teams) {
            $sql = "SELECT DISTINCT x.userid FROM {user_enrolments} x WHERE x.userid > 0 $group";
            $userids = $DB->get_fieldset_sql($sql, $params);
            foreach ($teams as $assign) {
                $state = team::state($assign, $userids);
                $out[$assign->id] = ['submitted' => count($state['submitted']), 'graded' => count($state['graded']),
                    'pending' => count(array_diff_key($state['submitted'], $state['graded']))];
            }
        }
        return $out;
    }
}
