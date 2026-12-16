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
 * Hash-chained audit ledger of AI calls and forge runs.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge;

/**
 * Append-only ledger. Every row stores the hash of the previous row, so any later change or
 * deletion in the middle of the ledger is detected by verify().
 *
 * @package    local_courseforge
 */
final class audit_ledger {
    /** @var string[] Fields covered by the row hash, in order. */
    private const HASHED = ['userid', 'courseid', 'contextid', 'blueprintid', 'component', 'action', 'providername',
        'modelname', 'prompttokens', 'completiontokens', 'itemcount', 'costamount', 'currency', 'piiredacted', 'status',
        'timecreated'];

    /**
     * Append a row.
     *
     * @param array $row Values for the audit table; missing values get defaults.
     * @return \stdClass The stored row.
     */
    public static function append(array $row): \stdClass {
        global $DB;
        $record = (object)array_merge([
            'userid' => 0, 'courseid' => 0, 'contextid' => 0, 'blueprintid' => 0, 'component' => 'local_courseforge',
            'action' => 'generate', 'providername' => null, 'modelname' => null, 'prompttokens' => 0,
            'completiontokens' => 0, 'itemcount' => 0, 'costamount' => 0.0, 'currency' => budget_manager::currency(),
            'piiredacted' => 0, 'status' => 'success', 'timecreated' => time(),
        ], $row);
        $record->costamount = round((float)$record->costamount, 4);

        $factory = \core\lock\lock_config::get_lock_factory('local_courseforge');
        $lock = $factory->get_lock('auditledger', 10);
        if (!$lock) {
            throw new \moodle_exception('error:ledgerlocked', 'local_courseforge');
        }
        try {
            $last = $DB->get_records('local_courseforge_audit', null, 'id DESC', 'id, rowhash', 0, 1);
            $record->prevhash = $last ? reset($last)->rowhash : null;
            $record->rowhash = self::hash($record);
            $record->id = $DB->insert_record('local_courseforge_audit', $record);
        } finally {
            $lock->release();
        }
        return $record;
    }

    /**
     * Hash of a row.
     *
     * @param \stdClass $record
     * @return string
     */
    public static function hash(\stdClass $record): string {
        $parts = [(string)($record->prevhash ?? '')];
        foreach (self::HASHED as $field) {
            $value = $record->$field ?? '';
            if ($field === 'costamount') {
                $value = number_format((float)$value, 4, '.', '');
            }
            $parts[] = (string)$value;
        }
        return hash('sha256', implode('|', $parts));
    }

    /**
     * Verify the chain.
     *
     * @return array{checked: int, brokenid: int|null}
     */
    public static function verify(): array {
        global $DB;
        $rs = $DB->get_recordset('local_courseforge_audit', null, 'id ASC');
        $previous = null;
        $checked = 0;
        $brokenid = null;
        foreach ($rs as $row) {
            $checked++;
            // Rows older than the retention period may have been purged, so the first remaining
            // row is trusted as the anchor of the chain.
            $linkok = $previous === null || $row->prevhash === $previous;
            if (!$linkok || self::hash($row) !== $row->rowhash) {
                $brokenid = (int)$row->id;
                break;
            }
            $previous = $row->rowhash;
        }
        $rs->close();
        return ['checked' => $checked, 'brokenid' => $brokenid];
    }

    /**
     * Rebuild the hash chain from a row on, after a privacy erasure changed earlier rows.
     *
     * Erasure replaces user ids with 0, which changes row hashes. The chain is rebuilt under the
     * ledger lock and the time of the rebuild is stored, so auditors can see that it happened.
     *
     * @param int $fromid First changed row.
     */
    public static function rechain(int $fromid): void {
        global $DB;
        $factory = \core\lock\lock_config::get_lock_factory('local_courseforge');
        $lock = $factory->get_lock('auditledger', 30);
        if (!$lock) {
            throw new \moodle_exception('error:ledgerlocked', 'local_courseforge');
        }
        try {
            $before = $DB->get_records_select('local_courseforge_audit', 'id < ?', [$fromid], 'id DESC', 'id, rowhash', 0, 1);
            $previous = $before ? reset($before)->rowhash : null;
            $rs = $DB->get_recordset_select('local_courseforge_audit', 'id >= ?', [$fromid], 'id ASC');
            foreach ($rs as $row) {
                $row->prevhash = $previous;
                $row->rowhash = self::hash($row);
                $DB->update_record('local_courseforge_audit', (object)['id' => $row->id, 'prevhash' => $row->prevhash,
                    'rowhash' => $row->rowhash]);
                $previous = $row->rowhash;
            }
            $rs->close();
            set_config('lastrechain', time(), 'local_courseforge');
        } finally {
            $lock->release();
        }
    }

    /**
     * Spend in a period, grouped by course category.
     *
     * @param int $from Start time.
     * @return array Rows with categoryid, name, cost.
     */
    public static function spend_by_category(int $from): array {
        global $DB;
        $sql = "SELECT cc.id AS categoryid, cc.name, SUM(a.costamount) AS cost, COUNT(a.id) AS calls
                  FROM {local_courseforge_audit} a
                  JOIN {course} c ON c.id = a.courseid
                  JOIN {course_categories} cc ON cc.id = c.category
                 WHERE a.timecreated >= :from
              GROUP BY cc.id, cc.name
              ORDER BY SUM(a.costamount) DESC";
        return array_values($DB->get_records_sql($sql, ['from' => $from], 0, 20));
    }

    /**
     * Stream the ledger as CSV. Values starting with formula characters are neutralised.
     *
     * @param int $from Start time, 0 for all.
     */
    public static function export_csv(int $from = 0): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/csvlib.class.php');
        $writer = new \csv_export_writer();
        $writer->set_filename('courseforge_audit_' . userdate(time(), '%Y%m%d', 99, false));
        $columns = array_merge(['id'], self::HASHED, ['prevhash', 'rowhash']);
        $writer->add_data($columns);
        $rs = $DB->get_recordset_select('local_courseforge_audit', 'timecreated >= ?', [$from], 'id ASC');
        foreach ($rs as $row) {
            $line = [];
            foreach ($columns as $c) {
                $line[] = self::csv_safe((string)($row->$c ?? ''));
            }
            $writer->add_data($line);
        }
        $rs->close();
        $writer->download_file();
    }

    /**
     * Neutralise spreadsheet formula characters.
     *
     * @param string $value
     * @return string
     */
    public static function csv_safe(string $value): string {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
    }
}
