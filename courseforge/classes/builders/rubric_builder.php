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
 * Creates native advanced grading rubrics.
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
require_once($CFG->dirroot . '/grade/grading/lib.php');

/**
 * Writes rubric definitions through the gradingform_rubric controller, never with raw SQL.
 *
 * Each criterion description ends with "[bloom:level]" so GradeFlow and PulseBoard can map
 * rubric scores to Bloom's levels.
 *
 * @package    local_courseforge
 */
final class rubric_builder {
    /**
     * Create a ready-to-use rubric in the submissions area of an assignment.
     *
     * @param \context_module $context
     * @param string $name Rubric name.
     * @param array $criteria Validated criteria.
     * @return \gradingform_rubric_controller
     */
    public static function build(\context_module $context, string $name, array $criteria): \gradingform_rubric_controller {
        $manager = get_grading_manager($context, 'mod_assign', 'submissions');
        $manager->set_active_method('rubric');
        /** @var \gradingform_rubric_controller $controller */
        $controller = $manager->get_controller('rubric');

        $rubriccriteria = [];
        foreach (array_values($criteria) as $i => $criterion) {
            $levels = [];
            foreach (array_values($criterion['levels']) as $j => $level) {
                $levels['NEWID' . ($j + 1)] = [
                    'definition' => $level['definition'],
                    'score' => $level['score'],
                ];
            }
            $rubriccriteria['NEWID' . ($i + 1)] = [
                'sortorder' => $i + 1,
                'description' => self::criterion_text($criterion),
                'levels' => $levels,
            ];
        }
        $controller->update_definition((object)[
            'name' => $name,
            'description_editor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0],
            'rubric' => [
                'criteria' => $rubriccriteria,
                'options' => \gradingform_rubric_controller::get_default_options(),
            ],
            'status' => \gradingform_controller::DEFINITION_STATUS_READY,
        ]);
        return $controller;
    }

    /**
     * Criterion description with its Bloom marker.
     *
     * @param array $criterion
     * @return string
     */
    public static function criterion_text(array $criterion): string {
        $text = trim($criterion['description']);
        if (bloom::from_text($text) === null && !empty($criterion['bloom'])) {
            $text .= ' [' . bloom::tag($criterion['bloom']) . ']';
        }
        return $text;
    }
}
