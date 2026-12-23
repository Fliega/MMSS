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
 * Explainable early-warning scores.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_pulseboard;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/gradelib.php');

use local_pulseboard\event\risk_computed;

/**
 * Scores each active student of a course from 0 (no concern) to 100 with four signals whose points
 * are stored and shown, so a teacher can see why a student is on the watchlist:
 *
 * - recency (default 35): days since the student last opened the course, compared with the cohort
 *   median; no points up to the median (at least 3 days), all points 11 days beyond it;
 * - engagement (default 25): actions in the last 14 days compared with the 14 days before;
 *   a drop of 100 % gives all points;
 * - milestones (default 25): share of assignments, quizzes and activities with an expected
 *   completion date due in the last 60 days that the student has not done;
 * - grades (default 15): course total below the pass mark (default 60 %).
 *
 * The weights are settings. There is no model training and no data leaves the site.
 *
 * @package    local_pulseboard
 */
final class risk_scorer {
    /** @var string[] Factor keys in display order. */
    public const FACTORS = ['recency', 'engagement', 'milestones', 'grades'];

    /** @var int[] Default weights. */
    public const DEFAULTWEIGHTS = ['recency' => 35, 'engagement' => 25, 'milestones' => 25, 'grades' => 15];

    /**
     * Configured weights, scaled to a total of 100.
     *
     * @return array<string, float>
     */
    public static function weights(): array {
        $weights = [];
        foreach (self::DEFAULTWEIGHTS as $key => $default) {
            $value = get_config('local_pulseboard', 'weight' . $key);
            $weights[$key] = max(0, $value === false ? $default : (float)$value);
        }
        $sum = array_sum($weights);
        if ($sum <= 0) {
            return array_map('floatval', self::DEFAULTWEIGHTS);
        }
        return array_map(fn($w) => $w * 100 / $sum, $weights);
    }

    /**
     * Band for a score.
     *
     * @param int $score
     * @return string low, medium or high
     */
    public static function band(int $score): string {
        $high = (int)(get_config('local_pulseboard', 'highthreshold') ?: 60);
        $medium = (int)(get_config('local_pulseboard', 'mediumthreshold') ?: 35);
        return $score >= $high ? 'high' : ($score >= $medium ? 'medium' : 'low');
    }

    /**
     * Active students of a course: enrolled users who appear in completion reports (the student archetype).
     *
     * @param \context_course $context
     * @return int[]
     */
    public static function students(\context_course $context): array {
        $users = get_enrolled_users($context, 'moodle/course:isincompletionreports', 0, 'u.id', null, 0, 0, true);
        return array_map('intval', array_keys($users));
    }

    /**
     * Active students a user may see one by one. In a course with separate groups, users
     * without moodle/site:accessallgroups only see members of their own groups.
     *
     * @param \context_course $context
     * @param int|null $userid Viewer, the current user by default.
     * @return int[]
     */
    public static function visible_students(\context_course $context, ?int $userid = null): array {
        global $DB, $USER;
        $userid = $userid ?? (int)$USER->id;
        $students = self::students($context);
        $course = get_course($context->instanceid);
        if (
            !$students || (int)groups_get_course_groupmode($course) !== SEPARATEGROUPS
                || has_capability('moodle/site:accessallgroups', $context, $userid)
        ) {
            return $students;
        }
        $groups = groups_get_all_groups($course->id, $userid, $course->defaultgroupingid);
        if (!$groups) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($groups));
        $members = $DB->get_fieldset_select('groups_members', 'userid', "groupid $insql", $params);
        return array_values(array_intersect($students, array_map('intval', $members)));
    }

    /**
     * Overdue milestones per student: items due in the window and the students who completed each.
     *
     * @param int $courseid
     * @param int[] $userids
     * @param int $now
     * @return array{due: int, done: array<int, int>}
     */
    public static function milestones(int $courseid, array $userids, int $now): array {
        global $DB;
        $from = $now - 60 * DAYSECS;
        [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $done = [];
        $count = function (string $sql, array $params) use (&$done): void {
            global $DB;
            $rs = $DB->get_recordset_sql($sql, $params);
            foreach ($rs as $r) {
                $done[(int)$r->userid] = ($done[(int)$r->userid] ?? 0) + (int)$r->items;
            }
            $rs->close();
        };

        // Assignments that accept submissions: an enabled submission plugin other than comments.
        $assigns = $DB->get_fieldset_sql(
            "SELECT a.id
                                            FROM {assign} a
                                           WHERE a.course = :courseid AND a.duedate > :from AND a.duedate < :now
                                                 AND EXISTS (SELECT 1 FROM {assign_plugin_config} pc
                                                              WHERE pc.assignment = a.id AND pc.subtype = 'assignsubmission'
                                                                    AND pc.plugin <> 'comments' AND pc.name = 'enabled'
                                                                    AND pc.value = '1')",
            ['courseid' => $courseid, 'from' => $from, 'now' => $now]
        );
        if ($assigns) {
            [$asql, $aparams] = $DB->get_in_or_equal($assigns, SQL_PARAMS_NAMED, 'a');
            $count("SELECT userid, COUNT(DISTINCT assignment) AS items
                      FROM {assign_submission}
                     WHERE assignment $asql AND latest = 1 AND status = 'submitted' AND userid $insql
                  GROUP BY userid", $aparams + $inparams);
        }
        $quizzes = $DB->get_fieldset_select(
            'quiz',
            'id',
            'course = ? AND timeclose > ? AND timeclose < ?',
            [$courseid, $from, $now]
        );
        if ($quizzes) {
            [$qsql, $qparams] = $DB->get_in_or_equal($quizzes, SQL_PARAMS_NAMED, 'q');
            $count("SELECT userid, COUNT(DISTINCT quiz) AS items
                      FROM {quiz_attempts}
                     WHERE quiz $qsql AND state = 'finished' AND preview = 0 AND userid $insql
                  GROUP BY userid", $qparams + $inparams);
        }
        // Other activities with an expected completion date (assignments and quizzes are counted above).
        $cms = $DB->get_fieldset_sql(
            "SELECT cm.id
                                        FROM {course_modules} cm
                                        JOIN {modules} m ON m.id = cm.module AND m.name NOT IN ('assign', 'quiz')
                                       WHERE cm.course = :courseid AND cm.completion > 0 AND cm.deletioninprogress = 0
                                             AND cm.completionexpected > :from AND cm.completionexpected < :now",
            ['courseid' => $courseid, 'from' => $from, 'now' => $now]
        );
        if ($cms) {
            [$csql, $cparams] = $DB->get_in_or_equal($cms, SQL_PARAMS_NAMED, 'c');
            $count("SELECT userid, COUNT(DISTINCT coursemoduleid) AS items
                      FROM {course_modules_completion}
                     WHERE coursemoduleid $csql AND completionstate IN (1, 2) AND userid $insql
                  GROUP BY userid", $cparams + $inparams);
        }
        return ['due' => count($assigns) + count($quizzes) + count($cms), 'done' => $done];
    }

    /**
     * Compute and store the scores of a course.
     *
     * @param int $courseid
     * @param int|null $now Reference time, for tests.
     * @return array{students: int, high: int, newlyhigh: int[]}
     */
    public static function compute_course(int $courseid, ?int $now = null): array {
        global $DB;
        $now = $now ?? time();
        $context = \context_course::instance($courseid);
        $userids = self::students($context);
        $result = ['students' => count($userids), 'high' => 0, 'newlyhigh' => []];
        if (!$userids) {
            $DB->delete_records('local_pulseboard_risk', ['courseid' => $courseid]);
            return $result;
        }
        $weights = self::weights();
        [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);

        // Engagement velocity: the last 14 days against the 14 days before.
        $params = $inparams + ['courseid' => $courseid, 'mid' => $now - 14 * DAYSECS, 'start' => $now - 28 * DAYSECS];
        $velocity = [];
        $rs = $DB->get_recordset_sql("SELECT userid,
                                             SUM(CASE WHEN daystart >= :mid THEN events ELSE 0 END) AS recent,
                                             SUM(CASE WHEN daystart < :mid2 THEN events ELSE 0 END) AS prior
                                        FROM {local_pulseboard_daily}
                                       WHERE courseid = :courseid AND daystart >= :start AND userid $insql
                                    GROUP BY userid", $params + ['mid2' => $now - 14 * DAYSECS]);
        foreach ($rs as $r) {
            $velocity[(int)$r->userid] = ['recent' => (int)$r->recent, 'prior' => (int)$r->prior];
        }
        $rs->close();

        // Recency against the cohort median of idle days.
        $params = $inparams + ['courseid' => $courseid];
        $lastaccess = $DB->get_records_sql_menu("SELECT userid, timeaccess FROM {user_lastaccess}
                                                  WHERE courseid = :courseid AND userid $insql", $params);
        $idle = [];
        foreach ($userids as $userid) {
            $idle[$userid] = isset($lastaccess[$userid]) ? max(0, (int)floor(($now - (int)$lastaccess[$userid]) / DAYSECS)) : null;
        }
        $known = array_values(array_filter($idle, fn($d) => $d !== null));
        sort($known);
        $grace = max(3.0, self::median($known));

        // Grades: course total as a share of the maximum.
        $courseitem = \grade_item::fetch_course_item($courseid);
        $grades = [];
        if ($courseitem && $courseitem->grademax > 0) {
            $params = $inparams + ['itemid' => $courseitem->id];
            $grades = $DB->get_records_sql_menu("SELECT userid, finalgrade
                                                   FROM {grade_grades}
                                                  WHERE itemid = :itemid AND finalgrade IS NOT NULL AND userid $insql", $params);
        }
        $pass = (float)(get_config('local_pulseboard', 'passpercent') ?: 60) / 100;

        $milestones = self::milestones($courseid, $userids, $now);

        $previous = $DB->get_records_menu('local_pulseboard_risk', ['courseid' => $courseid], '', 'userid, band');
        $existing = $DB->get_records_menu('local_pulseboard_risk', ['courseid' => $courseid], '', 'userid, id');
        $transaction = $DB->start_delegated_transaction();
        foreach ($userids as $userid) {
            $factors = [];
            $days = $idle[$userid];
            $recency = $days === null ? 1 : max(0, min(1, ($days - $grace) / 11));
            $factors['recency'] = ['points' => $weights['recency'] * $recency, 'value' => $days, 'median' => $grace];

            $v = $velocity[$userid] ?? ['recent' => 0, 'prior' => 0];
            if ($v['prior'] > 0) {
                $drop = max(0, min(1, ($v['prior'] - $v['recent']) / $v['prior']));
                $delta = (int)round(($v['recent'] - $v['prior']) / $v['prior'] * 100);
            } else {
                // Nothing to compare with: no activity at all counts as a full drop.
                $drop = $v['recent'] > 0 ? 0 : 1;
                $delta = null;
            }
            $factors['engagement'] = ['points' => $weights['engagement'] * $drop, 'value' => $delta,
                'recent' => $v['recent'], 'prior' => $v['prior']];

            $due = $milestones['due'];
            $missing = max(0, $due - (int)($milestones['done'][$userid] ?? 0));
            $factors['milestones'] = ['points' => $due ? $weights['milestones'] * $missing / $due : 0,
                'value' => $missing, 'due' => $due];

            if (isset($grades[$userid])) {
                $pct = (float)$grades[$userid] / (float)$courseitem->grademax;
                $gap = $pass > 0 ? max(0, min(1, ($pass - $pct) / $pass)) : 0;
                $factors['grades'] = ['points' => $weights['grades'] * $gap, 'value' => round($pct * 100)];
            } else {
                $factors['grades'] = ['points' => 0, 'value' => null];
            }

            $score = (int)round(array_sum(array_column($factors, 'points')));
            $score = max(0, min(100, $score));
            foreach ($factors as &$f) {
                $f['points'] = round($f['points'], 1);
            }
            unset($f);
            $band = self::band($score);
            $row = (object)['courseid' => $courseid, 'userid' => $userid, 'score' => $score, 'band' => $band,
                'factorsjson' => json_encode($factors), 'timecomputed' => $now];
            if (isset($existing[$userid])) {
                $row->id = $existing[$userid];
                $DB->update_record('local_pulseboard_risk', $row);
            } else {
                $DB->insert_record('local_pulseboard_risk', $row);
            }
            if ($band === 'high') {
                $result['high']++;
                if (($previous[$userid] ?? '') !== 'high') {
                    $result['newlyhigh'][] = $userid;
                }
            }
        }
        // Students who left the course are no longer scored.
        [$notsql, $notparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'keep', false);
        $DB->delete_records_select(
            'local_pulseboard_risk',
            "courseid = :courseid AND userid $notsql",
            $notparams + ['courseid' => $courseid]
        );
        $transaction->allow_commit();

        risk_computed::fire($context, null, ['students' => $result['students'], 'high' => $result['high']]);
        return $result;
    }

    /**
     * Median of a sorted list.
     *
     * @param int[] $sorted
     * @return float
     */
    private static function median(array $sorted): float {
        $n = count($sorted);
        if (!$n) {
            return 0.0;
        }
        $mid = intdiv($n, 2);
        return $n % 2 ? (float)$sorted[$mid] : ($sorted[$mid - 1] + $sorted[$mid]) / 2;
    }
}
