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
 * Creates question bank categories and questions.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge\builders;

use local_courseforge\bloom;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/questionlib.php');

/**
 * Saves questions through each question type's save_question(), the same path as the
 * question editing form, so versions, bank entries and options are created correctly.
 *
 * Moodle 5.0 moved course question banks into qbank module instances. On 5.0 and later the
 * questions go to the course's default question bank (created when missing); on 4.5 they go to
 * the course context.
 *
 * @package    local_courseforge
 */
final class question_builder {
    /**
     * Context that holds the course's question bank.
     *
     * @param \stdClass $course
     * @return \context
     */
    public static function bank_context(\stdClass $course): \context {
        $helper = '\core_question\local\bank\question_bank_helper';
        if (class_exists($helper) && method_exists($helper, 'get_default_open_instance_system_type')) {
            $cm = $helper::get_default_open_instance_system_type($course, true);
            return \context_module::instance($cm->id);
        }
        return \context_course::instance($course->id);
    }

    /**
     * Create a category for a section below the top category of the bank.
     *
     * @param \context $context Bank context.
     * @param string $name
     * @param string $info
     * @return \stdClass Category record.
     */
    public static function create_category(\context $context, string $name, string $info): \stdClass {
        global $DB;
        $top = question_get_top_category($context->id, true);
        $category = (object)[
            'name' => \core_text::substr($name, 0, 255),
            'contextid' => $context->id,
            'info' => $info,
            'infoformat' => FORMAT_HTML,
            'stamp' => make_unique_id_code(),
            'parent' => $top->id,
            'sortorder' => 999,
            'idnumber' => null,
        ];
        $category->id = $DB->insert_record('question_categories', $category);
        \core\event\question_category_created::create_from_question_category_instance($category, $context)->trigger();
        return $category;
    }

    /**
     * Save one question and tag it with its Bloom level and source.
     *
     * @param \stdClass $category
     * @param array $q Validated question.
     * @return int Question id.
     */
    public static function create(\stdClass $category, array $q): int {
        global $USER;
        $form = self::form_data($q);
        $form->category = $category->id . ',' . $category->contextid;
        $question = (object)[
            'category' => $category->id,
            'qtype' => $q['qtype'],
            'createdby' => $USER->id,
            'idnumber' => null,
            'status' => \core_question\local\bank\question_version_status::QUESTION_STATUS_READY,
        ];
        $saved = \question_bank::get_qtype($q['qtype'])->save_question($question, $form);
        $context = \context::instance_by_id($category->contextid);
        $tags = [bloom::tag($q['bloom']), 'courseforge'];
        if (preg_match('/^p\.\s?(\d+)$/i', $q['source'] ?? '', $m)) {
            $tags[] = 'source:p' . $m[1];
        }
        \core_tag_tag::set_item_tags('core_question', 'question', $saved->id, $context, $tags);
        return (int)$saved->id;
    }

    /**
     * Form data as the question editing form would submit it.
     *
     * @param array $q
     * @return \stdClass
     */
    public static function form_data(array $q): \stdClass {
        $html = fn(string $t) => ['text' => $t, 'format' => FORMAT_HTML];
        $form = (object)[
            'name' => $q['name'],
            'questiontext' => $html($q['questiontext']),
            'generalfeedback' => $html($q['rationale'] !== '' ? '<p>' . s($q['rationale']) . '</p>' : ''),
            'defaultmark' => $q['defaultmark'],
            'penalty' => 0.3333333,
            'status' => \core_question\local\bank\question_version_status::QUESTION_STATUS_READY,
            'versionid' => 0,
            'version' => 1,
            'questionbankentryid' => 0,
            'idnumber' => '',
        ];
        switch ($q['qtype']) {
            case 'multichoice':
                $form->single = $q['single'] ? '1' : '0';
                $form->shuffleanswers = 1;
                $form->answernumbering = 'abc';
                $form->showstandardinstruction = 0;
                $form->shownumcorrect = 1;
                $form->correctfeedback = $html(get_string('correctfeedbackdefault', 'question'));
                $form->partiallycorrectfeedback = $html(get_string('partiallycorrectfeedbackdefault', 'question'));
                $form->incorrectfeedback = $html(get_string('incorrectfeedbackdefault', 'question'));
                $form->answer = [];
                $form->fraction = [];
                $form->feedback = [];
                foreach ($q['answers'] as $a) {
                    $form->answer[] = $html($a['text']);
                    $form->fraction[] = (string)$a['fraction'];
                    $form->feedback[] = $html($a['feedback'] !== '' ? '<p>' . s($a['feedback']) . '</p>' : '');
                }
                $form->noanswers = count($form->answer);
                break;
            case 'truefalse':
                $form->correctanswer = $q['correct'] ? '1' : '0';
                $form->feedbacktrue = $html('');
                $form->feedbackfalse = $html('');
                $form->showstandardinstruction = 0;
                $form->penalty = 1;
                break;
            case 'shortanswer':
                $form->usecase = 0;
                $form->answer = [];
                $form->fraction = [];
                $form->feedback = [];
                foreach ($q['answers'] as $a) {
                    $form->answer[] = $a['text'];
                    $form->fraction[] = (string)max(0, $a['fraction']);
                    $form->feedback[] = $html($a['feedback'] !== '' ? '<p>' . s($a['feedback']) . '</p>' : '');
                }
                break;
            case 'essay':
                $form->responseformat = 'editor';
                $form->responserequired = 1;
                $form->responsefieldlines = 15;
                $form->attachments = 0;
                $form->attachmentsrequired = 0;
                $form->maxbytes = 0;
                $form->filetypeslist = '';
                $form->graderinfo = $html($q['graderinfo'] ?? '');
                $form->responsetemplate = $html('');
                break;
        }
        return $form;
    }
}
