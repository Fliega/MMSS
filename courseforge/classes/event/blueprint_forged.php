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
 * Event: A blueprint was forged into the course.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge\event;

/**
 * A blueprint was forged into the course.
 *
 * Suite contract: other carries sections, activities, questions (counts), assigncmids (int[]),
 * categoryids (int[]) and bloom (level => count). GradeFlow and PulseBoard observe this event.
 *
 * @package    local_courseforge
 */
class blueprint_forged extends base {
    /**
     * Init method.
     */
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'local_courseforge_blueprints';
    }

    /**
     * Localised event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventblueprintforged', 'local_courseforge');
    }

    /**
     * Description for the log.
     *
     * @return string
     */
    public function get_description() {
        return $this->actor_text()
            . " forged the CourseForge blueprint with id '{$this->objectid}' into the course with id "
            . "'{$this->courseid}': {$this->other['sections']} section(s), {$this->other['activities']} activity(ies), "
            . "{$this->other['questions']} question(s).";
    }

    /**
     * Where to see the result.
     *
     * @return \moodle_url|null
     */
    public function get_url() {
        return new \moodle_url('/course/view.php', ['id' => $this->courseid]);
    }

    /**
     * Validate event data.
     *
     * @throws \coding_exception
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['sections'])) {
            throw new \coding_exception('The \'sections\' value must be set in other.');
        }
        if (!isset($this->other['activities'])) {
            throw new \coding_exception('The \'activities\' value must be set in other.');
        }
        if (!isset($this->other['questions'])) {
            throw new \coding_exception('The \'questions\' value must be set in other.');
        }
        if (!isset($this->other['assigncmids'])) {
            throw new \coding_exception('The \'assigncmids\' value must be set in other.');
        }
        if (!isset($this->other['categoryids'])) {
            throw new \coding_exception('The \'categoryids\' value must be set in other.');
        }
        if (!isset($this->other['bloom'])) {
            throw new \coding_exception('The \'bloom\' value must be set in other.');
        }
    }

    /**
     * Restore mapping for the object id.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'local_courseforge_blueprints', 'restore' => 'local_courseforge_blueprint'];
    }

    /**
     * Mapping of other values on restore.
     *
     * @return array|false
     */
    public static function get_other_mapping() {
        return false;
    }
}
