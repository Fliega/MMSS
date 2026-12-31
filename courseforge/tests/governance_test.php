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
 * Tests for allowances, the audit ledger and AI orchestration.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/ai_stand_in.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_courseforge\budget_manager::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_courseforge\audit_ledger::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_courseforge\ai_orchestrator::class)]
/**
 * Tests for budget_manager, audit_ledger and ai_orchestrator.
 *
 * @package    local_courseforge
 * @covers     \local_courseforge\budget_manager
 * @covers     \local_courseforge\audit_ledger
 * @covers     \local_courseforge\ai_orchestrator
 */
final class governance_test extends \advanced_testcase {
    use ai_stand_in;

    /**
     * The ledger chain detects tampering and survives privacy rechaining.
     */
    public function test_ledger_chain(): void {
        global $DB;
        $this->resetAfterTest();
        $a = audit_ledger::append(['userid' => 5, 'costamount' => 0.12]);
        $b = audit_ledger::append(['userid' => 6, 'costamount' => 0.30]);
        audit_ledger::append(['userid' => 5, 'costamount' => 0.01]);
        $this->assertSame($a->rowhash, $b->prevhash);
        $this->assertSame(['checked' => 3, 'brokenid' => null], audit_ledger::verify());

        $DB->set_field('local_courseforge_audit', 'costamount', 0.01, ['id' => $b->id]);
        $this->assertSame((int)$b->id, audit_ledger::verify()['brokenid']);

        $DB->set_field('local_courseforge_audit', 'costamount', 0.30, ['id' => $b->id]);
        $DB->set_field('local_courseforge_audit', 'userid', 0, ['userid' => 5]);
        audit_ledger::rechain((int)$a->id);
        $this->assertNull(audit_ledger::verify()['brokenid']);
    }

    /**
     * Role allowances are enforced and spend is tracked.
     */
    public function test_allowance(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $allowance = budget_manager::get_allowance((int)$teacher->id, $context);
        $this->assertEquals(15.0, $allowance['cap']);
        try {
            budget_manager::assert_within_allowance((int)$student->id, $context);
            $this->fail('Students are blocked by default');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:aiblocked', $e->errorcode);
        }

        set_config('costperkprompt', 1, 'local_courseforge');
        set_config('costperkcompletion', 1, 'local_courseforge');
        budget_manager::record_usage(
            (int)$teacher->id,
            $context,
            'local_gradeflow',
            'feedback',
            ['prompttokens' => 10000, 'completiontokens' => 4000]
        );
        $this->assertEquals(14.0, budget_manager::spent_today((int)$teacher->id));
        $this->expectException(\moodle_exception::class);
        budget_manager::assert_within_allowance((int)$teacher->id, $context, 2.0);
    }

    /**
     * Quota form saving.
     */
    public function test_quota_manager(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $roleid = (int)$DB->get_field('role', 'id', ['shortname' => 'teacher']);
        $sink = $this->redirectEvents();
        $changed = quota_manager::save([$roleid => '7.5'], [$roleid => 10], [$roleid => 0]);
        $this->assertSame(1, $changed);
        $this->assertCount(1, $sink->get_events());
        $q = $DB->get_record('local_courseforge_quotas', ['roleid' => $roleid]);
        $this->assertEquals(7.5, $q->dailycostcap);
        $this->assertEquals(0, $q->allowexternalai);

        // A typing error keeps the allowance, where 0 would block AI for the whole role.
        $this->assertSame(0, quota_manager::save([$roleid => '7,5 CHF'], [$roleid => 10], [$roleid => 0]));
        $this->assertEquals(7.5, $DB->get_field('local_courseforge_quotas', 'dailycostcap', ['roleid' => $roleid]));
    }

    /**
     * The guidance of a template keeps comparisons, also after it was opened and saved again.
     */
    public function test_template_guidance(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $text = 'Explain why a sample with n<30 is small and what p<0.05 means.';
        $data = ['name' => 'Statistics', 'category' => '', 'pedagogymodel' => 'bloom', 'systemprompt' => $text,
            'visibility' => 'private'];
        \local_courseforge\form\template_form::mock_submit($data);
        $form = new \local_courseforge\form\template_form(null, ['cansystem' => true]);
        template_manager::save($form->get_data());
        $this->assertSame($text, $DB->get_field('local_courseforge_templates', 'systemprompt', ['name' => 'Statistics']));
    }

    /**
     * Generation goes through the AI manager, redacts personal data and writes the ledger.
     */
    public function test_generate_with_mocked_ai(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $context = \context_course::instance($course->id);

        $doc = $this->getDataGenerator()->get_plugin_generator('local_courseforge')->sample_document();
        $sent = [];
        $this->answer_ai(function (string $prompt) use (&$sent, $doc) {
            $sent[] = $prompt;
            $fence = str_repeat(chr(96), 3);
            return $fence . "json\n" . json_encode($doc) . "\n" . $fence;
        }, (int)$teacher->id, $context);

        $bp = $this->getDataGenerator()->get_plugin_generator('local_courseforge')->create_blueprint(
            ['courseid' => $course->id, 'document' => []]
        );
        $DB->set_field('local_courseforge_blueprints', 'instructions', 'Ask lena@example.ch', ['id' => $bp->id]);
        $sink = $this->redirectEvents();
        $updated = blueprint_manager::generate(blueprint_manager::get($bp->id), (int)$teacher->id);
        $this->assertNotNull(blueprint_manager::document($updated));
        $this->assertCount(1, array_filter($sink->get_events(), fn($e) => $e instanceof event\blueprint_generated));
        $row = $DB->get_record('local_courseforge_audit', ['blueprintid' => $bp->id]);
        $this->assertCount(1, $sent);
        $this->assertStringContainsString('Ask', $sent[0]);
        $this->assertStringNotContainsString('lena@example.ch', $sent[0]);
        // The provider of Moodle 4.5 does not report its model.
        $this->assertContains($row->modelname, ['test-model', null]);
        $this->assertEquals(2000, $row->prompttokens + $row->completiontokens);
    }

    /**
     * Without AI the orchestrator refuses with a clear error.
     */
    public function test_no_ai(): void {
        $this->resetAfterTest();
        if (!(new \ReflectionMethod(\core_ai\manager::class, 'is_action_available'))->isStatic()) {
            $manager = $this->createMock(\core_ai\manager::class);
            $manager->method('is_action_available')->willReturn(false);
            \core\di::set(\core_ai\manager::class, $manager);
        }
        $this->expectExceptionMessage(get_string('error:noai', 'local_courseforge'));
        ai_orchestrator::generate(\context_system::instance(), 2, 'x', 'y');
    }

    /**
     * An unreachable AI server gives a clear error without its address and a failed row in the ledger.
     */
    public function test_server_down(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $userid = (int)get_admin()->id;
        $context = \context_system::instance();
        $this->answer_ai(
            fn() => throw new \RuntimeException('no route to llm.internal.example'),
            $userid,
            $context
        );
        try {
            ai_orchestrator::generate($context, $userid, 'x', 'y');
            $this->fail('The call must fail.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:aifailed', $e->errorcode);
            $this->assertStringNotContainsString('llm.internal.example', $e->getMessage());
        }
        $this->assertDebuggingCalled();
        $this->assertSame(1, $DB->count_records('local_courseforge_audit', ['status' => 'failed']));
    }

    /**
     * The canvas offers to forge the course only to people who may do so.
     */
    public function test_canvas_export(): void {
        global $PAGE;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $record = $gen->get_plugin_generator('local_courseforge')->create_blueprint(['courseid' => $course->id]);
        $output = $PAGE->get_renderer('core');
        $canvas = fn() => (new output\canvas(blueprint_manager::get((int)$record->id), true))->export_for_template($output);
        $this->assertTrue($canvas()['canforge']);
        $roleid = $gen->create_role();
        assign_capability('moodle/course:manageactivities', CAP_PROHIBIT, $roleid, \context_course::instance($course->id));
        role_assign($roleid, $teacher->id, \context_course::instance($course->id));
        $this->assertFalse($canvas()['canforge']);
    }

    /**
     * The passage beside a question starts with a whole word.
     */
    public function test_excerpt(): void {
        $page = str_repeat('Enzymes lower the energy a reaction needs. ', 6) . 'The mitochondrion releases energy from sugar.';
        $excerpt = new \ReflectionMethod(output\canvas::class, 'excerpt');
        $text = $excerpt->invoke(null, [3 => $page], 'Page 3', '<p>What does the mitochondrion do?</p>');
        $this->assertMatchesRegularExpression('/^\.\.\. [\w]+ /', $text);
        $this->assertStringContainsString(' ' . substr($text, 4), $page);
        $this->assertStringContainsString('mitochondrion', $text);
        $this->assertStringStartsWith('Enzymes lower', $excerpt->invoke(null, [3 => $page], 'Page 3', '<p>What are enzymes?</p>'));
    }

    /**
     * A model on a server of the institution has no price per token. Together with an outside provider, prices count.
     */
    public function test_local_models_cost_nothing(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->answer_ai(static fn() => 'x', (int)$user->id, \context_system::instance());
        if (!(new \ReflectionMethod(\core_ai\manager::class, 'is_action_available'))->isStatic()) {
            $provider = new class {
                /**
                 * Name of the provider.
                 *
                 * @return string
                 */
                public function get_name(): string {
                    return 'aiprovider_openai';
                }
            };
            $manager = $this->createMock(\core_ai\manager::class);
            $manager->method('get_providers_for_actions')->willReturn([\core_ai\aiactions\generate_text::class => [$provider]]);
            \core\di::set(\core_ai\manager::class, $manager);
        }
        set_config('costperkprompt', 1, 'local_courseforge');
        set_config('costperkcompletion', 1, 'local_courseforge');
        $this->assertEqualsWithDelta(3.0, budget_manager::cost(1000, 2000), 0.001);
        set_config('localproviders', 'aiprovider_openai', 'local_courseforge');
        $this->assertSame(0.0, budget_manager::cost(1000, 2000));
    }
}
