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
 * Event: A PulseBoard dashboard was viewed.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_pulseboard\event;

/**
 * A PulseBoard dashboard was viewed.
 *
 * @package    local_pulseboard
 */
class dashboard_viewed extends base {
    /**
     * Init method.
     */
    protected function init() {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
    }

    /**
     * Localised event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventdashboardviewed', 'local_pulseboard');
    }

    /**
     * Description for the log.
     *
     * @return string
     */
    public function get_description() {
        return $this->actor_text() . " viewed the PulseBoard " . $this->other['scope']
            . " dashboard in the context with id '{$this->contextid}'.";
    }

    /**
     * Where to see the result.
     *
     * @return \moodle_url|null
     */
    public function get_url() {
        return \local_pulseboard\suite::entry_url('pulseboard', $this->get_context());
    }

    /**
     * Validate event data.
     *
     * @throws \coding_exception
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['scope'])) {
            throw new \coding_exception('The \'scope\' value must be set in other.');
        }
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
