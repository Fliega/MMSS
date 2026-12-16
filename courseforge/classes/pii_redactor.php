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
 * Removes personal data from text before it is sent to an AI provider.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge;

/**
 * Pattern based personal data filter applied before external inference.
 *
 * It removes e-mail addresses, phone numbers, IBANs, Swiss AHV numbers, matriculation numbers
 * (configurable pattern) and the names of users enrolled in the course. It is a safeguard, not a
 * guarantee: free text can still contain personal data the patterns do not recognise.
 *
 * @package    local_courseforge
 */
final class pii_redactor {
    /** @var array<string, string> Built-in patterns and their replacement tokens. */
    private const PATTERNS = [
        '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i' => '[EMAIL]',
        '/\b[A-Z]{2}\d{2}(?:\s?[A-Z0-9]{4}){2,7}(?:\s?[A-Z0-9]{1,4})?\b/' => '[IBAN]',
        '/\b756[.\s]?\d{4}[.\s]?\d{4}[.\s]?\d{2}\b/' => '[AHV]',
        '/(?<![\w])\+?\d{1,3}[\s\-\/]?\(?\d{2,4}\)?[\s\-\/]?\d{3}[\s\-\/]?\d{2,4}(?:[\s\-\/]?\d{2,4})?\b/' => '[PHONE]',
    ];

    /**
     * Redact personal data.
     *
     * @param string $text Input text.
     * @param int $courseid Course whose participant names are removed, 0 for none.
     * @return array{0: string, 1: int} Clean text and number of replacements.
     */
    public static function sanitize(string $text, int $courseid = 0): array {
        if (!get_config('local_courseforge', 'piiredaction')) {
            return [$text, 0];
        }
        $count = 0;
        foreach (self::PATTERNS as $pattern => $token) {
            $text = preg_replace($pattern, $token, $text, -1, $n);
            $count += $n;
        }
        $custom = trim((string)get_config('local_courseforge', 'matriculationpattern'));
        if ($custom !== '' && @preg_match('/' . $custom . '/u', '') !== false) {
            $text = preg_replace('/' . $custom . '/u', '[ID]', $text, -1, $n);
            $count += $n;
        }
        if ($courseid > 1) {
            foreach (self::participant_names($courseid) as $name) {
                $text = preg_replace('/\b' . preg_quote($name, '/') . '\b/iu', '[NAME]', $text, -1, $n);
                $count += $n;
            }
        }
        return [$text, $count];
    }

    /**
     * Full names and last names of enrolled users, longest first so full names match before parts.
     *
     * @param int $courseid
     * @return string[]
     */
    private static function participant_names(int $courseid): array {
        global $DB;
        $context = \context_course::instance($courseid, IGNORE_MISSING);
        if (!$context) {
            return [];
        }
        [$sql, $params] = get_enrolled_sql($context);
        // Bounded: very large courses only check the first 5000 participants to keep calls fast.
        $users = $DB->get_records_sql("SELECT u.id, u.firstname, u.lastname
                                         FROM {user} u
                                         JOIN ($sql) e ON e.id = u.id", $params, 0, 5000);
        $names = [];
        foreach ($users as $u) {
            $full = trim($u->firstname . ' ' . $u->lastname);
            if (\core_text::strlen($full) > 3) {
                $names[$full] = true;
            }
            if (\core_text::strlen(trim($u->lastname)) > 3) {
                $names[trim($u->lastname)] = true;
            }
        }
        $names = array_keys($names);
        usort($names, fn($a, $b) => \core_text::strlen($b) <=> \core_text::strlen($a));
        return $names;
    }
}
