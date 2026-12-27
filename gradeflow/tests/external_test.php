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
 * Tests of the GradeFlow web services.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_gradeflow;

use core_external\external_api;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_gradeflow\external\get_manifest::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_gradeflow\external\get_submission::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_gradeflow\external\save_grade::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_gradeflow\external\save_comment::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_gradeflow\external\save_note::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_gradeflow\external\save_prefs::class)]
/**
 * Web services called the way the AJAX service calls them, with partial input.
 *
 * @package    local_gradeflow
 * @covers     \local_gradeflow\external\get_manifest
 * @covers     \local_gradeflow\external\get_submission
 * @covers     \local_gradeflow\external\save_grade
 * @covers     \local_gradeflow\external\save_comment
 * @covers     \local_gradeflow\external\save_note
 * @covers     \local_gradeflow\external\save_prefs
 */
final class external_test extends \advanced_testcase {
    /**
     * Call a function and fail with its error.
     *
     * @param string $name
     * @param array $args
     * @return mixed
     */
    private function ws(string $name, array $args) {
        $result = external_api::call_external_function('local_gradeflow_' . $name, $args);
        $this->assertFalse($result['error'], $name . ': ' . json_encode($result['exception'] ?? null));
        return $result['data'];
    }

    /**
     * The complete grading round trip.
     */
    public function test_grading_round_trip(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator()->get_plugin_generator('local_gradeflow');
        $s = $gen->create_scenario();
        $gen->submit($s->cm, $s->students[1]);
        $this->setUser($s->teacher);
        $_POST['sesskey'] = sesskey();
        $cmid = (int)$s->cm->id;

        $manifest = $this->ws('get_manifest', ['cmid' => $cmid]);
        $this->assertSame(2, $manifest['total']);
        $this->assertSame(0, $manifest['graded']);
        $userid = (int)$s->students[1]->id;
        $this->assertSame($userid, $manifest['students'][0]['userid']);

        $sub = $this->ws('get_submission', ['cmid' => $cmid, 'userid' => $userid]);
        $levels = [];
        foreach ($sub['criteria'] as $c) {
            $levels[$c['id']] = $c['levels'][1]['id'];
        }
        // Grade and feedback left out: the defaults apply.
        $saved = $this->ws('save_grade', ['cmid' => $cmid, 'userid' => $userid, 'levels' => json_encode($levels)]);
        $this->assertTrue($saved['graded']);
        $this->assertSame(1, $saved['gradedcount']);

        $note = $this->ws('save_note', ['cmid' => $cmid, 'userid' => $userid, 'text' => 'Quelle auf S. 2 fehlt']);
        $this->assertCount(1, $note['notes']);
        $this->assertSame('note', $note['notes'][0]['type']);
        $this->ws('delete_note', ['cmid' => $cmid, 'id' => $note['id']]);
        $this->assertCount(0, $this->ws('get_submission', ['cmid' => $cmid, 'userid' => $userid])['notes']);
    }

    /**
     * A name that looks like markup is returned as it is. The pages escape it.
     */
    public function test_name_with_markup(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator()->get_plugin_generator('local_gradeflow');
        $s = $gen->create_scenario();
        $gen->submit($s->cm, $s->students[1]);
        $DB->update_record('user', (object)['id' => $s->students[1]->id, 'firstname' => '<b>Ann</b>', 'lastname' => 'p<0.05']);
        $this->setUser($s->teacher);
        $_POST['sesskey'] = sesskey();
        $args = ['cmid' => (int)$s->cm->id];
        $labels = array_column($this->ws('get_manifest', $args)['students'], 'label', 'userid');
        $this->assertSame('<b>Ann</b> p<0.05', $labels[$s->students[1]->id]);
        $args['userid'] = (int)$s->students[1]->id;
        $this->assertSame('<b>Ann</b> p<0.05', $this->ws('get_submission', $args)['label']);
    }

    /**
     * Comment bank through the web services.
     */
    public function test_comment_bank(): void {
        global $DB;
        $this->resetAfterTest();
        $s = $this->getDataGenerator()->get_plugin_generator('local_gradeflow')->create_scenario(false);
        $this->setUser($s->teacher);
        $_POST['sesskey'] = sesskey();
        $cmid = (int)$s->cm->id;

        $own = $this->ws('save_comment', ['cmid' => $cmid, 'text' => 'Klare Gliederung.'])['id'];
        $shared = $this->ws('save_comment', ['cmid' => $cmid, 'text' => 'Bitte Quellen nach APA angeben.',
            'scope' => 'course'])['id'];
        $this->assertTrue($this->ws('use_comment', ['cmid' => $cmid, 'id' => $shared])['counted']);
        $list = $this->ws('list_comments', ['cmid' => $cmid])['comments'];
        $this->assertSame($shared, $list[0]['id']);
        $this->assertCount(1, $this->ws('list_comments', ['cmid' => $cmid, 'query' => 'Gliederung'])['comments']);

        $result = external_api::call_external_function(
            'local_gradeflow_save_comment',
            ['cmid' => $cmid, 'text' => 'Site wording', 'scope' => 'site']
        );
        $this->assertTrue($result['error']);

        // A second teacher sees the course snippet but not the personal one.
        $other = $this->getDataGenerator()->create_and_enrol($s->course, 'teacher');
        $this->setUser($other);
        $_POST['sesskey'] = sesskey();
        $ids = array_column($this->ws('list_comments', ['cmid' => $cmid])['comments'], 'id');
        $this->assertSame([$shared], $ids);
        $this->assertFalse($this->ws('use_comment', ['cmid' => $cmid, 'id' => $own])['counted']);
        $result = external_api::call_external_function('local_gradeflow_delete_comment', ['cmid' => $cmid, 'id' => $shared]);
        $this->assertTrue($result['error']);

        $this->setUser($s->teacher);
        $_POST['sesskey'] = sesskey();
        $this->ws('delete_comment', ['cmid' => $cmid, 'id' => $own]);
        $this->assertFalse($DB->record_exists('local_gradeflow_comments', ['id' => $own]));
    }

    /**
     * Preferences are clamped to the site limit.
     */
    public function test_prefs(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $_POST['sesskey'] = sesskey();
        set_config('prefetchmax', 3, 'local_gradeflow');
        $prefs = $this->ws('save_prefs', ['autoadvance' => false, 'aitone' => 'concise', 'prefetchcount' => 9]);
        $this->assertFalse($prefs['autoadvance']);
        $this->assertSame('concise', $prefs['aitone']);
        $this->assertSame(3, $prefs['prefetchcount']);
    }

    /**
     * Students are refused.
     */
    public function test_student_refused(): void {
        $this->resetAfterTest();
        $s = $this->getDataGenerator()->get_plugin_generator('local_gradeflow')->create_scenario(false);
        $this->setUser($s->students[0]);
        $_POST['sesskey'] = sesskey();
        $result = external_api::call_external_function(
            'local_gradeflow_get_submission',
            ['cmid' => (int)$s->cm->id, 'userid' => (int)$s->students[1]->id]
        );
        $this->assertTrue($result['error']);
    }

    /**
     * Plain texts may hold comparison signs, which are no markup.
     */
    public function test_comparison_signs(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator()->get_plugin_generator('local_gradeflow');
        $s = $gen->create_scenario(false);
        $gen->submit($s->cm, $s->students[0]);
        $this->setUser($s->teacher);
        $_POST['sesskey'] = sesskey();
        $target = ['cmid' => (int)$s->cm->id, 'userid' => (int)$s->students[0]->id];
        $text = 'Signifikant bei p<0.05, gut';

        $this->ws('save_grade', $target + ['grade' => '72,5', 'feedback' => $text]);
        $this->ws('save_note', $target + ['text' => $text]);
        $sub = $this->ws('get_submission', $target);
        $this->assertEqualsWithDelta(72.5, $sub['grade'], 0.01);
        $this->assertSame($text, trim($sub['feedback']));
        $this->assertSame($text, $sub['notes'][0]['text']);
        $this->ws('save_comment', ['cmid' => $target['cmid'], 'text' => $text]);
        $found = $this->ws('list_comments', ['cmid' => $target['cmid'], 'query' => 'p<0.05']);
        $this->assertSame([$text], array_column($found['comments'], 'text'));
    }
}
