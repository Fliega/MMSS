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
 * Runs work that must not overlap with itself.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge\local;

/**
 * Small wrapper around the core lock API.
 *
 * @package    local_courseforge
 */
final class mutex {
    /** @var string Lock type. */
    public const TYPE = 'local_courseforge';

    /**
     * Run a callback while holding a lock.
     *
     * @param string $key What is locked, for example user12.
     * @param int $timeout Seconds to wait for the lock.
     * @param callable $callback
     * @return mixed Result of the callback.
     * @throws \moodle_exception When the lock is not free in time.
     */
    public static function run(string $key, int $timeout, callable $callback) {
        $lock = \core\lock\lock_config::get_lock_factory(self::TYPE)->get_lock($key, $timeout, HOURSECS);
        if (!$lock) {
            throw new \moodle_exception('error:busy', 'local_courseforge');
        }
        try {
            return $callback();
        } finally {
            $lock->release();
        }
    }
}
