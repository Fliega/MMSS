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
 * Shared base for all events of this plugin.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_gradeflow\event;

use local_gradeflow\local\actor;

/**
 * Base event with one fire() helper so every event uses the same actor rules.
 *
 * Automatic work (cron, ad hoc tasks, CLI) is logged with userid 0 and other['automatic'] = true.
 * Events in an assignment with blind marking are anonymous, as those of mod_assign are.
 *
 * @package    local_gradeflow
 */
abstract class base extends \core\event\base {
    /**
     * Create and trigger the event. Call after the change is committed.
     *
     * @param \context $context Context the action affects.
     * @param int|null $objectid Id of the affected record.
     * @param array $other Extra ids and short codes, never secrets or free text.
     * @param int|null $relateduserid User affected by the action.
     * @param \stdClass|null $snapshot Record snapshot, used for deleted records.
     * @return static
     */
    public static function fire(
        \context $context,
        ?int $objectid = null,
        array $other = [],
        ?int $relateduserid = null,
        ?\stdClass $snapshot = null
    ): static {
        $data = ['context' => $context, 'other' => $other];
        if ($objectid !== null) {
            $data['objectid'] = $objectid;
        }
        $actor = actor::id();
        if ($actor === 0) {
            $data['userid'] = 0;
            $data['other']['automatic'] = true;
        }
        if ($relateduserid) {
            $data['relateduserid'] = $relateduserid;
        }
        if ($context->contextlevel == CONTEXT_COURSE) {
            $data['courseid'] = $context->instanceid;
        }
        if ($context->contextlevel == CONTEXT_MODULE && self::is_blind((int)$context->instanceid)) {
            $data['anonymous'] = 1;
        }
        /** @var static $event */
        $event = static::create($data);
        if ($snapshot !== null && !empty($event->data['objecttable'])) {
            $event->add_record_snapshot($event->data['objecttable'], $snapshot);
        }
        $event->trigger();
        return $event;
    }

    /**
     * Whether an assignment is still graded without names.
     *
     * @param int $cmid
     * @return bool
     */
    private static function is_blind(int $cmid): bool {
        global $DB;
        return $DB->record_exists_sql("SELECT 1
                                         FROM {course_modules} cm
                                         JOIN {modules} m ON m.id = cm.module AND m.name = 'assign'
                                         JOIN {assign} a ON a.id = cm.instance
                                        WHERE cm.id = ? AND a.blindmarking = 1 AND a.revealidentities = 0", [$cmid]);
    }

    /**
     * Who did it, in words, for get_description().
     *
     * @return string
     */
    protected function actor_text(): string {
        if (!empty($this->other['automatic']) || empty($this->userid)) {
            return 'The system (automatic)';
        }
        return "The user with id '{$this->userid}'";
    }
}
