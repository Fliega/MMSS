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
 * Scheduled task that removes data past its retention period.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge\task;

use local_courseforge\blueprint_manager;
use local_courseforge\event\records_purged;

/**
 * Deletes archived blueprints and audit rows older than the configured retention.
 *
 * @package    local_courseforge
 */
class cleanup_task extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('taskcleanup', 'local_courseforge');
    }

    /**
     * Run the task.
     */
    public function execute() {
        global $DB;
        if (!get_config('local_courseforge', 'enabled')) {
            mtrace('CourseForge is disabled, nothing to do.');
            return;
        }
        $blueprints = 0;
        $days = (int)get_config('local_courseforge', 'archiveretention');
        if ($days > 0) {
            $rs = $DB->get_recordset_select(
                'local_courseforge_blueprints',
                "status = 'archived' AND timemodified < ?",
                [time() - $days * DAYSECS]
            );
            foreach ($rs as $record) {
                blueprint_manager::delete(blueprint_manager::cast($record));
                $blueprints++;
            }
            $rs->close();
        }
        $auditrows = 0;
        $auditdays = (int)get_config('local_courseforge', 'auditretention');
        if ($auditdays > 0) {
            $before = time() - $auditdays * DAYSECS;
            $auditrows = $DB->count_records_select('local_courseforge_audit', 'timecreated < ?', [$before]);
            $DB->delete_records_select('local_courseforge_audit', 'timecreated < ?', [$before]);
        }
        if ($blueprints || $auditrows) {
            records_purged::fire(\context_system::instance(), null, ['blueprints' => $blueprints, 'auditrows' => $auditrows]);
        }
        mtrace("CourseForge cleanup: {$blueprints} archived blueprint(s), {$auditrows} audit row(s) removed.");
    }
}
