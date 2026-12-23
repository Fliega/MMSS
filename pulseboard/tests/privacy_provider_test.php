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
 * Privacy provider tests of PulseBoard.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_pulseboard;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_pulseboard\privacy\provider;

#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
/**
 * Privacy provider tests.
 *
 * @package    local_pulseboard
 * @covers     \local_pulseboard\privacy\provider
 */
final class privacy_provider_test extends \core_privacy\tests\provider_testcase {
    /**
     * Export and delete for a student; the nudge sender is anonymised.
     */
    public function test_export_and_delete(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator()->get_plugin_generator('local_pulseboard');
        $s = $gen->create_course_with_students(2);
        $context = \context_course::instance($s->course->id);
        $student = $s->students[0];
        $gen->add_activity((int)$s->course->id, (int)$student->id, 1, 12);
        mastery_service::record((int)$s->course->id, (int)$student->id, 5, 'apply', 'quiz', 0.6, 2);
        risk_scorer::compute_course((int)$s->course->id);
        $DB->insert_record('local_pulseboard_nudges', (object)['courseid' => $s->course->id, 'userid' => $student->id,
            'senderid' => $s->teacher->id, 'riskscore' => 50, 'timecreated' => time()]);
        $this->setUser($s->teacher);
        digest_service::set($context, 'weekly');

        $this->assertEquals([$context->id], array_map(
            'intval',
            provider::get_contexts_for_userid((int)$student->id)->get_contextids()
        ));
        $this->assertEquals([$context->id], array_map(
            'intval',
            provider::get_contexts_for_userid((int)$s->teacher->id)->get_contextids()
        ));

        $userlist = new userlist($context, 'local_pulseboard');
        provider::get_users_in_context($userlist);
        $this->assertContains((int)$s->teacher->id, array_map('intval', $userlist->get_userids()));
        $this->assertContains((int)$student->id, array_map('intval', $userlist->get_userids()));

        provider::export_user_data(new approved_contextlist($student, 'local_pulseboard', [$context->id]));
        $data = writer::with_context($context)->get_data([get_string('pluginname', 'local_pulseboard')]);
        $this->assertCount(1, $data->activity);
        $this->assertSame('apply', $data->mastery[0]['bloomlevel']);
        $this->assertNotNull($data->risk);

        provider::delete_data_for_users(new approved_userlist($context, 'local_pulseboard', [(int)$s->teacher->id]));
        $this->assertSame(0, (int)$DB->get_field('local_pulseboard_nudges', 'senderid', []));
        $this->assertSame(0, $DB->count_records('local_pulseboard_digests'));

        provider::delete_data_for_user(new approved_contextlist($student, 'local_pulseboard', [$context->id]));
        foreach (['daily', 'mastery', 'nudges'] as $table) {
            $this->assertSame(0, $DB->count_records('local_pulseboard_' . $table, ['userid' => $student->id]));
        }
        provider::delete_data_for_all_users_in_context($context);
        $this->assertSame(0, $DB->count_records('local_pulseboard_risk'));
    }

    /**
     * Every stored column is described.
     */
    public function test_metadata_is_complete(): void {
        global $DB;
        $items = provider::get_metadata(new collection('local_pulseboard'))->get_collection();
        $tables = array_filter($items, fn($item) => $item instanceof \core_privacy\local\metadata\types\database_table);
        $this->assertCount(5, $tables);
        foreach ($tables as $table) {
            $this->assertEqualsCanonicalizing(
                array_values(array_diff(array_keys($DB->get_columns($table->get_name())), ['id'])),
                array_keys($table->get_privacy_fields()),
                $table->get_name()
            );
        }
    }
}
