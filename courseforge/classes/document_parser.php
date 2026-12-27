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
 * Extracts text from teaching materials without external services.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge;

/**
 * Local, pure PHP text extraction for the source document of a blueprint.
 *
 * Supported: PDF (text based, not scanned images), DOCX, PPTX, ODT, ODP, HTML, Markdown and plain
 * text. Results are cached in the parsed_documents cache by the file content hash, so refining a
 * prompt never parses the same file twice. Each page or slide keeps its number so generated
 * questions can cite where they came from.
 *
 * @package    local_courseforge
 */
final class document_parser {
    /** @var string[] Accepted file extensions. */
    public const EXTENSIONS = ['.pdf', '.docx', '.pptx', '.odt', '.odp', '.txt', '.md', '.html', '.htm'];

    /** @var int Maximum characters kept from one document. */
    public const MAXCHARS = 400000;

    /** @var int Maximum bytes unpacked from the compressed parts of one document. */
    public const MAXUNPACKED = 20 * 1024 * 1024;

    /**
     * Parse a stored file, using the cache.
     *
     * @param \stored_file $file
     * @return array{pages: array<int, string>, chars: int}
     */
    public static function parse_file(\stored_file $file): array {
        $cache = \cache::make('local_courseforge', 'parsed_documents');
        $key = $file->get_contenthash();
        $cached = $cache->get($key);
        if ($cached !== false) {
            return $cached;
        }
        $ext = \core_text::strtolower('.' . pathinfo($file->get_filename(), PATHINFO_EXTENSION));
        $pages = self::parse_content($file->get_content(), $ext);
        $result = ['pages' => $pages, 'chars' => array_sum(array_map('strlen', $pages))];
        $cache->set($key, $result);
        return $result;
    }

    /**
     * Parse raw content by type.
     *
     * @param string $content
     * @param string $ext Extension including the dot.
     * @return array<int, string> Text per page, keyed from 1.
     */
    public static function parse_content(string $content, string $ext): array {
        switch ($ext) {
            case '.pdf':
                $pages = self::pdf($content);
                break;
            case '.docx':
                $pages = self::zipxml($content, '/^word\/document\.xml$/', 'w:p');
                break;
            case '.pptx':
                $pages = self::zipxml($content, '/^ppt\/slides\/slide(\d+)\.xml$/', 'a:p');
                break;
            case '.odt':
            case '.odp':
                $pages = self::zipxml($content, '/^content\.xml$/', 'text:p');
                break;
            case '.html':
            case '.htm':
                $pages = [1 => html_to_text($content, 0, false)];
                break;
            default:
                $pages = [1 => $content];
        }
        $out = [];
        $total = 0;
        foreach ($pages as $n => $text) {
            $text = trim(preg_replace("/[ \t]+/", ' ', preg_replace("/\r\n?/", "\n", (string)$text)));
            $text = preg_replace("/\n{3,}/", "\n\n", $text);
            if (!mb_check_encoding($text, 'UTF-8')) {
                $text = mb_convert_encoding($text, 'UTF-8', 'ISO-8859-1');
            }
            if ($text === '') {
                continue;
            }
            $total += strlen($text);
            if ($total > self::MAXCHARS) {
                break;
            }
            $out[(int)$n] = $text;
        }
        return $out;
    }

    /**
     * Read paragraphs from XML parts of an Office Open XML or OpenDocument zip.
     *
     * @param string $content Zip bytes.
     * @param string $partpattern Regex for parts; group 1, if present, is the page number.
     * @param string $paragraph Paragraph element name.
     * @return array<int, string>
     */
    private static function zipxml(string $content, string $partpattern, string $paragraph): array {
        $tmp = make_request_directory() . '/source.zip';
        file_put_contents($tmp, $content);
        $zip = new \ZipArchive();
        if ($zip->open($tmp) !== true) {
            return [];
        }
        $pages = [];
        $budget = self::MAXUNPACKED;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (!preg_match($partpattern, $name, $m)) {
                continue;
            }
            // Compare the unpacked size before unpacking; getFromIndex() never returns more than this size.
            $size = $zip->statIndex($i)['size'] ?? 0;
            if ($size <= 0 || $size > $budget) {
                continue;
            }
            $budget -= $size;
            $xml = $zip->getFromIndex($i);
            if ($xml === false) {
                continue;
            }
            // Turn paragraph ends into new lines, then drop all markup.
            $xml = preg_replace('#</' . preg_quote($paragraph, '#') . '>#', "\n", $xml);
            $xml = preg_replace('#<(w:tab|text:tab)\s*/>#', ' ', $xml);
            $text = html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
            $page = isset($m[1]) ? (int)$m[1] : count($pages) + 1;
            $pages[$page] = $text;
        }
        $zip->close();
        ksort($pages);
        return $pages;
    }

    /**
     * Minimal text extraction for text based PDFs.
     *
     * Reads content streams (FlateDecode or uncompressed) in page order as far as the file
     * structure allows, and decodes Tj, TJ, ' and " text operators. Scanned PDFs have no text
     * layer and give no result; the studio tells the author to provide a text based file.
     *
     * @param string $content PDF bytes.
     * @return array<int, string>
     */
    private static function pdf(string $content): array {
        $pages = [];
        if (!preg_match_all('/(\d+)\s+0\s+obj(.*?)endobj/s', $content, $objs, PREG_SET_ORDER)) {
            return [];
        }
        $objects = [];
        foreach ($objs as $o) {
            $objects[(int)$o[1]] = $o[2];
        }
        // Page objects in document order, each pointing to one or more content streams.
        $streamsbypage = [];
        foreach ($objects as $num => $body) {
            if (preg_match('#/Type\s*/Page[^s]#', $body) && preg_match('#/Contents\s*(\[[^\]]*\]|\d+\s+0\s+R)#', $body, $c)) {
                preg_match_all('/(\d+)\s+0\s+R/', $c[1], $refs);
                $streamsbypage[$num] = array_map('intval', $refs[1]);
            }
        }
        if (!$streamsbypage) {
            // Unknown structure: treat every stream as one page.
            foreach ($objects as $num => $body) {
                if (strpos($body, 'stream') !== false) {
                    $streamsbypage[$num] = [$num];
                }
            }
        }
        $pageno = 0;
        $budget = self::MAXUNPACKED;
        foreach ($streamsbypage as $streams) {
            $pageno++;
            $text = '';
            foreach ($streams as $ref) {
                if ($budget <= 0) {
                    break 2;
                }
                if (!isset($objects[$ref]) || !preg_match('/stream\r?\n(.*?)\r?\nendstream/s', $objects[$ref], $s)) {
                    continue;
                }
                $data = $s[1];
                if (preg_match('#/FlateDecode#', $objects[$ref])) {
                    // Stops at about the rest of the budget; PHP may overshoot by a part of its buffer.
                    $data = @gzuncompress($data, $budget);
                    if ($data === false || strlen($data) > $budget) {
                        continue;
                    }
                }
                $budget -= strlen($data);
                $text .= self::pdf_text_operators($data) . "\n";
            }
            $pages[$pageno] = $text;
        }
        return $pages;
    }

    /**
     * Decode text drawing operators of one content stream.
     *
     * @param string $stream
     * @return string
     */
    private static function pdf_text_operators(string $stream): string {
        $out = '';
        if (!preg_match_all('/\bBT\b(.*?)\bET\b/s', $stream, $blocks)) {
            return '';
        }
        foreach ($blocks[1] as $block) {
            preg_match_all('/(\[(?:[^\]\\\\]|\\\\.)*\]\s*TJ|\((?:[^)\\\\]|\\\\.)*\)\s*(?:Tj|\'|")|T\*|Td|TD)/s', $block, $ops);
            foreach ($ops[1] as $op) {
                if ($op === 'T*' || $op === 'Td' || $op === 'TD') {
                    $out .= "\n";
                    continue;
                }
                // A large negative number between two strings of TJ is the gap between two words.
                preg_match_all('/\(((?:[^)\\\\]|\\\\.)*)\)|(-\d{3,})/s', $op, $strings, PREG_SET_ORDER);
                foreach ($strings as $str) {
                    $out .= isset($str[2]) ? ((int)$str[2] <= -200 ? ' ' : '') : self::pdf_unescape($str[1]);
                }
            }
            $out .= "\n";
        }
        return $out;
    }

    /**
     * Unescape a PDF literal string.
     *
     * @param string $s
     * @return string
     */
    private static function pdf_unescape(string $s): string {
        $s = preg_replace_callback('/\\\\([0-7]{1,3})/', fn($m) => chr(octdec($m[1]) & 0xFF), $s);
        return strtr($s, ['\\n' => "\n", '\\r' => '', '\\t' => ' ', '\\(' => '(', '\\)' => ')', '\\\\' => '\\']);
    }

    /**
     * Join pages with page markers so the AI can cite them.
     *
     * @param string[] $pages
     * @param int $maxchars Limit for the prompt.
     * @return string
     */
    public static function to_prompt_text(array $pages, int $maxchars): string {
        $out = '';
        foreach ($pages as $n => $text) {
            $chunk = "[p.$n]\n" . $text . "\n\n";
            if (strlen($out) + strlen($chunk) > $maxchars) {
                $out .= \core_text::substr($chunk, 0, max(0, $maxchars - strlen($out)));
                break;
            }
            $out .= $chunk;
        }
        return $out;
    }
}
