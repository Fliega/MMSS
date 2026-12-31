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
 * Commits a staged blueprint into the live course.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge;

use local_courseforge\builders\activity_builder;
use local_courseforge\builders\question_builder;
use local_courseforge\builders\section_builder;
use local_courseforge\event\blueprint_forged;

/**
 * Forges a blueprint: creates sections, activities, rubrics and questions in one database
 * transaction. If any item fails, nothing is committed. Large blueprints run as an ad hoc task.
 *
 * @package    local_courseforge
 */
final class forge_service {
    /**
     * Forge now, or queue when the blueprint is large.
     *
     * @param \stdClass $record
     * @param int $userid
     * @return array{queued: bool, summary: array|null}
     */
    public static function forge(\stdClass $record, int $userid): array {
        return self::exclusive((int)$record->id, $userid, function () use ($record, $userid) {
            $record = blueprint_manager::get((int)$record->id);
            blueprint_manager::require_editable($record);
            return self::forge_or_queue($record, $userid);
        });
    }

    /**
     * Forge a queued blueprint. Rights and allowance may have changed since it was queued.
     *
     * @param int $blueprintid
     * @param int $userid User who queued it.
     * @return array|null Summary of created items, null when the blueprint is no longer queued.
     */
    public static function forge_queued(int $blueprintid, int $userid): ?array {
        return self::exclusive($blueprintid, $userid, function () use ($blueprintid, $userid) {
            $record = blueprint_manager::get($blueprintid);
            if ($record->status !== 'queued') {
                return null;
            }
            if (!get_config('local_courseforge', 'enabled')) {
                throw new \moodle_exception('error:disabled', 'local_courseforge');
            }
            self::require_allowed($record, $userid);
            return self::run($record, $userid);
        });
    }

    /**
     * Run a callback while nobody else forges this blueprint and the user forges nothing else.
     *
     * @param int $blueprintid
     * @param int $userid
     * @param callable $callback
     * @return array|null
     */
    private static function exclusive(int $blueprintid, int $userid, callable $callback): ?array {
        return local\mutex::run('forgeuser' . $userid, 10, fn() => local\mutex::run('forge' . $blueprintid, 10, $callback));
    }

    /**
     * Capabilities a user needs in the course to create the items of a document by hand, and to forge.
     *
     * @param array $document
     * @return string[]
     */
    public static function required_capabilities(array $document): array {
        $capabilities = ['local/courseforge:forge', 'moodle/course:update'];
        foreach ($document['sections'] ?? [] as $section) {
            foreach ($section['activities'] ?? [] as $activity) {
                $capabilities[] = 'moodle/course:manageactivities';
                if (!in_array($activity['type'] ?? '', schema_validator::ACTIVITYTYPES, true)) {
                    // Rejected by the validator before anything is created.
                    continue;
                }
                $capabilities[] = 'mod/' . $activity['type'] . ':addinstance';
                if (!empty($activity['rubric']['criteria'])) {
                    $capabilities[] = 'moodle/grade:managegradingforms';
                }
            }
            if (!empty($section['questions'])) {
                $capabilities[] = 'moodle/question:add';
                $capabilities[] = 'moodle/question:managecategory';
            }
        }
        return array_values(array_unique($capabilities));
    }

    /**
     * Throw unless the user may create every item and has enough of the daily item allowance left.
     *
     * @param \stdClass $record
     * @param int $userid
     * @return int Number of items.
     */
    private static function require_allowed(\stdClass $record, int $userid): int {
        $document = blueprint_manager::document($record);
        if (!$document) {
            throw new \moodle_exception('error:notgenerated', 'local_courseforge');
        }
        $context = \context_course::instance($record->courseid);
        foreach (self::required_capabilities($document) as $capability) {
            require_capability($capability, $context, $userid);
        }
        $counts = schema_validator::count_items($document);
        budget_manager::assert_item_allowance($userid, $context, $counts['total']);
        return $counts['total'];
    }

    /**
     * Forge now, or queue when the blueprint is large. The caller holds the lock.
     *
     * @param \stdClass $record
     * @param int $userid
     * @return array{queued: bool, summary: array|null}
     */
    private static function forge_or_queue(\stdClass $record, int $userid): array {
        global $DB;
        $items = self::require_allowed($record, $userid);
        $threshold = (int)get_config('local_courseforge', 'asyncthreshold');
        if ($threshold > 0 && $items > $threshold) {
            $task = new task\forge_blueprint_task();
            $task->set_custom_data(['blueprintid' => $record->id]);
            $task->set_userid($userid);
            \core\task\manager::queue_adhoc_task($task, true);
            $DB->update_record('local_courseforge_blueprints', (object)['id' => $record->id, 'status' => 'queued',
                'timemodified' => time()]);
            return ['queued' => true, 'summary' => null];
        }
        return ['queued' => false, 'summary' => self::run($record, $userid)];
    }

    /**
     * Create all items. Throws on failure after rolling back. The caller holds the lock.
     *
     * @param \stdClass $record
     * @param int $userid User recorded as the forger.
     * @return array Summary of created items.
     */
    private static function run(\stdClass $record, int $userid): array {
        global $DB;
        $document = schema_validator::validate_blueprint(blueprint_manager::document($record) ?? []);
        $course = get_course($record->courseid);
        $context = \context_course::instance($course->id);
        $summary = ['sections' => [], 'activities' => [], 'assigncmids' => [], 'categoryids' => [],
            'questions' => 0, 'bloom' => [], 'bankcontextid' => 0];

        $transaction = $DB->start_delegated_transaction();
        try {
            $bankcontext = null;
            foreach ($document['sections'] as $sectiondata) {
                $section = section_builder::create($course, $sectiondata['title'], $sectiondata['summary']);
                $summary['sections'][] = ['id' => (int)$section->id, 'number' => (int)$section->section,
                    'name' => $sectiondata['title']];
                foreach ($sectiondata['activities'] as $activity) {
                    $info = activity_builder::create($course, (int)$section->section, $activity);
                    $summary['activities'][] = ['cmid' => (int)$info->coursemodule, 'type' => $activity['type'],
                        'name' => $activity['name']];
                    if ($activity['type'] === 'assign') {
                        $summary['assigncmids'][] = (int)$info->coursemodule;
                        foreach ($activity['rubric']['criteria'] ?? [] as $criterion) {
                            $summary['bloom'][$criterion['bloom']] = ($summary['bloom'][$criterion['bloom']] ?? 0) + 1;
                        }
                    }
                }
                if ($sectiondata['questions']) {
                    $bankcontext ??= question_builder::bank_context($course);
                    $category = question_builder::create_category(
                        $bankcontext,
                        get_string('categoryname', 'local_courseforge', $sectiondata['title']),
                        $sectiondata['summary']
                    );
                    $summary['categoryids'][] = (int)$category->id;
                    foreach ($sectiondata['questions'] as $question) {
                        question_builder::create($category, $question);
                        $summary['questions']++;
                        $summary['bloom'][$question['bloom']] = ($summary['bloom'][$question['bloom']] ?? 0) + 1;
                    }
                }
            }
            $summary['bankcontextid'] = $bankcontext ? (int)$bankcontext->id : 0;
            $DB->update_record('local_courseforge_blueprints', (object)[
                'id' => $record->id,
                'status' => 'forged',
                'forgedsummary' => json_encode($summary),
                'timeforged' => time(),
                'timemodified' => time(),
            ]);
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            if (!$transaction->is_disposed()) {
                $transaction->rollback($e);
            }
            throw $e;
        }
        rebuild_course_cache($course->id, true);

        $items = count($summary['sections']) + count($summary['activities']) + $summary['questions'];
        budget_manager::record_usage($userid, $context, 'local_courseforge', 'forge', [], [
            'blueprintid' => $record->id, 'itemcount' => $items]);
        blueprint_forged::fire($context, $record->id, [
            'sections' => count($summary['sections']),
            'activities' => count($summary['activities']),
            'questions' => $summary['questions'],
            'assigncmids' => $summary['assigncmids'],
            'categoryids' => $summary['categoryids'],
            'bloom' => $summary['bloom'],
        ], $userid !== local\actor::id() ? $userid : null);
        return $summary;
    }

    /**
     * Links to the forged items, including links into the other suite plugins.
     *
     * @param \stdClass $record
     * @return array Template context.
     */
    public static function export_summary(\stdClass $record): array {
        $summary = json_decode((string)$record->forgedsummary, true) ?: [];
        $context = \context_course::instance($record->courseid);
        $gradeflow = suite::is_available('gradeflow');
        $gradeflowlinks = $gradeflow && suite::can_open('gradeflow', $context);
        $activities = [];
        foreach ($summary['activities'] ?? [] as $a) {
            $activities[] = [
                'name' => $a['name'],
                'type' => get_string('pluginname', 'mod_' . $a['type']),
                'url' => (new \moodle_url('/mod/' . $a['type'] . '/view.php', ['id' => $a['cmid']]))->out(false),
                'gradeflowurl' => ($gradeflowlinks && $a['type'] === 'assign')
                    ? (new \moodle_url('/local/gradeflow/grade.php', ['cmid' => $a['cmid']]))->out(false) : null,
            ];
        }
        $bloom = [];
        foreach (bloom::LEVELS as $level) {
            if (!empty($summary['bloom'][$level])) {
                $bloom[] = ['level' => get_string('bloom_' . $level, 'local_courseforge'), 'count' => $summary['bloom'][$level]];
            }
        }
        $pulseboard = suite::is_available('pulseboard');
        $pulse = $pulseboard && suite::can_open('pulseboard', $context) ? suite::entry_url('pulseboard', $context) : null;
        $bankurl = null;
        if (!empty($summary['bankcontextid'])) {
            $bankurl = new \moodle_url('/question/edit.php', ['courseid' => $record->courseid]);
            $bankcontext = \context::instance_by_id($summary['bankcontextid'], IGNORE_MISSING);
            if ($bankcontext && $bankcontext->contextlevel == CONTEXT_MODULE) {
                $bankurl = new \moodle_url('/question/edit.php', ['cmid' => $bankcontext->instanceid]);
            }
        }
        return [
            'sections' => count($summary['sections'] ?? []),
            'questions' => (int)($summary['questions'] ?? 0),
            'activities' => $activities,
            'hasactivities' => !empty($activities),
            'bloom' => $bloom,
            'hasbloom' => !empty($bloom),
            'courseurl' => (new \moodle_url('/course/view.php', ['id' => $record->courseid]))->out(false),
            'bankurl' => $bankurl ? $bankurl->out(false) : null,
            'pulseboardurl' => $pulse ? $pulse->out(false) : null,
            'gradeflowavailable' => $gradeflow,
            'pulseboardavailable' => $pulseboard,
        ];
    }
}
