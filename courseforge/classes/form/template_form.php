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
 * Form to edit a Prompt Library template.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge\form;

use local_courseforge\prompt_builder;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Prompt template editor.
 *
 * @package    local_courseforge
 */
class template_form extends \moodleform {
    /**
     * Form definition.
     */
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('hidden', 'id', 0);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('text', 'name', get_string('templatename', 'local_courseforge'), ['size' => 50]);
        // Name and category are cleaned when they are stored.
        $mform->setType('name', PARAM_RAW_TRIMMED);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $mform->addElement('text', 'category', get_string('templatecategory', 'local_courseforge'), ['size' => 30]);
        $mform->setType('category', PARAM_RAW_TRIMMED);
        $mform->addRule('category', get_string('maximumchars', '', 100), 'maxlength', 100, 'client');
        $models = [];
        foreach (prompt_builder::MODELS as $m) {
            $models[$m] = get_string('model_' . $m, 'local_courseforge');
        }
        $mform->addElement('select', 'pedagogymodel', get_string('pedagogymodel', 'local_courseforge'), $models);
        $mform->addElement(
            'textarea',
            'systemprompt',
            get_string('systemprompt', 'local_courseforge'),
            ['rows' => 8, 'cols' => 70]
        );
        // Only sent to the provider and shown in this field. PARAM_TEXT would cut everything after "n<30".
        $mform->setType('systemprompt', PARAM_RAW);
        $mform->addRule('systemprompt', null, 'required', null, 'client');
        $mform->addHelpButton('systemprompt', 'systemprompt', 'local_courseforge');
        $visibility = ['private' => get_string('visibility_private', 'local_courseforge')];
        if (!empty($this->_customdata['cansystem'])) {
            $visibility['system'] = get_string('visibility_system', 'local_courseforge');
        }
        $mform->addElement('select', 'visibility', get_string('visibility', 'local_courseforge'), $visibility);
        $mform->addHelpButton('visibility', 'visibility', 'local_courseforge');
        $this->add_action_buttons();
    }

    /**
     * Validation.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (\local_courseforge\schema_validator::text($data['name'] ?? '', 255) === '') {
            $errors['name'] = get_string('required');
        }
        if (\core_text::strlen(trim($data['systemprompt'] ?? '')) < 20) {
            $errors['systemprompt'] = get_string('error:prompttooshort', 'local_courseforge');
        }
        return $errors;
    }
}
