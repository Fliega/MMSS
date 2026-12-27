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
 * Work that was due, and who has handed it in, completed it or does not have to do it.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_pulseboard\local;

/**
 * Finds the work that was due in the last 60 days and who has not done it.
 *
 * Hidden activities do not count. Work of a group counts for all its members, and a student with a later
 * date of their own (extension or exception) or without access to the activity is not expected to have done it.
 *
 * @package    local_pulseboard
 */
final class milestones {
    /** @var array<int, int> Number of finished items for each student. */
    private array $done = [];

    /** @var array<int, int> Number of items a student did not have to do. */
    private array $excused = [];

    /** @var int[] Students to look at. */
    private readonly array $userids;

    /**
     * Set the course, the students and the time.
     *
     * @param int $courseid
     * @param int[] $userids
     * @param int $now
     */
    public function __construct(
        /** @var int Course */
        private readonly int $courseid,
        array $userids,
        /** @var int Reference time */
        private readonly int $now
    ) {
        $this->userids = array_combine($userids, $userids);
    }

    /**
     * Count the items.
     *
     * @return array{due: int, done: array<int, int>, excused: array<int, int>}
     */
    public function count(): array {
        $due = 0;
        foreach ($this->items() as $cm) {
            $due++;
            [$done, $later] = match ($cm->modname) {
                'assign' => [$this->submitted($cm), $this->later_assignment($cm)],
                'quiz' => [$this->attempted($cm), $this->later_quiz($cm)],
                default => [$this->completed($cm), []],
            };
            $done = array_flip($done);
            $excused = array_flip($later) + $this->without_access($cm);
            foreach ($this->userids as $userid) {
                if (isset($done[$userid])) {
                    $this->done[$userid] = ($this->done[$userid] ?? 0) + 1;
                } else if (isset($excused[$userid])) {
                    $this->excused[$userid] = ($this->excused[$userid] ?? 0) + 1;
                }
            }
        }
        return ['due' => $due, 'done' => $this->done, 'excused' => $this->excused];
    }

    /**
     * Visible activities that were due.
     *
     * @return \cm_info[]
     */
    private function items(): array {
        global $DB;
        $modinfo = get_fast_modinfo($this->courseid, -1);
        $due = $DB->get_records_menu('assign', ['course' => $this->courseid], '', 'id, duedate');
        // Assignments that accept submissions: an enabled submission plugin other than comments.
        $online = $DB->get_records_sql_menu("SELECT DISTINCT pc.assignment, 1 AS online
                                               FROM {assign_plugin_config} pc
                                               JOIN {assign} a ON a.id = pc.assignment
                                              WHERE a.course = ? AND pc.subtype = 'assignsubmission' AND pc.plugin <> 'comments'
                                                    AND pc.name = 'enabled' AND " . $DB->sql_compare_text('pc.value') . " = '1'", [
            $this->courseid,
        ]);
        $closing = $DB->get_records_menu('quiz', ['course' => $this->courseid], '', 'id, timeclose');
        $items = [];
        foreach ($modinfo->get_cms() as $cm) {
            if (!$cm->visible || $cm->deletioninprogress) {
                continue;
            }
            $time = match ($cm->modname) {
                'assign' => isset($online[$cm->instance]) ? (int)($due[$cm->instance] ?? 0) : 0,
                'quiz' => (int)($closing[$cm->instance] ?? 0),
                default => $cm->completion ? (int)$cm->completionexpected : 0,
            };
            if ($time > $this->now - 60 * DAYSECS && $time < $this->now) {
                $items[] = $cm;
            }
        }
        return $items;
    }

    /**
     * Students who handed in, on their own or through their group.
     *
     * @param \cm_info $cm
     * @return int[]
     */
    private function submitted(\cm_info $cm): array {
        global $DB;
        $assign = $DB->get_record('assign', ['id' => $cm->instance], 'id, teamsubmission, teamsubmissiongroupingid');
        $where = ['assignment' => $cm->instance, 'latest' => 1, 'status' => 'submitted'];
        if (!$assign->teamsubmission) {
            return $DB->get_fieldset('assign_submission', 'userid', $where);
        }
        $groups = array_flip($DB->get_fieldset('assign_submission', 'groupid', $where + ['userid' => 0]));
        $memberships = [];
        // Teams are made of the groups for participation only.
        foreach (groups_get_all_groups($this->courseid, 0, (int)$assign->teamsubmissiongroupingid, 'g.id', true, true) as $group) {
            foreach (array_keys($group->members) as $userid) {
                $memberships[$userid][] = (int)$group->id;
            }
        }
        // Like the assignment itself: people in no group or in several groups hand in as the default group 0.
        return array_filter($this->userids, static function ($userid) use ($groups, $memberships) {
            $own = $memberships[$userid] ?? [];
            return isset($groups[count($own) === 1 ? $own[0] : 0]);
        });
    }

    /**
     * Students with an extension or an exception that still runs.
     *
     * @param \cm_info $cm
     * @return int[]
     */
    private function later_assignment(\cm_info $cm): array {
        global $DB;
        $extended = $DB->get_fieldset_select(
            'assign_user_flags',
            'userid',
            'assignment = ? AND extensionduedate > ?',
            [$cm->instance, $this->now]
        );
        return array_merge($extended, $this->later('assign_overrides', 'assignid', 'duedate', (int)$cm->instance));
    }

    /**
     * Students with a finished attempt.
     *
     * @param \cm_info $cm
     * @return int[]
     */
    private function attempted(\cm_info $cm): array {
        global $DB;
        // Newer versions of Moodle have the state "submitted" until the attempt is graded.
        return $DB->get_fieldset_select(
            'quiz_attempts',
            'DISTINCT userid',
            "quiz = ? AND preview = 0 AND state IN ('submitted', 'finished')",
            [$cm->instance]
        );
    }

    /**
     * Students for whom the quiz is still open.
     *
     * @param \cm_info $cm
     * @return int[]
     */
    private function later_quiz(\cm_info $cm): array {
        return $this->later('quiz_overrides', 'quiz', 'timeclose', (int)$cm->instance);
    }

    /**
     * Students with an exception whose date is still to come or was taken away. The exception of a person counts
     * before that of a group.
     *
     * @param string $table
     * @param string $key Column of the activity.
     * @param string $date Column of the date.
     * @param int $instance
     * @return int[]
     */
    private function later(string $table, string $key, string $date, int $instance): array {
        global $DB;
        $own = [];
        $group = [];
        $sql = "SELECT o.id, o.userid, o.groupid, o.$date AS enddate FROM {{$table}} o WHERE o.$key = ? AND o.$date IS NOT NULL";
        foreach ($DB->get_records_sql($sql, [$instance]) as $override) {
            $open = !(int)$override->enddate || (int)$override->enddate > $this->now;
            if ($override->userid) {
                $own[(int)$override->userid] = $open;
            } else if ($open) {
                $group += array_fill_keys(array_keys(groups_get_members((int)$override->groupid, 'u.id', 'u.id')), true);
            }
        }
        return array_keys(array_filter($own + $group));
    }

    /**
     * Students who completed the activity.
     *
     * @param \cm_info $cm
     * @return int[]
     */
    private function completed(\cm_info $cm): array {
        global $DB;
        return $DB->get_fieldset_select(
            'course_modules_completion',
            'userid',
            'coursemoduleid = ? AND completionstate IN (1, 2)',
            [$cm->id]
        );
    }

    /**
     * Students who cannot open the activity because of a restriction, for example to another group.
     *
     * @param \cm_info $cm
     * @return array<int, int> Student ids as keys.
     */
    private function without_access(\cm_info $cm): array {
        $section = $cm->get_section_info();
        if (!$cm->availability && !$section->availability) {
            return [];
        }
        $users = array_map(static fn($userid) => (object)['id' => $userid], $this->userids);
        $allowed = (new \core_availability\info_module($cm))->filter_user_list($users);
        return array_diff_key($this->userids, $allowed);
    }
}
