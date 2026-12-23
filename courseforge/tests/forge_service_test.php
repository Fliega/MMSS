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
 * Tests for forging blueprints into courses.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_courseforge\forge_service::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_courseforge\builders\activity_builder::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_courseforge\builders\rubric_builder::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_courseforge\builders\question_builder::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_courseforge\builders\section_builder::class)]
/**
 * Tests for forge_service and the builders.
 *
 * @package    local_courseforge
 * @covers     \local_courseforge\forge_service
 * @covers     \local_courseforge\builders\activity_builder
 * @covers     \local_courseforge\builders\rubric_builder
 * @covers     \local_courseforge\builders\question_builder
 * @covers     \local_courseforge\builders\section_builder
 */
final class forge_service_test extends \advanced_testcase {
    /**
     * Forging creates every item, fires the suite event and locks the blueprint.
     */
    public function test_forge_creates_items(): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/grade/grading/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('asyncthreshold', 0, 'local_courseforge');
        $course = $this->getDataGenerator()->create_course(['numsections' => 0]);
        $bp = $this->getDataGenerator()->get_plugin_generator('local_courseforge')->create_blueprint(['courseid' => $course->id]);

        $sink = $this->redirectEvents();
        $result = forge_service::forge($bp, (int)get_admin()->id);
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof event\blueprint_forged);
        $sink->close();

        $this->assertFalse($result['queued']);
        $summary = $result['summary'];
        $this->assertCount(1, $summary['sections']);
        $this->assertCount(3, $summary['activities']);
        $this->assertSame(4, $summary['questions']);

        $modinfo = get_fast_modinfo($course);
        $this->assertCount(1, $modinfo->get_instances_of('page'));
        $this->assertCount(1, $modinfo->get_instances_of('book'));
        $this->assertCount(1, $modinfo->get_instances_of('assign'));
        $book = $DB->get_record('book', ['course' => $course->id]);
        $this->assertSame(2, $DB->count_records('book_chapters', ['bookid' => $book->id]));

        // Rubric is the active grading method, with the Bloom marker in the criterion text.
        $cmid = $summary['assigncmids'][0];
        $manager = get_grading_manager(\context_module::instance($cmid), 'mod_assign', 'submissions');
        $this->assertSame('rubric', $manager->get_active_method());
        $definition = $manager->get_controller('rubric')->get_definition();
        $criteria = array_values($definition->rubric_criteria);
        $this->assertCount(2, $criteria);
        $this->assertStringContainsString('[bloom:analyze]', $criteria[0]['description']);
        $this->assertEquals(20, $DB->get_field('assign', 'grade', ['course' => $course->id]));

        // Questions are saved and tagged.
        $categoryid = $summary['categoryids'][0];
        $questions = $DB->get_records_sql("SELECT q.id, q.qtype FROM {question} q
                                             JOIN {question_versions} qv ON qv.questionid = q.id
                                             JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                                            WHERE qbe.questioncategoryid = ?", [$categoryid]);
        $this->assertEqualsCanonicalizing(
            ['multichoice', 'truefalse', 'shortanswer', 'essay'],
            array_values(array_map(fn($q) => $q->qtype, $questions))
        );
        $first = reset($questions);
        $tags = \core_tag_tag::get_item_tags_array('core_question', 'question', $first->id);
        $this->assertNotEmpty(array_filter($tags, fn($t) => str_starts_with($t, 'bloom:')));

        // Status, event and ledger.
        $this->assertSame('forged', blueprint_manager::get($bp->id)->status);
        $this->assertCount(1, $events);
        $event = reset($events);
        $this->assertSame([$cmid], $event->other['assigncmids']);
        $this->assertEquals(\context_course::instance($course->id), $event->get_context());
        $this->assertNotEmpty($event->get_description());
        $this->assertInstanceOf(\moodle_url::class, $event->get_url());
        $this->assertSame(1, $DB->count_records('local_courseforge_audit', ['action' => 'forge', 'itemcount' => 8]));

        $this->expectException(\moodle_exception::class);
        forge_service::forge(blueprint_manager::get($bp->id), (int)get_admin()->id);
    }

    /**
     * A failing item rolls back everything.
     */
    public function test_forge_rolls_back(): void {
        global $DB;
        $this->resetAfterTest();
        // The rollback must reach the database, so the test cannot run inside the test transaction.
        $this->preventResetByRollback();
        $this->setAdminUser();
        set_config('asyncthreshold', 0, 'local_courseforge');
        $course = $this->getDataGenerator()->create_course(['numsections' => 0]);
        $generator = $this->getDataGenerator()->get_plugin_generator('local_courseforge');
        $bp = $generator->create_blueprint(['courseid' => $course->id]);
        // Corrupt the stored document after validation: an unknown module makes the builder fail late.
        $doc = json_decode($bp->blueprintjson, true);
        $doc['sections'][0]['activities'][] = ['type' => 'page', 'name' => 'Fine', 'content' => 'x'];
        $DB->set_field('modules', 'visible', 0, ['name' => 'book']);
        $DB->set_field('local_courseforge_blueprints', 'blueprintjson', json_encode($doc), ['id' => $bp->id]);
        $sectionsbefore = $DB->count_records('course_sections', ['course' => $course->id]);
        try {
            forge_service::forge(blueprint_manager::get($bp->id), (int)get_admin()->id);
            $this->fail('Exception expected');
        } catch (\Throwable $e) {
            $this->assertInstanceOf(\dml_missing_record_exception::class, $e);
        }
        $this->assertSame($sectionsbefore, $DB->count_records('course_sections', ['course' => $course->id]));
        $this->assertSame(0, $DB->count_records('page', ['course' => $course->id]));
        $this->assertSame('draft', blueprint_manager::get($bp->id)->status);
    }

    /**
     * Large blueprints are queued and forged by the ad hoc task.
     */
    public function test_forge_async(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('asyncthreshold', 2, 'local_courseforge');
        $course = $this->getDataGenerator()->create_course();
        $bp = $this->getDataGenerator()->get_plugin_generator('local_courseforge')->create_blueprint(['courseid' => $course->id]);
        $result = forge_service::forge($bp, (int)get_admin()->id);
        $this->assertTrue($result['queued']);
        $this->assertSame('queued', blueprint_manager::get($bp->id)->status);
        $sink = $this->redirectMessages();
        ob_start();
        $this->runAdhocTasks(task\forge_blueprint_task::class);
        ob_end_clean();
        $this->assertSame('forged', blueprint_manager::get($bp->id)->status);
        $this->assertCount(1, $sink->get_messages());
    }

    /**
     * The XML export contains every question with its Bloom tag.
     */
    public function test_xml_export(): void {
        $this->resetAfterTest();
        $doc = schema_validator::validate_blueprint(
            $this->getDataGenerator()->get_plugin_generator('local_courseforge')->sample_document()
        );
        $xml = builders\xml_exporter::export($doc);
        $parsed = simplexml_load_string($xml);
        $this->assertCount(5, $parsed->question);
        $this->assertStringContainsString('bloom:understand', $xml);
    }
}
