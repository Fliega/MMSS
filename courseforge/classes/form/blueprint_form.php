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
 * Form to start a new blueprint.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge\form;

use local_courseforge\blueprint_manager;
use local_courseforge\prompt_builder;
use local_courseforge\template_manager;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Collects the blueprint parameters and the source document.
 *
 * @package    local_courseforge
 */
class blueprint_form extends \moodleform {
    /**
     * Form definition.
     */
    protected function definition() {
        global $USER;
        $mform = $this->_form;
        $mform->addElement('hidden', 'courseid', $this->_customdata['courseid']);
        $mform->setType('courseid', PARAM_INT);

        $mform->addElement('text', 'title', get_string('blueprinttitle', 'local_courseforge'), ['size' => 60]);
        // Cleaned when it is stored, like the instructions below.
        $mform->setType('title', PARAM_RAW_TRIMMED);
        $mform->addRule('title', null, 'required', null, 'client');
        $mform->addRule('title', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $mform->addElement(
            'filepicker',
            'sourcefile',
            get_string('sourcefile', 'local_courseforge'),
            null,
            blueprint_manager::file_options()
        );
        $mform->addHelpButton('sourcefile', 'sourcefile', 'local_courseforge');

        $mform->addElement('advcheckbox', 'restricted', get_string('restricted', 'local_courseforge'));
        $mform->addHelpButton('restricted', 'restricted', 'local_courseforge');

        $mform->addElement(
            'textarea',
            'instructions',
            get_string('instructions', 'local_courseforge'),
            ['rows' => 4, 'cols' => 60]
        );
        // Cleaned when it is stored. PARAM_TEXT would cut everything after "n<30".
        $mform->setType('instructions', PARAM_RAW);
        $mform->addHelpButton('instructions', 'instructions', 'local_courseforge');

        $models = [];
        foreach (prompt_builder::MODELS as $m) {
            $models[$m] = get_string('model_' . $m, 'local_courseforge');
        }
        $mform->addElement('select', 'pedagogymodel', get_string('pedagogymodel', 'local_courseforge'), $models);
        $mform->addHelpButton('pedagogymodel', 'pedagogymodel', 'local_courseforge');

        $levels = [];
        foreach (prompt_builder::DIFFICULTIES as $d) {
            $levels[$d] = get_string('difficulty_' . $d, 'local_courseforge');
        }
        $mform->addElement('select', 'difficulty', get_string('difficulty', 'local_courseforge'), $levels);
        $mform->setDefault('difficulty', 'undergraduate');

        $mform->addElement(
            'select',
            'sectioncount',
            get_string('sectioncount', 'local_courseforge'),
            array_combine(range(1, 12), range(1, 12))
        );
        $mform->setDefault('sectioncount', 4);
        $mform->addElement(
            'select',
            'questionspersection',
            get_string('questionspersection', 'local_courseforge'),
            array_combine(range(0, 15), range(0, 15))
        );
        $mform->setDefault('questionspersection', 5);

        $outputs = [];
        foreach (['structure', 'questions', 'rubrics'] as $o) {
            $outputs[] = $mform->createElement('advcheckbox', $o, '', get_string('output_' . $o, 'local_courseforge'));
            $mform->setDefault('outputs[' . $o . ']', 1);
        }
        $mform->addGroup($outputs, 'outputs', get_string('outputs', 'local_courseforge'), ' ', true);
        $mform->addHelpButton('outputs', 'outputs', 'local_courseforge');

        $templates = [0 => get_string('notemplate', 'local_courseforge')] + template_manager::options_for_user((int)$USER->id);
        $mform->addElement('select', 'templateid', get_string('template', 'local_courseforge'), $templates);
        $mform->addHelpButton('templateid', 'template', 'local_courseforge');

        $this->add_action_buttons(true, get_string('createblueprint', 'local_courseforge'));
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
        if (\local_courseforge\schema_validator::text($data['title'] ?? '', 255) === '') {
            $errors['title'] = get_string('required');
        }
        if (empty(array_filter((array)($data['outputs'] ?? [])))) {
            $errors['outputs'] = get_string('error:nooutputs', 'local_courseforge');
        }
        return $errors;
    }
}
