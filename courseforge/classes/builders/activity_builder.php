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
 * Creates pages, books and assignments from a blueprint.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge\builders;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/course/lib.php');

/**
 * Creates real course modules through add_moduleinfo(), the same path the activity forms use,
 * so events, completion, grade items and caches behave exactly as for manual creation.
 *
 * @package    local_courseforge
 */
final class activity_builder {
    /**
     * Create an activity.
     *
     * @param \stdClass $course
     * @param int $sectionnum Section number.
     * @param array $activity Validated activity from the blueprint.
     * @return \stdClass Module info with coursemodule id.
     */
    public static function create(\stdClass $course, int $sectionnum, array $activity): \stdClass {
        switch ($activity['type']) {
            case 'page':
                return self::page($course, $sectionnum, $activity);
            case 'book':
                return self::book($course, $sectionnum, $activity);
            case 'assign':
                return self::assign($course, $sectionnum, $activity);
        }
        throw new \coding_exception('Unsupported activity type ' . $activity['type']);
    }

    /**
     * Common module info.
     *
     * @param \stdClass $course
     * @param int $sectionnum
     * @param string $modname
     * @param string $name
     * @param string $intro
     * @return \stdClass
     */
    private static function base(\stdClass $course, int $sectionnum, string $modname, string $name, string $intro): \stdClass {
        global $DB;
        $module = $DB->get_record('modules', ['name' => $modname, 'visible' => 1], '*', MUST_EXIST);
        return (object)[
            'modulename' => $modname,
            'module' => $module->id,
            'course' => $course->id,
            'section' => $sectionnum,
            'name' => $name,
            'intro' => $intro,
            'introformat' => FORMAT_HTML,
            'visible' => 1,
            'visibleoncoursepage' => 1,
            'cmidnumber' => '',
            'groupmode' => 0,
            'groupingid' => 0,
            'completion' => 0,
            'showdescription' => 0,
        ];
    }

    /**
     * Create a page.
     *
     * @param \stdClass $course
     * @param int $sectionnum
     * @param array $a
     * @return \stdClass
     */
    private static function page(\stdClass $course, int $sectionnum, array $a): \stdClass {
        global $CFG;
        require_once($CFG->libdir . '/resourcelib.php');
        $info = self::base($course, $sectionnum, 'page', $a['name'], '');
        $info->content = $a['content'];
        $info->contentformat = FORMAT_HTML;
        $info->display = RESOURCELIB_DISPLAY_AUTO;
        $info->printintro = 0;
        $info->printlastmodified = 1;
        $info->revision = 1;
        return add_moduleinfo($info, $course);
    }

    /**
     * Create a book with its chapters.
     *
     * @param \stdClass $course
     * @param int $sectionnum
     * @param array $a
     * @return \stdClass
     */
    private static function book(\stdClass $course, int $sectionnum, array $a): \stdClass {
        global $DB;
        $info = self::base($course, $sectionnum, 'book', $a['name'], $a['content']);
        $info->numbering = 1;
        $info->navstyle = 1;
        $info->customtitles = 0;
        $info = add_moduleinfo($info, $course);
        $context = \context_module::instance($info->coursemodule);
        $book = $DB->get_record('book', ['id' => $info->instance], '*', MUST_EXIST);
        foreach ($a['chapters'] as $i => $chapter) {
            $record = (object)[
                'bookid' => $book->id,
                'pagenum' => $i + 1,
                'subchapter' => 0,
                'title' => $chapter['title'],
                'content' => $chapter['content'],
                'contentformat' => FORMAT_HTML,
                'hidden' => 0,
                'importsrc' => '',
                'timecreated' => time(),
                'timemodified' => time(),
            ];
            $record->id = $DB->insert_record('book_chapters', $record);
            \mod_book\event\chapter_created::create_from_chapter($book, $context, $record)->trigger();
        }
        $DB->set_field('book', 'revision', $book->revision + 1, ['id' => $book->id]);
        return $info;
    }

    /**
     * Create an assignment, with a rubric when the blueprint has criteria.
     *
     * @param \stdClass $course
     * @param int $sectionnum
     * @param array $a
     * @return \stdClass
     */
    private static function assign(\stdClass $course, int $sectionnum, array $a): \stdClass {
        $criteria = $a['rubric']['criteria'] ?? [];
        $max = 0.0;
        foreach ($criteria as $c) {
            $max += max(array_column($c['levels'], 'score'));
        }
        $info = self::base($course, $sectionnum, 'assign', $a['name'], $a['content']);
        $defaults = [
            'alwaysshowdescription' => 1, 'submissiondrafts' => 0, 'requiresubmissionstatement' => 0,
            'sendnotifications' => 0, 'sendlatenotifications' => 0, 'sendstudentnotifications' => 1,
            'duedate' => 0, 'allowsubmissionsfromdate' => 0, 'cutoffdate' => 0, 'gradingduedate' => 0,
            'grade' => $max > 0 ? (int)ceil($max) : 100, 'teamsubmission' => 0, 'requireallteammemberssubmit' => 0,
            'teamsubmissiongroupingid' => 0, 'blindmarking' => 0, 'hidegrader' => 0, 'attemptreopenmethod' => 'untilpass',
            'maxattempts' => -1, 'markingworkflow' => 0, 'markingallocation' => 0, 'markinganonymous' => 0,
            'preventsubmissionnotingroup' => 0, 'activityformat' => 0, 'timelimit' => 0, 'submissionattachments' => 0,
            'assignsubmission_onlinetext_enabled' => 1, 'assignsubmission_onlinetext_wordlimit_enabled' => 0,
            'assignsubmission_file_enabled' => 1, 'assignsubmission_file_maxfiles' => 5,
            'assignsubmission_file_maxsizebytes' => 0, 'assignsubmission_file_filetypes' => '',
            'assignfeedback_comments_enabled' => 1, 'assignfeedback_comments_commentinline' => 0,
            'assignfeedback_file_enabled' => 0, 'assignfeedback_editpdf_enabled' => 0,
        ];
        foreach ($defaults as $key => $value) {
            $info->$key = $value;
        }
        if ($criteria) {
            $info->advancedgradingmethod_submissions = 'rubric';
        }
        $info = add_moduleinfo($info, $course);
        if ($criteria) {
            rubric_builder::build(\context_module::instance($info->coursemodule), $a['name'], $criteria);
        }
        return $info;
    }
}
