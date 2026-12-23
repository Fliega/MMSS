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
 * Tests for the CourseForge web services.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge;

use core_external\external_api;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_courseforge\external\save_blueprint::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_courseforge\external\forge_blueprint::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_courseforge\external\get_blueprint_status::class)]
/**
 * Tests for the web services, called the way the AJAX service calls them.
 *
 * @package    local_courseforge
 * @covers     \local_courseforge\external\save_blueprint
 * @covers     \local_courseforge\external\forge_blueprint
 * @covers     \local_courseforge\external\get_blueprint_status
 */
final class external_test extends \advanced_testcase {
    /**
     * Save, check status and forge through call_external_function().
     */
    public function test_save_and_forge(): void {
        $this->resetAfterTest();
        set_config('asyncthreshold', 0, 'local_courseforge');
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $_POST['sesskey'] = sesskey();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_courseforge');
        $bp = $generator->create_blueprint(['courseid' => $course->id]);

        $doc = json_decode($bp->blueprintjson, true);
        $doc['sections'][0]['title'] = 'Renamed';
        array_pop($doc['sections'][0]['questions']);
        $result = external_api::call_external_function(
            'local_courseforge_save_blueprint',
            ['blueprintid' => $bp->id, 'document' => json_encode($doc)]
        );
        $this->assertFalse($result['error'], json_encode($result));
        $canvas = json_decode($result['data']['canvas'], true);
        $this->assertSame('Renamed', $canvas['sections'][0]['title']);
        $this->assertSame(3, $canvas['counts']['questions']);

        $result = external_api::call_external_function('local_courseforge_get_blueprint_status', ['blueprintid' => $bp->id]);
        $this->assertSame('draft', $result['data']['status']);

        $result = external_api::call_external_function('local_courseforge_forge_blueprint', ['blueprintid' => $bp->id]);
        $this->assertFalse($result['error'], json_encode($result));
        $this->assertSame('forged', $result['data']['status']);
        $summary = json_decode($result['data']['summary'], true);
        $this->assertSame(3, $summary['questions']);
    }

    /**
     * Students cannot use the studio.
     */
    public function test_requires_capability(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setAdminUser();
        $bp = $this->getDataGenerator()->get_plugin_generator('local_courseforge')->create_blueprint(['courseid' => $course->id]);
        $this->setUser($student);
        $_POST['sesskey'] = sesskey();
        $result = external_api::call_external_function('local_courseforge_get_blueprint_status', ['blueprintid' => $bp->id]);
        $this->assertTrue($result['error']);
        $this->assertSame('nopermissions', $result['exception']->errorcode);
    }

    /**
     * Invalid documents are refused with a message naming the problem.
     */
    public function test_save_invalid(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $_POST['sesskey'] = sesskey();
        $bp = $this->getDataGenerator()->get_plugin_generator('local_courseforge')->create_blueprint(['courseid' => $course->id]);
        $result = external_api::call_external_function(
            'local_courseforge_save_blueprint',
            ['blueprintid' => $bp->id, 'document' => json_encode(['sections' => []])]
        );
        $this->assertTrue($result['error']);
        $this->assertSame('error:nosections', $result['exception']->errorcode);
    }
}
