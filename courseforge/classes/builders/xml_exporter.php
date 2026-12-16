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
 * Exports the questions of a blueprint as Moodle XML.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge\builders;

use local_courseforge\bloom;

/**
 * Writes Moodle XML so staged questions can be archived, shared or imported elsewhere,
 * without saving them in this site's question bank first.
 *
 * @package    local_courseforge
 */
final class xml_exporter {
    /**
     * Build the XML document.
     *
     * @param array $blueprint Validated blueprint.
     * @return string
     */
    public static function export(array $blueprint): string {
        $xml = new \XMLWriter();
        $xml->openMemory();
        $xml->setIndent(true);
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('quiz');
        foreach ($blueprint['sections'] as $section) {
            $xml->startElement('question');
            $xml->writeAttribute('type', 'category');
            $xml->startElement('category');
            $xml->writeElement('text', '$course$/top/' . str_replace('/', '//', $section['title']));
            $xml->endElement();
            $xml->endElement();
            foreach ($section['questions'] as $q) {
                self::question($xml, $q);
            }
        }
        $xml->endElement();
        $xml->endDocument();
        return $xml->outputMemory();
    }

    /**
     * Write one question.
     *
     * @param \XMLWriter $xml
     * @param array $q
     */
    private static function question(\XMLWriter $xml, array $q): void {
        $xml->startElement('question');
        $xml->writeAttribute('type', $q['qtype']);
        $xml->startElement('name');
        $xml->writeElement('text', $q['name']);
        $xml->endElement();
        self::text($xml, 'questiontext', $q['questiontext'], 'html');
        self::text($xml, 'generalfeedback', $q['rationale'] !== '' ? '<p>' . s($q['rationale']) . '</p>' : '', 'html');
        $xml->writeElement('defaultgrade', (string)$q['defaultmark']);
        switch ($q['qtype']) {
            case 'multichoice':
                $xml->writeElement('single', $q['single'] ? 'true' : 'false');
                $xml->writeElement('shuffleanswers', 'true');
                $xml->writeElement('answernumbering', 'abc');
                foreach ($q['answers'] as $a) {
                    self::answer($xml, $a['text'], $a['fraction'], $a['feedback'], 'html');
                }
                break;
            case 'truefalse':
                self::answer($xml, 'true', $q['correct'] ? 1 : 0, '', 'moodle_auto_format');
                self::answer($xml, 'false', $q['correct'] ? 0 : 1, '', 'moodle_auto_format');
                break;
            case 'shortanswer':
                $xml->writeElement('usecase', '0');
                foreach ($q['answers'] as $a) {
                    self::answer($xml, $a['text'], max(0, $a['fraction']), $a['feedback'], 'moodle_auto_format');
                }
                break;
            case 'essay':
                $xml->writeElement('responseformat', 'editor');
                $xml->writeElement('responserequired', '1');
                $xml->writeElement('responsefieldlines', '15');
                $xml->writeElement('attachments', '0');
                self::text($xml, 'graderinfo', $q['graderinfo'] ?? '', 'html');
                break;
        }
        $xml->startElement('tags');
        foreach ([bloom::tag($q['bloom']), 'courseforge'] as $tag) {
            $xml->startElement('tag');
            $xml->writeElement('text', $tag);
            $xml->endElement();
        }
        $xml->endElement();
        $xml->endElement();
    }

    /**
     * Write a formatted text element.
     *
     * @param \XMLWriter $xml
     * @param string $name
     * @param string $text
     * @param string $format
     */
    private static function text(\XMLWriter $xml, string $name, string $text, string $format): void {
        $xml->startElement($name);
        $xml->writeAttribute('format', $format);
        $xml->startElement('text');
        $xml->writeCdata(str_replace(']]>', ']]]]><![CDATA[>', $text));
        $xml->endElement();
        $xml->endElement();
    }

    /**
     * Write an answer.
     *
     * @param \XMLWriter $xml
     * @param string $text
     * @param float $fraction
     * @param string $feedback
     * @param string $format
     */
    private static function answer(\XMLWriter $xml, string $text, float $fraction, string $feedback, string $format): void {
        $xml->startElement('answer');
        $xml->writeAttribute('fraction', rtrim(rtrim(number_format($fraction * 100, 5, '.', ''), '0'), '.'));
        $xml->writeAttribute('format', $format);
        $xml->startElement('text');
        $xml->writeCdata(str_replace(']]>', ']]]]><![CDATA[>', $text));
        $xml->endElement();
        $xml->startElement('feedback');
        $xml->writeAttribute('format', 'html');
        $xml->startElement('text');
        $xml->writeCdata($feedback !== '' ? '<p>' . s($feedback) . '</p>' : '');
        $xml->endElement();
        $xml->endElement();
        $xml->endElement();
    }
}
