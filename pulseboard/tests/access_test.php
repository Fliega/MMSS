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
 * Tests for who sees which student.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_pulseboard;

/**
 * Groups, pseudonyms, grades, enrolment state and blind marking.
 *
 * @package    local_pulseboard
 * @covers     \local_pulseboard\dashboard
 * @covers     \local_pulseboard\risk_scorer
 * @covers     \local_pulseboard\nudge_service
 * @covers     \local_pulseboard\digest_service
 * @covers     \local_pulseboard\mastery_service
 * @covers     \local_pulseboard\observer
 * @covers     \local_pulseboard\suite
 * @covers     \local_pulseboard\task\compute_task
 */
final class access_test extends \advanced_testcase {
    /**
     * Course with separate groups, one student in each of two groups and a non-editing teacher in the first.
     *
     * @return \stdClass course, context, students, teacher (editing), tutor, groups
     */
    private function create_group_course(): \stdClass {
        $dg = $this->getDataGenerator();
        $s = $dg->get_plugin_generator('local_pulseboard')->create_course_with_students(2, ['groupmode' => SEPARATEGROUPS]);
        $s->context = \context_course::instance($s->course->id);
        $s->tutor = $dg->create_and_enrol($s->course, 'teacher');
        $s->groups = [];
        foreach ($s->students as $student) {
            $group = $dg->create_group(['courseid' => $s->course->id]);
            $dg->create_group_member(['groupid' => $group->id, 'userid' => $student->id]);
            $s->groups[] = $group;
            $this->add_risk((int)$s->course->id, (int)$student->id, ['recency' => 35, 'engagement' => 25, 'grades' => 10]);
            mastery_service::record((int)$s->course->id, (int)$student->id, 5, 'apply', 'quiz', 0.6, 2);
        }
        $dg->create_group_member(['groupid' => $s->groups[0]->id, 'userid' => $s->tutor->id]);
        return $s;
    }

    /**
     * Store a risk row.
     *
     * @param int $courseid
     * @param int $userid
     * @param array $points Factor => points.
     */
    private function add_risk(int $courseid, int $userid, array $points): void {
        global $DB;
        $score = (int)array_sum($points);
        $DB->insert_record('local_pulseboard_risk', (object)[
            'courseid' => $courseid,
            'userid' => $userid,
            'score' => $score,
            'band' => risk_scorer::band($score),
            'factorsjson' => json_encode(array_map(fn($p) => ['points' => $p, 'value' => null], $points)),
            'timecomputed' => time(),
        ]);
    }

    /**
     * Change one capability of a user in a course through an extra role.
     *
     * @param \stdClass $user
     * @param string $capability
     * @param int $permission
     * @param \context $context
     */
    private function set_capability(\stdClass $user, string $capability, int $permission, \context $context): void {
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability($capability, $permission, $roleid, $context);
        role_assign($roleid, $user->id, $context);
    }

    /**
     * User ids on the watchlist and the heatmap.
     *
     * @param array $data Result of dashboard::course().
     * @return array{0: int[], 1: int[]}
     */
    private function listed(array $data): array {
        return [array_map('intval', array_column($data['watchlist'], 'userid')),
            array_map('intval', array_column($data['heatmap'], 'userid'))];
    }

    /**
     * With separate groups, a teacher only sees students of the own groups, also after somebody else filled the cache.
     */
    public function test_dashboard_separate_groups(): void {
        $this->resetAfterTest();
        $s = $this->create_group_course();
        [$own, $foreign] = array_map(fn($u) => (int)$u->id, $s->students);

        $this->setUser($s->teacher);
        $data = dashboard::course($s->course);
        [$watchlist, $heatmap] = $this->listed($data);
        $this->assertEqualsCanonicalizing([$own, $foreign], $watchlist);
        $this->assertEqualsCanonicalizing([$own, $foreign], $heatmap);
        $this->assertSame(2, $data['kpis'][0]['value']);

        $this->setUser($s->tutor);
        $data = dashboard::course($s->course);
        $this->assertSame([[$own], [$own]], $this->listed($data));
        $this->assertSame(1, $data['kpis'][0]['value']);
        $this->assertSame(1, $data['kpis'][2]['value']);

        // Nobody is listed for a teacher without a group.
        groups_remove_member($s->groups[0]->id, $s->tutor->id);
        $data = dashboard::course($s->course);
        $this->assertSame([[], []], $this->listed($data));
        $this->assertSame(0, $data['kpis'][0]['value']);
    }

    /**
     * The course digest counts the students its recipient may see.
     */
    public function test_digest_separate_groups(): void {
        $this->resetAfterTest();
        $s = $this->create_group_course();
        $courseid = (int)$s->course->id;
        $this->assertSame(2, dashboard::visible_figures($courseid, (int)$s->teacher->id)['students']);
        $this->assertSame(1, dashboard::visible_figures($courseid, (int)$s->tutor->id)['students']);
        $this->assertNotSame(
            digest_service::compose($s->context, (int)$s->teacher->id)['text'],
            digest_service::compose($s->context, (int)$s->tutor->id)['text']
        );
    }

    /**
     * Run the scheduled task and return the alert text per recipient.
     *
     * @return string[] First line of the message by user id.
     */
    private function run_alerts(): array {
        $sink = $this->redirectMessages();
        ob_start();
        (new task\compute_task())->execute();
        $output = ob_get_clean();
        $messages = array_filter($sink->get_messages(), fn($m) => $m->eventtype === 'riskalert');
        $sink->close();
        $this->assertStringNotContainsString('failed', $output);
        $this->assertStringContainsString(count($messages) . ' alerts', $output);
        $texts = [];
        foreach ($messages as $message) {
            $texts[(int)$message->useridto] = strtok($message->fullmessage, "\n");
        }
        return $texts;
    }

    /**
     * Expected alert text.
     *
     * @param \stdClass $course
     * @param int $count
     * @return string
     */
    private function alert_text(\stdClass $course, int $count): string {
        return get_string('riskalert_body', 'local_pulseboard', ['count' => $count, 'course' => $course->fullname]);
    }

    /**
     * The alert counts the students its recipient may see. Teachers who may see none of them get no alert.
     */
    public function test_alert_separate_groups(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $dg = $this->getDataGenerator();
        $s = $this->create_group_course();
        $third = $dg->create_group(['courseid' => $s->course->id]);
        $elsewhere = $dg->create_and_enrol($s->course, 'teacher');
        $dg->create_group_member(['groupid' => $third->id, 'userid' => $elsewhere->id]);
        $dg->create_and_enrol($s->course, 'teacher');
        // Both students were active three weeks ago and not since then, so they move into the high band.
        $DB->delete_records('local_pulseboard_risk');
        $pulseboard = $dg->get_plugin_generator('local_pulseboard');
        foreach ($s->students as $student) {
            $pulseboard->add_activity((int)$s->course->id, (int)$student->id, 20, 30);
        }

        $this->assertEquals([
            (int)$s->teacher->id => $this->alert_text($s->course, 2),
            (int)$s->tutor->id => $this->alert_text($s->course, 1),
        ], $this->run_alerts());
        // Nobody is new in the band the next time.
        $this->assertSame([], $this->run_alerts());
    }

    /**
     * The alert does not tell a teacher without the right to see grades that a student is in the high band because of them.
     */
    public function test_alert_needs_viewall_for_grades(): void {
        global $DB;
        $this->resetAfterTest();
        $s = $this->create_group_course();
        [$first, $second] = array_map(fn($u) => (int)$u->id, $s->students);
        $DB->delete_records('local_pulseboard_risk', ['userid' => $second]);
        $this->add_risk((int)$s->course->id, $second, ['recency' => 35, 'engagement' => 20, 'grades' => 15]);
        $high = fn() => dashboard::visible_high_students($s->context, [$first, $second], (int)$s->teacher->id);
        $this->assertEqualsCanonicalizing([$first, $second], $high());
        $this->set_capability($s->teacher, 'moodle/grade:viewall', CAP_PROHIBIT, $s->context);
        $this->assertSame([$first], $high());

        // The digest counts in the same way.
        $figures = dashboard::visible_figures((int)$s->course->id, (int)$s->teacher->id);
        $this->assertSame([1, 1], [$figures['high'], $figures['medium']]);
    }

    /**
     * Nudges to students of other groups are skipped.
     */
    public function test_nudge_separate_groups(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $s = $this->create_group_course();
        $this->set_capability($s->tutor, 'local/pulseboard:intervene', CAP_ALLOW, $s->context);
        [$own, $foreign] = array_map(fn($u) => (int)$u->id, $s->students);
        $this->setUser($s->tutor);
        $sink = $this->redirectMessages();
        $result = nudge_service::send((int)$s->course->id, [$own, $foreign], 'Wie läuft es?');
        $sink->close();
        $this->assertSame(['sent' => [$own], 'skipped' => [$foreign]], $result);
        $this->assertFalse($DB->record_exists('local_pulseboard_nudges', ['userid' => $foreign]));
    }

    /**
     * A sender who only sees pseudonyms works with numbers that are not user ids.
     */
    public function test_nudge_with_pseudonyms(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $s = $this->create_group_course();
        $this->set_capability($s->teacher, 'local/pulseboard:viewidentities', CAP_PROHIBIT, $s->context);
        $this->setUser($s->teacher);
        $ids = array_map(fn($u) => (int)$u->id, $s->students);
        $refs = array_column(dashboard::course($s->course)['watchlist'], 'ref');
        $this->assertCount(2, array_unique($refs));
        $this->assertSame([], array_intersect($ids, $refs));

        $sink = $this->redirectMessages();
        $this->assertSame(['sent' => [], 'skipped' => $ids], nudge_service::send((int)$s->course->id, $ids, 'Hallo'));
        $result = nudge_service::send((int)$s->course->id, $refs, 'Hallo');
        $sink->close();
        $this->assertSame(['sent' => $refs, 'skipped' => []], $result);
        $this->assertEqualsCanonicalizing(
            $ids,
            array_map('intval', $DB->get_fieldset_select('local_pulseboard_nudges', 'userid', '1 = 1'))
        );
    }

    /**
     * A suspended student leaves the watchlist at once, without a new calculation.
     */
    public function test_suspended_student_not_listed(): void {
        global $DB;
        $this->resetAfterTest();
        $s = $this->create_group_course();
        [$gone, $active] = $s->students;
        $this->setUser($s->teacher);
        dashboard::course($s->course);
        $instance = $DB->get_record('enrol', ['courseid' => $s->course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        enrol_get_plugin('manual')->update_user_enrol($instance, $gone->id, ENROL_USER_SUSPENDED);
        [$watchlist, $heatmap] = $this->listed(dashboard::course($s->course));
        $this->assertSame([(int)$active->id], $watchlist);
        $this->assertSame([(int)$active->id], $heatmap);
    }

    /**
     * Without the right to view all grades, neither the grades factor nor the mastery of a student is shown.
     */
    public function test_grades_need_viewall(): void {
        global $DB;
        $this->resetAfterTest();
        $s = $this->create_group_course();
        [$first, $second] = array_map(fn($u) => (int)$u->id, $s->students);
        // The second student is on the list only because of the grades.
        $DB->delete_records('local_pulseboard_risk', ['userid' => $second]);
        $this->add_risk((int)$s->course->id, $second, ['recency' => 30, 'grades' => 10]);

        $this->setUser($s->teacher);
        $this->assertSame([$first, $second], $this->listed(dashboard::course($s->course))[0]);

        $this->set_capability($s->teacher, 'moodle/grade:viewall', CAP_PROHIBIT, $s->context);
        $data = dashboard::course($s->course);
        $this->assertSame([[$first], []], $this->listed($data));
        $this->assertSame(60, $data['watchlist'][0]['score']);
        $this->assertNotContains(
            get_string('factor_grades', 'local_pulseboard'),
            array_column($data['watchlist'][0]['factors'], 'label')
        );
    }

    /**
     * A subscriber whose enrolment is suspended gets no course digest, even if the role assignment is still there.
     */
    public function test_digest_needs_active_enrolment(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $s = $this->create_group_course();
        $this->setUser($s->teacher);
        digest_service::set($s->context, 'weekly');
        $this->setAdminUser();
        $instance = $DB->get_record('enrol', ['courseid' => $s->course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        $plugin = enrol_get_plugin('manual');
        $plugin->update_user_enrol($instance, $s->teacher->id, ENROL_USER_SUSPENDED);
        $this->assertTrue(has_capability('local/pulseboard:receivedigest', $s->context, $s->teacher));

        $sink = $this->redirectMessages();
        $this->assertSame(0, digest_service::send_due(time()));
        $plugin->update_user_enrol($instance, $s->teacher->id, ENROL_USER_ACTIVE);
        $this->assertSame(1, digest_service::send_due(time()));
        $sink->close();
    }

    /**
     * Rubric scores of an assignment with blind marking are linked to students only after the identities are revealed.
     */
    public function test_blind_marking(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        require_once($CFG->libdir . '/upgradelib.php');
        require_once(\core_component::get_plugin_directory('local', 'pulseboard') . '/db/upgrade.php');
        $this->resetAfterTest();
        $dg = $this->getDataGenerator();
        $s = $dg->get_plugin_generator('local_pulseboard')->create_course_with_students(1);
        $courseid = (int)$s->course->id;
        $student = $s->students[0];
        $module = $dg->create_module('assign', ['course' => $courseid, 'blindmarking' => 1, 'grade' => 100]);
        $context = \context_module::instance($module->cmid);
        $this->setUser($s->teacher);
        $rubricgenerator = $dg->get_plugin_generator('gradingform_rubric');
        $controller = $rubricgenerator->create_instance(
            $context,
            'mod_assign',
            'submissions',
            'Essay',
            '',
            ['Argument [bloom:evaluate]' => ['Weak' => 0, 'Good' => 4]]
        );
        $assign = new \assign($context, get_coursemodule_from_id('assign', $module->cmid), $s->course);
        $grade = $assign->get_user_grade((int)$student->id, true);
        $data = $rubricgenerator->get_submitted_form_data(
            $controller,
            (int)$grade->id,
            ['Argument [bloom:evaluate]' => ['score' => 4, 'remark' => '']]
        );
        $controller->get_or_create_instance(0, $s->teacher->id, $grade->id)->submit_and_get_grade($data, $grade->id);

        $this->assertTrue(mastery_service::is_blind_assignment((int)$module->cmid));
        $this->assertSame(0, mastery_service::rebuild_course($courseid));
        $this->assertSame(0, $DB->count_records('local_pulseboard_mastery'));

        // Rows written by the first release are removed by the upgrade, others stay.
        mastery_service::record($courseid, (int)$student->id, (int)$module->cmid, 'evaluate', 'rubric', 1, 4);
        mastery_service::record($courseid, (int)$student->id, 999999, 'evaluate', 'rubric', 1, 4);
        set_config('version', 2026121400, 'local_pulseboard');
        xmldb_local_pulseboard_upgrade(2026121400);
        $this->assertEquals([999999], $DB->get_fieldset_select('local_pulseboard_mastery', 'cmid', '1 = 1'));

        $DB->set_field('assign', 'revealidentities', 1, ['id' => $module->id]);
        $this->assertFalse(mastery_service::is_blind_assignment((int)$module->cmid));
        $this->assertSame(1, mastery_service::rebuild_course($courseid));
        $this->assertTrue($DB->record_exists(
            'local_pulseboard_mastery',
            ['cmid' => $module->cmid, 'userid' => $student->id, 'bloomlevel' => 'evaluate']
        ));
    }

    /**
     * The GradeFlow event of an assignment with blind marking is ignored.
     */
    public function test_blind_gradeflow_event(): void {
        global $DB;
        if (!class_exists(\local_gradeflow\event\rubric_graded::class)) {
            $this->markTestSkipped('GradeFlow is not installed.');
        }
        $this->resetAfterTest();
        $s = $this->getDataGenerator()->get_plugin_generator('local_pulseboard')->create_course_with_students(1);
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $s->course->id, 'blindmarking' => 1]);
        $this->setUser($s->teacher);
        \local_gradeflow\event\rubric_graded::create([
            'context' => \context_module::instance($assign->cmid),
            'objectid' => 1,
            'relateduserid' => $s->students[0]->id,
            'other' => ['criterion_scores' => [['criterionid' => 1, 'score' => 3, 'maxscore' => 4, 'bloom' => 'analyze']],
                'grade' => 75, 'maxgrade' => 100],
        ])->trigger();
        $this->assertSame(0, $DB->count_records('local_pulseboard_mastery'));
    }

    /**
     * The suite panel links a page only for users who may open it.
     */
    public function test_suite_links(): void {
        $this->resetAfterTest();
        $s = $this->getDataGenerator()->get_plugin_generator('local_pulseboard')->create_course_with_students(1);
        $context = \context_course::instance($s->course->id);
        $link = fn() => array_column(suite::export_members($context), 'url', 'component')['local_pulseboard'];
        $this->setUser($s->teacher);
        $this->assertNotNull($link());
        $this->setUser($s->students[0]);
        $this->assertNull($link());
    }

    /**
     * A group that only exists for messages gives no access to its members: not on the page, in the digest, in an alert or for
     * a message.
     */
    public function test_group_without_participation(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $dg = $this->getDataGenerator();
        $s = $this->create_group_course();
        [$own, $foreign] = array_map(fn($u) => (int)$u->id, $s->students);
        $chat = $dg->create_group(['courseid' => $s->course->id, 'participation' => 0]);
        foreach ([$s->tutor->id, $foreign] as $userid) {
            $dg->create_group_member(['groupid' => $chat->id, 'userid' => $userid]);
        }
        $this->set_capability($s->tutor, 'local/pulseboard:intervene', CAP_ALLOW, $s->context);
        $this->setUser($s->tutor);
        $this->assertSame([[$own], [$own]], $this->listed(dashboard::course($s->course)));
        $this->assertSame(1, dashboard::visible_figures((int)$s->course->id)['students']);
        $sink = $this->redirectMessages();
        $result = nudge_service::send((int)$s->course->id, [$own, $foreign], 'How are you getting on?');
        $sink->close();
        $this->assertSame(['sent' => [$own], 'skipped' => [$foreign]], $result);

        $this->setAdminUser();
        $DB->delete_records('local_pulseboard_risk');
        foreach ($s->students as $student) {
            $dg->get_plugin_generator('local_pulseboard')->add_activity((int)$s->course->id, (int)$student->id, 20, 30);
        }
        $this->assertSame($this->alert_text($s->course, 1), $this->run_alerts()[(int)$s->tutor->id]);
    }

    /**
     * Only the capability to see the course page: figures, but no names, no messages and no digest.
     */
    public function test_viewcourse_alone(): void {
        $this->resetAfterTest();
        $dg = $this->getDataGenerator();
        $s = $this->create_group_course();
        $roleid = $dg->create_role();
        assign_capability('local/pulseboard:viewcourse', CAP_ALLOW, $roleid, $s->context);
        assign_capability('moodle/site:accessallgroups', CAP_ALLOW, $roleid, $s->context);
        $observer = $dg->create_user();
        $dg->enrol_user($observer->id, $s->course->id, $roleid);
        $this->setUser($observer);
        $_POST['sesskey'] = sesskey();
        $data = dashboard::course($s->course);
        $this->assertSame(2, $data['kpis'][0]['value']);
        $this->assertSame([false, false, false], [$data['canwatch'], $data['cannudge'], $data['candigest']]);
        $this->assertArrayNotHasKey('watchlist', $data);
        $calls = [
            'send_nudge' => ['courseid' => (int)$s->course->id, 'userids' => [(int)$s->students[0]->id], 'message' => 'Hi'],
            'set_digest' => ['contextid' => (int)$s->context->id, 'frequency' => 'weekly'],
        ];
        foreach ($calls as $name => $args) {
            $result = \core_external\external_api::call_external_function('local_pulseboard_' . $name, $args);
            $this->assertSame('nopermissions', $result['exception']->errorcode, $name);
        }
    }
}
