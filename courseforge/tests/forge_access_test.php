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
 * Tests for the rights needed to forge and for parallel forging.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge;

/**
 * Core capabilities, queued blueprints, stale records and suite links.
 *
 * @package    local_courseforge
 * @covers     \local_courseforge\forge_service
 * @covers     \local_courseforge\task\forge_blueprint_task
 * @covers     \local_courseforge\suite
 */
final class forge_access_test extends \advanced_testcase {
    /**
     * Course with an editing teacher, who is the current user, and a blueprint.
     *
     * @return \stdClass course, context, teacher, blueprint
     */
    private function create_scenario(): \stdClass {
        $dg = $this->getDataGenerator();
        $course = $dg->create_course();
        $teacher = $dg->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        return (object)[
            'course' => $course,
            'context' => \context_course::instance($course->id),
            'teacher' => $teacher,
            'blueprint' => $dg->get_plugin_generator('local_courseforge')->create_blueprint(['courseid' => $course->id]),
        ];
    }

    /**
     * Take a capability away from a user.
     *
     * @param \stdClass $user
     * @param string $capability
     * @param \context $context
     */
    private function prohibit(\stdClass $user, string $capability, \context $context): void {
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability($capability, CAP_PROHIBIT, $roleid, $context);
        role_assign($roleid, $user->id, $context);
    }

    /**
     * Capabilities needed for the sample blueprint.
     *
     * @return array
     */
    public static function capability_provider(): array {
        return [
            'forge' => ['local/courseforge:forge'],
            'sections' => ['moodle/course:update'],
            'activities' => ['moodle/course:manageactivities'],
            'activity type' => ['mod/assign:addinstance'],
            'rubrics' => ['moodle/grade:managegradingforms'],
            'questions' => ['moodle/question:add'],
            'question categories' => ['moodle/question:managecategory'],
        ];
    }

    /**
     * Forging needs the capabilities for everything the blueprint creates.
     *
     * @dataProvider capability_provider
     * @param string $capability
     */
    public function test_core_capabilities(string $capability): void {
        global $DB;
        $this->resetAfterTest();
        set_config('asyncthreshold', 0, 'local_courseforge');
        $s = $this->create_scenario();
        $this->prohibit($s->teacher, $capability, $s->context);
        try {
            forge_service::forge($s->blueprint, (int)$s->teacher->id);
            $this->fail('Exception expected');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }
        $this->assertSame('draft', blueprint_manager::get((int)$s->blueprint->id)->status);
        $this->assertSame(0, $DB->count_records('page', ['course' => $s->course->id]));
    }

    /**
     * Only the capabilities for items in the document are needed.
     */
    public function test_required_capabilities(): void {
        $this->assertSame(
            ['local/courseforge:forge', 'moodle/course:update', 'moodle/course:manageactivities', 'mod/page:addinstance'],
            forge_service::required_capabilities(['sections' => [['activities' => [['type' => 'page'], ['type' => 'page']]]]])
        );
    }

    /**
     * Rights are checked again when a queued blueprint is processed.
     */
    public function test_queued_blueprint_checks_rights_again(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('asyncthreshold', 2, 'local_courseforge');
        $s = $this->create_scenario();
        $this->assertTrue(forge_service::forge($s->blueprint, (int)$s->teacher->id)['queued']);
        $this->prohibit($s->teacher, 'local/courseforge:forge', $s->context);
        $sink = $this->redirectMessages();
        ob_start();
        $this->runAdhocTasks(task\forge_blueprint_task::class);
        ob_end_clean();
        $sink->close();
        $this->assertSame('draft', blueprint_manager::get((int)$s->blueprint->id)->status);
        $this->assertSame(0, $DB->count_records('page', ['course' => $s->course->id]));
    }

    /**
     * A second request that loaded the blueprint before the first one finished does not forge again.
     */
    public function test_stale_record(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('asyncthreshold', 0, 'local_courseforge');
        $s = $this->create_scenario();
        $stale = clone $s->blueprint;
        forge_service::forge($s->blueprint, (int)$s->teacher->id);
        $this->assertSame('draft', $stale->status);
        try {
            forge_service::forge($stale, (int)$s->teacher->id);
            $this->fail('Exception expected');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:noteditable', $e->errorcode);
        }
        $this->assertNull(forge_service::forge_queued((int)$stale->id, (int)$s->teacher->id));
        $this->assertSame(1, $DB->count_records('page', ['course' => $s->course->id]));
    }

    /**
     * The suite panel links a page only for users who may open it.
     */
    public function test_suite_links(): void {
        $this->resetAfterTest();
        $s = $this->create_scenario();
        $link = fn() => array_column(suite::export_members($s->context), 'url', 'component')['local_courseforge'];
        $this->assertNotNull($link());
        $this->setUser($this->getDataGenerator()->create_and_enrol($s->course, 'student'));
        $this->assertNull($link());
    }
}
