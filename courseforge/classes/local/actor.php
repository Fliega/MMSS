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
 * Resolves who performed an action for logs and audit rows.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge\local;

/**
 * Single place that decides whether an action was made by a person or by the system.
 *
 * Cron, ad hoc tasks and CLI scripts run as the admin account, so using $USER there would
 * attribute automatic work to a real person. Those paths are recorded as user 0.
 *
 * @package    local_courseforge
 */
final class actor {
    /**
     * Id of the acting user, or 0 for automatic work.
     *
     * @return int
     */
    public static function id(): int {
        global $USER;
        // PHPUnit runs as CLI, but tests need real user ids to check privacy and logging.
        $cli = CLI_SCRIPT && !(defined('PHPUNIT_TEST') && PHPUNIT_TEST);
        if ($cli || !isloggedin() || isguestuser()) {
            return 0;
        }
        return (int)$USER->id;
    }
}
