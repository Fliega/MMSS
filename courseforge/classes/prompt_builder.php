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
 * Builds the prompts sent to the AI subsystem.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge;

/**
 * Prompt construction. The output format is fixed by a JSON contract that schema_validator
 * checks, so a template can change tone and pedagogy but never the structure.
 *
 * @package    local_courseforge
 */
final class prompt_builder {
    /** @var string[] Pedagogical models. */
    public const MODELS = ['bloom', 'constructive', 'cefr', 'pbl'];

    /** @var string[] Target difficulty levels. */
    public const DIFFICULTIES = ['introductory', 'undergraduate', 'advanced', 'executive'];

    /**
     * System prompt for a full blueprint.
     *
     * @param \stdClass $blueprint Blueprint record.
     * @param string $templateprompt Prompt Library text, may be empty.
     * @return string
     */
    public static function blueprint_prompt(\stdClass $blueprint, string $templateprompt = ''): string {
        $outputs = array_filter(explode(',', (string)$blueprint->outputs));
        $lines = [];
        $lines[] = 'You are an instructional designer building a Moodle course. Answer with one JSON object only, no prose.';
        $lines[] = 'Course title: ' . $blueprint->title;
        $lines[] = 'Pedagogical model: ' . get_string('model_' . $blueprint->pedagogymodel, 'local_courseforge') . '.';
        $lines[] = 'Target level: ' . get_string('difficulty_' . $blueprint->difficulty, 'local_courseforge') . '.';
        $lines[] = 'Create exactly ' . (int)$blueprint->sectioncount . ' sections.';
        if (in_array('structure', $outputs)) {
            $lines[] = 'Each section has 1 to 3 activities of type "page" or "book" with full teaching content in simple HTML.';
        }
        if (in_array('rubrics', $outputs)) {
            $lines[] = 'Add one activity of type "assign" to at least half of the sections, each with a rubric of 3 to 5 '
                . 'criteria; every criterion has a Bloom level and 3 to 4 levels with distinct scores starting at 0.';
        }
        if (in_array('questions', $outputs)) {
            $lines[] = 'Each section has ' . (int)$blueprint->questionspersection . ' questions mixing multichoice, '
                . 'truefalse, shortanswer and essay. Multichoice questions have 4 answers, exactly one with fraction 1, '
                . 'each answer has feedback explaining why it is right or wrong, and the question has a short rationale.';
            $lines[] = 'Tag every question with one Bloom level (remember, understand, apply, analyze, evaluate, create) '
                . 'and cite the source page in "source" as "p.N" using the [p.N] markers of the material.';
        }
        $lines[] = 'Use the language of the source material.';
        $lines[] = 'JSON contract: ' . self::contract();
        if (trim((string)$blueprint->instructions) !== '') {
            $lines[] = 'Author instructions: ' . trim((string)$blueprint->instructions);
        }
        if (trim($templateprompt) !== '') {
            $lines[] = 'Institutional guidance: ' . trim($templateprompt);
        }
        $lines[] = 'Never include personal data of students. Placeholders such as [NAME] or [EMAIL] are redactions.';
        return implode("\n", $lines);
    }

    /**
     * Prompt that regenerates a single item.
     *
     * @param \stdClass $blueprint
     * @param string $kind 'question' or 'activity'
     * @param array $item The current item.
     * @param string $sectiontitle
     * @return string
     */
    public static function item_prompt(\stdClass $blueprint, string $kind, array $item, string $sectiontitle): string {
        return implode("\n", [
            'You improve one item of a Moodle course blueprint. Answer with one JSON object only: the replacement '
                . $kind . ' using the same keys as the input.',
            'Course: ' . $blueprint->title . '. Section: ' . $sectiontitle . '.',
            'Pedagogical model: ' . get_string('model_' . $blueprint->pedagogymodel, 'local_courseforge') . '.',
            'Keep the Bloom level unless it is clearly wrong. Make it clearer, more accurate and better aligned.',
            'JSON contract: ' . self::contract(),
            'Current ' . $kind . ': ' . json_encode($item, JSON_UNESCAPED_UNICODE),
        ]);
    }

    /**
     * The JSON contract in compact form.
     *
     * @return string
     */
    public static function contract(): string {
        return '{"title":"","sections":[{"title":"","summary":"","activities":[{"type":"page|book|assign","name":"",'
            . '"content":"","chapters":[{"title":"","content":""}],"rubric":{"criteria":[{"description":"","bloom":"",'
            . '"levels":[{"definition":"","score":0}]}]}}],"questions":[{"qtype":"multichoice|truefalse|shortanswer|essay",'
            . '"name":"","questiontext":"","bloom":"","defaultmark":1,"source":"p.1","rationale":"","single":true,'
            . '"correct":true,"graderinfo":"","answers":[{"text":"","fraction":1,"feedback":""}]}]}]}';
    }
}
