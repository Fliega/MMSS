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
 * A stand-in for the AI server in tests.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge;

use core_ai\aiactions\responses\response_generate_text;

/**
 * Lets a test answer AI requests, on every supported Moodle version.
 *
 * @package    local_courseforge
 */
trait ai_stand_in {
    /**
     * Answer the AI requests of this test.
     *
     * @param callable $answer Gets the text that would leave the server, returns the text of the answer or throws.
     * @param int $userid Person who accepts the AI policy.
     * @param \context $context
     */
    protected function answer_ai(callable $answer, int $userid, \context $context): void {
        \core_ai\manager::user_policy_accepted($userid, $context->id);
        if ((new \ReflectionMethod(\core_ai\manager::class, 'is_action_available'))->isStatic()) {
            // Moodle 4.5: the methods of the manager are static, so the answer comes from a pretended server.
            \core\plugininfo\aiprovider::enable_plugin('openai', 1);
            set_config('apikey', 'test', 'aiprovider_openai');
            set_config('orgid', 'test', 'aiprovider_openai');
            set_config('action_generate_text_model', 'test-model', 'aiprovider_openai');
            set_config('action_generate_text_endpoint', 'https://ai.example.com/v1/chat/completions', 'aiprovider_openai');
            set_config('action_generate_text_systeminstruction', '', 'aiprovider_openai');
            $handler = function ($request) use ($answer) {
                $prompt = json_decode((string)$request->getBody())->messages[0]->content;
                $body = ['id' => 'x', 'system_fingerprint' => 'x', 'choices' => [['finish_reason' => 'stop',
                    'message' => ['content' => $answer($prompt)]]],
                    'usage' => ['prompt_tokens' => 1200, 'completion_tokens' => 800]];
                return \GuzzleHttp\Promise\Create::promiseFor(new \GuzzleHttp\Psr7\Response(200, [], json_encode($body)));
            };
            $client = new \core\http_client(['handler' => \GuzzleHttp\HandlerStack::create($handler)]);
            \core\di::set(\core\http_client::class, $client);
            return;
        }
        $manager = $this->createMock(\core_ai\manager::class);
        $manager->method('is_action_available')->willReturn(true);
        $manager->method('get_providers_for_actions')->willReturn([]);
        $manager->method('process_action')->willReturnCallback(function ($action) use ($answer) {
            $response = new response_generate_text(success: true);
            $response->set_response_data(['generatedcontent' => $answer($action->get_configuration('prompttext')),
                'prompttokens' => 1200, 'completiontokens' => 800, 'model' => 'test-model']);
            return $response;
        });
        \core\di::set(\core_ai\manager::class, $manager);
    }
}
