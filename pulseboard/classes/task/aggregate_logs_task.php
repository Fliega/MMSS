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
 * Scheduled task: aggregate the standard log.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_pulseboard\task;

/**
 * Adds new log entries to the daily activity table.
 *
 * @package    local_pulseboard
 */
class aggregate_logs_task extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task_aggregate', 'local_pulseboard');
    }

    /**
     * Run.
     */
    public function execute() {
        if (!get_config('local_pulseboard', 'enabled')) {
            mtrace('PulseBoard is disabled.');
            return;
        }
        if (!\local_pulseboard\stats_aggregator::logstore_available()) {
            mtrace('The standard log store is not enabled; nothing to aggregate.');
            return;
        }
        $start = microtime(true);
        $result = \local_pulseboard\stats_aggregator::run((int)(get_config('local_pulseboard', 'etlbatch') ?: 200000));
        mtrace(sprintf(
            'Aggregated %d log rows into %d daily rows up to log id %d in %.1f s.',
            $result['logrows'],
            $result['dayrows'],
            $result['watermark'],
            microtime(true) - $start
        ));
    }
}
