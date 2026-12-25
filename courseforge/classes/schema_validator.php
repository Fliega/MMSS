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
 * Validates and normalises blueprint documents.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge;

/**
 * Validates blueprint JSON returned by the AI or edited on the staging canvas.
 *
 * The validator is strict about structure and lenient about content: unknown keys are dropped,
 * text is cleaned, numbers are clamped and missing optional values get defaults. Anything that
 * cannot become a valid Moodle item is rejected with a message naming the item.
 *
 * Blueprint shape:
 * { "title": str, "sections": [ { "title": str, "summary": str,
 *     "activities": [ { "type": "page|book|assign", "name": str, "content": str,
 *         "chapters": [ {"title": str, "content": str} ], "rubric": { "criteria": [
 *         {"description": str, "bloom": str, "levels": [ {"definition": str, "score": num} ] } ] } } ],
 *     "questions": [ { "qtype": "multichoice|truefalse|shortanswer|essay", "name": str,
 *         "questiontext": str, "bloom": str, "defaultmark": num, "source": str, "rationale": str,
 *         "single": bool, "correct": bool, "graderinfo": str,
 *         "answers": [ {"text": str, "fraction": num, "feedback": str} ] } ] } ] }
 *
 * @package    local_courseforge
 */
final class schema_validator {
    /** @var string[] Supported activity types. */
    public const ACTIVITYTYPES = ['page', 'book', 'assign'];

    /** @var string[] Supported question types. */
    public const QTYPES = ['multichoice', 'truefalse', 'shortanswer', 'essay'];

    /** @var int Upper bound on sections in one blueprint. */
    public const MAXSECTIONS = 20;

    /** @var int Upper bound on items of one kind in a section. */
    public const MAXITEMS = 40;

    /**
     * Decode text that should contain a blueprint. Accepts JSON wrapped in a Markdown code fence.
     *
     * @param string $raw
     * @return array
     * @throws \moodle_exception When no JSON object can be found.
     */
    public static function decode(string $raw): array {
        $raw = trim($raw);
        if (preg_match('/\x60{3}(?:json)?\s*(\{.*\})\s*\x60{3}/s', $raw, $m)) {
            $raw = $m[1];
        } else if (($start = strpos($raw, '{')) !== false && ($end = strrpos($raw, '}')) !== false) {
            $raw = substr($raw, $start, $end - $start + 1);
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new \moodle_exception('error:invalidjson', 'local_courseforge');
        }
        return $data;
    }

    /**
     * Validate a full blueprint.
     *
     * @param array $data Decoded document.
     * @return array Normalised blueprint.
     * @throws \moodle_exception With a message naming the first problem found.
     */
    public static function validate_blueprint(array $data): array {
        $out = ['title' => self::text($data['title'] ?? '', 255), 'sections' => []];
        $sections = $data['sections'] ?? null;
        if (!is_array($sections) || !$sections) {
            throw new \moodle_exception('error:nosections', 'local_courseforge');
        }
        foreach (array_slice(array_values($sections), 0, self::MAXSECTIONS) as $i => $section) {
            $out['sections'][] = self::validate_section(is_array($section) ? $section : [], $i + 1);
        }
        return $out;
    }

    /**
     * Validate one section.
     *
     * @param array $section
     * @param int $number Position used in messages.
     * @return array
     */
    public static function validate_section(array $section, int $number): array {
        $title = self::text($section['title'] ?? '', 255);
        if ($title === '') {
            throw new \moodle_exception('error:sectiontitle', 'local_courseforge', '', $number);
        }
        $out = [
            'title' => $title,
            'summary' => self::html($section['summary'] ?? ''),
            'activities' => [],
            'questions' => [],
        ];
        foreach (array_slice(array_values((array)($section['activities'] ?? [])), 0, self::MAXITEMS) as $activity) {
            if (is_array($activity)) {
                $out['activities'][] = self::validate_activity($activity, $title);
            }
        }
        foreach (array_slice(array_values((array)($section['questions'] ?? [])), 0, self::MAXITEMS) as $question) {
            if (is_array($question)) {
                $out['questions'][] = self::validate_question($question, $title);
            }
        }
        return $out;
    }

    /**
     * Validate an activity.
     *
     * @param array $a
     * @param string $where Section title for messages.
     * @return array
     */
    public static function validate_activity(array $a, string $where): array {
        $type = (string)($a['type'] ?? '');
        $name = self::text($a['name'] ?? '', 255);
        if (!in_array($type, self::ACTIVITYTYPES, true)) {
            throw new \moodle_exception('error:activitytype', 'local_courseforge', '', (object)['name' => $name,
                'section' => $where]);
        }
        if ($name === '') {
            throw new \moodle_exception('error:activityname', 'local_courseforge', '', $where);
        }
        $out = ['type' => $type, 'name' => $name, 'content' => self::html($a['content'] ?? '')];
        if ($type === 'book') {
            $out['chapters'] = [];
            foreach (array_slice(array_values((array)($a['chapters'] ?? [])), 0, self::MAXITEMS) as $c) {
                $ct = self::text($c['title'] ?? '', 255);
                if ($ct !== '') {
                    $out['chapters'][] = ['title' => $ct, 'content' => self::html($c['content'] ?? '')];
                }
            }
            if (!$out['chapters']) {
                $out['chapters'][] = ['title' => $name, 'content' => $out['content']];
            }
        }
        if ($type === 'assign') {
            $out['rubric'] = self::validate_rubric((array)($a['rubric'] ?? []), $name);
        }
        return $out;
    }

    /**
     * Validate a rubric. An empty rubric is allowed and means simple direct grading.
     *
     * @param array $rubric
     * @param string $where Assignment name for messages.
     * @return array
     */
    public static function validate_rubric(array $rubric, string $where): array {
        $criteria = [];
        foreach (array_slice(array_values((array)($rubric['criteria'] ?? [])), 0, 12) as $c) {
            $desc = self::text($c['description'] ?? '', 1000);
            if ($desc === '') {
                continue;
            }
            $levels = [];
            $scores = [];
            foreach (array_slice(array_values((array)($c['levels'] ?? [])), 0, 8) as $l) {
                $score = round(max(0, min(1000, (float)($l['score'] ?? 0))), 2);
                if (isset($scores[(string)$score])) {
                    // Rubric levels of one criterion need distinct scores.
                    continue;
                }
                $scores[(string)$score] = true;
                $levels[] = ['definition' => self::text($l['definition'] ?? '', 1000), 'score' => $score];
            }
            if (count($levels) < 2) {
                throw new \moodle_exception('error:rubriclevels', 'local_courseforge', '', (object)['criterion' => $desc,
                    'name' => $where]);
            }
            usort($levels, fn($x, $y) => $x['score'] <=> $y['score']);
            $criteria[] = ['description' => $desc, 'bloom' => bloom::normalise($c['bloom'] ?? '') ?? 'apply',
                'levels' => $levels];
        }
        return ['criteria' => $criteria];
    }

    /**
     * Validate a question.
     *
     * @param array $q
     * @param string $where Section title for messages.
     * @return array
     */
    public static function validate_question(array $q, string $where): array {
        $qtype = (string)($q['qtype'] ?? '');
        $text = self::html($q['questiontext'] ?? '');
        if (!in_array($qtype, self::QTYPES, true)) {
            throw new \moodle_exception('error:qtype', 'local_courseforge', '', (object)['qtype' => s($qtype),
                'section' => $where]);
        }
        if (trim(strip_tags($text)) === '') {
            throw new \moodle_exception('error:questiontext', 'local_courseforge', '', $where);
        }
        $name = self::text($q['name'] ?? '', 255);
        if ($name === '') {
            $name = shorten_text(trim(strip_tags($text)), 60);
        }
        $out = [
            'qtype' => $qtype,
            'name' => $name,
            'questiontext' => $text,
            'bloom' => bloom::normalise($q['bloom'] ?? '') ?? 'remember',
            'defaultmark' => round(max(0.1, min(100, (float)($q['defaultmark'] ?? 1))), 2),
            'source' => self::text($q['source'] ?? '', 255),
            'rationale' => self::text($q['rationale'] ?? '', 2000),
        ];
        switch ($qtype) {
            case 'multichoice':
                $out['single'] = !array_key_exists('single', $q) || !empty($q['single']);
                $out['answers'] = self::answers((array)($q['answers'] ?? []), $name);
                if (count($out['answers']) < 2) {
                    throw new \moodle_exception('error:answers', 'local_courseforge', '', $name);
                }
                $max = max(array_column($out['answers'], 'fraction'));
                $sum = array_sum(array_filter(array_column($out['answers'], 'fraction'), fn($f) => $f > 0));
                if ($out['single'] ? $max < 1.0 : abs($sum - 1.0) > 0.01) {
                    throw new \moodle_exception('error:nocorrect', 'local_courseforge', '', $name);
                }
                break;
            case 'truefalse':
                $out['correct'] = !empty($q['correct']);
                break;
            case 'shortanswer':
                $out['answers'] = self::answers((array)($q['answers'] ?? []), $name, false);
                if (!$out['answers'] || max(array_column($out['answers'], 'fraction')) < 1.0) {
                    throw new \moodle_exception('error:nocorrect', 'local_courseforge', '', $name);
                }
                break;
            case 'essay':
                $out['graderinfo'] = self::html($q['graderinfo'] ?? '');
                break;
        }
        return $out;
    }

    /**
     * Normalise answer lists.
     *
     * @param array $answers
     * @param string $name Question name for messages.
     * @param bool $html Whether answer text may contain HTML.
     * @return array
     */
    private static function answers(array $answers, string $name, bool $html = true): array {
        $out = [];
        foreach (array_slice(array_values($answers), 0, 10) as $a) {
            $text = $html ? self::html($a['text'] ?? '') : self::text($a['text'] ?? '', 255);
            if (trim(strip_tags($text)) === '') {
                continue;
            }
            $fraction = (float)($a['fraction'] ?? 0);
            $out[] = [
                'text' => $text,
                'fraction' => self::nearest_fraction($fraction),
                'feedback' => self::text($a['feedback'] ?? '', 1000),
            ];
        }
        return $out;
    }

    /**
     * Snap a fraction to the closest value Moodle's grade options accept.
     *
     * @param float $fraction
     * @return float
     */
    public static function nearest_fraction(float $fraction): float {
        $allowed = [1.0, 0.9, 0.8333333, 0.8, 0.75, 0.7, 0.6666667, 0.6, 0.5, 0.4, 0.3333333, 0.3, 0.25, 0.2,
            0.1666667, 0.1428571, 0.125, 0.1111111, 0.1, 0.05, 0.0];
        $sign = $fraction < 0 ? -1 : 1;
        $abs = min(1.0, abs($fraction));
        $best = 0.0;
        foreach ($allowed as $value) {
            if (abs($value - $abs) < abs($best - $abs)) {
                $best = $value;
            }
        }
        return $sign * $best;
    }

    /**
     * Clean plain text.
     *
     * @param mixed $value
     * @param int $max Maximum length.
     * @return string
     */
    public static function text($value, int $max): string {
        $value = is_scalar($value) ? (string)$value : '';
        // Tags only. strip_tags() would also drop everything after a comparison such as "p<0.05".
        $value = fix_utf8($value);
        do {
            // Taking a tag out can join its neighbours to a new one.
            $before = $value;
            $value = preg_replace('~<(?=[a-z!/?])[^>]*>?~i', '', $before);
        } while ($value !== $before);
        return \core_text::substr(trim($value), 0, $max);
    }

    /**
     * Clean HTML. AI output is untrusted, so it always goes through HTML Purifier.
     *
     * @param mixed $value
     * @return string
     */
    public static function html($value): string {
        $value = is_scalar($value) ? (string)$value : '';
        if ($value !== '' && $value === strip_tags($value)) {
            // Plain text: keep paragraphs.
            $value = '<p>' . implode('</p><p>', array_map('s', preg_split('/\n\s*\n/', trim($value)))) . '</p>';
        }
        return trim(clean_text($value, FORMAT_HTML));
    }

    /**
     * Count items for estimating forge size.
     *
     * @param array $blueprint
     * @return array{sections: int, activities: int, questions: int, rubrics: int, total: int}
     */
    public static function count_items(array $blueprint): array {
        $c = ['sections' => 0, 'activities' => 0, 'questions' => 0, 'rubrics' => 0];
        foreach ($blueprint['sections'] ?? [] as $s) {
            $c['sections']++;
            $c['activities'] += count($s['activities'] ?? []);
            $c['questions'] += count($s['questions'] ?? []);
            foreach ($s['activities'] ?? [] as $a) {
                if (($a['type'] ?? '') === 'assign' && !empty($a['rubric']['criteria'])) {
                    $c['rubrics']++;
                }
            }
        }
        $c['total'] = $c['sections'] + $c['activities'] + $c['questions'];
        return $c;
    }
}
