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
 * Data generator of CourseForge.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Creates blueprints and templates for tests.
 *
 * @package    local_courseforge
 */
class local_courseforge_generator extends component_generator_base {
    /**
     * A small but complete blueprint document covering every item type.
     *
     * @return array
     */
    public function sample_document(): array {
        return [
            'title' => 'Grundlagen der Statistik',
            'sections' => [
                [
                    'title' => 'Deskriptive Statistik',
                    'summary' => '<p>Lage- und Streuungsmasse.</p>',
                    'activities' => [
                        ['type' => 'page', 'name' => 'Mittelwert und Median', 'content' => '<p>Der Median ist robust.</p>'],
                        ['type' => 'book', 'name' => 'Reader', 'content' => '<p>Intro</p>',
                            'chapters' => [['title' => 'Kapitel 1', 'content' => '<p>Text 1</p>'],
                                ['title' => 'Kapitel 2', 'content' => '<p>Text 2</p>']]],
                        ['type' => 'assign', 'name' => 'Lab report 1', 'content' => '<p>Analyse the data set.</p>',
                            'rubric' => ['criteria' => [
                                ['description' => 'Method choice', 'bloom' => 'analyze', 'levels' => [
                                    ['definition' => 'Missing', 'score' => 0], ['definition' => 'Partly justified', 'score' => 5],
                                    ['definition' => 'Fully justified', 'score' => 10]]],
                                ['description' => 'Interpretation', 'bloom' => 'evaluate', 'levels' => [
                                    ['definition' => 'Wrong', 'score' => 0], ['definition' => 'Correct', 'score' => 10]]],
                            ]]],
                    ],
                    'questions' => [
                        ['qtype' => 'multichoice', 'name' => 'Robust measure',
                            'questiontext' => 'Which measure is robust to outliers?',
                            'bloom' => 'understand', 'source' => 'p.2', 'rationale' => 'The median ignores extreme values.',
                            'answers' => [['text' => 'Median', 'fraction' => 1, 'feedback' => 'Right'],
                                ['text' => 'Mean', 'fraction' => 0, 'feedback' => 'Sensitive to outliers'],
                                ['text' => 'Range', 'fraction' => 0, 'feedback' => ''],
                                ['text' => 'Variance', 'fraction' => 0, 'feedback' => '']]],
                        ['qtype' => 'truefalse', 'name' => 'Median', 'questiontext' => 'The median splits the data in half.',
                            'bloom' => 'remember', 'correct' => true],
                        ['qtype' => 'shortanswer', 'name' => 'Symbol', 'questiontext' => 'Greek letter for the population mean?',
                            'bloom' => 'remember', 'answers' => [['text' => 'mu', 'fraction' => 1, 'feedback' => '']]],
                        ['qtype' => 'essay', 'name' => 'Discuss', 'questiontext' => 'When would you prefer the mean?',
                            'bloom' => 'evaluate', 'graderinfo' => '<p>Mentions symmetric distributions.</p>'],
                    ],
                ],
            ],
        ];
    }

    /**
     * Create a blueprint.
     *
     * @param array $record courseid required; document, status, userid optional.
     * @return stdClass
     */
    public function create_blueprint(array $record): stdClass {
        global $DB, $USER;
        $now = time();
        $doc = $record['document'] ?? $this->sample_document();
        $row = (object)[
            'courseid' => $record['courseid'],
            'userid' => $record['userid'] ?? $USER->id,
            'title' => $record['title'] ?? 'Test blueprint',
            'instructions' => '',
            'pedagogymodel' => 'bloom',
            'difficulty' => 'undergraduate',
            'sectioncount' => 1,
            'questionspersection' => 4,
            'outputs' => 'structure,questions,rubrics',
            'templateid' => 0,
            'restricted' => 0,
            'blueprintjson' => $doc ? json_encode(\local_courseforge\schema_validator::validate_blueprint($doc)) : null,
            'status' => $record['status'] ?? 'draft',
            'timecreated' => $now,
            'timemodified' => $now,
            'timeforged' => 0,
        ];
        $row->id = $DB->insert_record('local_courseforge_blueprints', $row);
        return \local_courseforge\blueprint_manager::get($row->id);
    }
}
