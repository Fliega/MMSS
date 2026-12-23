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
 * Tests for personal data redaction.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_courseforge\pii_redactor::class)]
/**
 * Tests for pii_redactor.
 *
 * @package    local_courseforge
 * @covers     \local_courseforge\pii_redactor
 */
final class pii_redactor_test extends \advanced_testcase {
    /**
     * Patterns and participant names are removed.
     */
    public function test_sanitize(): void {
        $this->resetAfterTest();
        set_config('piiredaction', 1, 'local_courseforge');
        set_config('matriculationpattern', '\b\d{2}-\d{3}-\d{3}\b', 'local_courseforge');
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Lena', 'lastname' => 'Müller']);
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $text = 'Contact lena.mueller@example.ch, AHV 756.1234.5678.97, IBAN CH93 0076 2011 6238 5295 7, '
            . 'matriculation 19-123-456. Lena Müller wrote it; Müller agrees.';
        [$clean, $count] = pii_redactor::sanitize($text, (int)$course->id);
        $this->assertStringNotContainsString('lena.mueller@example.ch', $clean);
        $this->assertStringNotContainsString('756.1234', $clean);
        $this->assertStringNotContainsString('CH93', $clean);
        $this->assertStringNotContainsString('19-123-456', $clean);
        $this->assertStringNotContainsString('Müller', $clean);
        $this->assertGreaterThanOrEqual(6, $count);
    }

    /**
     * Nothing changes when redaction is off.
     */
    public function test_disabled(): void {
        $this->resetAfterTest();
        set_config('piiredaction', 0, 'local_courseforge');
        $this->assertSame(['a@b.ch', 0], pii_redactor::sanitize('a@b.ch'));
    }
}
