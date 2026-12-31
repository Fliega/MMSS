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
 * Bloom mastery from quizzes, rubrics and tagged activities.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_pulseboard;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/lib.php');
require_once($CFG->dirroot . '/grade/grading/form/lib.php');
require_once($CFG->libdir . '/completionlib.php');

use local_pulseboard\event\mastery_updated;

/**
 * Keeps local_pulseboard_mastery up to date. One row holds the score (0 to 1) of a student for one
 * Bloom level in one activity. Three sources feed it, all using the suite convention:
 *
 * - quiz: questions tagged bloom:<level>, mark divided by maximum mark of the latest finished attempt;
 * - rubric: rubric criteria whose description ends with [bloom:<level>], points divided by maximum,
 *   from GradeFlow's rubric_graded event or from the rubric fillings of any grading;
 * - activity: activities tagged bloom:<level>, 1 when completed, 0 when completed with a fail.
 *
 * @package    local_pulseboard
 */
final class mastery_service {
    /**
     * Insert or update one row.
     *
     * @param int $courseid
     * @param int $userid
     * @param int $cmid
     * @param string $bloom
     * @param string $source
     * @param float $score 0 to 1.
     * @param float $weight Points or items behind the score.
     */
    public static function record(
        int $courseid,
        int $userid,
        int $cmid,
        string $bloom,
        string $source,
        float $score,
        float $weight
    ): void {
        global $DB;
        $score = max(0.0, min(1.0, $score));
        $key = ['courseid' => $courseid, 'userid' => $userid, 'cmid' => $cmid, 'bloomlevel' => $bloom];
        $existing = $DB->get_record('local_pulseboard_mastery', $key);
        $row = (object)($key + ['source' => $source, 'score' => round($score, 4), 'weight' => round($weight, 2),
            'timemodified' => time()]);
        if ($existing) {
            $row->id = $existing->id;
            $DB->update_record('local_pulseboard_mastery', $row);
        } else {
            $DB->insert_record('local_pulseboard_mastery', $row);
        }
    }

    /**
     * Whether an assignment is still graded without names.
     *
     * @param int $cmid
     * @return bool
     */
    public static function is_blind_assignment(int $cmid): bool {
        global $DB;
        return $DB->record_exists_sql("SELECT 1
                                         FROM {course_modules} cm
                                         JOIN {modules} m ON m.id = cm.module AND m.name = 'assign'
                                         JOIN {assign} a ON a.id = cm.instance
                                        WHERE cm.id = ? AND a.blindmarking = 1 AND a.revealidentities = 0", [$cmid]);
    }

    /**
     * Store the per-criterion scores of GradeFlow's rubric_graded event.
     *
     * @param int $courseid
     * @param int $cmid
     * @param int $userid
     * @param array $scores List of {criterionid, score, maxscore, bloom}.
     * @return int Rows written.
     */
    public static function from_criterion_scores(int $courseid, int $cmid, int $userid, array $scores): int {
        $bylevel = [];
        foreach ($scores as $s) {
            $bloom = bloom::normalise($s['bloom'] ?? '');
            if (!$bloom || (float)($s['maxscore'] ?? 0) <= 0) {
                continue;
            }
            $bylevel[$bloom]['score'] = ($bylevel[$bloom]['score'] ?? 0) + (float)$s['score'];
            $bylevel[$bloom]['max'] = ($bylevel[$bloom]['max'] ?? 0) + (float)$s['maxscore'];
        }
        foreach ($bylevel as $bloom => $v) {
            self::record($courseid, $userid, $cmid, $bloom, 'rubric', $v['score'] / $v['max'], $v['max']);
        }
        return count($bylevel);
    }

    /**
     * Store the Bloom scores of a finished quiz attempt.
     *
     * @param int $attemptid quiz_attempts id.
     * @return int Rows written.
     */
    public static function from_quiz_attempt(int $attemptid): int {
        global $DB;
        $attempt = $DB->get_record('quiz_attempts', ['id' => $attemptid]);
        if (!$attempt || $attempt->state !== 'finished' || $attempt->preview) {
            return 0;
        }
        // Tasks can run in another order than the attempts were handed in, and the latest attempt counts.
        $later = "quiz = ? AND userid = ? AND id > ? AND state = 'finished' AND preview = 0";
        if ($DB->record_exists_select('quiz_attempts', $later, [$attempt->quiz, $attempt->userid, $attempt->id])) {
            return 0;
        }
        $cm = get_coursemodule_from_instance('quiz', $attempt->quiz, 0, false, IGNORE_MISSING);
        if (!$cm) {
            return 0;
        }
        $quba = \question_engine::load_questions_usage_by_activity((int)$attempt->uniqueid);
        $marks = [];
        foreach ($quba->get_slots() as $slot) {
            $qa = $quba->get_question_attempt($slot);
            $max = (float)$qa->get_max_mark();
            $mark = $qa->get_mark();
            if ($max <= 0 || $mark === null) {
                continue;
            }
            $marks[] = ['questionid' => (int)$qa->get_question_id(), 'mark' => (float)$mark, 'max' => $max];
        }
        if (!$marks) {
            return 0;
        }
        $tags = \core_tag_tag::get_items_tags('core_question', 'question', array_column($marks, 'questionid'));
        $bylevel = [];
        foreach ($marks as $m) {
            foreach ($tags[$m['questionid']] ?? [] as $tag) {
                $bloom = bloom::normalise($tag->name);
                if ($bloom) {
                    $bylevel[$bloom]['mark'] = ($bylevel[$bloom]['mark'] ?? 0) + $m['mark'];
                    $bylevel[$bloom]['max'] = ($bylevel[$bloom]['max'] ?? 0) + $m['max'];
                }
            }
        }
        foreach ($bylevel as $bloom => $v) {
            self::record((int)$cm->course, (int)$attempt->userid, (int)$cm->id, $bloom, 'quiz', $v['mark'] / $v['max'], $v['max']);
        }
        return count($bylevel);
    }

    /**
     * Rebuild the mastery of a course from all three sources.
     *
     * @param int $courseid
     * @return int Rows written.
     */
    public static function rebuild_course(int $courseid): int {
        global $DB;
        $rows = 0;
        $start = time();
        // Latest finished attempt per student and quiz.
        $attempts = $DB->get_fieldset_sql("SELECT MAX(qa.id)
                                             FROM {quiz_attempts} qa
                                             JOIN {quiz} q ON q.id = qa.quiz
                                            WHERE q.course = ? AND qa.state = 'finished' AND qa.preview = 0
                                         GROUP BY qa.quiz, qa.userid", [$courseid]);
        foreach ($attempts as $attemptid) {
            $rows += self::from_quiz_attempt((int)$attemptid);
        }
        $rows += self::rebuild_rubrics($courseid);
        $rows += self::rebuild_activities($courseid);
        // What was not found again has no source any more: a deleted attempt, a removed tag or a withdrawn grade.
        $DB->delete_records_select('local_pulseboard_mastery', 'courseid = ? AND timemodified < ?', [$courseid, $start]);
        // Moodle keeps the attempts and grades of people who have left. They get no figures here.
        $DB->delete_records_select(
            'local_pulseboard_mastery',
            'courseid = ? AND userid NOT IN (SELECT ue.userid FROM {user_enrolments} ue
                                               JOIN {enrol} e ON e.id = ue.enrolid WHERE e.courseid = ?)',
            [$courseid, $courseid]
        );
        if ($rows) {
            mastery_updated::fire(\context_course::instance($courseid), null, ['source' => 'all', 'rows' => $rows]);
        }
        return $rows;
    }

    /**
     * Rubric fillings of all assignments of a course, graded in GradeFlow or anywhere else. Assignments
     * with blind marking are left out until the identities are revealed.
     *
     * @param int $courseid
     * @return int
     */
    private static function rebuild_rubrics(int $courseid): int {
        global $DB;
        $sql = "SELECT f.id, cm.id AS cmid, g.userid, g.attemptnumber, f.criterionid, c.description, l.score,
                       (SELECT MAX(l2.score) FROM {gradingform_rubric_levels} l2 WHERE l2.criterionid = c.id) AS maxscore
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module AND m.name = 'assign'
                  JOIN {assign} a ON a.id = cm.instance AND (a.blindmarking = 0 OR a.revealidentities = 1)
                  JOIN {context} ctx ON ctx.instanceid = cm.id AND ctx.contextlevel = :modlevel
                  JOIN {grading_areas} ga ON ga.contextid = ctx.id AND ga.component = 'mod_assign'
                       AND ga.areaname = 'submissions' AND ga.activemethod = 'rubric'
                  JOIN {grading_definitions} gd ON gd.areaid = ga.id AND gd.method = 'rubric'
                  JOIN {grading_instances} gi ON gi.definitionid = gd.id AND gi.status = :active
                  JOIN {assign_grades} g ON g.id = gi.itemid AND g.assignment = cm.instance
                  JOIN {gradingform_rubric_fillings} f ON f.instanceid = gi.id
                  JOIN {gradingform_rubric_criteria} c ON c.id = f.criterionid
                  JOIN {gradingform_rubric_levels} l ON l.id = f.levelid
                 WHERE cm.course = :courseid
              ORDER BY g.attemptnumber, f.id";
        $rs = $DB->get_recordset_sql($sql, ['modlevel' => CONTEXT_MODULE, 'courseid' => $courseid,
            'active' => \gradingform_instance::INSTANCE_STATUS_ACTIVE]);
        $grouped = [];
        $attempts = [];
        foreach ($rs as $r) {
            $key = $r->cmid . '-' . $r->userid;
            if (($attempts[$key] ?? null) !== (int)$r->attemptnumber) {
                // Only the latest graded attempt counts.
                $attempts[$key] = (int)$r->attemptnumber;
                $grouped[$key] = [];
            }
            $grouped[$key][] = ['criterionid' => (int)$r->criterionid, 'score' => (float)$r->score,
                'maxscore' => (float)$r->maxscore, 'bloom' => bloom::from_text((string)$r->description) ?? ''];
        }
        $rs->close();
        $rows = 0;
        foreach ($grouped as $key => $scores) {
            [$cmid, $userid] = array_map('intval', explode('-', $key));
            $rows += self::from_criterion_scores($courseid, $cmid, $userid, $scores);
        }
        return $rows;
    }

    /**
     * Completion of activities tagged with a Bloom level.
     *
     * @param int $courseid
     * @return int
     */
    private static function rebuild_activities(int $courseid): int {
        global $DB;
        $sql = "SELECT cmc.id, cm.id AS cmid, cmc.userid, cmc.completionstate, t.name AS tagname
                  FROM {course_modules} cm
                  JOIN {tag_instance} ti ON ti.itemid = cm.id AND ti.itemtype = 'course_modules' AND ti.component = 'core'
                  JOIN {tag} t ON t.id = ti.tagid
                  JOIN {course_modules_completion} cmc ON cmc.coursemoduleid = cm.id AND cmc.completionstate > 0
                 WHERE cm.course = :courseid AND " . $DB->sql_like('t.name', ':prefix');
        $rs = $DB->get_recordset_sql($sql, ['courseid' => $courseid, 'prefix' => 'bloom:%']);
        $rows = 0;
        foreach ($rs as $r) {
            $bloom = bloom::normalise($r->tagname);
            if ($bloom) {
                $score = (int)$r->completionstate === COMPLETION_COMPLETE_FAIL ? 0.0 : 1.0;
                self::record($courseid, (int)$r->userid, (int)$r->cmid, $bloom, 'activity', $score, 1);
                $rows++;
            }
        }
        $rs->close();
        return $rows;
    }

    /**
     * Weighted mastery per Bloom level for a set of students.
     *
     * @param int $courseid
     * @param int[] $userids Empty for nobody.
     * @return array{levels: array<string, float|null>, students: array<int, array<string, float>>}
     */
    public static function summary(int $courseid, array $userids): array {
        global $DB;
        $levels = array_fill_keys(bloom::LEVELS, null);
        $students = [];
        if (!$userids) {
            return ['levels' => $levels, 'students' => $students];
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['courseid'] = $courseid;
        $rs = $DB->get_recordset_sql("SELECT userid, bloomlevel, SUM(score * weight) AS points, SUM(weight) AS weight
                                        FROM {local_pulseboard_mastery}
                                       WHERE courseid = :courseid AND userid $insql
                                    GROUP BY userid, bloomlevel", $params);
        $totals = [];
        foreach ($rs as $r) {
            if ((float)$r->weight <= 0) {
                continue;
            }
            $value = (float)$r->points / (float)$r->weight;
            $students[(int)$r->userid][$r->bloomlevel] = $value;
            $totals[$r->bloomlevel][] = $value;
        }
        $rs->close();
        foreach ($totals as $level => $values) {
            // Each student counts once per level, so a student with many quizzes does not dominate.
            $levels[$level] = array_sum($values) / count($values);
        }
        return ['levels' => $levels, 'students' => $students];
    }
}
