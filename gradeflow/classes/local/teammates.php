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
 * The people who get one grade together in a team assignment.
 *
 * @package    local_gradeflow
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_gradeflow\local;

use local_gradeflow\assignment;
use local_gradeflow\grading_service;

/**
 * Finds the team of a learner and compares what its members have been given so far.
 *
 * The list is the one that assign::save_grade() uses for "Apply grades and feedback to entire group". Moodle leaves out members
 * without a word when the grader is not their marker, and does not look at separate groups at all. Both are counted here as
 * "hidden", so that a grade for the whole team can be refused.
 *
 * @package    local_gradeflow
 */
final class teammates {
    /** @var array|null What each member has at the moment, by user id. */
    private ?array $states = null;

    /**
     * Use find().
     *
     * @param assignment $assignment
     * @param int $userid The learner who is open.
     * @param string $name Name of the team.
     * @param int[] $userids All members the grader may see, the open learner included.
     * @param int $hidden Number of members the grader may not see or grade.
     */
    private function __construct(
        /** @var assignment The assignment. */
        private readonly assignment $assignment,
        /** @var int The learner who is open. */
        private readonly int $userid,
        /** @var string Name of the team. */
        private readonly string $name,
        /** @var int[] Members the grader may see. */
        public readonly array $userids,
        /** @var int Members the grader may not see or grade. */
        public readonly int $hidden
    ) {
    }

    /**
     * The team of a learner.
     *
     * @param assignment $assignment
     * @param int $userid
     * @return self|null Null when there is nobody to share a grade with.
     */
    public static function find(assignment $assignment, int $userid): ?self {
        $assign = $assignment->assign;
        $instance = $assign->get_instance();
        if (!$instance->teamsubmission) {
            return null;
        }
        $group = $assign->get_submission_group($userid);
        if (!$group) {
            // People in no team or in several hand in together as the default group. Until they did, they have nothing in common.
            $submission = $assign->get_group_submission($userid, 0, false);
            if ($instance->preventsubmissionnotingroup || !$submission || $submission->status === ASSIGN_SUBMISSION_STATUS_NEW) {
                return null;
            }
        }
        $groupid = $group ? (int)$group->id : 0;
        $members = $assign->get_submission_group_members($groupid, true, $assign->show_only_active_users());
        $userids = array_map(static fn($member) => (int)$member->id, array_values($members));
        if (!in_array($userid, $userids, true)) {
            return null;
        }
        $visible = array_values(array_intersect($userids, $assignment->visible_ids()));
        $hidden = count($userids) - count($visible) + self::count_unallocated($assignment, $groupid, $userids);
        if (count($visible) + $hidden < 2) {
            return null;
        }
        $name = $group ? format_string($group->name, true, ['context' => $assignment->context, 'escape' => false])
            : get_string('defaultteam', 'assign');
        return new self($assignment, $userid, $name, $visible, $hidden);
    }

    /**
     * Members who have another marker. They are missing in every list of participants that Moodle gives to this grader.
     *
     * @param assignment $assignment
     * @param int $groupid 0 for people without a team.
     * @param int[] $known Members on the list.
     * @return int
     */
    private static function count_unallocated(assignment $assignment, int $groupid, array $known): int {
        $instance = $assignment->assign->get_instance();
        if (
            !$instance->markingworkflow || !$instance->markingallocation
            || has_capability('mod/assign:manageallocations', $assignment->context)
        ) {
            return 0;
        }
        $users = get_enrolled_users($assignment->context, 'mod/assign:submit', $groupid, 'u.*', null, 0, 0, true);
        $users = (new \core_availability\info_module(\cm_info::create($assignment->cm)))->filter_user_list($users);
        $others = array_filter($users, static function ($user) use ($assignment, $groupid, $known) {
            $group = $assignment->assign->get_submission_group($user->id);
            return !in_array((int)$user->id, $known, true) && !$user->suspended && $user->auth !== 'nologin'
                && ($group ? (int)$group->id : 0) === $groupid;
        });
        return count($others);
    }

    /**
     * What each member has at the moment. Read once for all of them, since the default group can be a whole course.
     *
     * @return array User id => gradeid, gradetime, grade, levels, remarks, text, locked, record.
     */
    public function states(): array {
        global $CFG, $DB;
        if ($this->states !== null) {
            return $this->states;
        }
        require_once($CFG->libdir . '/gradelib.php');
        $assign = $this->assignment->assign;
        $instanceid = (int)$assign->get_instance()->id;
        $submission = $assign->get_group_submission($this->userid, 0, false);
        [$insql, $params] = $DB->get_in_or_equal($this->userids);
        $grades = $DB->get_records_select(
            'assign_grades',
            "assignment = ? AND attemptnumber = ? AND userid $insql",
            array_merge([$instanceid, (int)($submission->attemptnumber ?? 0)], $params)
        );
        $grades = array_column($grades, null, 'userid');
        $gradeids = array_column($grades, 'id');
        $comments = array_column($DB->get_records_list('assignfeedback_comments', 'grade', $gradeids), null, 'grade');
        $fillings = $this->fillings($gradeids);
        $gradebook = grade_get_grades($assign->get_course()->id, 'mod', 'assign', $instanceid, $this->userids);
        $this->states = [];
        foreach ($this->userids as $userid) {
            $grade = $grades[$userid] ?? null;
            $comment = $grade ? ($comments[$grade->id] ?? null) : null;
            $filled = $grade ? ($fillings[$grade->id] ?? []) : [];
            $this->states[$userid] = [
                'gradetime' => assignment::grade_time($grade, $comment),
                'grade' => $grade && $grade->grade !== null && $grade->grade >= 0 ? (float)$grade->grade : null,
                'levels' => array_map(static fn($filling) => (int)$filling->levelid, $filled),
                'remarks' => array_filter(array_map(static fn($filling) => trim((string)$filling->remark), $filled), 'strlen'),
                'text' => $comment ? $this->assignment->feedback_text($comment) : '',
                'locked' => $this->assignment->is_locked($userid, $gradebook),
                'record' => $grade,
            ];
        }
        return $this->states;
    }

    /**
     * Rubric fillings of several grades.
     *
     * @param int[] $gradeids
     * @return array Grade id => criterion id => filling.
     */
    private function fillings(array $gradeids): array {
        global $DB;
        $rubric = $this->assignment->rubric();
        if (!$rubric || !$gradeids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($gradeids);
        $instances = $DB->get_records_select_menu(
            'grading_instances',
            "definitionid = ? AND status = ? AND itemid $insql",
            array_merge([$rubric->get_definition()->id, \gradingform_instance::INSTANCE_STATUS_ACTIVE], $params),
            'timemodified, id',
            'id, itemid'
        );
        // The last one of each grade counts.
        $latest = array_flip($instances);
        $result = [];
        foreach ($DB->get_records_list('gradingform_rubric_fillings', 'instanceid', $latest, 'criterionid') as $filling) {
            $result[$instances[$filling->instanceid]][(int)$filling->criterionid] = $filling;
        }
        return $result;
    }

    /**
     * Whether two members have been given the same.
     *
     * @param array $a Entry of states().
     * @param array $b
     * @return bool
     */
    private static function alike(array $a, array $b): bool {
        // Nothing given yet is a state of its own, whatever Moodle keeps in its rows.
        if (!$a['gradetime'] || !$b['gradetime']) {
            return !$a['gradetime'] && !$b['gradetime'];
        }
        $samegrade = $a['grade'] === null || $b['grade'] === null ? $a['grade'] === $b['grade']
            : abs($a['grade'] - $b['grade']) < 0.00001;
        return $samegrade && $a['levels'] == $b['levels'] && $a['remarks'] == $b['remarks']
            && grading_service::same_text($a['text'], $b['text']);
    }

    /**
     * Whether a member already has the assessment that is about to be saved.
     *
     * @param array $state Entry of states().
     * @param array $new Keys rubric, grade, levels, remarks.
     * @return bool
     */
    private static function has_assessment(array $state, array $new): bool {
        if ($new['rubric']) {
            return $state['levels'] == $new['levels'] && $state['remarks'] == $new['remarks'];
        }
        return $state['grade'] === null || $new['grade'] === null ? $state['grade'] === $new['grade']
            : abs($state['grade'] - $new['grade']) < 0.00001;
    }

    /**
     * Members whose grade Moodle would leave as it is, although it differs from the new one.
     *
     * @param array $new The new assessment, see has_assessment().
     * @return string[] Their labels.
     */
    public function locked(array $new): array {
        $locked = array_filter($this->states(), static fn($state) => $state['locked'] && !self::has_assessment($state, $new));
        return array_values(array_intersect_key($this->labels(), $locked));
    }

    /**
     * Members who would lose a grade or feedback of their own.
     *
     * What everybody has is no conflict: the grader sees it in the form and changes it. A difference is one, until the grader has
     * agreed to replace exactly what is there now.
     *
     * @param array $new The new assessment, see has_assessment(), and its feedback as text.
     * @param string[] $agreed User id => token of a conflict the grader has seen.
     * @return array List of userid, label, grade and token.
     */
    public function conflicts(array $new, array $agreed): array {
        $states = $this->states();
        $conflicts = [];
        foreach ($this->labels() as $userid => $label) {
            $state = $states[$userid];
            $done = self::has_assessment($state, $new) && grading_service::same_text($state['text'], $new['text']);
            if (!$state['gradetime'] || $done || self::alike($state, $states[$this->userid])) {
                continue;
            }
            $token = md5(json_encode([$state['gradetime'], $state['grade'], $state['levels'], $state['remarks'], $state['text']]));
            if (($agreed[$userid] ?? '') !== $token) {
                $conflicts[] = ['userid' => $userid, 'label' => $label,
                    'grade' => $this->assignment->grade_text($state['record']), 'token' => $token];
            }
        }
        return $conflicts;
    }

    /**
     * Names of the members, or their numbers with blind marking, in the order of the list.
     *
     * @return string[] By user id.
     */
    private function labels(): array {
        global $DB;
        $labels = [];
        foreach ($DB->get_records_list('user', 'id', $this->userids, 'lastname, firstname, id') as $user) {
            $labels[(int)$user->id] = $this->assignment->label($user);
        }
        if ($this->assignment->is_blind()) {
            // The order of the names would give them away.
            natsort($labels);
        }
        return $labels;
    }

    /**
     * What the page shows beside the button.
     *
     * @return array
     */
    public function export(): array {
        global $DB;
        $assign = $this->assignment->assign;
        $states = $this->states();
        $submitted = null;
        if ($assign->get_instance()->requireallteammemberssubmit) {
            [$insql, $params] = $DB->get_in_or_equal($this->userids);
            $submitted = $DB->get_records_select_menu(
                'assign_submission',
                "assignment = ? AND latest = 1 AND status = ? AND userid $insql",
                array_merge([$assign->get_instance()->id, ASSIGN_SUBMISSION_STATUS_SUBMITTED], $params),
                '',
                'userid, id'
            );
        }
        $members = [];
        $whole = !$this->hidden;
        foreach ($this->labels() as $userid => $label) {
            $state = $states[$userid];
            $different = !self::alike($state, $states[$this->userid]);
            $whole = $whole && !$different && !$state['locked'];
            $members[] = [
                'userid' => $userid,
                'label' => $label,
                'grade' => $this->assignment->grade_text($state['record']),
                'different' => $different,
                'locked' => $state['locked'],
                'missing' => $submitted !== null && !isset($submitted[$userid]),
            ];
        }
        return [
            // The name of a team can tell who is in it.
            'name' => $this->assignment->is_blind() ? '' : $this->name,
            'whole' => $whole,
            'hidden' => $this->hidden,
            'members' => $members,
        ];
    }
}
