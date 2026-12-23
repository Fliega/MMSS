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
 * The reusable comment bank.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_gradeflow;

use local_gradeflow\event\comment_bank_seeded;
use local_gradeflow\event\comment_created;
use local_gradeflow\event\comment_deleted;

/**
 * Personal, course and site snippets, ranked by how often graders use them.
 *
 * @package    local_gradeflow
 */
final class comment_bank {
    /** @var string[] Scopes. */
    public const SCOPES = ['personal', 'course', 'site'];

    /**
     * Snippets visible to a grader in a course.
     *
     * @param int $userid
     * @param int $courseid
     * @param string $query Optional search text.
     * @param int $limit
     * @return array
     */
    public static function list(int $userid, int $courseid, string $query = '', int $limit = 40): array {
        global $DB;
        $where = "((scope = 'personal' AND userid = :userid) OR (scope = 'course' AND courseid = :courseid)
                   OR scope = 'site')";
        $params = ['userid' => $userid, 'courseid' => $courseid];
        if (trim($query) !== '') {
            $where .= ' AND (' . $DB->sql_like('snippettext', ':q1', false) . ' OR ' . $DB->sql_like('criterionhint', ':q2', false)
                . ')';
            $params['q1'] = '%' . $DB->sql_like_escape(trim($query)) . '%';
            $params['q2'] = $params['q1'];
        }
        $records = $DB->get_records_select(
            'local_gradeflow_comments',
            $where,
            $params,
            'usagecount DESC, id DESC',
            'id, userid, scope, criterionhint, snippettext, usagecount, source',
            0,
            $limit
        );
        $out = [];
        foreach ($records as $r) {
            $out[] = [
                'id' => (int)$r->id,
                'text' => $r->snippettext,
                'scope' => $r->scope,
                'hint' => (string)$r->criterionhint,
                'usage' => (int)$r->usagecount,
                'own' => (int)$r->userid === $userid,
                'source' => $r->source,
            ];
        }
        return $out;
    }

    /**
     * Add a snippet.
     *
     * @param int $courseid
     * @param string $text
     * @param string $scope
     * @param string $hint
     * @return int
     */
    public static function create(int $courseid, string $text, string $scope, string $hint = ''): int {
        global $DB, $USER;
        $text = trim($text);
        if ($text === '' || \core_text::strlen($text) > 2000) {
            throw new \moodle_exception('error:snippetlength', 'local_gradeflow');
        }
        if (!in_array($scope, self::SCOPES, true)) {
            $scope = 'personal';
        }
        $coursecontext = \context_course::instance($courseid);
        if ($scope === 'course') {
            require_capability('local/gradeflow:sharecomments', $coursecontext);
        }
        if ($scope === 'site') {
            require_capability('local/gradeflow:sharecomments', $coursecontext);
            if (!get_config('local_gradeflow', 'allowsitecomments')) {
                throw new \moodle_exception('error:sitecommentsoff', 'local_gradeflow');
            }
            // Every grader of the site sees these, so publishing them is up to administrators.
            require_capability('moodle/site:config', \context_system::instance());
        }
        $now = time();
        $id = $DB->insert_record('local_gradeflow_comments', (object)[
            'userid' => (int)$USER->id,
            'courseid' => $scope === 'course' ? $courseid : 0,
            'scope' => $scope,
            'criterionhint' => $hint !== '' ? \core_text::substr(trim($hint), 0, 255) : null,
            'snippettext' => $text,
            'source' => 'manual',
            'usagecount' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        comment_created::fire($coursecontext, $id, ['scope' => $scope]);
        return $id;
    }

    /**
     * Delete a snippet the user owns, or a shared one they may manage.
     *
     * @param int $id
     * @param int $courseid Course the request comes from.
     */
    public static function delete(int $id, int $courseid): void {
        global $DB, $USER;
        $record = $DB->get_record('local_gradeflow_comments', ['id' => $id], '*', MUST_EXIST);
        $context = \context_course::instance($courseid);
        if ((int)$record->userid !== (int)$USER->id) {
            if ($record->scope === 'personal' || ($record->scope === 'course' && (int)$record->courseid !== $courseid)) {
                throw new \moodle_exception('nopermissions', 'error', '', get_string('delete'));
            }
            if ($record->scope === 'site') {
                require_capability('moodle/site:config', \context_system::instance());
            } else {
                require_capability('local/gradeflow:sharecomments', $context);
            }
        }
        $DB->delete_records('local_gradeflow_comments', ['id' => $id]);
        comment_deleted::fire($context, $id, ['scope' => $record->scope], null, $record);
    }

    /**
     * Count one use of a snippet.
     *
     * @param int $id
     */
    public static function used(int $id): void {
        global $DB;
        $DB->execute('UPDATE {local_gradeflow_comments} SET usagecount = usagecount + 1 WHERE id = ?', [$id]);
    }

    /**
     * Seed course snippets from the rubric levels of assignments. Used when CourseForge forges
     * assignments, so graders start with feedback that matches the criteria.
     *
     * @param int $courseid
     * @param int[] $cmids
     * @return int Number of snippets created.
     */
    public static function seed_from_rubrics(int $courseid, array $cmids): int {
        global $DB;
        $created = 0;
        $now = time();
        foreach ($cmids as $cmid) {
            try {
                $assignment = new assignment((int)$cmid);
            } catch (\Throwable $e) {
                debugging('GradeFlow could not seed comments for cm ' . (int)$cmid . ': ' . $e->getMessage(), DEBUG_DEVELOPER);
                continue;
            }
            $rubric = $assignment->rubric();
            if (!$rubric) {
                continue;
            }
            foreach ($assignment->rubric_state($rubric, 0) as $criterion) {
                $hint = \core_text::substr(trim(html_to_text($criterion['description'], 0, false)), 0, 255);
                foreach ($criterion['levels'] as $level) {
                    $text = trim(html_to_text($level['definition'], 0, false));
                    if (
                        $text === '' || $DB->record_exists_select(
                            'local_gradeflow_comments',
                            "courseid = ? AND scope = 'course' AND " . $DB->sql_compare_text('snippettext') . ' = ' .
                            $DB->sql_compare_text('?'),
                            [$courseid, $text]
                        )
                    ) {
                        continue;
                    }
                    $DB->insert_record('local_gradeflow_comments', (object)[
                        'userid' => 0, 'courseid' => $courseid, 'scope' => 'course', 'criterionhint' => $hint,
                        'snippettext' => $text, 'source' => 'courseforge', 'usagecount' => 0,
                        'timecreated' => $now, 'timemodified' => $now,
                    ]);
                    $created++;
                }
            }
        }
        if ($created) {
            comment_bank_seeded::fire(\context_course::instance($courseid), null, ['count' => $created]);
        }
        return $created;
    }
}
