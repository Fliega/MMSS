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
 * Board pack export of category and site roll-ups.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_pulseboard;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/pdflib.php');
require_once($CFG->libdir . '/csvlib.class.php');

/**
 * A board pack is the roll-up of a faculty or the site for a meeting: totals, Bloom mastery and the
 * course table, as a PDF (TCPDF, bundled with Moodle) or a CSV. Aggregates only; courses below the
 * k-anonymity threshold are counted but not listed.
 *
 * @package    local_pulseboard
 */
final class boardpack {
    /** @var string Letters that the usual font for PDF files does not have. */
    private const OTHER_SCRIPTS = '/[\p{Arabic}\p{Thaana}\p{Gujarati}\p{Oriya}\p{Tamil}\p{Sinhala}\p{Thai}\p{Ethiopic}]/u';

    /**
     * Neutralise spreadsheet formulas in a CSV cell.
     *
     * @param mixed $value
     * @return string
     */
    public static function csv_cell($value): string {
        $value = (string)$value;
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
    }

    /**
     * Title of the board pack.
     *
     * @param int $categoryid
     * @return string
     */
    private static function title(int $categoryid): string {
        $name = $categoryid ? \core_course_category::get($categoryid, MUST_EXIST, true)->get_formatted_name(['escape' => false])
            : format_string(get_site()->fullname, true, ['escape' => false]);
        return get_string('boardpack_title', 'local_pulseboard', $name);
    }

    /**
     * CSV rows.
     *
     * @param int $categoryid
     * @return array[]
     */
    public static function rows(int $categoryid): array {
        $r = dashboard::rollup($categoryid);
        $rows = [[
            get_string('course'), get_string('kpi_students', 'local_pulseboard'), get_string('kpi_active7', 'local_pulseboard'),
            get_string('kpi_high', 'local_pulseboard'), get_string('kpi_mastery', 'local_pulseboard'),
        ]];
        foreach ($r['courses'] as $c) {
            $rows[] = [$c['name'], $c['students'], $c['active7'], $c['high'],
                $c['mastery']];
        }
        return $rows;
    }

    /**
     * Send the CSV to the browser.
     *
     * @param int $categoryid
     */
    public static function send_csv(int $categoryid): void {
        $writer = new \csv_export_writer();
        $writer->set_filename(clean_filename('pulseboard-' . ($categoryid ?: 'site') . '-' . date('Y-m-d')));
        foreach (self::rows($categoryid) as $row) {
            $writer->add_data(array_map([self::class, 'csv_cell'], $row));
        }
        $writer->download_file();
    }

    /**
     * Font that has the letters of a text: the one of the site, or one that comes with Moodle.
     *
     * @param \pdf $pdf
     * @param string $text
     * @return string
     */
    private static function font(\pdf $pdf, string $text): string {
        global $CFG;
        if (!empty($CFG->pdfexportfont)) {
            return (string)array_key_first($pdf->get_export_fontlist());
        }
        return preg_match(self::OTHER_SCRIPTS, $text) ? 'freeserif' : 'freesans';
    }

    /**
     * Shows a box for emojis and for Chinese, Japanese and Korean characters on a site without an own font for PDF
     * files. The fonts of Moodle do not have them.
     *
     * @param string $text
     * @return string
     */
    private static function printable(string $text): string {
        global $CFG;
        $missing = empty($CFG->pdfexportfont)
            ? '\x{3040}-\x{30FF}\x{3400}-\x{9FFF}\x{AC00}-\x{D7A3}\x{E000}-\x{F8FF}' : '';
        return preg_replace("/[{$missing}\\x{10000}-\\x{10FFFF}]/u", "\u{25A1}", $text) ?? $text;
    }

    /**
     * Build the PDF.
     *
     * @param int $categoryid
     * @return string PDF bytes.
     */
    public static function pdf(int $categoryid): string {
        $r = dashboard::rollup($categoryid);
        $title = self::printable(self::title($categoryid));
        $pdf = new \pdf('P', 'mm', 'A4', true, 'UTF-8');
        $pdf->SetTitle($title);
        $pdf->SetCreator(get_string('pluginname', 'local_pulseboard'));
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(true);
        $pdf->SetMargins(15, 15, 15);
        $font = self::font($pdf, $title . implode(' ', array_column($r['courses'], 'name')));
        $pdf->setFooterFont([$font, '', 8]);
        $pdf->AddPage();
        $pdf->SetFont($font, 'B', 16);
        $pdf->Write(0, $title, '', false, 'L', true);
        $pdf->SetFont($font, '', 9);
        $pdf->Write(0, userdate(time(), get_string('strftimedatetime', 'core_langconfig')), '', false, 'L', true);
        $pdf->Ln(4);

        $t = $r['totals'];
        $html = '<table cellpadding="4" border="0"><tr>';
        foreach (
            [
            get_string('kpi_courses', 'local_pulseboard') => count($r['courses']),
            get_string('kpi_students', 'local_pulseboard') => $t['students'],
            get_string('kpi_active7', 'local_pulseboard') => $t['active7'],
            get_string('kpi_high', 'local_pulseboard') => $t['high'],
            ] as $label => $value
        ) {
            $html .= '<td style="background-color:#f1f3f5"><b style="font-size:14pt">' . s($value) . '</b><br>' . s($label)
                . '</td>';
        }
        $html .= '</tr></table><h3>' . s(get_string('bloommastery', 'local_pulseboard')) . '</h3><table cellpadding="3">';
        foreach (bloom::LEVELS as $level) {
            $v = $r['levels'][$level];
            $width = $v === null ? 0 : (int)round($v * 100);
            $html .= '<tr><td width="25%">' . s(get_string('bloom_' . $level, 'local_pulseboard')) . '</td>'
                . '<td width="60%"><table cellpadding="0"><tr><td width="' . max(1, $width) . '%" style="background-color:#0f6cbf">'
                . '&nbsp;</td><td width="' . max(1, 100 - $width) . '%">&nbsp;</td></tr></table></td>'
                . '<td width="15%" align="right">' . s(dashboard::pct($v)) . '</td></tr>';
        }
        $html .= '</table><h3>' . s(get_string('courses')) . '</h3>';
        $html .= '<table cellpadding="3" border="1" style="border-color:#dee2e6"><thead><tr style="background-color:#f1f3f5">';
        foreach (self::rows($categoryid)[0] as $i => $head) {
            $html .= '<th width="' . ($i ? '15%' : '40%') . '"><b>' . s($head) . '</b></th>';
        }
        $html .= '</tr></thead>';
        foreach ($r['courses'] as $c) {
            $name = s(self::printable($c['name']));
            $html .= '<tr><td width="40%">' . $name . '</td><td width="15%" align="right">' . $c['students']
                . '</td><td width="15%" align="right">' . s($c['activepct']) . '</td><td width="15%" align="right">' . $c['high']
                . '</td><td width="15%" align="right">' . s($c['mastery']) . '</td></tr>';
        }
        $html .= '</table>';
        if ($r['hidden']) {
            $html .= '<p style="color:#6a737b">' . s(get_string(
                'hiddencourses',
                'local_pulseboard',
                ['count' => $r['hidden'], 'k' => $r['k']]
            )) . '</p>';
        }
        $pdf->writeHTML($html, true, false, true, false, '');
        return $pdf->Output('', 'S');
    }
}
