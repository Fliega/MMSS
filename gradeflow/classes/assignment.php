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
 * Read access to assignments, submissions and rubrics for the grading workspace.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_gradeflow;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');
require_once($CFG->dirroot . '/grade/grading/lib.php');
require_once($CFG->dirroot . '/grade/grading/form/lib.php');

/**
 * Wraps mod_assign for the workspace. All reads go through the assign API or the core grading
 * tables, and blind marking is applied before any identity leaves this class.
 *
 * @package    local_gradeflow
 */
final class assignment {
    /** @var string Condition for grades x of the current attempt: a reopened attempt still has to be graded. */
    public const NEWERATTEMPT = "NOT EXISTS (SELECT 1
                                               FROM {assign_submission} later
                                              WHERE later.assignment = x.assignment AND later.userid = x.userid
                                                    AND later.latest = 1 AND later.attemptnumber > x.attemptnumber)";

    /** @var \assign The assignment. */
    public readonly \assign $assign;

    /** @var \context_module Module context. */
    public readonly \context_module $context;

    /** @var \cm_info|\stdClass Course module. */
    public readonly \stdClass|\cm_info $cm;

    /** @var \stdClass Course. */
    public readonly \stdClass $course;

    /**
     * Load an assignment by course module id.
     *
     * @param int $cmid
     */
    public function __construct(int $cmid) {
        [$course, $cm] = get_course_and_cm_from_cmid($cmid, 'assign');
        $this->course = $course;
        $this->cm = $cm;
        $this->context = \context_module::instance($cm->id);
        $this->assign = new \assign($this->context, $cm, $course);
    }

    /**
     * Check that the current user may grade here.
     */
    public function require_grader(): void {
        require_capability('mod/assign:grade', $this->context);
        require_capability('local/gradeflow:grade', $this->context);
        if (!get_config('local_gradeflow', 'enabled')) {
            throw new \moodle_exception('error:disabled', 'local_gradeflow');
        }
    }

    /**
     * Whether identities must be hidden from the current user.
     *
     * @return bool
     */
    public function is_blind(): bool {
        return $this->assign->is_blind_marking() && !has_capability('mod/assign:viewblinddetails', $this->context);
    }

    /**
     * Label for a student: full name, or the blind participant number.
     *
     * @param \stdClass $user
     * @return string
     */
    public function label(\stdClass $user): string {
        if ($this->is_blind()) {
            return get_string('hiddenuser', 'assign') . $this->assign->get_uniqueid_for_user($user->id);
        }
        return fullname($user, has_capability('moodle/site:viewfullnames', $this->context));
    }

    /**
     * Active rubric controller, or null for direct grading.
     *
     * @return \gradingform_rubric_controller|null
     */
    public function rubric(): ?\gradingform_rubric_controller {
        $manager = get_grading_manager($this->context, 'mod_assign', 'submissions');
        if ($manager->get_active_method() !== 'rubric') {
            return null;
        }
        $controller = $manager->get_controller('rubric');
        return $controller->is_form_available() ? $controller : null;
    }

    /**
     * Why grades of this assignment cannot be given in the workspace.
     *
     * @return string|null String id, null when the workspace can grade.
     */
    public function unsupported(): ?string {
        $method = get_grading_manager($this->context, 'mod_assign', 'submissions')->get_active_method();
        if ($method && $method !== 'rubric') {
            return 'error:method';
        }
        // With a rubric, Moodle itself turns the points into an item of the scale.
        if ((float)$this->assign->get_instance()->grade < 0 && !$this->rubric()) {
            return 'error:scale';
        }
        // Moodle 5.2 and later: several markers give marks, and the grade is calculated from them.
        if (method_exists($this->assign, 'is_using_multiple_marking') && $this->assign->is_using_multiple_marking()) {
            return 'error:multiplemarking';
        }
        return null;
    }

    /**
     * Whether Moodle would refuse a new grade: locked or overridden in the gradebook, or already released.
     *
     * @param int $userid
     * @param \stdClass|null $gradebook Result of grade_get_grades(), when several people are checked.
     * @return bool
     */
    public function is_locked(int $userid, ?\stdClass $gradebook = null): bool {
        return $this->assign->grading_disabled($userid, true, $gradebook)
            || (method_exists($this->assign, 'grading_locked') && $this->assign->grading_locked($userid));
    }

    /**
     * The submission of a student. In a team assignment it belongs to the group.
     *
     * @param int $userid
     * @return \stdClass|null
     */
    private function current_submission(int $userid): ?\stdClass {
        $submission = $this->assign->get_instance()->teamsubmission
            ? $this->assign->get_group_submission($userid, 0, false) : $this->assign->get_user_submission($userid, false);
        return $submission ?: null;
    }

    /**
     * When the grade or the feedback of a student was last saved. Tells a grader that somebody else was faster.
     *
     * @param \stdClass|false|null $grade Row of assign_grades.
     * @param \stdClass|false|null $comment Row of assignfeedback_comments.
     * @return int 0 when there is neither a grade nor feedback.
     */
    public static function grade_time($grade, $comment): int {
        $hascomment = $comment && trim((string)$comment->commenttext) !== '';
        $given = $grade && (($grade->grade !== null && $grade->grade >= 0) || $hascomment);
        return $given ? (int)$grade->timemodified : 0;
    }

    /**
     * Grade as people read it: a number, an item of the scale, or a dash without a grade.
     *
     * @param \stdClass|false|null $grade Row of assign_grades.
     * @return string
     */
    public function grade_text($grade): string {
        if (!$grade || $grade->grade === null || $grade->grade < 0) {
            return '-';
        }
        $max = (int)$this->assign->get_instance()->grade;
        return $max < 0 ? (string)(make_grades_menu($max)[(int)$grade->grade] ?? '-') : format_float((float)$grade->grade, 2);
    }

    /**
     * Cohort list for the workspace, in the order graders step through it.
     *
     * @return array{students: array, graded: int, total: int}
     */
    public function manifest(): array {
        global $DB;
        $group = groups_get_activity_group($this->cm, true);
        // With separate groups, 0 stands for "no group of your own" unless the grader may see all groups.
        if (!groups_group_visible((int)$group, $this->course, $this->cm)) {
            return ['students' => [], 'graded' => 0, 'total' => 0];
        }
        $users = $this->assign->list_participants($group ?: 0, false);
        if (!$users) {
            return ['students' => [], 'graded' => 0, 'total' => 0];
        }
        $instanceid = $this->assign->get_instance()->id;
        [$insql, $params] = $DB->get_in_or_equal(array_keys($users), SQL_PARAMS_NAMED);
        $params['assignment'] = $instanceid;
        $submitted = $DB->get_records_sql_menu("SELECT userid, MAX(timemodified)
                                                  FROM {assign_submission}
                                                 WHERE assignment = :assignment AND latest = 1 AND status = 'submitted'
                                                       AND userid $insql
                                              GROUP BY userid", $params);
        $params['assignment2'] = $instanceid;
        $graded = $DB->get_records_sql_menu("SELECT x.userid, MAX(x.grade)
                                               FROM {assign_grades} x
                                              WHERE x.assignment = :assignment2 AND x.grade >= 0 AND x.userid $insql
                                                    AND " . self::NEWERATTEMPT . "
                                           GROUP BY x.userid", $params);
        if ($this->assign->get_instance()->teamsubmission) {
            ['submitted' => $submitted, 'graded' => $graded] = local\team::state($this->assign->get_instance(), array_keys($users));
        }
        $blindids = [];
        if ($this->is_blind()) {
            $known = $DB->get_records_menu('assign_user_mapping', ['assignment' => $instanceid], '', 'userid, id');
            foreach ($users as $user) {
                $blindids[$user->id] = (int)($known[$user->id] ?? $this->assign->get_uniqueid_for_user($user->id));
            }
        }
        $students = [];
        foreach ($users as $user) {
            $students[] = [
                'userid' => (int)$user->id,
                'label' => $blindids ? get_string('hiddenuser', 'assign') . $blindids[$user->id] : $this->label($user),
                'submitted' => isset($submitted[$user->id]),
                'graded' => isset($graded[$user->id]),
                'sort' => $blindids ? $blindids[$user->id] : $user->lastname . ' ' . $user->firstname,
            ];
        }
        // Submitted work first, then by participant number or name.
        usort($students, fn($a, $b) => [$b['submitted'], $a['sort']] <=> [$a['submitted'], $b['sort']]);
        foreach ($students as &$s) {
            unset($s['sort']);
        }
        return ['students' => $students, 'graded' => count($graded), 'total' => count($students)];
    }

    /**
     * Participants the grader may see in any of the groups. The group that is chosen at the moment does not count: another tab can
     * change it while a grade is being written here.
     *
     * @return int[]
     */
    public function visible_ids(): array {
        $groupids = [0];
        if (
            groups_get_activity_groupmode($this->cm, $this->course) == SEPARATEGROUPS
            && !has_capability('moodle/site:accessallgroups', $this->context)
        ) {
            // Without a group of your own there is nobody to grade.
            $groupids = array_keys(groups_get_activity_allowed_groups($this->cm));
        }
        $userids = [];
        foreach ($groupids as $groupid) {
            $userids += $this->assign->list_participants($groupid, true);
        }
        return array_map('intval', array_keys($userids));
    }

    /**
     * Throw unless the grader may see the student.
     *
     * @param int $userid
     */
    public function require_participant(int $userid): void {
        if (!in_array($userid, $this->visible_ids(), true)) {
            throw new \moodle_exception('error:notparticipant', 'local_gradeflow');
        }
    }

    /**
     * Everything the workspace shows for one student.
     *
     * @param int $userid
     * @return array
     */
    public function submission(int $userid): array {
        global $DB;
        $user = \core_user::get_user($userid, '*', MUST_EXIST);
        if (!$this->assign->is_any_submission_plugin_enabled() && !$this->assign->get_instance()->grade) {
            throw new \moodle_exception('error:nothingtograde', 'local_gradeflow');
        }
        if (
            !is_enrolled($this->context, $user) && !$DB->record_exists(
                'assign_grades',
                ['assignment' => $this->assign->get_instance()->id, 'userid' => $userid]
            )
        ) {
            throw new \moodle_exception('error:notparticipant', 'local_gradeflow');
        }
        $submission = $this->current_submission($userid);
        $files = [];
        $onlinetext = '';
        if ($submission) {
            $fs = get_file_storage();
            $stored = $fs->get_area_files(
                $this->context->id,
                'assignsubmission_file',
                'submission_files',
                $submission->id,
                'filepath, filename',
                false
            );
            $n = 0;
            foreach ($stored as $file) {
                $n++;
                $ext = \core_text::strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION));
                $files[] = [
                    'name' => $this->is_blind() ? get_string('filenumber', 'local_gradeflow', $n) . ($ext ? '.' . $ext : '')
                        : $file->get_filename(),
                    'url' => \moodle_url::make_pluginfile_url(
                        $this->context->id,
                        'assignsubmission_file',
                        'submission_files',
                        $submission->id,
                        $file->get_filepath(),
                        $file->get_filename()
                    )->out(false),
                    'mimetype' => $file->get_mimetype(),
                    'ispdf' => $file->get_mimetype() === 'application/pdf',
                    'isimage' => (bool)$file->is_valid_image(),
                    'size' => display_size($file->get_filesize()),
                ];
            }
            $text = $DB->get_record('assignsubmission_onlinetext', ['submission' => $submission->id]);
            if ($text && trim((string)$text->onlinetext) !== '') {
                $html = file_rewrite_pluginfile_urls(
                    $text->onlinetext,
                    'pluginfile.php',
                    $this->context->id,
                    'assignsubmission_onlinetext',
                    'submissions_onlinetext',
                    $submission->id
                );
                $onlinetext = format_text($html, $text->onlineformat, ['context' => $this->context]);
            }
        }
        $grade = $this->assign->get_user_grade($userid, false);
        $comment = $grade ? $DB->get_record('assignfeedback_comments', ['grade' => $grade->id]) : null;
        $rubric = $this->rubric();
        $team = local\teammates::find($this, $userid);
        return [
            'userid' => $userid,
            'label' => $this->label($user),
            'status' => $submission ? $submission->status : 'new',
            'submitted' => $submission && $submission->status === 'submitted',
            'timemodified' => $submission ? (int)$submission->timemodified : 0,
            'files' => $files,
            'onlinetext' => $onlinetext,
            'grade' => ($grade && $grade->grade !== null && $grade->grade >= 0) ? (float)$grade->grade : null,
            'feedback' => $comment ? $this->feedback_text($comment) : '',
            'gradetime' => self::grade_time($grade, $comment),
            'criteria' => $rubric ? $this->rubric_state($rubric, $grade ? (int)$grade->id : 0) : [],
            'notes' => annotation_manager::list((int)$this->cm->id, $userid),
        ] + ($team ? ['team' => $team->export()] : []);
    }

    /**
     * Stored feedback comment as plain text, the way the workspace shows it. No filters: the text comes back when the grader
     * saves, and a smiley must not turn into the name of its picture.
     *
     * @param \stdClass $comment Row of assignfeedback_comments.
     * @return string
     */
    public function feedback_text(\stdClass $comment): string {
        return html_to_text(
            format_text($comment->commenttext, $comment->commentformat, ['context' => $this->context, 'filter' => false]),
            0,
            false
        );
    }

    /**
     * Criteria with levels and the current selection.
     *
     * @param \gradingform_rubric_controller $controller
     * @param int $gradeid assign_grades id, 0 when not graded yet.
     * @return array
     */
    public function rubric_state(\gradingform_rubric_controller $controller, int $gradeid): array {
        global $DB;
        $definition = $controller->get_definition();
        $selected = [];
        if ($gradeid) {
            $instance = $DB->get_records_select(
                'grading_instances',
                'definitionid = ? AND itemid = ? AND status = ?',
                [$definition->id, $gradeid, \gradingform_instance::INSTANCE_STATUS_ACTIVE],
                'timemodified DESC',
                'id',
                0,
                1
            );
            if ($instance) {
                $selected = $DB->get_records_menu(
                    'gradingform_rubric_fillings',
                    ['instanceid' => reset($instance)->id],
                    '',
                    'criterionid, levelid'
                );
            }
        }
        $criteria = [];
        foreach ($definition->rubric_criteria as $id => $c) {
            $levels = [];
            $max = 0;
            foreach ($c['levels'] as $levelid => $l) {
                $levels[] = ['id' => (int)$levelid, 'definition' => format_text(
                    $l['definition'],
                    $l['definitionformat'] ?? FORMAT_MOODLE,
                    ['context' => $this->context]
                ), 'score' => (float)$l['score'],
                    'selected' => isset($selected[$id]) && (int)$selected[$id] === (int)$levelid];
                $max = max($max, (float)$l['score']);
            }
            usort($levels, fn($a, $b) => $a['score'] <=> $b['score']);
            $criteria[] = [
                'id' => (int)$id,
                'description' => format_text(
                    trim(preg_replace('/\[bloom:\s*[a-z]+\]/i', '', $c['description'])),
                    $c['descriptionformat'] ?? FORMAT_MOODLE,
                    ['context' => $this->context]
                ),
                'bloom' => bloom::from_text((string)$c['description']),
                'maxscore' => $max,
                'levels' => $levels,
            ];
        }
        return $criteria;
    }

    /**
     * Maximum grade of the assignment (0 for scales and no grade).
     *
     * @return float
     */
    public function max_grade(): float {
        $grade = (float)$this->assign->get_instance()->grade;
        return $grade > 0 ? $grade : 0.0;
    }
}
