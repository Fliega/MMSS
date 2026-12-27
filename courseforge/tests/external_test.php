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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/ai_stand_in.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_courseforge\external\generate_blueprint::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_courseforge\external\regenerate_item::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_courseforge\external\save_blueprint::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_courseforge\external\forge_blueprint::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_courseforge\external\get_blueprint_status::class)]
/**
 * Tests for the web services, called the way the AJAX service calls them.
 *
 * @package    local_courseforge
 * @covers     \local_courseforge\external\generate_blueprint
 * @covers     \local_courseforge\external\regenerate_item
 * @covers     \local_courseforge\external\save_blueprint
 * @covers     \local_courseforge\external\forge_blueprint
 * @covers     \local_courseforge\external\get_blueprint_status
 */
final class external_test extends \advanced_testcase {
    use ai_stand_in;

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

    /**
     * A blueprint and one regenerated item come from the answer of the AI. Work saved during the answer stays.
     */
    public function test_generate_and_regenerate(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $_POST['sesskey'] = sesskey();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_courseforge');
        $bp = $generator->create_blueprint(['courseid' => $course->id, 'document' => []]);
        $id = (int)$bp->id;
        $doc = $generator->sample_document();
        $doc['sections'][0]['questions'][] = ['qtype' => 'hotspot', 'questiontext' => 'x'];
        $during = fn() => null;
        $answer = json_encode($doc);
        $this->answer_ai(function () use (&$answer, &$during) {
            $during();
            return $answer;
        }, (int)$teacher->id, \context_course::instance($course->id));

        $result = external_api::call_external_function('local_courseforge_generate_blueprint', ['blueprintid' => $id]);
        $this->assertFalse($result['error'], json_encode($result));
        $this->assertCount(1, $result['data']['dropped']);
        $this->assertStringContainsString('hotspot', $result['data']['dropped'][0]);

        // Somebody renames the section while the model writes a new first question.
        $answer = json_encode(['qtype' => 'essay', 'questiontext' => 'Why is n<30 small?']);
        $during = function () use ($id) {
            $doc = blueprint_manager::document(blueprint_manager::get($id));
            $doc['sections'][0]['title'] = 'Renamed';
            blueprint_manager::save_document(blueprint_manager::get($id), $doc);
        };
        $args = ['blueprintid' => $id, 'section' => 0, 'kind' => 'question', 'index' => 0];
        $result = external_api::call_external_function('local_courseforge_regenerate_item', $args);
        $this->assertFalse($result['error'], json_encode($result));
        $doc = blueprint_manager::document(blueprint_manager::get($id));
        $this->assertSame('Renamed', $doc['sections'][0]['title']);
        $this->assertSame('Why is n<30 small?', $doc['sections'][0]['questions'][0]['name']);

        // Somebody removes the question that is being written again.
        $during = function () use ($id) {
            $doc = blueprint_manager::document(blueprint_manager::get($id));
            array_shift($doc['sections'][0]['questions']);
            blueprint_manager::save_document(blueprint_manager::get($id), $doc);
        };
        $result = external_api::call_external_function('local_courseforge_regenerate_item', $args);
        $this->assertSame('error:itemchanged', $result['exception']->errorcode);
        $this->assertCount(3, blueprint_manager::document(blueprint_manager::get($id))['sections'][0]['questions']);
    }
}
