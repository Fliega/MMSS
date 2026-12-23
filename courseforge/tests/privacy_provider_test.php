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
 * Privacy provider tests of CourseForge.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_courseforge\privacy\provider;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_courseforge\privacy\provider::class)]
/**
 * Privacy provider tests.
 *
 * @package    local_courseforge
 * @covers     \local_courseforge\privacy\provider
 */
final class privacy_provider_test extends \core_privacy\tests\provider_testcase {
    /**
     * Contexts, export and deletion.
     */
    public function test_lifecycle(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $coursecontext = \context_course::instance($course->id);
        $u1 = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $u2 = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $generator = $this->getDataGenerator()->get_plugin_generator('local_courseforge');
        $generator->create_blueprint(['courseid' => $course->id, 'userid' => $u1->id]);
        $generator->create_blueprint(['courseid' => $course->id, 'userid' => $u2->id]);
        audit_ledger::append(['userid' => $u1->id, 'courseid' => $course->id]);
        audit_ledger::append(['userid' => $u2->id, 'courseid' => $course->id]);

        $contexts = provider::get_contexts_for_userid((int)$u1->id)->get_contextids();
        $this->assertEqualsCanonicalizing([$coursecontext->id, \context_system::instance()->id], $contexts);

        $userlist = new userlist($coursecontext, 'local_courseforge');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$u1->id, $u2->id], $userlist->get_userids());

        $this->export_context_data_for_user((int)$u1->id, $coursecontext, 'local_courseforge');
        $this->assertTrue(writer::with_context($coursecontext)->has_any_data());

        provider::delete_data_for_user(new approved_contextlist(
            $u1,
            'local_courseforge',
            [$coursecontext->id, \context_system::instance()->id]
        ));
        $this->assertSame(0, $DB->count_records('local_courseforge_blueprints', ['userid' => $u1->id]));
        $this->assertSame(1, $DB->count_records('local_courseforge_blueprints', ['userid' => $u2->id]));
        $this->assertSame(0, $DB->count_records('local_courseforge_audit', ['userid' => $u1->id]));
        $this->assertSame(2, $DB->count_records('local_courseforge_audit'));
        $this->assertNull(audit_ledger::verify()['brokenid']);

        provider::delete_data_for_users(new approved_userlist($coursecontext, 'local_courseforge', [$u2->id]));
        $this->assertSame(0, $DB->count_records('local_courseforge_blueprints'));
    }
}
