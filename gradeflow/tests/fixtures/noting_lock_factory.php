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
 * Locks that write down what they were asked for.
 *
 * @package    local_gradeflow
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_gradeflow;

use core\lock\lock;
use core\lock\lock_factory;

/**
 * Lock factory for tests. Every lock is free.
 *
 * @package    local_gradeflow
 */
class noting_lock_factory implements lock_factory {
    /** @var string[] Keys in the order they were asked for. */
    public static array $keys = [];

    /**
     * Constructor.
     *
     * @param string $type
     */
    public function __construct($type) {
    }

    /**
     * Whether waiting is possible.
     *
     * @return bool
     */
    public function supports_timeout() {
        return true;
    }

    /**
     * Whether locks end with the process.
     *
     * @return bool
     */
    public function supports_auto_release() {
        return true;
    }

    /**
     * Whether the factory can be used here.
     *
     * @return bool
     */
    public function is_available() {
        return true;
    }

    /**
     * Get a lock.
     *
     * @param string $resource
     * @param int $timeout
     * @param int $maxlifetime
     * @return lock
     */
    public function get_lock($resource, $timeout, $maxlifetime = 86400) {
        self::$keys[] = $resource;
        return new lock($resource, $this);
    }

    /**
     * Release a lock.
     *
     * @param lock $lock
     * @return bool
     */
    public function release_lock(lock $lock) {
        return true;
    }
}
