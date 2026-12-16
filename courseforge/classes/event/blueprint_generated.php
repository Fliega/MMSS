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
 * Event: A blueprint was generated with AI.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge\event;

/**
 * A blueprint was generated with AI.
 *
 * @package    local_courseforge
 */
class blueprint_generated extends base {
    /**
     * Init method.
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'local_courseforge_blueprints';
    }

    /**
     * Localised event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventblueprintgenerated', 'local_courseforge');
    }

    /**
     * Description for the log.
     *
     * @return string
     */
    public function get_description() {
        return $this->actor_text()
            . " generated {$this->other['items']} item(s) with AI for the CourseForge blueprint with id '{$this->objectid}'.";
    }

    /**
     * Where to see the result.
     *
     * @return \moodle_url|null
     */
    public function get_url() {
        return new \moodle_url('/local/courseforge/studio.php', ['id' => $this->objectid]);
    }

    /**
     * Validate event data.
     *
     * @throws \coding_exception
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['items'])) {
            throw new \coding_exception('The \'items\' value must be set in other.');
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
