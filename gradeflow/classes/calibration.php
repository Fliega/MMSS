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
 * Inter-rater calibration statistics.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_gradeflow;

/**
 * Compares graders of one assignment: how many they graded, their mean and spread, and their
 * mean score per rubric criterion. Large gaps between graders on a criterion are flagged.
 *
 * @package    local_gradeflow
 */
final class calibration {
    /**
     * Statistics for an assignment.
     *
     * @param assignment $assignment
     * @return array Template context.
     */
    public static function export(assignment $assignment): array {
        global $DB;
        $instanceid = $assignment->assign->get_instance()->id;
        $rows = $DB->get_records_sql("SELECT g.id, g.grader, g.grade, g.userid, g.attemptnumber
                                        FROM {assign_grades} g
                                       WHERE g.assignment = ? AND g.grade >= 0 AND g.grader > 0
                                    ORDER BY g.id", [$instanceid]);
        $rubric = $assignment->rubric();
        $fillings = $rows && $rubric ? $DB->get_records_sql(
            "SELECT f.id, i.itemid, i.raterid, f.criterionid, l.score
               FROM {grading_instances} i
               JOIN {gradingform_rubric_fillings} f ON f.instanceid = i.id
               JOIN {gradingform_rubric_levels} l ON l.id = f.levelid
              WHERE i.definitionid = ? AND i.status = ?
           ORDER BY f.criterionid, f.id",
            [$rubric->get_definition()->id, \gradingform_instance::INSTANCE_STATUS_ACTIVE]
        ) : [];
        $repeated = self::repeated($assignment, $rows, $fillings);
        $rows = array_diff_key($rows, $repeated);
        $bygrader = [];
        foreach ($rows as $r) {
            $bygrader[(int)$r->grader][] = (float)$r->grade;
        }
        $graders = [];
        $names = $bygrader ? $DB->get_records_list(
            'user',
            'id',
            array_keys($bygrader),
            '',
            'id, ' . implode(', ', \core_user\fields::get_name_fields())
        ) : [];
        $max = $assignment->max_grade();
        foreach ($bygrader as $graderid => $grades) {
            $n = count($grades);
            $mean = array_sum($grades) / $n;
            $sd = $n > 1 ? sqrt(array_sum(array_map(fn($g) => ($g - $mean) ** 2, $grades)) / ($n - 1)) : 0.0;
            $graders[$graderid] = [
                'graderid' => $graderid,
                'name' => isset($names[$graderid]) ? fullname($names[$graderid]) : '?',
                'count' => $n,
                'mean' => format_float($mean, 2),
                'meanpct' => $max > 0 ? round($mean / $max * 100) : null,
                'sd' => format_float($sd, 2),
                'criteria' => [],
            ];
        }

        $criteria = [];
        if ($rubric && $graders) {
            $matrix = [];
            foreach ($fillings as $s) {
                if (isset($repeated[$s->itemid])) {
                    continue;
                }
                $matrix[(int)$s->criterionid][(int)$s->raterid][] = (float)$s->score;
            }
            $threshold = (float)(get_config('local_gradeflow', 'calibrationgap') ?: 15);
            foreach ($assignment->rubric_state($rubric, 0) as $c) {
                $means = [];
                foreach ($matrix[$c['id']] ?? [] as $rater => $values) {
                    $means[$rater] = array_sum($values) / count($values);
                }
                $gap = count($means) > 1 && $c['maxscore'] > 0 ? (max($means) - min($means)) / $c['maxscore'] * 100 : 0;
                $cells = [];
                foreach ($graders as $graderid => $g) {
                    $cells[] = ['value' => isset($means[$graderid]) ? format_float($means[$graderid], 1) : '-'];
                }
                $criteria[] = [
                    'description' => shorten_text(html_to_text($c['description'], 0, false), 80),
                    'cells' => $cells,
                    'gap' => round($gap),
                    'flag' => $gap >= $threshold,
                ];
            }
        }
        return [
            'name' => format_string($assignment->assign->get_instance()->name, true, ['context' => $assignment->context,
                'escape' => false]),
            'graders' => array_values($graders),
            'hasgraders' => !empty($graders),
            'criteria' => $criteria,
            'hascriteria' => !empty($criteria),
            'maxgrade' => format_float($max, 2),
        ];
    }

    /**
     * Grades that repeat the one of another member of the same team. A team is one decision of the grader. Counted once for each
     * member, large teams would move the mean and hide how much a grader varies.
     *
     * @param assignment $assignment
     * @param \stdClass[] $grades Rows of assign_grades by id.
     * @param \stdClass[] $fillings Rubric scores with itemid, criterionid and score.
     * @return array<int, true> By grade id.
     */
    private static function repeated(assignment $assignment, array $grades, array $fillings): array {
        $instance = $assignment->assign->get_instance();
        if (!$instance->teamsubmission) {
            return [];
        }
        $scores = [];
        foreach ($fillings as $filling) {
            $scores[$filling->itemid][] = $filling->criterionid . ':' . (float)$filling->score;
        }
        $seen = [];
        $repeated = [];
        foreach ($grades as $id => $grade) {
            $group = $assignment->assign->get_submission_group($grade->userid);
            if (!$group && $instance->preventsubmissionnotingroup) {
                // Without a team there is no common work.
                continue;
            }
            $key = implode('/', [$group ? $group->id : 0, $grade->grader, $grade->attemptnumber, (float)$grade->grade,
                implode(',', $scores[$id] ?? [])]);
            if (isset($seen[$key])) {
                $repeated[$id] = true;
            }
            $seen[$key] = true;
        }
        return $repeated;
    }
}
