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
 * Tests for the blueprint validator.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_courseforge\schema_validator::class)]
/**
 * Tests for schema_validator.
 *
 * @package    local_courseforge
 * @covers     \local_courseforge\schema_validator
 */
final class schema_validator_test extends \advanced_testcase {
    /**
     * A valid document is normalised and counted.
     */
    public function test_validate_sample(): void {
        $this->resetAfterTest();
        $doc = $this->getDataGenerator()->get_plugin_generator('local_courseforge')->sample_document();
        $valid = schema_validator::validate_blueprint($doc);
        $counts = schema_validator::count_items($valid);
        $this->assertSame(1, $counts['sections']);
        $this->assertSame(3, $counts['activities']);
        $this->assertSame(4, $counts['questions']);
        $this->assertSame(1, $counts['rubrics']);
        $this->assertSame('analyze', $valid['sections'][0]['activities'][2]['rubric']['criteria'][0]['bloom']);
        $this->assertTrue($valid['sections'][0]['questions'][0]['single']);
    }

    /**
     * JSON is found inside code fences and surrounding prose.
     */
    public function test_decode_fenced(): void {
        $fence = str_repeat(chr(96), 3);
        $this->assertSame(['a' => 1], schema_validator::decode("Here you go:\n{$fence}json\n{\"a\": 1}\n{$fence}"));
        $this->assertSame(['a' => 2], schema_validator::decode('Sure! {"a": 2} Done.'));
        $this->expectException(\moodle_exception::class);
        schema_validator::decode('no json');
    }

    /**
     * Scripts in AI output are removed.
     */
    public function test_html_is_cleaned(): void {
        $this->assertStringNotContainsString('<script', schema_validator::html('<p>Hi</p><script>alert(1)</script>'));
        $this->assertSame('<p>a &amp; b</p>', schema_validator::html('a & b'));
    }

    /**
     * Invalid items are rejected with a message naming them.
     *
     * @dataProvider invalid_provider
     * @param array $question
     * @param string $errorcode
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid_provider')]
    public function test_invalid_questions(array $question, string $errorcode): void {
        try {
            schema_validator::validate_question($question, 'S1');
            $this->fail('Exception expected');
        } catch (\moodle_exception $e) {
            $this->assertSame($errorcode, $e->errorcode);
        }
    }

    /**
     * Invalid questions.
     *
     * @return array
     */
    public static function invalid_provider(): array {
        return [
            'unknown type' => [['qtype' => 'ddwtos', 'questiontext' => 'x'], 'error:qtype'],
            'no text' => [['qtype' => 'essay', 'questiontext' => ''], 'error:questiontext'],
            'one answer' => [['qtype' => 'multichoice', 'questiontext' => 'x', 'answers' => [['text' => 'a', 'fraction' => 1]]],
                'error:answers'],
            'no correct' => [['qtype' => 'multichoice', 'questiontext' => 'x',
                'answers' => [['text' => 'a', 'fraction' => 0], ['text' => 'b', 'fraction' => 0]]], 'error:nocorrect'],
        ];
    }

    /**
     * Fractions snap to the values Moodle accepts.
     */
    public function test_nearest_fraction(): void {
        $this->assertEquals(0.3333333, schema_validator::nearest_fraction(0.33));
        $this->assertEquals(-0.5, schema_validator::nearest_fraction(-0.49));
        $this->assertEquals(1.0, schema_validator::nearest_fraction(1.4));
    }

    /**
     * Tags are removed from plain texts, comparison signs stay.
     */
    public function test_text_keeps_comparisons(): void {
        $this->assertSame('Fehler bei p<0.05 & a < b', schema_validator::text('<b>Fehler</b> bei p<0.05 & a < b', 255));
        // Taking out the inner tag must not leave a new one behind.
        $this->assertSame('alert(1)', schema_validator::text('<<b>script>alert(1)<<i>/script>', 255));
        $this->assertSame('alert(1)', schema_validator::text('<script>alert(1)</script', 255));
        $this->assertSame('abc', schema_validator::text('abcdef', 3));
        $this->assertSame('', schema_validator::text(['x'], 10));
    }

    /**
     * Plain text with comparisons keeps every word when it becomes HTML.
     */
    public function test_html_keeps_comparisons(): void {
        $this->assertSame('<p>Small is n&lt;30.</p><p>Then p&lt;0.05</p>', schema_validator::html("Small is n<30.\n\nThen p<0.05"));
        $this->assertSame('<p>a &lt; b</p>', schema_validator::html('a &lt; b'));
        $this->assertStringNotContainsString('<script', schema_validator::html('&lt;script&gt;alert(1)&lt;/script&gt;'));
    }

    /**
     * Line breaks inside texts and a comma after the last item do not make an answer useless.
     */
    public function test_decode_repairs(): void {
        $this->assertSame(['a' => 'one two', 'b' => [1]], schema_validator::decode("{\"a\": \"one\ntwo\", \"b\": [1,],}"));
    }

    /**
     * One odd item in the answer of a model is left out with its reason; an edited document is checked strictly.
     */
    public function test_odd_items_are_left_out(): void {
        $doc = ['title' => 'T', 'sections' => [
            ['title' => '', 'activities' => [
                ['type' => 'video', 'name' => 'Watch this', 'content' => 'x'],
                ['type' => 'Page', 'name' => 'Read this', 'content' => 'x'],
                ['type' => 'assign', 'name' => 'Write this', 'content' => 'x',
                    'rubric' => ['criteria' => [['description' => 'C', 'levels' => [['definition' => 'only', 'score' => 1]]]]]],
            ], 'questions' => [
                ['qtype' => 'ddwtos', 'questiontext' => 'x'],
                ['qtype' => 'truefalse', 'questiontext' => 'Is n<30 small?', 'correct' => true],
            ]],
        ]];
        $dropped = [];
        $valid = schema_validator::validate_blueprint($doc, $dropped);
        $this->assertCount(3, $dropped);
        $this->assertSame(['Read this', 'Write this'], array_column($valid['sections'][0]['activities'], 'name'));
        $this->assertSame([], $valid['sections'][0]['activities'][1]['rubric']['criteria']);
        $this->assertSame(['Is n<30 small?'], array_column($valid['sections'][0]['questions'], 'name'));
        // What is kept passes the strict check of the next save.
        $this->assertSame($valid, schema_validator::validate_blueprint($valid));

        $this->expectException(\moodle_exception::class);
        schema_validator::validate_blueprint($doc);
    }

    /**
     * An answer without one usable item is an error and not an empty blueprint.
     */
    public function test_nothing_usable(): void {
        $dropped = [];
        $this->expectExceptionMessage('ddwtos');
        schema_validator::validate_blueprint(
            ['sections' => [['title' => 'S', 'questions' => [['qtype' => 'ddwtos', 'questiontext' => 'x']]]]],
            $dropped
        );
    }
}
