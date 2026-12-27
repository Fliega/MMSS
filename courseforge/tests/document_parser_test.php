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
 * Tests for the document parser.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_courseforge\document_parser::class)]
/**
 * Tests for document_parser.
 *
 * @package    local_courseforge
 * @covers     \local_courseforge\document_parser
 */
final class document_parser_test extends \advanced_testcase {
    /**
     * DOCX paragraphs are read.
     */
    public function test_docx(): void {
        $this->resetAfterTest();
        $zipfile = make_request_directory() . '/t.docx';
        $zip = new \ZipArchive();
        $zip->open($zipfile, \ZipArchive::CREATE);
        $zip->addFromString('word/document.xml', '<w:document><w:body><w:p><w:r><w:t>Erster Absatz</w:t></w:r></w:p>'
            . '<w:p><w:r><w:t>Second &amp; last</w:t></w:r></w:p></w:body></w:document>');
        $zip->close();
        $pages = document_parser::parse_content(file_get_contents($zipfile), '.docx');
        $this->assertStringContainsString('Erster Absatz', $pages[1]);
        $this->assertStringContainsString('Second & last', $pages[1]);
    }

    /**
     * PPTX slides keep their numbers.
     */
    public function test_pptx(): void {
        $this->resetAfterTest();
        $zipfile = make_request_directory() . '/t.pptx';
        $zip = new \ZipArchive();
        $zip->open($zipfile, \ZipArchive::CREATE);
        $zip->addFromString('ppt/slides/slide2.xml', '<p:sld><a:p><a:r><a:t>Slide two</a:t></a:r></a:p></p:sld>');
        $zip->addFromString('ppt/slides/slide1.xml', '<p:sld><a:p><a:r><a:t>Slide one</a:t></a:r></a:p></p:sld>');
        $zip->close();
        $pages = document_parser::parse_content(file_get_contents($zipfile), '.pptx');
        $this->assertSame([1, 2], array_keys($pages));
        $this->assertSame('Slide two', $pages[2]);
    }

    /**
     * Text PDFs, compressed or not, give their text per page.
     */
    public function test_pdf(): void {
        $page1 = "BT /F1 12 Tf 72 712 Td (CRISPR Cas9 basics) Tj T* (THE PLANET MARS) Tj ET";
        $page2 = gzcompress("BT /F1 12 Tf 72 712 Td [(G) 20 (ui) -15 (de) -250 (RNA)] TJ ET");
        $pdf = "%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n"
            . "2 0 obj << /Type /Pages /Kids [3 0 R 5 0 R] /Count 2 >> endobj\n"
            . "3 0 obj << /Type /Page /Parent 2 0 R /Contents 4 0 R >> endobj\n"
            . "4 0 obj << /Length " . strlen($page1) . " >> stream\n" . $page1 . "\nendstream endobj\n"
            . "5 0 obj << /Type /Page /Parent 2 0 R /Contents 6 0 R >> endobj\n"
            . "6 0 obj << /Length " . strlen($page2) . " /Filter /FlateDecode >> stream\n" . $page2 . "\nendstream endobj\n"
            . "%%EOF";
        $pages = document_parser::parse_content($pdf, '.pdf');
        $this->assertSame("CRISPR Cas9 basics\nTHE PLANET MARS", $pages[1]);
        $this->assertSame('Guide RNA', $pages[2]);
        $text = document_parser::to_prompt_text($pages, 1000);
        $this->assertStringContainsString('[p.2]', $text);
    }

    /**
     * Parts of a zip that unpack to more than the limit, alone or together, are left out.
     */
    public function test_zip_size_limit(): void {
        $this->resetAfterTest();
        $slide = fn(string $text, int $size) => '<p:sld><a:p><a:t>' . $text . '</a:t></a:p></p:sld>' . str_repeat(' ', $size);
        $zipfile = make_request_directory() . '/t.pptx';
        $zip = new \ZipArchive();
        $zip->open($zipfile, \ZipArchive::CREATE);
        $zip->addFromString('ppt/slides/slide1.xml', $slide('Too large', document_parser::MAXUNPACKED));
        $zip->addFromString('ppt/slides/slide2.xml', $slide('Fits', intdiv(document_parser::MAXUNPACKED, 2)));
        $zip->addFromString('ppt/slides/slide3.xml', $slide('No room left', intdiv(document_parser::MAXUNPACKED, 2)));
        $zip->addFromString('ppt/slides/slide4.xml', $slide('Small', 0));
        $zip->close();
        $pages = document_parser::parse_content(file_get_contents($zipfile), '.pptx');
        $this->assertSame([2 => 'Fits', 4 => 'Small'], $pages);
    }

    /**
     * A compressed PDF stream above the limit is left out, the other pages are read.
     */
    public function test_pdf_size_limit(): void {
        $large = gzcompress('BT (Too large) Tj ET' . str_repeat(' ', document_parser::MAXUNPACKED));
        $small = gzcompress('BT (Small) Tj ET');
        $pdf = "%PDF-1.4\n"
            . "3 0 obj << /Type /Page /Parent 2 0 R /Contents 4 0 R >> endobj\n"
            . "4 0 obj << /Filter /FlateDecode >> stream\n" . $large . "\nendstream endobj\n"
            . "5 0 obj << /Type /Page /Parent 2 0 R /Contents 6 0 R >> endobj\n"
            . "6 0 obj << /Filter /FlateDecode >> stream\n" . $small . "\nendstream endobj\n"
            . "%%EOF";
        $this->assertSame([2 => 'Small'], document_parser::parse_content($pdf, '.pdf'));
    }
}
