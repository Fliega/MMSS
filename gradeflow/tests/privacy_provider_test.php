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
 * Privacy provider tests of GradeFlow.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_gradeflow;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_gradeflow\privacy\provider;

#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
/**
 * Privacy provider tests.
 *
 * @package    local_gradeflow
 * @covers     \local_gradeflow\privacy\provider
 */
final class privacy_provider_test extends \core_privacy\tests\provider_testcase {
    /**
     * Data of a grader and a student.
     *
     * @return \stdClass
     */
    private function setup_data(): \stdClass {
        $s = $this->getDataGenerator()->get_plugin_generator('local_gradeflow')->create_scenario(false);
        $this->setUser($s->teacher);
        annotation_manager::create(new assignment((int)$s->cm->id), (int)$s->students[0]->id, 2, 'praise', 'Sehr gut');
        comment_bank::create((int)$s->course->id, 'Course snippet', 'course');
        comment_bank::create((int)$s->course->id, 'Personal snippet', 'personal');
        prefs::save((int)$s->teacher->id, false, 'neutral', 1);
        return $s;
    }

    /**
     * Contexts, export and deletion for a grader.
     */
    public function test_grader(): void {
        global $DB;
        $this->resetAfterTest();
        $s = $this->setup_data();
        $contexts = provider::get_contexts_for_userid((int)$s->teacher->id)->get_contextids();
        $this->assertEqualsCanonicalizing([
            $s->context->id,
            \context_course::instance($s->course->id)->id,
            \context_user::instance($s->teacher->id)->id,
        ], array_map('intval', $contexts));

        $list = new approved_contextlist($s->teacher, 'local_gradeflow', $contexts);
        provider::export_user_data($list);
        $sub = [get_string('pluginname', 'local_gradeflow')];
        $this->assertCount(1, writer::with_context($s->context)->get_data($sub)->notes);
        $userdata = writer::with_context(\context_user::instance($s->teacher->id))->get_data($sub);
        $this->assertSame('neutral', $userdata->preferences['aitone']);

        $site = $DB->get_record('local_gradeflow_comments', ['scope' => 'personal']);
        $site->scope = 'site';
        $DB->insert_record('local_gradeflow_comments', $site);
        provider::delete_data_for_user($list);
        // Shared snippets stay for the colleagues and lose their author, as after the deletion of the account.
        $this->assertSame(
            ['course' => '0', 'site' => '0'],
            array_map('strval', $DB->get_records_menu('local_gradeflow_comments', null, 'scope', 'scope, userid'))
        );
        $this->assertSame(0, $DB->count_records('local_gradeflow_prefs'));
        // The note stays for the student and loses its author.
        $this->assertSame(0, (int)$DB->get_field('local_gradeflow_annotations', 'graderid', []));
    }

    /**
     * Users in a module context and deletion for a student.
     */
    public function test_student(): void {
        global $DB;
        $this->resetAfterTest();
        $s = $this->setup_data();
        $userlist = new userlist($s->context, 'local_gradeflow');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing(
            [(int)$s->teacher->id, (int)$s->students[0]->id],
            array_map('intval', $userlist->get_userids())
        );
        provider::delete_data_for_users(new approved_userlist($s->context, 'local_gradeflow', [(int)$s->students[0]->id]));
        $this->assertSame(0, $DB->count_records('local_gradeflow_annotations'));
        provider::delete_data_for_all_users_in_context(\context_course::instance($s->course->id));
        $this->assertSame(1, $DB->count_records('local_gradeflow_comments'));
    }

    /**
     * A deletion request leaves the same snippets behind as the deletion of the account, whichever way it arrives.
     */
    public function test_same_as_deleted_account(): void {
        global $DB;
        $this->resetAfterTest();
        $s = $this->setup_data();
        $coursecontext = \context_course::instance($s->course->id);
        $usercontext = \context_user::instance($s->teacher->id);
        $left = fn(): array => $DB->get_records_menu('local_gradeflow_comments', null, 'scope', 'scope, userid');
        $rows = $DB->get_records('local_gradeflow_comments');

        foreach ([$coursecontext, $usercontext] as $context) {
            provider::delete_data_for_users(new approved_userlist($context, 'local_gradeflow', [(int)$s->teacher->id]));
        }
        $request = $left();

        $DB->delete_records('local_gradeflow_comments');
        $DB->insert_records('local_gradeflow_comments', array_map(function ($row) {
            unset($row->id);
            return $row;
        }, $rows));
        delete_user($s->teacher);
        $this->assertEquals(['course' => 0], $left());
        $this->assertEquals($left(), $request);
    }
}
