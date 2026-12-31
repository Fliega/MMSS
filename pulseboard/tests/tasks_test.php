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
 * Tests of the scheduled and queued tasks when things have changed since the last run.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_pulseboard;

/**
 * Late tasks, people who have left, and messages in the language of their reader.
 *
 * @package    local_pulseboard
 * @covers     \local_pulseboard\stats_aggregator
 * @covers     \local_pulseboard\mastery_service
 * @covers     \local_pulseboard\digest_service
 * @covers     \local_pulseboard\nudge_service
 * @covers     \local_pulseboard\task\compute_task
 * @covers     \local_pulseboard\task\quiz_mastery_task
 */
final class tasks_test extends \advanced_testcase {
    /**
     * Put a participating view into the standard log.
     *
     * @param int $courseid
     * @param int $userid
     * @param int $daysago
     */
    private function add_log(int $courseid, int $userid, int $daysago): void {
        global $DB;
        $DB->insert_record('logstore_standard_log', (object)[
            'eventname' => '\\mod_page\\event\\course_module_viewed', 'component' => 'mod_page', 'action' => 'viewed',
            'target' => 'course_module', 'crud' => 'r', 'edulevel' => \core\event\base::LEVEL_PARTICIPATING, 'contextid' => 1,
            'contextlevel' => CONTEXT_MODULE, 'contextinstanceid' => 1, 'userid' => $userid, 'courseid' => $courseid,
            'anonymous' => 0, 'timecreated' => time() - $daysago * DAYSECS, 'origin' => 'web',
        ]);
    }

    /**
     * The first run leaves out what is older than the backfill, also when nothing newer exists.
     */
    public function test_first_run_after_a_quiet_time(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        set_config('backfilldays', 30, 'local_pulseboard');
        $s = $this->getDataGenerator()->get_plugin_generator('local_pulseboard')->create_course_with_students(1);
        $DB->delete_records_select('logstore_standard_log', '1 = 1');
        unset_config('etlwatermark', 'local_pulseboard');
        $this->add_log((int)$s->course->id, (int)$s->students[0]->id, 400);
        $this->assertSame(0, stats_aggregator::run()['logrows']);
        $this->assertSame(0, $DB->count_records('local_pulseboard_daily'));
        $this->add_log((int)$s->course->id, (int)$s->students[0]->id, 0);
        $this->assertSame(1, stats_aggregator::run()['logrows']);
    }

    /**
     * Somebody who was deleted before the hourly run gets no figures again.
     */
    public function test_deleted_before_the_run(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        $s = $this->getDataGenerator()->get_plugin_generator('local_pulseboard')->create_course_with_students(2);
        $DB->delete_records_select('logstore_standard_log', '1 = 1');
        unset_config('etlwatermark', 'local_pulseboard');
        foreach ($s->students as $student) {
            $this->add_log((int)$s->course->id, (int)$student->id, 0);
        }
        delete_user($s->students[0]);
        stats_aggregator::run();
        $userids = array_map('intval', $DB->get_fieldset_select('local_pulseboard_daily', 'userid', '1 = 1'));
        $this->assertSame([(int)$s->students[1]->id], array_values(array_unique($userids)));
    }

    /**
     * Two finished attempts of a student in a quiz with a remember and an apply question: all right, then all wrong.
     *
     * @return \stdClass Course, student and the ids of the attempts, the older first.
     */
    private function create_attempts(): \stdClass {
        $this->setAdminUser();
        $gen = $this->getDataGenerator()->get_plugin_generator('local_pulseboard');
        $s = $gen->create_course_with_students(1);
        $quiz = $gen->create_bloom_quiz($s->course);
        $quizgen = $this->getDataGenerator()->get_plugin_generator('mod_quiz');
        $s->attempts = [];
        $this->setUser($s->students[0]);
        foreach (['True', 'False'] as $answer) {
            $attempt = $quizgen->create_attempt($quiz->id, $s->students[0]->id);
            $quizgen->submit_responses($attempt->id, [1 => $answer, 2 => $answer], false, true);
            $s->attempts[] = (int)$attempt->id;
        }
        $this->setAdminUser();
        return $s;
    }

    /**
     * Run the task for an attempt.
     *
     * @param int $attemptid
     */
    private function run_attempt(int $attemptid): void {
        $task = new task\quiz_mastery_task();
        $task->set_custom_data(['attemptid' => $attemptid]);
        ob_start();
        $task->execute();
        ob_end_clean();
    }

    /**
     * The latest attempt counts, whatever order the tasks run in.
     */
    public function test_attempts_in_another_order(): void {
        global $DB;
        $this->resetAfterTest();
        $s = $this->create_attempts();
        $DB->delete_records_select('local_pulseboard_mastery', '1 = 1');
        $this->run_attempt($s->attempts[1]);
        $this->run_attempt($s->attempts[0]);
        $scores = $DB->get_records_menu('local_pulseboard_mastery', [], '', 'bloomlevel, score');
        $this->assertCount(2, $scores);
        $this->assertEqualsWithDelta(0.0, (float)$scores['remember'], 0.001);
        $this->assertEqualsWithDelta(0.0, (float)$scores['apply'], 0.001);
    }

    /**
     * Nothing is stored any more once PulseBoard is switched off.
     */
    public function test_switched_off_before_the_task(): void {
        global $DB;
        $this->resetAfterTest();
        $s = $this->create_attempts();
        $DB->delete_records_select('local_pulseboard_mastery', '1 = 1');
        set_config('enabled', 0, 'local_pulseboard');
        $this->run_attempt($s->attempts[1]);
        $this->assertSame(0, $DB->count_records('local_pulseboard_mastery'));
    }

    /**
     * The nightly run brings nothing back about somebody who has left, although Moodle keeps the quiz attempts.
     */
    public function test_no_figures_after_leaving(): void {
        global $DB;
        $this->resetAfterTest();
        $s = $this->create_attempts();
        mastery_service::rebuild_course((int)$s->course->id);
        $this->assertSame(2, $DB->count_records('local_pulseboard_mastery'));
        delete_user($s->students[0]);
        $this->assertSame(0, $DB->count_records('local_pulseboard_mastery'));
        $this->assertSame(2, $DB->count_records('quiz_attempts'));
        mastery_service::rebuild_course((int)$s->course->id);
        $this->assertSame(0, $DB->count_records('local_pulseboard_mastery'));
    }

    /**
     * Alerts and digests come in the language of the person who gets them.
     */
    public function test_language_of_the_reader(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $folder = make_writable_directory($CFG->langotherroot . '/de');
        file_put_contents($folder . '/langconfig.php', '<?php $string["thislanguage"] = "Deutsch";');
        file_put_contents($folder . '/local_pulseboard.php', '<?php $string["riskalert_subject"] = "Warnung aus {\$a}";'
            . '$string["digest_subject"] = "Bericht aus {\$a}";');
        get_string_manager()->reset_caches();
        $gen = $this->getDataGenerator()->get_plugin_generator('local_pulseboard');
        $s = $gen->create_course_with_students(1);
        $DB->set_field('user', 'lang', 'de', ['id' => $s->teacher->id]);
        $second = $this->getDataGenerator()->create_and_enrol($s->course, 'editingteacher');
        $gen->add_activity((int)$s->course->id, (int)$s->students[0]->id, 20, 30);
        foreach ([$s->teacher, $second] as $user) {
            $DB->insert_record('local_pulseboard_digests', (object)['userid' => $user->id, 'frequency' => 'weekly', 'lastsent' => 0,
                'contextid' => \context_course::instance($s->course->id)->id, 'timecreated' => time()]);
        }
        \core_user::reset_caches();
        $sink = $this->redirectMessages();
        ob_start();
        (new task\compute_task())->execute();
        (new task\digest_task())->execute();
        ob_end_clean();
        $subjects = [];
        foreach ($sink->get_messages() as $message) {
            $subjects[(int)$message->useridto][$message->eventtype] = $message->subject;
        }
        fulldelete($folder);
        get_string_manager()->reset_caches();
        $this->assertSame('Warnung aus Advanced Networking', $subjects[(int)$s->teacher->id]['riskalert']);
        $this->assertSame('Bericht aus Advanced Networking', $subjects[(int)$s->teacher->id]['digest']);
        $this->assertStringNotContainsString('Warnung', $subjects[(int)$second->id]['riskalert']);
        $this->assertSame('en', current_language());
    }

    /**
     * Comparisons in a message arrive as they were typed, also in the short version for phones.
     */
    public function test_nudge_with_comparisons(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $s = $this->getDataGenerator()->get_plugin_generator('local_pulseboard')->create_course_with_students(1);
        $this->setUser($s->teacher);
        $text = 'With n<30 and p>0.05 the result is weak. ' . str_repeat('Please read chapter four again. ', 5) . 'Ask <b>me</b>.';
        $sink = $this->redirectMessages();
        nudge_service::send((int)$s->course->id, [(int)$s->students[0]->id], $text);
        [$message] = $sink->get_messages();
        $sink->close();
        $this->assertSame($text, $message->fullmessage);
        $this->assertStringStartsWith('With n<30 and p>0.05 the result is weak.', $message->smallmessage);
        $this->assertSame(120, \core_text::strlen($message->smallmessage));
        $this->assertStringContainsString('Ask &lt;b&gt;me&lt;/b&gt;.', $message->fullmessagehtml);
    }

    /**
     * Refused before anybody gets a message: too long, empty, too many at once, and while PulseBoard is off.
     */
    public function test_limits_of_nudges(): void {
        $this->resetAfterTest();
        $s = $this->getDataGenerator()->get_plugin_generator('local_pulseboard')->create_course_with_students(1);
        $this->setUser($s->teacher);
        $_POST['sesskey'] = sesskey();
        $id = (int)$s->students[0]->id;
        $send = function (array $userids, string $text) use ($s) {
            $args = ['courseid' => (int)$s->course->id, 'userids' => $userids, 'message' => $text];
            return \core_external\external_api::call_external_function('local_pulseboard_send_nudge', $args);
        };
        $sink = $this->redirectMessages();
        $this->assertSame('error:nudgelength', $send([$id], " \n ")['exception']->errorcode);
        $this->assertSame('error:nudgelength', $send([$id], str_repeat('a', 2001))['exception']->errorcode);
        $this->assertSame('invalidparameter', $send(range(1, 201), 'Hi')['exception']->errorcode);
        set_config('enabled', 0, 'local_pulseboard');
        $this->assertSame('error:disabled', $send([$id], 'Hi')['exception']->errorcode);
        $this->assertCount(0, $sink->get_messages());
        $sink->close();
    }
}
