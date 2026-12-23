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
 * Privacy provider of PulseBoard.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_pulseboard\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_pulseboard\local\legacy_data;

/**
 * Activity aggregates, mastery, risk scores and nudges belong to a student in a course context;
 * nudges also name the teacher who sent them. Digest subscriptions belong to the subscriber in
 * the context of the dashboard they follow.
 *
 * @package    local_pulseboard
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** @var string[] Tables keyed by course and student. */
    private const COURSETABLES = ['daily', 'mastery', 'risk', 'nudges'];

    /**
     * Describe the stored data.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_pulseboard_daily', [
            'userid' => 'privacy:metadata:userid',
            'courseid' => 'privacy:metadata:courseid',
            'daystart' => 'privacy:metadata:daily:daystart',
            'events' => 'privacy:metadata:daily:events',
            'views' => 'privacy:metadata:daily:views',
            'contributions' => 'privacy:metadata:daily:contributions',
            'timemodified' => 'privacy:metadata:timemodified',
        ], 'privacy:metadata:daily');
        $collection->add_database_table('local_pulseboard_mastery', [
            'userid' => 'privacy:metadata:userid',
            'courseid' => 'privacy:metadata:courseid',
            'cmid' => 'privacy:metadata:mastery:cmid',
            'bloomlevel' => 'privacy:metadata:mastery:bloomlevel',
            'source' => 'privacy:metadata:mastery:source',
            'score' => 'privacy:metadata:mastery:score',
            'weight' => 'privacy:metadata:mastery:weight',
            'timemodified' => 'privacy:metadata:timemodified',
        ], 'privacy:metadata:mastery');
        $collection->add_database_table('local_pulseboard_risk', [
            'userid' => 'privacy:metadata:userid',
            'courseid' => 'privacy:metadata:courseid',
            'score' => 'privacy:metadata:risk:score',
            'band' => 'privacy:metadata:risk:band',
            'factorsjson' => 'privacy:metadata:risk:factorsjson',
            'timecomputed' => 'privacy:metadata:risk:timecomputed',
        ], 'privacy:metadata:risk');
        $collection->add_database_table('local_pulseboard_nudges', [
            'userid' => 'privacy:metadata:userid',
            'courseid' => 'privacy:metadata:courseid',
            'senderid' => 'privacy:metadata:nudges:senderid',
            'riskscore' => 'privacy:metadata:nudges:riskscore',
            'timecreated' => 'privacy:metadata:timecreated',
        ], 'privacy:metadata:nudges');
        $collection->add_database_table('local_pulseboard_digests', [
            'userid' => 'privacy:metadata:userid',
            'contextid' => 'privacy:metadata:digests:contextid',
            'frequency' => 'privacy:metadata:digests:frequency',
            'lastsent' => 'privacy:metadata:digests:lastsent',
            'timecreated' => 'privacy:metadata:timecreated',
        ], 'privacy:metadata:digests');
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:core_message');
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
        foreach (self::COURSETABLES as $table) {
            $list->add_from_sql("SELECT ctx.id FROM {local_pulseboard_$table} t
                                   JOIN {context} ctx ON ctx.instanceid = t.courseid AND ctx.contextlevel = :level
                                  WHERE t.userid = :userid", ['level' => CONTEXT_COURSE, 'userid' => $userid]);
        }
        $list->add_from_sql("SELECT ctx.id FROM {local_pulseboard_nudges} t
                               JOIN {context} ctx ON ctx.instanceid = t.courseid AND ctx.contextlevel = :level
                              WHERE t.senderid = :userid", ['level' => CONTEXT_COURSE, 'userid' => $userid]);
        $list->add_from_sql('SELECT contextid FROM {local_pulseboard_digests} WHERE userid = :userid', ['userid' => $userid]);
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
            foreach (self::COURSETABLES as $table) {
                $userlist->add_from_sql(
                    'userid',
                    "SELECT userid FROM {local_pulseboard_$table} WHERE courseid = ?",
                    [$context->instanceid]
                );
            }
            $userlist->add_from_sql(
                'senderid',
                'SELECT senderid FROM {local_pulseboard_nudges} WHERE courseid = ?',
                [$context->instanceid]
            );
        }
        $userlist->add_from_sql('userid', 'SELECT userid FROM {local_pulseboard_digests} WHERE contextid = ?', [$context->id]);
    }

    /**
     * Export the data of a user.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;
        $sub = [get_string('pluginname', 'local_pulseboard')];
        foreach ($contextlist->get_contexts() as $context) {
            legacy_data::export($context, $userid);
            $data = [];
            if ($context->contextlevel == CONTEXT_COURSE) {
                $courseid = (int)$context->instanceid;
                $data['activity'] = array_values(array_map(
                    fn($r) => ['day' => transform::date($r->daystart),
                    'events' => (int)$r->events, 'views' => (int)$r->views, 'contributions' => (int)$r->contributions],
                    $DB->get_records('local_pulseboard_daily', ['courseid' => $courseid, 'userid' => $userid], 'daystart')
                ));
                $data['mastery'] = array_values(array_map(
                    fn($r) => ['cmid' => (int)$r->cmid, 'bloomlevel' => $r->bloomlevel,
                    'source' => $r->source, 'score' => (float)$r->score, 'weight' => (float)$r->weight],
                    $DB->get_records('local_pulseboard_mastery', ['courseid' => $courseid, 'userid' => $userid])
                ));
                $risk = $DB->get_record('local_pulseboard_risk', ['courseid' => $courseid, 'userid' => $userid]);
                $data['risk'] = $risk ? ['score' => (int)$risk->score, 'band' => $risk->band,
                    'factors' => json_decode($risk->factorsjson, true),
                        'computed' => transform::datetime($risk->timecomputed)] : null;
                $data['nudges'] = array_values(array_map(
                    fn($r) => [
                    'received' => transform::yesno((int)$r->userid === $userid),
                    'sent' => transform::yesno((int)$r->senderid === $userid),
                    // The score is about the student, so a teacher who sent the nudge does not get it.
                    'riskscore' => (int)$r->userid === $userid ? (int)$r->riskscore : null,
                    'time' => transform::datetime($r->timecreated)],
                    $DB->get_records_select(
                        'local_pulseboard_nudges',
                        'courseid = ? AND (userid = ? OR senderid = ?)',
                        [$courseid, $userid, $userid]
                    )
                ));
            }
            $digest = $DB->get_record('local_pulseboard_digests', ['userid' => $userid, 'contextid' => $context->id]);
            $data['digest'] = transform::yesno((bool)$digest);
            if ($digest) {
                $data['digestfrequency'] = $digest->frequency;
                $data['digestlastsent'] = $digest->lastsent ? transform::datetime($digest->lastsent) : null;
            }
            writer::with_context($context)->export_data($sub, (object)$data);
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
            foreach (self::COURSETABLES as $table) {
                $DB->delete_records('local_pulseboard_' . $table, ['courseid' => $context->instanceid]);
            }
        }
        $DB->delete_records('local_pulseboard_digests', ['contextid' => $context->id]);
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
     * Delete the data of several users in a context.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        self::delete_users($userlist->get_context(), array_map('intval', $userlist->get_userids()));
    }

    /**
     * Delete users' data in a context. Nudges sent by a deleted teacher stay for the student without the sender.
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
            foreach (self::COURSETABLES as $table) {
                $DB->delete_records_select('local_pulseboard_' . $table, "courseid = :courseid AND userid $insql", $params);
            }
            $DB->set_field_select('local_pulseboard_nudges', 'senderid', 0, "courseid = :courseid AND senderid $insql", $params);
            unset($params['courseid']);
        }
        $params['contextid'] = $context->id;
        $DB->delete_records_select('local_pulseboard_digests', "contextid = :contextid AND userid $insql", $params);
    }
}
