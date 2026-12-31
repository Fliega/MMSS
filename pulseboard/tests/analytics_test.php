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
 * Tests of PulseBoard aggregation, mastery and scoring.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_pulseboard;

#[\PHPUnit\Framework\Attributes\CoversClass(stats_aggregator::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(mastery_service::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(risk_scorer::class)]
/**
 * Log aggregation, Bloom mastery and the early-warning score.
 *
 * @package    local_pulseboard
 * @covers     \local_pulseboard\stats_aggregator
 * @covers     \local_pulseboard\mastery_service
 * @covers     \local_pulseboard\risk_scorer
 */
final class analytics_test extends \advanced_testcase {
    /**
     * Participating events of students end up in daily rows, once.
     */
    public function test_aggregate_logs(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        set_config('buffersize', 0, 'logstore_standard');
        get_log_manager(true);
        $s = $this->getDataGenerator()->get_plugin_generator('local_pulseboard')->create_course_with_students(1);
        $page = $this->getDataGenerator()->create_module('page', ['course' => $s->course->id]);
        $student = $s->students[0];
        // Start the watermark after the setup entries.
        stats_aggregator::run();
        $this->setUser($student);
        for ($i = 0; $i < 3; $i++) {
            \mod_page\event\course_module_viewed::create(['context' => \context_module::instance($page->cmid),
                'objectid' => $page->id])->trigger();
        }
        $sink = $this->redirectEvents();
        $result = stats_aggregator::run();
        $sink->close();
        $this->assertGreaterThanOrEqual(3, $result['logrows']);
        $row = $DB->get_record('local_pulseboard_daily', ['courseid' => $s->course->id, 'userid' => $student->id]);
        $this->assertGreaterThanOrEqual(3, (int)$row->events);
        $this->assertGreaterThanOrEqual(3, (int)$row->views);
        $before = (int)$row->events;
        stats_aggregator::run();
        $this->assertSame($before, (int)$DB->get_field('local_pulseboard_daily', 'events', ['id' => $row->id]));
    }

    /**
     * Rubric criterion scores become mastery rows per Bloom level.
     */
    public function test_criterion_scores(): void {
        global $DB;
        $this->resetAfterTest();
        $s = $this->getDataGenerator()->get_plugin_generator('local_pulseboard')->create_course_with_students(1);
        $rows = mastery_service::from_criterion_scores((int)$s->course->id, 99, (int)$s->students[0]->id, [
            ['criterionid' => 1, 'score' => 3, 'maxscore' => 4, 'bloom' => 'evaluate'],
            ['criterionid' => 2, 'score' => 1, 'maxscore' => 4, 'bloom' => 'evaluate'],
            ['criterionid' => 3, 'score' => 2, 'maxscore' => 2, 'bloom' => 'apply'],
            ['criterionid' => 4, 'score' => 2, 'maxscore' => 2, 'bloom' => ''],
        ]);
        $this->assertSame(2, $rows);
        $this->assertEqualsWithDelta(0.5, (float)$DB->get_field(
            'local_pulseboard_mastery',
            'score',
            ['cmid' => 99, 'bloomlevel' => 'evaluate']
        ), 0.001);
        $summary = mastery_service::summary((int)$s->course->id, [(int)$s->students[0]->id]);
        $this->assertEqualsWithDelta(1.0, $summary['levels']['apply'], 0.001);
        $this->assertNull($summary['levels']['create']);
    }

    /**
     * A finished quiz attempt gives mastery for each tagged level.
     */
    public function test_quiz_mastery(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator()->get_plugin_generator('local_pulseboard');
        $s = $gen->create_course_with_students(1);
        $quiz = $gen->create_bloom_quiz($s->course);
        $quizgen = $this->getDataGenerator()->get_plugin_generator('mod_quiz');
        $this->setUser($s->students[0]);
        $attempt = $quizgen->create_attempt($quiz->id, $s->students[0]->id);
        $quizgen->submit_responses($attempt->id, [1 => 'True', 2 => 'False'], false, true);
        $this->assertSame(2, mastery_service::rebuild_course((int)$s->course->id));
        $scores = $DB->get_records_menu('local_pulseboard_mastery', ['userid' => $s->students[0]->id], '', 'bloomlevel, score');
        $this->assertEqualsWithDelta(1.0, (float)$scores['remember'], 0.001);
        $this->assertEqualsWithDelta(0.0, (float)$scores['apply'], 0.001);
    }

    /**
     * An idle student whose activity dropped and who missed a milestone scores high; the factors explain why.
     */
    public function test_risk_scores(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator()->get_plugin_generator('local_pulseboard');
        $s = $gen->create_course_with_students(3);
        [$active, $slowing, $idle] = $s->students;
        $courseid = (int)$s->course->id;
        $gen->add_activity($courseid, (int)$active->id, 1, 50);
        $gen->add_activity($courseid, (int)$active->id, 20, 40);
        $gen->add_activity($courseid, (int)$slowing->id, 2, 10);
        $gen->add_activity($courseid, (int)$slowing->id, 20, 40);
        $gen->add_activity($courseid, (int)$idle->id, 20, 30);
        $this->getDataGenerator()->create_module('assign', ['course' => $courseid, 'duedate' => time() - 2 * DAYSECS,
            'assignsubmission_onlinetext_enabled' => 1]);
        $now = time();
        foreach ([[$active, HOURSECS], [$slowing, 2 * DAYSECS], [$idle, 20 * DAYSECS]] as [$user, $ago]) {
            $DB->insert_record('user_lastaccess', (object)['userid' => $user->id, 'courseid' => $courseid,
                'timeaccess' => $now - $ago]);
        }

        $sink = $this->redirectEvents();
        $result = risk_scorer::compute_course($courseid, $now);
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof event\risk_computed);
        $sink->close();
        $this->assertSame(3, $result['students']);
        $this->assertCount(1, $events);

        $rows = $DB->get_records('local_pulseboard_risk', ['courseid' => $courseid], '', 'userid, score, band, factorsjson');
        // Active: only the missed assignment (25).
        $this->assertSame(25, (int)$rows[$active->id]->score);
        // Slowing down: 75 % drop of 25 points plus the missed assignment.
        $this->assertSame(44, (int)$rows[$slowing->id]->score);
        $this->assertSame('medium', $rows[$slowing->id]->band);
        // Idle: 20 days against a cohort median of 2 days gives all 35, no activity 25, missed assignment 25.
        $this->assertSame(85, (int)$rows[$idle->id]->score);
        $this->assertSame('high', $rows[$idle->id]->band);
        $this->assertSame([(int)$idle->id], array_map('intval', $result['newlyhigh']));
        $factors = json_decode($rows[$idle->id]->factorsjson, true);
        $this->assertSame(risk_scorer::FACTORS, array_keys($factors));
        foreach ($factors as $key => $f) {
            $this->assertNotSame('', dashboard::factor_detail($key, $f));
        }

        // A student who leaves is no longer scored.
        $plugin = enrol_get_plugin('manual');
        $instance = $DB->get_record('enrol', ['courseid' => $courseid, 'enrol' => 'manual']);
        $plugin->unenrol_user($instance, $idle->id);
        $second = risk_scorer::compute_course($courseid, $now);
        $this->assertSame([], $second['newlyhigh']);
        $this->assertFalse($DB->record_exists('local_pulseboard_risk', ['userid' => $idle->id]));
    }

    /**
     * Course totals: marks out of 20 for the first and the second assignment, whether empty marks
     * count, and the percentage that is expected.
     *
     * @return array[]
     */
    public static function course_total_provider(): array {
        return [
            'second mark still missing' => [[7.6, null], 1, 38, 5.5],
            'missing marks count as zero' => [[7.6, null], 0, 19, 10.3],
            'both marked' => [[7, 16], 1, 58, 0.6],
            'above the pass mark, second one missing' => [[15, null], 1, 75, 0.0],
            'nothing marked' => [[null, null], 1, null, 0.0],
        ];
    }

    /**
     * The course total is compared with the maximum of the work that was marked, as in the gradebook.
     *
     * @dataProvider course_total_provider
     * @param array $marks marks of the student
     * @param int $onlygraded whether the course leaves out empty marks
     * @param int|null $percent expected percentage
     * @param float $points expected points of the factor
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('course_total_provider')]
    public function test_course_total(array $marks, int $onlygraded, ?int $percent, float $points): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        $this->resetAfterTest();
        $s = $this->getDataGenerator()->get_plugin_generator('local_pulseboard')->create_course_with_students(1);
        $courseid = (int)$s->course->id;
        $userid = (int)$s->students[0]->id;
        $category = \grade_category::fetch_course_category($courseid);
        $category->aggregateonlygraded = $onlygraded;
        $category->update();
        foreach ($marks as $i => $mark) {
            $item = new \grade_item($this->getDataGenerator()->create_grade_item([
                'courseid' => $courseid,
                'itemname' => 'Sheet ' . ($i + 1),
                'grademax' => 20,
            ]), false);
            if ($mark !== null) {
                $item->update_final_grade($userid, $mark);
            }
        }
        grade_regrade_final_grades($courseid);
        risk_scorer::compute_course($courseid);
        $factors = json_decode($DB->get_field('local_pulseboard_risk', 'factorsjson', ['userid' => $userid]), true);
        $value = $factors['grades']['value'];
        $this->assertSame($percent, $value === null ? null : (int)$value);
        $this->assertEqualsWithDelta($points, $factors['grades']['points'], 0.05);
    }

    /**
     * Weights are scaled to 100.
     */
    public function test_weights(): void {
        $this->resetAfterTest();
        foreach (['recency' => 7, 'engagement' => 5, 'milestones' => 5, 'grades' => 3] as $k => $v) {
            set_config('weight' . $k, $v, 'local_pulseboard');
        }
        $this->assertEqualsWithDelta(35.0, risk_scorer::weights()['recency'], 0.001);
        $this->assertSame('medium', risk_scorer::band(40));
    }
}
