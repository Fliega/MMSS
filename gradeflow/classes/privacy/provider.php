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
 * Privacy provider of GradeFlow.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_gradeflow\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_gradeflow\local\legacy_data;

/**
 * Comment bank snippets, notes on submissions and grader preferences.
 *
 * Snippets live in the course context (course scope) or the user context (personal and site scope),
 * notes in the module context of the assignment, preferences in the user context.
 *
 * @package    local_gradeflow
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describe the stored data.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_gradeflow_comments', [
            'userid' => 'privacy:metadata:comments:userid',
            'snippettext' => 'privacy:metadata:comments:snippettext',
            'usagecount' => 'privacy:metadata:comments:usagecount',
            'timecreated' => 'privacy:metadata:timecreated',
        ], 'privacy:metadata:comments');
        $collection->add_database_table('local_gradeflow_annotations', [
            'userid' => 'privacy:metadata:annotations:userid',
            'graderid' => 'privacy:metadata:annotations:graderid',
            'payloadjson' => 'privacy:metadata:annotations:payloadjson',
            'timecreated' => 'privacy:metadata:timecreated',
        ], 'privacy:metadata:annotations');
        $collection->add_database_table('local_gradeflow_prefs', [
            'userid' => 'privacy:metadata:prefs:userid',
            'autoadvance' => 'privacy:metadata:prefs:autoadvance',
            'aitone' => 'privacy:metadata:prefs:aitone',
            'prefetchcount' => 'privacy:metadata:prefs:prefetchcount',
        ], 'privacy:metadata:prefs');
        $collection->add_subsystem_link('core_ai', [], 'privacy:metadata:core_ai');
        legacy_data::add_metadata($collection);
        return $collection;
    }

    /**
     * Contexts with data of a user.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        $params = ['userid' => $userid, 'userid2' => $userid, 'module' => CONTEXT_MODULE];
        $list->add_from_sql("SELECT ctx.id
                               FROM {local_gradeflow_annotations} a
                               JOIN {context} ctx ON ctx.instanceid = a.cmid AND ctx.contextlevel = :module
                              WHERE a.userid = :userid OR a.graderid = :userid2", $params);
        $list->add_from_sql("SELECT ctx.id
                               FROM {local_gradeflow_comments} c
                               JOIN {context} ctx ON ctx.instanceid = c.courseid AND ctx.contextlevel = :course
                              WHERE c.userid = :userid AND c.scope = 'course'", ['userid' => $userid, 'course' => CONTEXT_COURSE]);
        $list->add_from_sql(
            "SELECT ctx.id
                               FROM {context} ctx
                              WHERE ctx.instanceid = :userid AND ctx.contextlevel = :usercontext
                                    AND (EXISTS (SELECT 1 FROM {local_gradeflow_prefs} p WHERE p.userid = :userid2)
                                         OR EXISTS (SELECT 1 FROM {local_gradeflow_comments} c
                                                     WHERE c.userid = :userid3 AND c.scope <> 'course'))",
            ['userid' => $userid, 'userid2' => $userid, 'userid3' => $userid, 'usercontext' => CONTEXT_USER]
        );
        legacy_data::add_contexts($list, $userid);
        return $list;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        legacy_data::add_users($userlist);
        if ($context->contextlevel == CONTEXT_MODULE) {
            $userlist->add_from_sql(
                'userid',
                'SELECT userid FROM {local_gradeflow_annotations} WHERE cmid = ?',
                [$context->instanceid]
            );
            $userlist->add_from_sql(
                'graderid',
                'SELECT graderid FROM {local_gradeflow_annotations} WHERE cmid = ?',
                [$context->instanceid]
            );
        } else if ($context->contextlevel == CONTEXT_COURSE) {
            $userlist->add_from_sql('userid', "SELECT userid FROM {local_gradeflow_comments}
                                                WHERE courseid = ? AND scope = 'course'", [$context->instanceid]);
        } else if ($context->contextlevel == CONTEXT_USER) {
            $userlist->add_from_sql(
                'userid',
                'SELECT userid FROM {local_gradeflow_prefs} WHERE userid = ?',
                [$context->instanceid]
            );
            $userlist->add_from_sql('userid', "SELECT userid FROM {local_gradeflow_comments}
                                                WHERE userid = ? AND scope <> 'course'", [$context->instanceid]);
        }
    }

    /**
     * Export the data of a user.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;
        $sub = [get_string('pluginname', 'local_gradeflow')];
        foreach ($contextlist->get_contexts() as $context) {
            legacy_data::export($context, $userid);
            if ($context->contextlevel == CONTEXT_MODULE) {
                $rows = $DB->get_records_select(
                    'local_gradeflow_annotations',
                    'cmid = ? AND (userid = ? OR graderid = ?)',
                    [$context->instanceid, $userid, $userid],
                    'timecreated'
                );
                $notes = array_map(fn($r) => [
                    'aboutyou' => \core_privacy\local\request\transform::yesno((int)$r->userid === $userid),
                    'writtenbyyou' => \core_privacy\local\request\transform::yesno((int)$r->graderid === $userid),
                    'page' => (int)$r->pagenum,
                    'type' => $r->annotationtype,
                    'text' => json_decode($r->payloadjson, true)['text'] ?? '',
                    'timecreated' => \core_privacy\local\request\transform::datetime($r->timecreated),
                ], $rows);
                writer::with_context($context)->export_data($sub, (object)['notes' => array_values($notes)]);
            } else if ($context->contextlevel == CONTEXT_COURSE) {
                $rows = $DB->get_records(
                    'local_gradeflow_comments',
                    ['userid' => $userid, 'courseid' => $context->instanceid, 'scope' => 'course']
                );
                writer::with_context($context)->export_data($sub, (object)['snippets' => self::snippets($rows)]);
            } else if ($context->contextlevel == CONTEXT_USER && (int)$context->instanceid === $userid) {
                $prefs = $DB->get_record('local_gradeflow_prefs', ['userid' => $userid]);
                $rows = $DB->get_records_select('local_gradeflow_comments', "userid = ? AND scope <> 'course'", [$userid]);
                writer::with_context($context)->export_data($sub, (object)[
                    'preferences' => $prefs ? [
                        'autoadvance' => \core_privacy\local\request\transform::yesno($prefs->autoadvance),
                        'aitone' => $prefs->aitone,
                        'prefetchcount' => (int)$prefs->prefetchcount,
                    ] : null,
                    'snippets' => self::snippets($rows),
                ]);
            }
        }
    }

    /**
     * Export shape of snippets.
     *
     * @param array $rows
     * @return array
     */
    private static function snippets(array $rows): array {
        return array_values(array_map(fn($r) => [
            'text' => $r->snippettext,
            'scope' => $r->scope,
            'usagecount' => (int)$r->usagecount,
            'timecreated' => \core_privacy\local\request\transform::datetime($r->timecreated),
        ], $rows));
    }

    /**
     * Delete all data in a context.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        legacy_data::delete($context);
        if ($context->contextlevel == CONTEXT_MODULE) {
            $DB->delete_records('local_gradeflow_annotations', ['cmid' => $context->instanceid]);
        } else if ($context->contextlevel == CONTEXT_COURSE) {
            $DB->delete_records('local_gradeflow_comments', ['courseid' => $context->instanceid, 'scope' => 'course']);
        } else if ($context->contextlevel == CONTEXT_USER) {
            self::delete_user_level((int)$context->instanceid);
        }
    }

    /**
     * Delete the data of a user in the approved contexts.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            self::delete_users($context, [$userid]);
        }
    }

    /**
     * Delete the data of several users in one context.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        self::delete_users($userlist->get_context(), array_map('intval', $userlist->get_userids()));
    }

    /**
     * Delete users' data in a context. Notes written by a grader stay for the student and lose the author,
     * and so do course snippets, as after the deletion of the account (see \local_gradeflow\observer::user_deleted()).
     *
     * @param \context $context
     * @param int[] $userids
     */
    private static function delete_users(\context $context, array $userids): void {
        global $DB;
        if (!$userids) {
            return;
        }
        legacy_data::delete($context, $userids);
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        if ($context->contextlevel == CONTEXT_MODULE) {
            $params['cmid'] = $context->instanceid;
            $DB->delete_records_select('local_gradeflow_annotations', "cmid = :cmid AND userid $insql", $params);
            $DB->set_field_select('local_gradeflow_annotations', 'graderid', 0, "cmid = :cmid AND graderid $insql", $params);
        } else if ($context->contextlevel == CONTEXT_COURSE) {
            $params['courseid'] = $context->instanceid;
            $DB->set_field_select(
                'local_gradeflow_comments',
                'userid',
                0,
                "courseid = :courseid AND scope = 'course' AND userid $insql",
                $params
            );
        } else if ($context->contextlevel == CONTEXT_USER && in_array((int)$context->instanceid, $userids, true)) {
            self::delete_user_level((int)$context->instanceid);
        }
    }

    /**
     * Data held in the user context. Site-wide snippets are used by all graders: they stay and lose their author.
     *
     * @param int $userid
     */
    private static function delete_user_level(int $userid): void {
        global $DB;
        $DB->delete_records('local_gradeflow_prefs', ['userid' => $userid]);
        $DB->delete_records('local_gradeflow_comments', ['userid' => $userid, 'scope' => 'personal']);
        $DB->set_field('local_gradeflow_comments', 'userid', 0, ['userid' => $userid, 'scope' => 'site']);
    }
}
