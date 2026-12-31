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
 * Aggregates the standard log into daily activity rows.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_pulseboard;

use local_pulseboard\event\logs_aggregated;

/**
 * Reads new rows of logstore_standard_log after a watermark (the last log id processed) and adds
 * them to local_pulseboard_daily, one row per course, user and day. Only participating events of
 * real, non-anonymous users in courses are counted. Each run handles a bounded number of log rows,
 * so a backlog on a large site is worked off over several runs instead of one long lock.
 *
 * @package    local_pulseboard
 */
final class stats_aggregator {
    /** @var string Config key of the last processed log id. */
    private const WATERMARK = 'etlwatermark';

    /**
     * Whether the standard log is available to read.
     *
     * @return bool
     */
    public static function logstore_available(): bool {
        $enabled = explode(',', (string)get_config('tool_log', 'enabled_stores'));
        return in_array('logstore_standard', $enabled, true);
    }

    /**
     * Process the next batch.
     *
     * @param int $maxrows Log rows per run.
     * @return array{logrows: int, dayrows: int, watermark: int}
     */
    public static function run(int $maxrows = 200000): array {
        global $DB;
        $result = ['logrows' => 0, 'dayrows' => 0, 'watermark' => 0];
        if (!self::logstore_available()) {
            return $result;
        }
        $maxid = (int)$DB->get_field_sql('SELECT MAX(id) FROM {logstore_standard_log}');
        $watermark = get_config('local_pulseboard', self::WATERMARK);
        if ($watermark === false) {
            // First run: start at the backfill horizon instead of the beginning of time.
            $days = (int)(get_config('local_pulseboard', 'backfilldays') ?: 30);
            $watermark = $DB->get_field_sql(
                'SELECT MIN(id) - 1 FROM {logstore_standard_log} WHERE timecreated >= ?',
                [time() - $days * DAYSECS]
            );
            // Without a row since then there is nothing to catch up on. Older rows stay out.
            $watermark = $watermark === null || $watermark === false ? $maxid : max(0, (int)$watermark);
        }
        $watermark = (int)$watermark;
        $upto = min($maxid, $watermark + $maxrows);
        $result['watermark'] = $watermark;
        if ($upto <= $watermark) {
            return $result;
        }

        $sql = "SELECT id, courseid, userid, crud, timecreated
                  FROM {logstore_standard_log} l
                 WHERE id > :from AND id <= :upto AND courseid > :siteid AND userid > 0
                       AND edulevel = :edulevel AND anonymous = 0 AND realuserid IS NULL
                       AND NOT EXISTS (SELECT 1 FROM {user} u WHERE u.id = l.userid AND u.deleted = 1)";
        $params = ['from' => $watermark, 'upto' => $upto, 'siteid' => SITEID,
            'edulevel' => \core\event\base::LEVEL_PARTICIPATING];
        $buckets = [];
        $midnights = [];
        $timezone = \core_date::get_server_timezone();
        $rs = $DB->get_recordset_sql($sql, $params);
        foreach ($rs as $row) {
            $result['logrows']++;
            $date = date('Ymd', (int)$row->timecreated);
            if (!isset($midnights[$date])) {
                $midnights[$date] = usergetmidnight((int)$row->timecreated, $timezone);
            }
            $key = $row->courseid . '-' . $row->userid . '-' . $midnights[$date];
            if (!isset($buckets[$key])) {
                $buckets[$key] = ['courseid' => (int)$row->courseid, 'userid' => (int)$row->userid,
                    'daystart' => $midnights[$date], 'events' => 0, 'views' => 0, 'contributions' => 0];
            }
            $buckets[$key]['events']++;
            if ($row->crud === 'r') {
                $buckets[$key]['views']++;
            } else if ($row->crud === 'c' || $row->crud === 'u') {
                $buckets[$key]['contributions']++;
            }
        }
        $rs->close();

        $transaction = $DB->start_delegated_transaction();
        $now = time();
        foreach ($buckets as $b) {
            $existing = $DB->get_record(
                'local_pulseboard_daily',
                ['courseid' => $b['courseid'], 'userid' => $b['userid'], 'daystart' => $b['daystart']]
            );
            if ($existing) {
                $existing->events += $b['events'];
                $existing->views += $b['views'];
                $existing->contributions += $b['contributions'];
                $existing->timemodified = $now;
                $DB->update_record('local_pulseboard_daily', $existing);
            } else {
                $DB->insert_record('local_pulseboard_daily', (object)($b + ['timemodified' => $now]));
            }
        }
        set_config(self::WATERMARK, $upto, 'local_pulseboard');
        $transaction->allow_commit();

        $result['dayrows'] = count($buckets);
        $result['watermark'] = $upto;
        if ($buckets) {
            \cache_helper::purge_by_event('local_pulseboard_stats');
            logs_aggregated::fire(
                \context_system::instance(),
                null,
                ['logrows' => $result['logrows'], 'dayrows' => $result['dayrows']]
            );
        }
        return $result;
    }
}
