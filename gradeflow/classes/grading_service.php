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
 * Saves grades, rubric fillings and feedback through the assignment API.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_gradeflow;

use local_gradeflow\event\rubric_graded;

/**
 * Saves an assessment with assign::save_grade(), the same path as the core grading form and
 * the mod_assign_save_grade web service. Gradebook updates, grade history, marking workflow,
 * blind marking and mod_assign events all stay native. GradeFlow stores no grades of its own.
 *
 * @package    local_gradeflow
 */
final class grading_service {
    /**
     * Save a grade.
     *
     * @param assignment $assignment
     * @param int $userid Student.
     * @param float|null $grade Direct grade, used when no rubric is active.
     * @param array $levels criterionid => levelid for rubric grading.
     * @param string $feedback Plain text feedback, stored as HTML in the feedback comments plugin.
     * @return array{grade: float|null, graded: bool}
     */
    public static function save(assignment $assignment, int $userid, ?float $grade, array $levels, string $feedback): array {
        $assignment->require_grader();
        $data = (object)[
            'attemptnumber' => -1,
            'addattempt' => 0,
            'applytoall' => 0,
        ];
        $rubric = $assignment->rubric();
        $scores = [];
        if ($rubric) {
            $criteria = [];
            foreach ($assignment->rubric_state($rubric, 0) as $criterion) {
                $levelid = (int)($levels[$criterion['id']] ?? 0);
                $level = array_values(array_filter($criterion['levels'], fn($l) => $l['id'] === $levelid))[0] ?? null;
                if (!$level) {
                    throw new \moodle_exception('error:rubricincomplete', 'local_gradeflow');
                }
                $criteria[$criterion['id']] = ['levelid' => $levelid, 'remark' => ''];
                $scores[] = ['criterionid' => $criterion['id'], 'score' => $level['score'],
                    'maxscore' => $criterion['maxscore'], 'bloom' => $criterion['bloom'] ?? ''];
            }
            $data->advancedgrading = ['criteria' => $criteria];
        } else if ($grade !== null) {
            $max = $assignment->max_grade();
            if ($grade < 0 || ($max > 0 && $grade > $max)) {
                throw new \moodle_exception('error:graderange', 'local_gradeflow', '', format_float($max, 2));
            }
            $data->grade = $grade;
        }
        $feedback = trim($feedback);
        $data->assignfeedbackcomments_editor = [
            'text' => $feedback === '' ? '' : text_to_html(s($feedback), false, false, true),
            'format' => FORMAT_HTML,
        ];
        $assignment->assign->save_grade($userid, $data);

        $saved = $assignment->assign->get_user_grade($userid, false);
        $value = ($saved && $saved->grade !== null && $saved->grade >= 0) ? (float)$saved->grade : null;
        if ($rubric && $scores) {
            rubric_graded::fire($assignment->context, (int)$saved->id, [
                'criterion_scores' => $scores,
                'grade' => $value,
                'maxgrade' => $assignment->max_grade(),
            ], $userid);
        }
        return ['grade' => $value, 'graded' => $value !== null];
    }
}
