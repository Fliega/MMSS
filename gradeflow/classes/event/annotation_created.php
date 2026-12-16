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
 * Event: A grader note was added.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_gradeflow\event;

/**
 * A grader note was added.
 *
 * @package    local_gradeflow
 */
class annotation_created extends base {
    /**
     * Init method.
     */
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'local_gradeflow_annotations';
    }

    /**
     * Localised event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventannotationcreated', 'local_gradeflow');
    }

    /**
     * Description for the log.
     *
     * @return string
     */
    public function get_description() {
        return $this->actor_text()
            . " added the grader note with id '{$this->objectid}' on the submission of the user with id '{$this->relateduserid}'.";
    }

    /**
     * Where to see the result.
     *
     * @return \moodle_url|null
     */
    public function get_url() {
        return new \moodle_url('/local/gradeflow/grade.php', ['cmid' => $this->contextinstanceid,
            'userid' => $this->relateduserid]);
    }

    /**
     * Object id is not restored.
     *
     * @return array|int
     */
    public static function get_objectid_mapping() {
        return \core\event\base::NOT_MAPPED;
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
