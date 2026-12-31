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
 * Ad hoc task: mastery of a quiz attempt.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_pulseboard\task;

/**
 * Reads the Bloom-tagged questions of a submitted attempt. Runs after the attempt is graded, so
 * manually graded questions are picked up by the nightly rebuild.
 *
 * @package    local_pulseboard
 */
class quiz_mastery_task extends \core\task\adhoc_task {
    /**
     * Run.
     */
    public function execute() {
        if (!get_config('local_pulseboard', 'enabled')) {
            // Switched off after the attempt was handed in.
            return;
        }
        $attemptid = (int)($this->get_custom_data()->attemptid ?? 0);
        $rows = \local_pulseboard\mastery_service::from_quiz_attempt($attemptid);
        mtrace("Quiz attempt $attemptid: $rows Bloom mastery rows.");
        if ($rows) {
            global $DB;
            $courseid = (int)$DB->get_field_sql('SELECT q.course FROM {quiz} q JOIN {quiz_attempts} qa ON qa.quiz = q.id
                                                  WHERE qa.id = ?', [$attemptid]);
            \cache::make('local_pulseboard', 'course_heatmaps')->delete($courseid);
            \local_pulseboard\event\mastery_updated::fire(
                \context_course::instance($courseid),
                null,
                ['source' => 'quiz', 'rows' => $rows]
            );
        }
    }
}
