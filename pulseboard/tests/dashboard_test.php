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
 * Tests of PulseBoard dashboards, nudges, digests and board packs.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_pulseboard;

use core_external\external_api;

#[\PHPUnit\Framework\Attributes\CoversClass(dashboard::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(nudge_service::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(digest_service::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(boardpack::class)]
/**
 * Dashboards and actions.
 *
 * @package    local_pulseboard
 * @covers     \local_pulseboard\dashboard
 * @covers     \local_pulseboard\nudge_service
 * @covers     \local_pulseboard\digest_service
 * @covers     \local_pulseboard\boardpack
 */
final class dashboard_test extends \advanced_testcase {
    /**
     * Watchlist with pseudonyms for teachers without the identities capability.
     */
    public function test_course_dashboard(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator()->get_plugin_generator('local_pulseboard');
        $s = $gen->create_course_with_students(3);
        $gen->add_activity((int)$s->course->id, (int)$s->students[0]->id, 1, 40);
        risk_scorer::compute_course((int)$s->course->id);
        $this->setUser($s->teacher);
        $data = dashboard::course($s->course);
        $this->assertTrue($data['canwatch']);
        $this->assertSame(3, $data['kpis'][0]['value']);
        $this->assertNotEmpty($data['watchlist']);
        $this->assertStringNotContainsString('Student ', $data['watchlist'][0]['name']);

        $roleid = $this->getDataGenerator()->create_role();
        assign_capability('local/pulseboard:viewidentities', CAP_PROHIBIT, $roleid, \context_course::instance($s->course->id));
        role_assign($roleid, $s->teacher->id, \context_course::instance($s->course->id));
        \cache::make('local_pulseboard', 'course_heatmaps')->purge();
        $data = dashboard::course($s->course);
        $this->assertStringStartsWith('Student ', $data['watchlist'][0]['name']);
        $this->assertSame(
            dashboard::pseudonym((int)$s->course->id, $data['watchlist'][0]['userid']),
            $data['watchlist'][0]['name']
        );
    }

    /**
     * Courses below k are counted but not listed.
     */
    public function test_rollup_kanonymity(): void {
        $this->resetAfterTest();
        set_config('kanonymity', 3, 'local_pulseboard');
        $gen = $this->getDataGenerator()->get_plugin_generator('local_pulseboard');
        $category = $this->getDataGenerator()->create_category(['name' => 'Wirtschaftsinformatik']);
        $gen->create_course_with_students(4, ['category' => $category->id]);
        $gen->create_course_with_students(2, ['category' => $category->id, 'fullname' => 'Seminar Datenschutz']);
        $rollup = dashboard::rollup((int)$category->id);
        $this->assertCount(1, $rollup['courses']);
        $this->assertSame(1, $rollup['hidden']);
        $this->assertSame(4, $rollup['totals']['students']);

        $this->setAdminUser();
        $this->assertStringStartsWith('%PDF', boardpack::pdf((int)$category->id));
        $this->assertSame("'=SUM(A1)", boardpack::csv_cell('=SUM(A1)'));
        $this->assertCount(2, boardpack::rows((int)$category->id));
    }

    /**
     * Nudges respect the cool-down.
     */
    public function test_nudge(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $s = $this->getDataGenerator()->get_plugin_generator('local_pulseboard')->create_course_with_students(2);
        $this->setUser($s->teacher);
        $_POST['sesskey'] = sesskey();
        $ids = [(int)$s->students[0]->id, (int)$s->students[1]->id];
        $messages = $this->redirectMessages();
        $result = external_api::call_external_function(
            'local_pulseboard_send_nudge',
            ['courseid' => $s->course->id, 'userids' => $ids, 'message' => 'Wie läuft es mit dem Projekt?']
        );
        $this->assertFalse($result['error'], json_encode($result));
        $this->assertCount(2, $result['data']['sent']);
        $this->assertCount(2, $messages->get_messages());
        $this->assertSame(2, $DB->count_records('local_pulseboard_nudges'));

        $again = nudge_service::send((int)$s->course->id, [$ids[0]], 'Noch einmal');
        $this->assertSame([$ids[0]], $again['skipped']);
        $messages->close();

        $this->setUser($s->students[0]);
        $_POST['sesskey'] = sesskey();
        $result = external_api::call_external_function(
            'local_pulseboard_send_nudge',
            ['courseid' => $s->course->id, 'userids' => [$ids[1]], 'message' => 'Hi']
        );
        $this->assertTrue($result['error']);
    }

    /**
     * Digest subscription and sending.
     */
    public function test_digest(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $s = $this->getDataGenerator()->get_plugin_generator('local_pulseboard')->create_course_with_students(2);
        $context = \context_course::instance($s->course->id);
        $this->setUser($s->teacher);
        $_POST['sesskey'] = sesskey();
        $result = external_api::call_external_function(
            'local_pulseboard_set_digest',
            ['contextid' => $context->id, 'frequency' => 'weekly']
        );
        $this->assertFalse($result['error'], json_encode($result));
        $this->assertTrue($result['data']['subscribed']);

        $messages = $this->redirectMessages();
        $this->assertSame(1, digest_service::send_due(time()));
        $this->assertSame(0, digest_service::send_due(time()));
        $sent = $messages->get_messages();
        $messages->close();
        $this->assertCount(1, $sent);
        $this->assertStringContainsString('Advanced Networking', $sent[0]->fullmessage);

        digest_service::set($context, 'monthly');
        $this->assertSame('monthly', digest_service::frequency($context));
        digest_service::set($context, 'off');
        $this->assertSame(0, $DB->count_records('local_pulseboard_digests'));

        $this->setUser($s->students[0]);
        $this->expectException(\required_capability_exception::class);
        digest_service::set($context, 'weekly');
    }

    /**
     * Faculty digests carry the board pack PDF.
     */
    public function test_category_digest_attachment(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $category = $this->getDataGenerator()->create_category(['name' => 'Informatik']);
        $this->getDataGenerator()->get_plugin_generator('local_pulseboard')->create_course_with_students(
            5,
            ['category' => $category->id]
        );
        $this->setAdminUser();
        $context = \context_coursecat::instance($category->id);
        digest_service::set($context, 'weekly');
        $sink = $this->redirectEmails();
        $this->assertSame(1, digest_service::send_due(time()));
        $emails = $sink->get_messages();
        $sink->close();
        $this->assertCount(1, $emails);
        $this->assertStringContainsString('application/pdf', $emails[0]->body);
        global $DB;
        $this->assertFalse($DB->record_exists('files', ['component' => 'local_pulseboard', 'filearea' => 'boardpack']));
    }

    /**
     * The GradeFlow contract event feeds mastery when GradeFlow is installed.
     */
    public function test_gradeflow_event(): void {
        global $DB;
        if (!class_exists(\local_gradeflow\event\rubric_graded::class)) {
            $this->markTestSkipped('GradeFlow is not installed.');
        }
        $this->resetAfterTest();
        $s = $this->getDataGenerator()->get_plugin_generator('local_pulseboard')->create_course_with_students(1);
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $s->course->id]);
        $this->setUser($s->teacher);
        \local_gradeflow\event\rubric_graded::create([
            'context' => \context_module::instance($assign->cmid),
            'objectid' => 1,
            'relateduserid' => $s->students[0]->id,
            'other' => ['criterion_scores' => [['criterionid' => 1, 'score' => 3, 'maxscore' => 4, 'bloom' => 'analyze']],
                'grade' => 75, 'maxgrade' => 100],
        ])->trigger();
        $this->assertEqualsWithDelta(0.75, (float)$DB->get_field(
            'local_pulseboard_mastery',
            'score',
            ['cmid' => $assign->cmid, 'bloomlevel' => 'analyze']
        ), 0.001);
    }

    /**
     * Course names and comparison signs arrive in messages as they were typed.
     */
    public function test_plain_names_in_messages(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $s = $this->getDataGenerator()->get_plugin_generator('local_pulseboard')->create_course_with_students(2);
        update_course((object)['id' => $s->course->id, 'fullname' => 'Biologie & Chemie']);
        $this->setUser($s->teacher);
        $_POST['sesskey'] = sesskey();
        $messages = $this->redirectMessages();
        $result = external_api::call_external_function('local_pulseboard_send_nudge', ['courseid' => $s->course->id,
            'userids' => [(int)$s->students[0]->id], 'message' => 'Hallo & bis bald <3, p<0.05']);
        $this->assertFalse($result['error'], json_encode($result));
        digest_service::set(\context_course::instance($s->course->id), 'weekly');
        $this->assertSame(1, digest_service::send_due(time()));
        [$nudge, $digest] = $messages->get_messages();
        $messages->close();
        $this->assertStringContainsString('Biologie & Chemie', $nudge->subject);
        $this->assertStringContainsString('<3, p<0.05', $nudge->fullmessage);
        $this->assertStringContainsString('Biologie & Chemie', $digest->fullmessage);
        $this->assertStringContainsString('Biologie &amp; Chemie', $digest->fullmessagehtml);
        $this->assertStringNotContainsString('&amp;amp;', $digest->fullmessagehtml);
    }
}
