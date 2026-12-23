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
 * Tests for work that must not overlap.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge;

use local_courseforge\local\mutex;

/**
 * Locking of AI calls and forge runs.
 *
 * @package    local_courseforge
 * @covers     \local_courseforge\local\mutex
 * @covers     \local_courseforge\ai_orchestrator
 */
final class mutex_test extends \advanced_testcase {
    /**
     * Use database locks: unlike advisory locks they also exclude a second request on the same connection.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        $CFG->lock_factory = '\core\lock\db_record_lock_factory';
    }

    /**
     * Try to take a lock the way another request would.
     *
     * @param string $key
     * @return bool Whether the lock was free.
     */
    private function is_free(string $key): bool {
        $lock = \core\lock\lock_config::get_lock_factory(mutex::TYPE)->get_lock($key, 0);
        if ($lock) {
            $lock->release();
        }
        return (bool)$lock;
    }

    /**
     * The lock is held during the callback only, and a second holder is refused.
     */
    public function test_run(): void {
        $result = mutex::run('a', 0, function () {
            $this->assertFalse($this->is_free('a'));
            $this->assertTrue($this->is_free('b'));
            try {
                mutex::run('a', 0, fn() => $this->fail('Must not run'));
            } catch (\moodle_exception $e) {
                $this->assertSame('error:busy', $e->errorcode);
            }
            return 'done';
        });
        $this->assertSame('done', $result);
        $this->assertTrue($this->is_free('a'));

        try {
            mutex::run('a', 0, fn() => throw new \coding_exception('x'));
            $this->fail('Exception expected');
        } catch (\coding_exception $e) {
            $this->assertTrue($this->is_free('a'));
        }
    }

    /**
     * An AI call blocks further calls of the same user until it is charged.
     */
    public function test_ai_call_is_exclusive(): void {
        global $DB;
        if ((new \ReflectionMethod(\core_ai\manager::class, 'is_action_available'))->isStatic()) {
            $this->markTestSkipped('Moodle 4.5 has static AI manager methods that cannot be mocked.');
        }
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $key = 'ai' . $teacher->id;
        $free = null;
        $response = new \core_ai\aiactions\responses\response_generate_text(success: true);
        $response->set_response_data(['generatedcontent' => 'Text', 'prompttokens' => 10, 'completiontokens' => 5]);
        $manager = $this->createMock(\core_ai\manager::class);
        $manager->method('is_action_available')->willReturn(true);
        $manager->method('get_providers_for_actions')->willReturn([]);
        $manager->method('process_action')->willReturnCallback(function () use (&$free, $key, $response) {
            $free = $this->is_free($key);
            return $response;
        });
        \core\di::set(\core_ai\manager::class, $manager);
        \core_ai\manager::user_policy_accepted((int)$teacher->id, $context->id);

        $this->assertSame('Text', ai_orchestrator::generate($context, (int)$teacher->id, 'System', 'Source')['text']);
        $this->assertFalse($free);
        $this->assertTrue($this->is_free($key));
        $this->assertSame(1, $DB->count_records('local_courseforge_audit', ['userid' => $teacher->id]));
    }
}
