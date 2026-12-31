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
 * Tests for who may see and change what.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_gradeflow;

use core_external\external_api;

/**
 * Groups, site-wide snippets, blind marking and suite links.
 *
 * @package    local_gradeflow
 * @covers     \local_gradeflow\assignment
 * @covers     \local_gradeflow\annotation_manager
 * @covers     \local_gradeflow\comment_bank
 * @covers     \local_gradeflow\event\base
 * @covers     \local_gradeflow\suite
 */
final class access_test extends \advanced_testcase {
    /**
     * Assignment with separate groups, one student per group and a non-editing teacher without a group.
     *
     * @return \stdClass Scenario of the generator with tutor and groups added.
     */
    private function create_group_scenario(): \stdClass {
        global $DB;
        $dg = $this->getDataGenerator();
        $s = $dg->get_plugin_generator('local_gradeflow')->create_scenario(false);
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $s->cm->id]);
        rebuild_course_cache($s->course->id, true);
        $s->tutor = $dg->create_and_enrol($s->course, 'teacher');
        $s->groups = [];
        foreach ($s->students as $student) {
            $group = $dg->create_group(['courseid' => $s->course->id]);
            $dg->create_group_member(['groupid' => $group->id, 'userid' => $student->id]);
            $s->groups[] = $group;
        }
        return $s;
    }

    /**
     * Call a web service function as a user.
     *
     * @param \stdClass $user
     * @param string $name
     * @param array $args
     * @return array Result of call_external_function().
     */
    private function ws(\stdClass $user, string $name, array $args): array {
        $this->setUser($user);
        $_POST['sesskey'] = sesskey();
        return external_api::call_external_function('local_gradeflow_' . $name, $args);
    }

    /**
     * With separate groups, a grader without a group gets no students, and one with a group only that group.
     */
    public function test_manifest_separate_groups(): void {
        $this->resetAfterTest();
        $s = $this->create_group_scenario();
        $cmid = (int)$s->cm->id;
        [$own, $foreign] = array_map(fn($u) => (int)$u->id, $s->students);

        $result = $this->ws($s->tutor, 'get_manifest', ['cmid' => $cmid]);
        $this->assertFalse($result['error'], json_encode($result));
        $this->assertSame([], $result['data']['students']);
        $this->assertSame(0, $result['data']['total']);
        $result = $this->ws($s->tutor, 'get_submission', ['cmid' => $cmid, 'userid' => $own]);
        $this->assertTrue($result['error']);
        $this->assertSame('error:notparticipant', $result['exception']->errorcode);

        $this->getDataGenerator()->create_group_member(['groupid' => $s->groups[0]->id, 'userid' => $s->tutor->id]);
        $result = $this->ws($s->tutor, 'get_manifest', ['cmid' => $cmid]);
        $this->assertSame([$own], array_column($result['data']['students'], 'userid'));
        $this->assertTrue($this->ws($s->tutor, 'get_submission', ['cmid' => $cmid, 'userid' => $foreign])['error']);

        // The editing teacher may access all groups.
        $result = $this->ws($s->teacher, 'get_manifest', ['cmid' => $cmid]);
        $this->assertEqualsCanonicalizing([$own, $foreign], array_column($result['data']['students'], 'userid'));
    }

    /**
     * Notes on students of other groups cannot be deleted.
     */
    public function test_delete_note_separate_groups(): void {
        global $DB;
        $this->resetAfterTest();
        $s = $this->create_group_scenario();
        $cmid = (int)$s->cm->id;
        $this->getDataGenerator()->create_group_member(['groupid' => $s->groups[0]->id, 'userid' => $s->tutor->id]);
        $ids = [];
        foreach ($s->students as $student) {
            $result = $this->ws($s->teacher, 'save_note', ['cmid' => $cmid, 'userid' => (int)$student->id, 'text' => 'Quelle?']);
            $this->assertFalse($result['error'], json_encode($result));
            $ids[] = $result['data']['id'];
        }

        $result = $this->ws($s->tutor, 'delete_note', ['cmid' => $cmid, 'id' => $ids[1]]);
        $this->assertTrue($result['error']);
        $this->assertSame('error:notparticipant', $result['exception']->errorcode);
        $this->assertTrue($DB->record_exists('local_gradeflow_annotations', ['id' => $ids[1]]));

        $result = $this->ws($s->tutor, 'delete_note', ['cmid' => $cmid, 'id' => $ids[0]]);
        $this->assertFalse($result['error'], json_encode($result));
        $this->assertFalse($DB->record_exists('local_gradeflow_annotations', ['id' => $ids[0]]));
    }

    /**
     * Site-wide snippets are published by administrators only.
     */
    public function test_site_snippets_need_admin(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('allowsitecomments', 1, 'local_gradeflow');
        $s = $this->getDataGenerator()->get_plugin_generator('local_gradeflow')->create_scenario(false);
        $args = ['cmid' => (int)$s->cm->id, 'text' => 'Bitte Quellen angeben.', 'scope' => 'site'];

        $result = $this->ws($s->teacher, 'save_comment', $args);
        $this->assertTrue($result['error']);
        $this->assertSame('nopermissions', $result['exception']->errorcode);
        $this->assertSame(0, $DB->count_records('local_gradeflow_comments', ['scope' => 'site']));

        $result = $this->ws(get_admin(), 'save_comment', $args);
        $this->assertFalse($result['error'], json_encode($result));
        $this->assertSame(1, $DB->count_records('local_gradeflow_comments', ['scope' => 'site']));
    }

    /**
     * Events are anonymous while the assignment is marked without names.
     */
    public function test_blind_marking_events(): void {
        global $DB;
        $this->resetAfterTest();
        $s = $this->getDataGenerator()->get_plugin_generator('local_gradeflow')->create_scenario(false);
        $DB->set_field('assign', 'blindmarking', 1, ['id' => $s->cm->instance]);
        $this->setUser($s->teacher);
        $studentid = (int)$s->students[0]->id;
        $create = function () use ($s, $studentid): int {
            $sink = $this->redirectEvents();
            annotation_manager::create(new assignment((int)$s->cm->id), $studentid, 1, 'issue', 'Rechnung?');
            $events = array_values(array_filter($sink->get_events(), fn($e) => $e instanceof event\annotation_created));
            $sink->close();
            $this->assertCount(1, $events);
            return (int)$events[0]->anonymous;
        };
        $this->assertSame(1, $create());
        $DB->set_field('assign', 'revealidentities', 1, ['id' => $s->cm->instance]);
        $this->assertSame(0, $create());
    }

    /**
     * The suite panel links a page only for users who may open it.
     */
    public function test_suite_links(): void {
        $this->resetAfterTest();
        $s = $this->getDataGenerator()->get_plugin_generator('local_gradeflow')->create_scenario(false);
        $link = fn() => array_column(suite::export_members($s->context), 'url', 'component')['local_gradeflow'];
        $this->setUser($s->teacher);
        $this->assertNotNull($link());
        $this->setUser($s->students[0]);
        $this->assertNull($link());
    }

    /**
     * The assignment list counts only the students a grader may see.
     */
    public function test_progress_separate_groups(): void {
        $this->resetAfterTest();
        $s = $this->create_group_scenario();
        $gen = $this->getDataGenerator()->get_plugin_generator('local_gradeflow');
        foreach ($s->students as $student) {
            $gen->submit($s->cm, $student);
        }
        $count = function (\stdClass $user) use ($s): int {
            $this->setUser($user);
            $cm = get_fast_modinfo($s->course, $user->id)->get_cm($s->cm->id);
            return local\progress::counts([(int)$cm->instance => $cm])[(int)$cm->instance]['submitted'];
        };
        $this->assertSame(0, $count($s->tutor));
        $this->getDataGenerator()->create_group_member(['groupid' => $s->groups[0]->id, 'userid' => $s->tutor->id]);
        $this->assertSame(1, $count($s->tutor));
        $this->assertSame(2, $count($s->teacher));
    }

    /**
     * A tutor of two groups can finish the open learner after switching to the other group in a second tab.
     */
    public function test_group_changed_in_another_tab(): void {
        $this->resetAfterTest();
        $s = $this->create_group_scenario();
        $cmid = (int)$s->cm->id;
        $dg = $this->getDataGenerator();
        foreach ($s->groups as $group) {
            $dg->create_group_member(['groupid' => $group->id, 'userid' => $s->tutor->id]);
        }
        $third = $dg->create_and_enrol($s->course, 'student');
        $foreign = $dg->create_group(['courseid' => $s->course->id]);
        $dg->create_group_member(['groupid' => $foreign->id, 'userid' => $third->id]);
        [$first, $second] = array_map(fn($u) => (int)$u->id, $s->students);

        $listed = array_column($this->ws($s->tutor, 'get_manifest', ['cmid' => $cmid])['data']['students'], 'userid');
        $this->assertCount(1, $listed);
        foreach ([$first, $second] as $userid) {
            $this->assertFalse($this->ws($s->tutor, 'get_submission', ['cmid' => $cmid, 'userid' => $userid])['error']);
            $this->assertFalse($this->ws($s->tutor, 'save_note', ['cmid' => $cmid, 'userid' => $userid, 'text' => 'Ok'])['error']);
            $result = $this->ws($s->tutor, 'save_grade', ['cmid' => $cmid, 'userid' => $userid, 'grade' => '60']);
            $this->assertFalse($result['error'], json_encode($result));
        }
        $calls = ['get_submission' => [], 'save_note' => ['text' => 'x'], 'save_grade' => ['grade' => '1'], 'draft_feedback' => []];
        foreach ($calls as $name => $more) {
            $result = $this->ws($s->tutor, $name, ['cmid' => $cmid, 'userid' => (int)$third->id] + $more);
            $this->assertSame('error:notparticipant', $result['exception']->errorcode, $name);
        }
    }

    /**
     * A group that only exists for messages gives no access to the work of its members.
     */
    public function test_group_without_participation(): void {
        $this->resetAfterTest();
        $s = $this->create_group_scenario();
        $cmid = (int)$s->cm->id;
        $dg = $this->getDataGenerator();
        $chat = $dg->create_group(['courseid' => $s->course->id, 'participation' => 0]);
        foreach ([$s->tutor, $s->students[0]] as $user) {
            $dg->create_group_member(['groupid' => $chat->id, 'userid' => $user->id]);
        }
        $this->assertSame([], $this->ws($s->tutor, 'get_manifest', ['cmid' => $cmid])['data']['students']);
        $result = $this->ws($s->tutor, 'get_submission', ['cmid' => $cmid, 'userid' => (int)$s->students[0]->id]);
        $this->assertSame('error:notparticipant', $result['exception']->errorcode);
        $this->setUser($s->tutor);
        $cms = [$s->cm->instance => get_fast_modinfo($s->course)->get_cm($cmid)];
        $this->getDataGenerator()->get_plugin_generator('local_gradeflow')->submit($s->cm, $s->students[0]);
        $this->assertSame(['submitted' => 0, 'graded' => 0, 'pending' => 0], local\progress::counts($cms)[$s->cm->instance]);
    }

    /**
     * With blind marking, nothing that the workspace receives names the learner, not even a name in the feedback of a file.
     */
    public function test_blind_marking_hides_names(): void {
        global $DB;
        $this->resetAfterTest();
        $s = $this->create_group_scenario();
        $DB->set_field('assign', 'blindmarking', 1, ['id' => $s->cm->instance]);
        $DB->set_field('course_modules', 'groupmode', NOGROUPS, ['id' => $s->cm->id]);
        rebuild_course_cache($s->course->id, true);
        $this->getDataGenerator()->get_plugin_generator('local_gradeflow')->submit($s->cm, $s->students[0]);
        $cmid = (int)$s->cm->id;
        $userid = (int)$s->students[0]->id;
        $answers = [
            $this->ws($s->tutor, 'get_manifest', ['cmid' => $cmid]),
            $this->ws($s->tutor, 'get_submission', ['cmid' => $cmid, 'userid' => $userid]),
            $this->ws($s->tutor, 'save_grade', ['cmid' => $cmid, 'userid' => $userid, 'grade' => '60']),
        ];
        foreach ($answers as $answer) {
            $this->assertFalse($answer['error'], json_encode($answer));
            foreach (['Lena', 'Müller', $s->students[0]->username, $s->students[0]->email] as $name) {
                $this->assertStringNotContainsString($name, json_encode($answer, JSON_UNESCAPED_UNICODE));
            }
        }
    }
}
