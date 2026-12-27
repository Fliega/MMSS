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
 * Behat steps of GradeFlow.
 *
 * @package    local_gradeflow
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

/**
 * Steps for the drafts that the grading workspace keeps in the browser.
 *
 * @package    local_gradeflow
 */
class behat_local_gradeflow extends behat_base {
    /**
     * Changes the user in the same browser, which keeps the drafts as it does before Moodle 5.3.
     *
     * @When :username logs in and the browser keeps the drafts of GradeFlow
     * @param string $username
     */
    public function user_logs_in_and_drafts_stay(string $username): void {
        $drafts = $this->evaluate_script("JSON.stringify(Object.entries(window.localStorage)"
            . ".filter(entry => entry[0].startsWith('local_gradeflow_draft_')))");
        $this->execute('behat_auth::i_log_out');
        $this->execute('behat_auth::i_log_in_as', [$username]);
        $this->execute_script('JSON.parse(' . json_encode($drafts) . ").forEach(entry => window.localStorage.setItem(...entry))");
    }
}
