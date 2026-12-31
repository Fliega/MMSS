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
 * @copyright  2026 Fliega {@link http://fliega.com}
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

    /**
     * Ends the login of a user on the server while the page stays open, as after a long break.
     *
     * @When the login of :username ends while GradeFlow is open
     * @param string $username
     */
    public function login_ends(string $username): void {
        $userid = $this->get_user_id_by_identifier($username);
        // The name of the method changed after Moodle 4.5.
        $manager = \core\session\manager::class;
        $method = method_exists($manager, 'destroy_user_sessions') ? 'destroy_user_sessions' : 'kill_user_sessions';
        $manager::$method($userid);
    }

    /**
     * Logs a user in without touching the open page, as in a second tab.
     *
     * @When :username logs in again in another tab beside GradeFlow
     * @param string $username
     */
    public function logs_in_beside(string $username): void {
        $name = json_encode(rawurlencode($username));
        $this->execute_script(<<<JS
            const request = new XMLHttpRequest();
            const address = M.cfg.wwwroot + '/login/index.php';
            request.open('GET', address, false);
            request.send();
            const token = /name="logintoken" value="(\\w+)"/.exec(request.responseText)[1];
            request.open('POST', address, false);
            request.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            request.send('logintoken=' + token + '&username=' + {$name} + '&password=' + {$name});
            JS);
    }
}
