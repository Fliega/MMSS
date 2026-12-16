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
 * Web service definitions of GradeFlow.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_gradeflow_get_manifest' => [
        'classname' => \local_gradeflow\external\get_manifest::class,
        'description' => 'Cohort list of an assignment for the grading workspace.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/gradeflow:grade',
    ],
    'local_gradeflow_get_submission' => [
        'classname' => \local_gradeflow\external\get_submission::class,
        'description' => 'Submission, grade, rubric state and notes of one student.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/gradeflow:grade',
    ],
    'local_gradeflow_save_grade' => [
        'classname' => \local_gradeflow\external\save_grade::class,
        'description' => 'Save a grade, rubric selection and feedback.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/gradeflow:grade',
    ],
    'local_gradeflow_list_comments' => [
        'classname' => \local_gradeflow\external\list_comments::class,
        'description' => 'Comment bank snippets for the grader.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/gradeflow:grade',
    ],
    'local_gradeflow_save_comment' => [
        'classname' => \local_gradeflow\external\save_comment::class,
        'description' => 'Add a snippet to the comment bank.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/gradeflow:grade',
    ],
    'local_gradeflow_delete_comment' => [
        'classname' => \local_gradeflow\external\delete_comment::class,
        'description' => 'Delete a comment bank snippet.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/gradeflow:grade',
    ],
    'local_gradeflow_use_comment' => [
        'classname' => \local_gradeflow\external\use_comment::class,
        'description' => 'Count the use of a comment bank snippet.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/gradeflow:grade',
    ],
    'local_gradeflow_save_note' => [
        'classname' => \local_gradeflow\external\save_note::class,
        'description' => 'Add a page anchored note to a submission.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/gradeflow:grade',
    ],
    'local_gradeflow_delete_note' => [
        'classname' => \local_gradeflow\external\delete_note::class,
        'description' => 'Delete a note from a submission.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/gradeflow:grade',
    ],
    'local_gradeflow_draft_feedback' => [
        'classname' => \local_gradeflow\external\draft_feedback::class,
        'description' => 'Draft feedback with the Moodle AI subsystem.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/gradeflow:useai',
    ],
    'local_gradeflow_save_prefs' => [
        'classname' => \local_gradeflow\external\save_prefs::class,
        'description' => 'Save the grader preferences.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => '',
    ],
];
