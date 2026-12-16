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
 * Bloom's taxonomy levels shared by the blueprint, tags and rubric criteria.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge;

/**
 * Bloom's revised taxonomy levels and the tag convention used across the suite.
 *
 * Questions and activities carry a core tag "bloom:<level>" and rubric criteria end with
 * "[bloom:<level>]". PulseBoard reads both, so the convention works without CourseForge too.
 *
 * @package    local_courseforge
 */
final class bloom {
    /** @var string[] Levels from lowest to highest. */
    public const LEVELS = ['remember', 'understand', 'apply', 'analyze', 'evaluate', 'create'];

    /**
     * Normalise a level name, accepting common spellings.
     *
     * @param string|null $level
     * @return string|null Level or null when unknown.
     */
    public static function normalise(?string $level): ?string {
        $level = \core_text::strtolower(trim((string)$level));
        $level = preg_replace('/^bloom:\s*/', '', $level);
        $aliases = ['analyse' => 'analyze', 'knowledge' => 'remember', 'comprehension' => 'understand',
            'application' => 'apply', 'analysis' => 'analyze', 'evaluation' => 'evaluate', 'synthesis' => 'create'];
        $level = $aliases[$level] ?? $level;
        return in_array($level, self::LEVELS, true) ? $level : null;
    }

    /**
     * Core tag name for a level.
     *
     * @param string $level
     * @return string
     */
    public static function tag(string $level): string {
        return 'bloom:' . $level;
    }

    /**
     * Find a "[bloom:level]" marker in a rubric criterion description.
     *
     * @param string $text
     * @return string|null
     */
    public static function from_text(string $text): ?string {
        if (preg_match('/\[?bloom:\s*([a-z]+)\]?/i', $text, $m)) {
            return self::normalise($m[1]);
        }
        return null;
    }
}
