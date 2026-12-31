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
 * Tests for people who work on the same blueprint, late tasks, faults of the AI service and the daily allowance.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge;

use core_external\external_api;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/ai_stand_in.php');

/**
 * What can go wrong between opening a blueprint and the finished course.
 *
 * @package    local_courseforge
 * @covers     \local_courseforge\blueprint_manager
 * @covers     \local_courseforge\budget_manager
 * @covers     \local_courseforge\ai_orchestrator
 * @covers     \local_courseforge\schema_validator
 * @covers     \local_courseforge\template_manager
 * @covers     \local_courseforge\task\forge_blueprint_task
 */
final class studio_test extends \advanced_testcase {
    use ai_stand_in;

    /**
     * Course with a teacher, who is the current user, and a blueprint.
     *
     * @param array $blueprint Fields of the blueprint.
     * @return \stdClass course, context, teacher, id
     */
    private function create_scenario(array $blueprint = []): \stdClass {
        $this->resetAfterTest();
        $dg = $this->getDataGenerator();
        $s = (object)['course' => $dg->create_course()];
        $s->context = \context_course::instance($s->course->id);
        $s->teacher = $dg->create_and_enrol($s->course, 'editingteacher');
        $this->setUser($s->teacher);
        $_POST['sesskey'] = sesskey();
        $record = $dg->get_plugin_generator('local_courseforge')->create_blueprint($blueprint + ['courseid' => $s->course->id]);
        $s->id = (int)$record->id;
        return $s;
    }

    /**
     * Call a web service of the studio.
     *
     * @param string $name
     * @param array $args
     * @return array
     */
    private function call(string $name, array $args): array {
        return external_api::call_external_function('local_courseforge_' . $name, $args);
    }

    /**
     * Two people have the same blueprint open. The second one is told, and the work of the first one stays.
     */
    public function test_two_people_at_once(): void {
        $s = $this->create_scenario();
        $record = blueprint_manager::get($s->id);
        $page = ['blueprintid' => $s->id, 'version' => blueprint_manager::version($record)];
        $first = $second = blueprint_manager::document($record);
        $first['sections'][0]['title'] = 'First';
        $second['sections'][0]['title'] = 'Second';

        $saved = $this->call('save_blueprint', $page + ['document' => json_encode($first)]);
        $this->assertFalse($saved['error'], json_encode($saved));
        // The answer got lost, so the same is saved again.
        $this->assertFalse($this->call('save_blueprint', $page + ['document' => json_encode($first)])['error']);

        $item = ['section' => 0, 'kind' => 'question', 'index' => 0];
        $calls = ['save_blueprint' => ['document' => json_encode($second)], 'regenerate_item' => $item, 'generate_blueprint' => [],
            'forge_blueprint' => []];
        foreach ($calls as $name => $args) {
            $result = $this->call($name, $page + $args);
            $this->assertSame('error:changedmeanwhile', $result['exception']->errorcode ?? null, $name);
        }
        $this->assertSame('First', blueprint_manager::document(blueprint_manager::get($s->id))['sections'][0]['title']);
        $page['version'] = json_decode($saved['data']['canvas'])->version;
        $this->assertFalse($this->call('save_blueprint', $page + ['document' => json_encode($second)])['error']);
    }

    /**
     * What a colleague saves while the model writes a whole blueprint is not replaced by the answer.
     */
    public function test_work_during_generation(): void {
        $s = $this->create_scenario();
        $id = $s->id;
        $this->answer_ai(function () use ($id) {
            $doc = blueprint_manager::document(blueprint_manager::get($id));
            $doc['sections'][0]['title'] = 'Renamed';
            blueprint_manager::save_document(blueprint_manager::get($id), $doc);
            return json_encode($doc);
        }, (int)$s->teacher->id, $s->context);
        $result = $this->call('generate_blueprint', ['blueprintid' => $id]);
        $this->assertSame('error:changedwhilegenerating', $result['exception']->errorcode ?? null);
        $this->assertSame('Renamed', blueprint_manager::document(blueprint_manager::get($id))['sections'][0]['title']);
    }

    /**
     * Answers of the model that are no blueprint.
     *
     * @return array[]
     */
    public static function broken_answer_provider(): array {
        return [
            'nothing' => ['', 'error:invalidjson'],
            'an apology' => ['I am sorry, I cannot help with that.', 'error:invalidjson'],
            'cut off in the middle' => ['{"title": "Statistics", "sections": [{"title": "Me', 'error:invalidjson'],
            'an error page' => ['<html><body>502 Bad Gateway</body></html>', 'error:invalidjson'],
            'without sections' => ['{"title": "Statistics"}', 'error:nosections'],
            'only unusable parts' => ['{"sections": [{"questions": [{"qtype": "hotspot", "questiontext": "x"}]}]}',
                'error:nothingusable'],
        ];
    }

    /**
     * A broken answer leaves the blueprint as it was. It is charged, because the provider charges it too.
     *
     * @dataProvider broken_answer_provider
     * @param string $answer
     * @param string $errorcode
     */
    public function test_broken_answers(string $answer, string $errorcode): void {
        global $DB;
        $s = $this->create_scenario();
        $before = blueprint_manager::get($s->id)->blueprintjson;
        $this->answer_ai(fn() => $answer, (int)$s->teacher->id, $s->context);
        $result = $this->call('generate_blueprint', ['blueprintid' => $s->id]);
        $this->assertSame($errorcode, $result['exception']->errorcode ?? null);
        $this->assertSame($before, blueprint_manager::get($s->id)->blueprintjson);
        $this->assertSame(1, $DB->count_records('local_courseforge_audit', ['blueprintid' => $s->id]));
    }

    /**
     * The answer of a provider that failed. Moodle 5.1 added a short name of the error in front of the message.
     *
     * @param string $message
     * @return \core_ai\aiactions\responses\response_generate_text
     */
    private function failed_response(string $message): \core_ai\aiactions\responses\response_generate_text {
        $class = \core_ai\aiactions\responses\response_generate_text::class;
        $names = array_column((new \ReflectionMethod($class, '__construct'))->getParameters(), 'name');
        $error = in_array('error', $names) ? ['error' => 'Error'] : [];
        return new $class(...['success' => false, 'errorcode' => 500, 'errormessage' => $message] + $error);
    }

    /**
     * The message of a failed connection holds the address of the server. Nobody but the administrator gets it.
     */
    public function test_address_of_the_server(): void {
        $s = $this->create_scenario();
        $message = 'cURL error 52: Empty reply from server for http://llm.internal.example:11434/v1/chat';
        if ((new \ReflectionMethod(\core_ai\manager::class, 'is_action_available'))->isStatic()) {
            // Moodle 4.5: the manager cannot be replaced, so the connection of its provider breaks.
            $request = new \GuzzleHttp\Psr7\Request('POST', 'http://llm.internal.example:11434/v1/chat');
            $break = fn() => throw new \GuzzleHttp\Exception\RequestException($message, $request);
            $this->answer_ai($break, (int)$s->teacher->id, $s->context);
        } else {
            \core_ai\manager::user_policy_accepted((int)$s->teacher->id, $s->context->id);
            $manager = $this->createMock(\core_ai\manager::class);
            $manager->method('is_action_available')->willReturn(true);
            $manager->method('get_providers_for_actions')->willReturn([]);
            $manager->method('process_action')->willReturn($this->failed_response($message));
            \core\di::set(\core_ai\manager::class, $manager);
        }
        $result = $this->call('generate_blueprint', ['blueprintid' => $s->id]);
        $this->assertSame('error:aifailed', $result['exception']->errorcode);
        $this->assertStringNotContainsString('internal', $result['exception']->message);
        $this->assertDebuggingCalled();
    }

    /**
     * Comparisons survive in every field, also after several saves.
     */
    public function test_comparisons_survive(): void {
        global $PAGE;
        $s = $this->create_scenario();
        $form = (object)['title' => 'Why p<0.05 is not enough', 'instructions' => 'n<30'];
        $created = blueprint_manager::create((int)$s->course->id, $form);
        $this->assertSame('Why p<0.05 is not enough', $created->title);
        $this->assertSame('Why p<0.05 is not enough', blueprint_manager::title($created));

        $template = (object)['name' => 'Samples with n<30', 'category' => 'p<0.05', 'systemprompt' => 'Use plain words.'];
        $id = template_manager::save($template);
        $this->assertSame('p&lt;0.05: Samples with n&lt;30', template_manager::options_for_user((int)$s->teacher->id)[$id]);

        $doc = blueprint_manager::document(blueprint_manager::get($s->id));
        $long = 'With n<30 the ' . str_repeat('sample is small and ', 20) . 'weak.';
        $doc['sections'][0]['activities'][0]['content'] = '<p>' . s($long) . '</p>';
        $doc['sections'][0]['questions'][2]['answers'][0]['text'] = 'p<0.05';
        // As earlier versions of the page stored it.
        $doc['sections'][0]['questions'][2]['answers'][1] = ['text' => '<p>n&lt;30</p>', 'fraction' => 0.5, 'feedback' => ''];
        $record = blueprint_manager::save_document(blueprint_manager::get($s->id), $doc);
        $canvas = (new output\canvas($record, true))->export_for_template($PAGE->get_renderer('core'));
        $this->assertStringStartsWith('With n<30 the', $canvas['sections'][0]['activities'][0]['preview']);
        $answers = $canvas['sections'][0]['questions'][2]['answers'];
        $this->assertSame(['p<0.05', 'n<30'], array_column($answers, 'text'));
        $this->assertSame([false, false], array_column($answers, 'html'));
        $this->assertTrue($canvas['sections'][0]['questions'][0]['answers'][0]['html']);
    }

    /**
     * Two levels with the same points: a person is asked, the answer of a model is repaired.
     */
    public function test_levels_with_the_same_points(): void {
        $s = $this->create_scenario();
        $record = blueprint_manager::get($s->id);
        $doc = blueprint_manager::document($record);
        $doc['sections'][0]['activities'][2]['rubric']['criteria'][0]['levels'][1]['score'] = 10;
        $result = $this->call('save_blueprint', ['blueprintid' => $s->id, 'document' => json_encode($doc)]);
        $this->assertSame('error:samepoints', $result['exception']->errorcode ?? null);
        $this->assertSame($record->blueprintjson, blueprint_manager::get($s->id)->blueprintjson);
        $dropped = [];
        $repaired = schema_validator::validate_blueprint($doc, $dropped);
        $this->assertCount(2, $repaired['sections'][0]['activities'][2]['rubric']['criteria'][0]['levels']);
    }

    /**
     * Forge a queued blueprint and return the messages.
     *
     * @return \stdClass[]
     */
    private function run_queue(): array {
        $sink = $this->redirectMessages();
        ob_start();
        $this->runAdhocTasks(task\forge_blueprint_task::class);
        ob_end_clean();
        $messages = $sink->get_messages();
        $sink->close();
        return $messages;
    }

    /**
     * CourseForge is switched off between the click and the task: nothing is created, and people read why.
     */
    public function test_switched_off_before_the_task(): void {
        global $DB;
        set_config('asyncthreshold', 2, 'local_courseforge');
        $s = $this->create_scenario();
        $colleague = $this->getDataGenerator()->create_and_enrol($s->course, 'editingteacher');
        $this->setUser($colleague);
        forge_service::forge(blueprint_manager::get($s->id), (int)$colleague->id);
        set_config('enabled', 0, 'local_courseforge');
        $messages = $this->run_queue();
        $this->assertSame(0, $DB->count_records('page', ['course' => $s->course->id]));
        $this->assertSame('draft', blueprint_manager::get($s->id)->status);
        // The author and the one who started it.
        $this->assertEqualsCanonicalizing([$s->teacher->id, $colleague->id], array_column($messages, 'useridto'));
        $this->assertStringContainsString('switched off', $messages[0]->fullmessage);
    }

    /**
     * A fault of the database is not told to the author in its own words.
     */
    public function test_reason_of_a_technical_fault(): void {
        $task = new task\forge_blueprint_task();
        $reason = fn(\Throwable $e) => (new \ReflectionMethod($task, 'reason'))->invoke(null, $e);
        $general = get_string('error:forgefailed', 'local_courseforge');
        $this->assertSame($general, $reason(new \dml_write_exception('relation "mdl_page"', 'INSERT INTO mdl_page', [])));
        $this->assertSame($general, $reason(new \TypeError('substr(): Argument #1 in /var/www/lib.php')));
        $itemquota = new \moodle_exception('error:itemquota', 'local_courseforge', '', (object)['count' => 9, 'left' => 2]);
        $this->assertStringContainsString('9 items', $reason($itemquota));
        $refused = new \required_capability_exception(\context_system::instance(), 'moodle/course:update', 'nopermissions', '');
        $this->assertNotSame($general, $reason($refused));
    }

    /**
     * Another time zone in the profile does not start a new allowance, and a negative price does not add to it.
     */
    public function test_allowance_and_time_zones(): void {
        global $DB;
        $s = $this->create_scenario();
        $this->setTimezone('Europe/Zurich', 'Europe/Zurich');
        set_config('costperkprompt', 1, 'local_courseforge');
        $midnight = usergetmidnight(time(), 'Europe/Zurich');
        $userid = (int)$s->teacher->id;
        budget_manager::record_usage($userid, $s->context, 'local_courseforge', 'generate', ['prompttokens' => 2000]);
        // One minute after midnight on the server. In half of the world the next day has not begun or is already over.
        $DB->set_field('local_courseforge_audit', 'timecreated', $midnight + MINSECS);
        foreach (['Pacific/Kiritimati', 'Asia/Tokyo', 'Europe/Zurich', 'America/New_York', 'Pacific/Pago_Pago'] as $zone) {
            $this->setUser($DB->get_record('user', ['id' => $userid]));
            $GLOBALS['USER']->timezone = $zone;
            \cache::make('local_courseforge', 'daily_spend')->purge();
            $this->assertEqualsWithDelta(2.0, budget_manager::spent_today($userid), 0.001, $zone);
        }
        set_config('costperkprompt', -1, 'local_courseforge');
        $this->assertSame(0.0, budget_manager::cost(1000, 0));
    }

    /**
     * Somebody who may prepare but not forge can save, and is not offered to forge.
     */
    public function test_only_the_right_to_prepare(): void {
        global $PAGE;
        $s = $this->create_scenario();
        $dg = $this->getDataGenerator();
        $roleid = $dg->create_role();
        assign_capability('local/courseforge:use', CAP_ALLOW, $roleid, $s->context);
        $helper = $dg->create_user();
        $dg->enrol_user($helper->id, $s->course->id, $roleid);
        $this->setUser($helper);
        $_POST['sesskey'] = sesskey();
        $record = blueprint_manager::get($s->id);
        $output = $PAGE->get_renderer('core');
        $html = $output->render_from_template(
            'local_courseforge/canvas',
            (new output\canvas($record, true))->export_for_template($output)
        );
        $this->assertStringContainsString('data-action="lcf-save"', $html);
        $this->assertStringNotContainsString('data-action="lcf-forge"', $html);
        $this->assertFalse($this->call('save_blueprint', ['blueprintid' => $s->id, 'document' => $record->blueprintjson])['error']);
        $this->assertSame('nopermissions', $this->call('forge_blueprint', ['blueprintid' => $s->id])['exception']->errorcode);
    }
}
