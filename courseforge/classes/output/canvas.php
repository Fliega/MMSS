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
 * Template context for the staging canvas.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge\output;

use local_courseforge\blueprint_manager;
use local_courseforge\bloom;
use local_courseforge\forge_service;
use local_courseforge\schema_validator;

/**
 * Builds the context of the four-tab staging canvas from a blueprint document.
 *
 * The same context is used for the first page render and returned by the web services, so
 * the canvas looks the same however it was produced.
 *
 * @package    local_courseforge
 */
final class canvas implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param \stdClass $record Blueprint record.
     * @param bool $canedit Whether the user may edit.
     */
    public function __construct(
        /** @var \stdClass Blueprint record. */
        private \stdClass $record,
        /** @var bool Whether the user may edit. */
        private bool $canedit
    ) {
    }

    /**
     * Export for the template.
     *
     * @param \renderer_base $output
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        $doc = blueprint_manager::document($this->record);
        $editable = $this->canedit && $this->record->status === 'draft';
        $context = [
            'blueprintid' => $this->record->id,
            'editable' => $editable,
            'canforge' => $editable && has_all_capabilities(
                forge_service::required_capabilities($doc ?? []),
                \context_course::instance($this->record->courseid)
            ),
            'generated' => $doc !== null,
            'version' => blueprint_manager::version($this->record),
            'document' => $doc ? json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) : '',
            'sections' => [],
            'rubrics' => [],
            'mapping' => [],
        ];
        if (!$doc) {
            return $context;
        }
        $counts = schema_validator::count_items($doc);
        $context['counts'] = $counts;
        $pages = [];
        try {
            $pages = blueprint_manager::source_pages($this->record);
        } catch (\Throwable $e) {
            debugging('CourseForge could not read the source document: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        foreach ($doc['sections'] as $si => $section) {
            $s = [
                'index' => $si,
                'number' => $si + 1,
                'path' => "sections.$si",
                'title' => $section['title'],
                'summary' => html_to_text($section['summary'], 0, false),
                'activities' => [],
                'questions' => [],
                'activitycount' => count($section['activities']),
                'questioncount' => count($section['questions']),
                'first' => $si === 0,
                'last' => $si === count($doc['sections']) - 1,
            ];
            foreach ($section['activities'] as $ai => $a) {
                $criteria = [];
                foreach ($a['rubric']['criteria'] ?? [] as $ci => $c) {
                    $levels = [];
                    foreach ($c['levels'] as $li => $l) {
                        $levels[] = ['path' => "sections.$si.activities.$ai.rubric.criteria.$ci.levels.$li",
                            'definition' => $l['definition'], 'score' => $l['score']];
                    }
                    $criteria[] = [
                        'path' => "sections.$si.activities.$ai.rubric.criteria.$ci",
                        'description' => $c['description'],
                        'bloom' => get_string('bloom_' . $c['bloom'], 'local_courseforge'),
                        'bloomoptions' => self::bloom_options($c['bloom']),
                        'levels' => $levels,
                        'maxscore' => max(array_column($c['levels'], 'score')),
                    ];
                }
                $activity = [
                    'index' => $ai,
                    'path' => "sections.$si.activities.$ai",
                    'listpath' => "sections.$si.activities",
                    'name' => $a['name'],
                    'type' => $a['type'],
                    'typename' => get_string('pluginname', 'mod_' . $a['type']),
                    'preview' => schema_validator::shorten(html_to_text($a['content'], 0, false), 280),
                    'chapters' => array_map(fn($c) => ['title' => $c['title']], $a['chapters'] ?? []),
                    'haschapters' => !empty($a['chapters']),
                    'isassign' => $a['type'] === 'assign',
                    'criteria' => $criteria,
                    'hascriteria' => !empty($criteria),
                    'first' => $ai === 0,
                    'last' => $ai === count($section['activities']) - 1,
                ];
                $s['activities'][] = $activity;
                if ($criteria) {
                    $context['rubrics'][] = ['section' => $section['title'], 'name' => $a['name'], 'criteria' => $criteria,
                        'total' => array_sum(array_column($criteria, 'maxscore'))];
                }
            }
            foreach ($section['questions'] as $qi => $q) {
                $answers = [];
                foreach ($q['answers'] ?? [] as $ni => $ans) {
                    $answers[] = [
                        'path' => "sections.$si.questions.$qi.answers.$ni",
                        // Short answers are plain text. As HTML, "p<0.05" would lose its end here.
                        'html' => $q['qtype'] !== 'shortanswer',
                        'text' => $q['qtype'] === 'shortanswer' ? $ans['text'] : html_to_text($ans['text'], 0, false),
                        'fraction' => $ans['fraction'],
                        'percent' => round($ans['fraction'] * 100),
                        'correct' => $ans['fraction'] >= 1.0,
                        'partial' => $ans['fraction'] > 0 && $ans['fraction'] < 1.0,
                        'feedback' => $ans['feedback'],
                        'qpath' => "sections.$si.questions.$qi",
                        'index' => $ni,
                    ];
                }
                $question = [
                    'index' => $qi,
                    'path' => "sections.$si.questions.$qi",
                    'listpath' => "sections.$si.questions",
                    'name' => $q['name'],
                    'qtype' => $q['qtype'],
                    'qtypename' => get_string('pluginname', 'qtype_' . $q['qtype']),
                    'questiontext' => html_to_text($q['questiontext'], 0, false),
                    'bloom' => get_string('bloom_' . $q['bloom'], 'local_courseforge'),
                    'bloomoptions' => self::bloom_options($q['bloom']),
                    'defaultmark' => $q['defaultmark'],
                    'source' => $q['source'],
                    'rationale' => $q['rationale'],
                    'answers' => $answers,
                    'hasanswers' => !empty($answers),
                    'ismultichoice' => $q['qtype'] === 'multichoice',
                    'istruefalse' => $q['qtype'] === 'truefalse',
                    'isessay' => $q['qtype'] === 'essay',
                    'correcttrue' => !empty($q['correct']),
                    'graderinfo' => isset($q['graderinfo']) ? html_to_text($q['graderinfo'], 0, false) : '',
                    'first' => $qi === 0,
                    'last' => $qi === count($section['questions']) - 1,
                ];
                $s['questions'][] = $question;
                $context['mapping'][] = [
                    'section' => $section['title'],
                    'name' => $q['name'],
                    'bloom' => $question['bloom'],
                    'source' => $q['source'] !== '' ? $q['source'] : get_string('nosource', 'local_courseforge'),
                    'excerpt' => self::excerpt($pages, $q['source'], $q['questiontext']),
                ];
            }
            $s['hasactivities'] = !empty($s['activities']);
            $s['hasquestions'] = !empty($s['questions']);
            $context['sections'][] = $s;
        }
        $context['hasrubrics'] = !empty($context['rubrics']);
        $context['hasmapping'] = !empty($context['mapping']);
        $context['hassource'] = !empty($pages);
        return $context;
    }

    /**
     * Options for a Bloom select.
     *
     * @param string $selected
     * @return array
     */
    private static function bloom_options(string $selected): array {
        return array_map(fn($l) => ['value' => $l, 'label' => get_string('bloom_' . $l, 'local_courseforge'),
            'selected' => $l === $selected], bloom::LEVELS);
    }

    /**
     * Short passage of the cited page that best matches the question.
     *
     * @param array $pages
     * @param string $source "p.N"
     * @param string $questiontext
     * @return string
     */
    private static function excerpt(array $pages, string $source, string $questiontext): string {
        if (!preg_match('/(\d+)/', $source, $m) || empty($pages[(int)$m[1]])) {
            return '';
        }
        $page = $pages[(int)$m[1]];
        $words = array_filter(
            preg_split('/\W+/u', \core_text::strtolower(html_to_text($questiontext, 0, false))),
            fn($w) => \core_text::strlen($w) > 5
        );
        $pos = 0;
        foreach ($words as $w) {
            $found = \core_text::strpos(\core_text::strtolower($page), $w);
            if ($found !== false) {
                $pos = max(0, $found - 80);
                break;
            }
        }
        if ($pos > 0) {
            // Start with a whole word.
            $space = \core_text::strpos(\core_text::substr($page, $pos, 80), ' ');
            $pos += $space === false ? 0 : $space + 1;
        }
        return ($pos > 0 ? '... ' : '') . schema_validator::shorten(\core_text::substr($page, $pos, 400), 240);
    }
}
