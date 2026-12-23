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
 * Privacy provider of CourseForge.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_courseforge\audit_ledger;
use local_courseforge\local\legacy_data;

/**
 * Privacy provider.
 *
 * Blueprints belong to the course context. Prompt templates and the audit ledger are
 * institutional records and are reported in the system context. On erasure the ledger keeps
 * the spending row but replaces the user id with 0 and rebuilds the hash chain.
 *
 * @package    local_courseforge
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describe stored data.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_courseforge_blueprints', [
            'userid' => 'privacy:metadata:blueprints:userid',
            'title' => 'privacy:metadata:blueprints:title',
            'instructions' => 'privacy:metadata:blueprints:instructions',
            'blueprintjson' => 'privacy:metadata:blueprints:blueprintjson',
            'timecreated' => 'privacy:metadata:timecreated',
        ], 'privacy:metadata:blueprints');
        $collection->add_database_table('local_courseforge_templates', [
            'authorid' => 'privacy:metadata:templates:authorid',
            'name' => 'privacy:metadata:templates:name',
            'systemprompt' => 'privacy:metadata:templates:systemprompt',
        ], 'privacy:metadata:templates');
        $collection->add_database_table('local_courseforge_audit', [
            'userid' => 'privacy:metadata:audit:userid',
            'courseid' => 'privacy:metadata:audit:courseid',
            'prompttokens' => 'privacy:metadata:audit:tokens',
            'costamount' => 'privacy:metadata:audit:costamount',
            'timecreated' => 'privacy:metadata:timecreated',
        ], 'privacy:metadata:audit');
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:files');
        $collection->add_subsystem_link('core_ai', [], 'privacy:metadata:ai');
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
        $list->add_from_sql("SELECT ctx.id
                               FROM {local_courseforge_blueprints} b
                               JOIN {context} ctx ON ctx.instanceid = b.courseid AND ctx.contextlevel = :level
                              WHERE b.userid = :userid", ['level' => CONTEXT_COURSE, 'userid' => $userid]);
        $list->add_from_sql(
            "SELECT ctx.id FROM {context} ctx
                              WHERE ctx.contextlevel = :level
                                AND (EXISTS (SELECT 1 FROM {local_courseforge_templates} t WHERE t.authorid = :u1)
                                     OR EXISTS (SELECT 1 FROM {local_courseforge_audit} a WHERE a.userid = :u2))",
            ['level' => CONTEXT_SYSTEM, 'u1' => $userid, 'u2' => $userid]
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
        if ($context->contextlevel == CONTEXT_COURSE) {
            $userlist->add_from_sql(
                'userid',
                "SELECT userid FROM {local_courseforge_blueprints} WHERE courseid = ?",
                [$context->instanceid]
            );
        } else if ($context->contextlevel == CONTEXT_SYSTEM) {
            $userlist->add_from_sql('authorid', "SELECT authorid FROM {local_courseforge_templates} WHERE authorid > 0", []);
            $userlist->add_from_sql('userid', "SELECT userid FROM {local_courseforge_audit} WHERE userid > 0", []);
        }
    }

    /**
     * Export a user's data.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            legacy_data::export($context, $userid);
            if ($context->contextlevel == CONTEXT_COURSE) {
                $records = $DB->get_records('local_courseforge_blueprints', ['courseid' => $context->instanceid,
                    'userid' => $userid]);
                foreach ($records as $r) {
                    $path = [get_string('pluginname', 'local_courseforge'), get_string('blueprints', 'local_courseforge'),
                        $r->id];
                    writer::with_context($context)->export_data($path, (object)[
                        'title' => format_string($r->title),
                        'instructions' => $r->instructions,
                        'status' => $r->status,
                        'blueprint' => $r->blueprintjson,
                        'timecreated' => transform::datetime($r->timecreated),
                        'timemodified' => transform::datetime($r->timemodified),
                    ])->export_area_files($path, 'local_courseforge', 'source', $r->id);
                }
            } else if ($context->contextlevel == CONTEXT_SYSTEM) {
                $templates = $DB->get_records('local_courseforge_templates', ['authorid' => $userid], '', 'id, name, systemprompt');
                if ($templates) {
                    writer::with_context($context)->export_data([get_string('pluginname', 'local_courseforge'),
                        get_string('promptlibrary', 'local_courseforge')], (object)['templates' => array_values($templates)]);
                }
                $audit = $DB->get_records(
                    'local_courseforge_audit',
                    ['userid' => $userid],
                    'id',
                    'id, courseid, component, action, modelname, prompttokens, completiontokens, costamount, currency, timecreated'
                );
                if ($audit) {
                    foreach ($audit as $a) {
                        $a->timecreated = transform::datetime($a->timecreated);
                    }
                    writer::with_context($context)->export_data([get_string('pluginname', 'local_courseforge'),
                        get_string('auditledger', 'local_courseforge')], (object)['entries' => array_values($audit)]);
                }
            }
        }
    }

    /**
     * Delete all data in a context.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        legacy_data::delete($context);
        if ($context->contextlevel == CONTEXT_COURSE) {
            $DB->delete_records('local_courseforge_blueprints', ['courseid' => $context->instanceid]);
            get_file_storage()->delete_area_files($context->id, 'local_courseforge', 'source');
        } else if ($context->contextlevel == CONTEXT_SYSTEM) {
            $DB->delete_records_select('local_courseforge_templates', "visibility = 'private'");
            $DB->set_field('local_courseforge_templates', 'authorid', 0);
            self::anonymise_audit("userid > 0", []);
        }
    }

    /**
     * Delete a user's data in the approved contexts.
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
     * Delete data of several users in one context.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        self::delete_users($userlist->get_context(), $userlist->get_userids());
    }

    /**
     * Delete or anonymise data of users in a context.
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
        if ($context->contextlevel == CONTEXT_COURSE) {
            $params['courseid'] = $context->instanceid;
            $ids = $DB->get_fieldset_select(
                'local_courseforge_blueprints',
                'id',
                "courseid = :courseid AND userid $insql",
                $params
            );
            $fs = get_file_storage();
            foreach ($ids as $id) {
                $fs->delete_area_files($context->id, 'local_courseforge', 'source', $id);
            }
            $DB->delete_records_select('local_courseforge_blueprints', "courseid = :courseid AND userid $insql", $params);
        } else if ($context->contextlevel == CONTEXT_SYSTEM) {
            $DB->delete_records_select('local_courseforge_templates', "visibility = 'private' AND authorid $insql", $params);
            $DB->set_field_select('local_courseforge_templates', 'authorid', 0, "authorid $insql", $params);
            self::anonymise_audit("userid $insql", $params);
        }
    }

    /**
     * Replace user ids in the ledger by 0 and rebuild the chain.
     *
     * @param string $where
     * @param array $params
     */
    private static function anonymise_audit(string $where, array $params): void {
        global $DB;
        $first = $DB->get_field_select('local_courseforge_audit', 'MIN(id)', $where, $params);
        if (!$first) {
            return;
        }
        $DB->set_field_select('local_courseforge_audit', 'userid', 0, $where, $params);
        audit_ledger::rechain((int)$first);
    }
}
