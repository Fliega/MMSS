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
 * Tests for personal data in tables of an earlier build.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_courseforge\privacy\provider;

/**
 * The privacy provider covers renamed tables as well.
 *
 * @package    local_courseforge
 * @covers     \local_courseforge\local\legacy_data
 * @covers     \local_courseforge\privacy\provider
 */
final class legacy_data_test extends \core_privacy\tests\provider_testcase {
    /** @var string Name of the leftover table. */
    private const TABLE = 'lcfold_notes';

    /**
     * Create the leftover table.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        // Creating a table ends a transaction on MariaDB.
        $this->preventResetByRollback();
        $table = new \xmldb_table(self::TABLE);
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('graderid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('note', XMLDB_TYPE_CHAR, '100', null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $DB->get_manager()->create_table($table);
        set_config('legacytables', self::TABLE . ',lcfold_gone', 'local_courseforge');
    }

    /**
     * Drop the leftover table.
     */
    public function tearDown(): void {
        global $DB;
        $table = new \xmldb_table(self::TABLE);
        if ($DB->get_manager()->table_exists($table)) {
            $DB->get_manager()->drop_table($table);
        }
        parent::tearDown();
    }

    /**
     * Rows are declared, found, exported and erased.
     */
    public function test_leftover_rows(): void {
        global $DB;
        $student = $this->getDataGenerator()->create_user();
        $grader = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $DB->insert_record(self::TABLE, (object)['userid' => $student->id, 'graderid' => $grader->id, 'note' => 'first']);
        $DB->insert_record(self::TABLE, (object)['userid' => $other->id, 'graderid' => 0, 'note' => 'second']);
        $context = \context_system::instance();

        $names = array_map(
            fn($item) => $item->get_name(),
            provider::get_metadata(new collection('local_courseforge'))->get_collection()
        );
        $this->assertContains(self::TABLE, $names);

        foreach ([$student, $grader] as $user) {
            $contextids = provider::get_contexts_for_userid((int)$user->id)->get_contextids();
            $this->assertEquals([$context->id], $contextids);
        }

        $userlist = new userlist($context, 'local_courseforge');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing(
            [(int)$student->id, (int)$grader->id, (int)$other->id],
            array_map('intval', $userlist->get_userids())
        );

        provider::export_user_data(new approved_contextlist($student, 'local_courseforge', [$context->id]));
        $data = writer::with_context($context)->get_data([get_string('pluginname', 'local_courseforge'), self::TABLE]);
        $this->assertCount(1, $data->rows);
        $this->assertSame('first', $data->rows[0]->note);

        provider::delete_data_for_user(new approved_contextlist($student, 'local_courseforge', [$context->id]));
        $this->assertSame(['second'], $DB->get_fieldset_select(self::TABLE, 'note', '1 = 1'));

        provider::delete_data_for_users(new approved_userlist($context, 'local_courseforge', [(int)$other->id]));
        $this->assertSame(0, $DB->count_records(self::TABLE));

        $DB->insert_record(self::TABLE, (object)['userid' => $other->id, 'graderid' => 0, 'note' => 'third']);
        provider::delete_data_for_all_users_in_context($context);
        $this->assertSame(0, $DB->count_records(self::TABLE));
    }
}
