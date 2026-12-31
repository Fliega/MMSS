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
 * Data of the PulseBoard dashboards.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_pulseboard;

/**
 * Builds the template data of the course, category and site dashboards.
 *
 * Course dashboards show individual students only to users with local/pulseboard:viewwatchlist,
 * and real names only with local/pulseboard:viewidentities; everyone else sees pseudonyms.
 * Category and site dashboards never show individuals and hide courses with fewer students than
 * the k-anonymity threshold.
 *
 * @package    local_pulseboard
 */
final class dashboard {
    /**
     * Stable pseudonym of a student within one course.
     *
     * @param int $courseid
     * @param int $userid
     * @return string
     */
    public static function pseudonym(int $courseid, int $userid): string {
        global $CFG;
        $hash = strtoupper(substr(hash('sha256', $CFG->siteidentifier . '/' . $courseid . '/' . $userid), 0, 5));
        return get_string('pseudonym', 'local_pulseboard', $hash);
    }

    /**
     * Number the page and the nudge service use for a student. Users who only see pseudonyms get a
     * number that does not lead back to the account.
     *
     * @param int $courseid
     * @param int $userid
     * @param bool $identities Whether the current user may see names.
     * @return int
     */
    public static function student_ref(int $courseid, int $userid, bool $identities): int {
        global $CFG;
        if ($identities) {
            return $userid;
        }
        // 48 bits, so the number is exact in JavaScript as well.
        return (int)hexdec(substr(hash_hmac('sha256', $courseid . '/' . $userid, $CFG->siteidentifier), 0, 12));
    }

    /**
     * Course figures shared by the dashboard, the digest and the board pack. Cached.
     *
     * @param int $courseid
     * @return array
     */
    public static function course_figures(int $courseid): array {
        $cache = \cache::make('local_pulseboard', 'course_heatmaps');
        $cached = $cache->get($courseid);
        if ($cached !== false) {
            return $cached;
        }
        $figures = self::build_figures($courseid, risk_scorer::students(\context_course::instance($courseid)));
        $cache->set($courseid, $figures);
        return $figures;
    }

    /**
     * Course figures for one viewer. The cached figures cover the whole course, so a user limited to
     * some groups gets figures of those only. Without the right to see grades, the bands leave the grades factor out.
     *
     * @param int $courseid
     * @param int|null $userid Viewer, the current user by default.
     * @return array
     */
    public static function visible_figures(int $courseid, ?int $userid = null): array {
        $context = \context_course::instance($courseid);
        $userids = risk_scorer::visible_students($context, $userid);
        $figures = count($userids) === count(risk_scorer::students($context))
            ? self::course_figures($courseid) : self::build_figures($courseid, $userids);
        if (!has_capability('moodle/grade:viewall', $context, $userid)) {
            $bands = array_count_values(array_column(self::risk_rows($courseid, $userids, false), 'band'));
            $figures['high'] = $bands['high'] ?? 0;
            $figures['medium'] = $bands['medium'] ?? 0;
        }
        return $figures;
    }

    /**
     * Figures of a set of students of a course.
     *
     * @param int $courseid
     * @param int[] $userids
     * @return array
     */
    private static function build_figures(int $courseid, array $userids): array {
        global $DB;
        $active = 0;
        $bands = [];
        if ($userids) {
            [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
            $params += ['courseid' => $courseid, 'since' => time() - 7 * DAYSECS];
            $active = (int)$DB->count_records_sql("SELECT COUNT(DISTINCT userid) FROM {local_pulseboard_daily}
                                                    WHERE courseid = :courseid AND daystart >= :since AND userid $insql", $params);
            unset($params['since']);
            $bands = $DB->get_records_sql_menu("SELECT band, COUNT(1) FROM {local_pulseboard_risk}
                                                 WHERE courseid = :courseid AND userid $insql
                                              GROUP BY band", $params);
        }
        $mastery = mastery_service::summary($courseid, $userids);
        $known = array_filter($mastery['levels'], fn($v) => $v !== null);
        return [
            'students' => count($userids),
            'active7' => $active,
            'high' => (int)($bands['high'] ?? 0),
            'medium' => (int)($bands['medium'] ?? 0),
            'mastery' => $known ? array_sum($known) / count($known) : null,
            'levels' => $mastery['levels'],
            'perstudent' => $mastery['students'],
        ];
    }

    /**
     * Students in the medium and high band, highest score first. Without the right to see grades,
     * the grades factor is left out of the score, the band and the explanation.
     *
     * @param int $courseid
     * @param int[] $userids Students to include.
     * @param bool $withgrades
     * @return \stdClass[] Risk rows with a decoded factors property.
     */
    private static function risk_rows(int $courseid, array $userids, bool $withgrades): array {
        global $DB;
        $allowed = array_flip($userids);
        $rows = [];
        $records = $DB->get_records_select('local_pulseboard_risk', "courseid = ? AND band <> 'low'", [$courseid]);
        foreach ($records as $r) {
            if (!isset($allowed[(int)$r->userid])) {
                continue;
            }
            $r->factors = json_decode($r->factorsjson, true) ?: [];
            if (!$withgrades) {
                unset($r->factors['grades']);
                $r->score = max(0, min(100, (int)round(round(array_sum(array_column($r->factors, 'points')), 5))));
                $r->band = risk_scorer::band($r->score);
                if ($r->band === 'low') {
                    continue;
                }
            }
            $rows[] = $r;
        }
        usort($rows, fn($a, $b) => [(int)$b->score, (int)$a->userid] <=> [(int)$a->score, (int)$b->userid]);
        return $rows;
    }

    /**
     * Those of some students whom a viewer sees in the high band: only students of the own groups in a course
     * with separate groups, and without the grades factor for a viewer who may not see grades.
     *
     * @param \context_course $context
     * @param int[] $userids Students to check.
     * @param int $viewerid
     * @return int[]
     */
    public static function visible_high_students(\context_course $context, array $userids, int $viewerid): array {
        $visible = array_intersect(risk_scorer::visible_students($context, $viewerid), $userids);
        if (!$visible) {
            return [];
        }
        $withgrades = has_capability('moodle/grade:viewall', $context, $viewerid);
        $rows = self::risk_rows((int)$context->instanceid, $visible, $withgrades);
        return array_values(array_map(fn($r) => (int)$r->userid, array_filter($rows, fn($r) => $r->band === 'high')));
    }

    /**
     * Format a share as a whole percentage, or a dash.
     *
     * @param float|null $value 0 to 1.
     * @return string
     */
    public static function pct(?float $value): string {
        return $value === null ? '–' : (string)round(round($value * 100, 5)) . ' %';
    }

    /**
     * Share of students per mastery band for one Bloom level.
     *
     * @param array $perstudent userid => level => score
     * @param string $level
     * @return array Template rows, highest band first.
     */
    public static function bands(array $perstudent, string $level): array {
        $limits = ['exemplary' => 0.85, 'proficient' => 0.7, 'developing' => 0.5, 'atrisk' => 0.0];
        $counts = array_fill_keys(array_keys($limits), 0);
        foreach ($perstudent as $scores) {
            if (!isset($scores[$level])) {
                continue;
            }
            foreach ($limits as $band => $min) {
                if ($scores[$level] >= $min) {
                    $counts[$band]++;
                    break;
                }
            }
        }
        $total = array_sum($counts);
        $rows = [];
        foreach ($counts as $band => $count) {
            $rows[] = ['band' => $band, 'label' => get_string('mastery_' . $band, 'local_pulseboard'), 'count' => $count,
                'width' => $total ? (int)round($count / $total * 100) : 0, 'show' => $count > 0];
        }
        return $rows;
    }

    /**
     * Course dashboard.
     *
     * @param \stdClass $course
     * @return array
     */
    public static function course(\stdClass $course): array {
        global $DB, $OUTPUT;
        $context = \context_course::instance($course->id);
        $userids = risk_scorer::visible_students($context);
        $withgrades = has_capability('moodle/grade:viewall', $context);
        $figures = self::visible_figures((int)$course->id);
        $risks = self::risk_rows((int)$course->id, $userids, $withgrades);
        $levels = [];
        $weakest = null;
        foreach (bloom::LEVELS as $level) {
            $value = $figures['levels'][$level];
            $levels[] = ['level' => $level, 'label' => get_string('bloom_' . $level, 'local_pulseboard'),
                'value' => self::pct($value), 'width' => $value === null ? 0 : (int)round($value * 100),
                'hasdata' => $value !== null, 'low' => $value !== null && $value < 0.5,
                'bands' => self::bands($figures['perstudent'], $level)];
            if ($value !== null && ($weakest === null || $value < $figures['levels'][$weakest])) {
                $weakest = $level;
            }
        }

        $data = [
            'courseid' => $course->id,
            'contextid' => $context->id,
            'kpis' => [
                ['label' => get_string('kpi_students', 'local_pulseboard'), 'value' => $figures['students']],
                ['label' => get_string('kpi_active7', 'local_pulseboard'), 'value' => $figures['active7'],
                    'hint' => $figures['students'] ? self::pct($figures['active7'] / $figures['students']) : ''],
                ['label' => get_string('kpi_high', 'local_pulseboard'), 'value' => $figures['high'],
                    'alert' => $figures['high'] > 0],
                ['label' => get_string('kpi_mastery', 'local_pulseboard'), 'value' => self::pct($figures['mastery'])],
            ],
            'levels' => $levels,
            'hasmastery' => $figures['mastery'] !== null,
            'canwatch' => has_capability('local/pulseboard:viewwatchlist', $context),
            'cannudge' => has_capability('local/pulseboard:intervene', $context),
            'candigest' => has_capability('local/pulseboard:receivedigest', $context),
            'digestoptions' => digest_service::options($context),
            'lastcomputed' => null,
        ];
        $last = $DB->get_field_sql('SELECT MAX(timecomputed) FROM {local_pulseboard_risk} WHERE courseid = ?', [$course->id]);
        if ($last) {
            $data['lastcomputed'] = userdate($last, get_string('strftimedatetimeshort', 'core_langconfig'));
        }

        // Suite: the weakest level links to CourseForge, ungraded work to GradeFlow.
        if ($weakest && suite::is_available('courseforge') && has_capability('local/courseforge:use', $context)) {
            $data['courseforge'] = ['url' => suite::entry_url('courseforge', $context)->out(false),
                'level' => get_string('bloom_' . $weakest, 'local_pulseboard')];
        }
        if (suite::is_available('gradeflow') && has_capability('local/gradeflow:grade', $context)) {
            $data['gradeflow'] = ['url' => suite::entry_url('gradeflow', $context)->out(false)];
        }

        if ($data['canwatch']) {
            // Mastery of a single student is built from marks, so it needs the right to see grades.
            $mastery = $withgrades ? array_intersect_key($figures['perstudent'], array_flip($userids)) : [];
            $data += self::watchlist($course, $context, $risks, $mastery);
        }
        return $data;
    }

    /**
     * Watchlist and heatmap rows.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @param \stdClass[] $risks Rows of risk_rows().
     * @param array $mastery userid => level => score
     * @return array
     */
    private static function watchlist(\stdClass $course, \context_course $context, array $risks, array $mastery): array {
        global $DB;
        $limit = (int)(get_config('local_pulseboard', 'watchlistsize') ?: 25);
        $identities = has_capability('local/pulseboard:viewidentities', $context);
        $rows = array_slice($risks, 0, $limit);
        $total = count($risks);
        $names = [];
        if ($identities && $rows) {
            $names = $DB->get_records_list(
                'user',
                'id',
                array_column($rows, 'userid'),
                '',
                'id, ' . implode(', ', \core_user\fields::get_name_fields())
            );
        }
        $watch = [];
        foreach ($rows as $r) {
            $explain = [];
            foreach (risk_scorer::FACTORS as $key) {
                $f = $r->factors[$key] ?? null;
                if (!$f) {
                    continue;
                }
                $explain[] = ['label' => get_string('factor_' . $key, 'local_pulseboard'),
                    'points' => format_float($f['points'], 1),
                    'detail' => self::factor_detail($key, $f), 'major' => $f['points'] >= 10];
            }
            $watch[] = [
                'userid' => (int)$r->userid,
                'ref' => self::student_ref((int)$course->id, (int)$r->userid, $identities),
                'name' => $identities && isset($names[$r->userid]) ? fullname($names[$r->userid])
                    : self::pseudonym((int)$course->id, (int)$r->userid),
                'score' => (int)$r->score,
                'band' => $r->band,
                'bandlabel' => get_string('band_' . $r->band, 'local_pulseboard'),
                'high' => $r->band === 'high',
                'factors' => $explain,
            ];
        }

        $heatmap = [];
        foreach (array_slice($mastery, 0, $limit, true) as $userid => $bylevel) {
            $cells = [];
            foreach (bloom::LEVELS as $level) {
                $v = $bylevel[$level] ?? null;
                $cells[] = ['value' => self::pct($v), 'heat' => $v === null ? 'none' : (string)min(4, (int)floor($v * 5))];
            }
            $heatmap[] = ['name' => $identities ? '' : self::pseudonym((int)$course->id, (int)$userid), 'userid' => $userid,
                'cells' => $cells];
        }
        if ($identities && $heatmap) {
            $users = $DB->get_records_list(
                'user',
                'id',
                array_column($heatmap, 'userid'),
                '',
                'id, ' . implode(', ', \core_user\fields::get_name_fields())
            );
            foreach ($heatmap as &$h) {
                $h['name'] = isset($users[$h['userid']]) ? fullname($users[$h['userid']]) : self::pseudonym(
                    (int)$course->id,
                    (int)$h['userid']
                );
            }
            unset($h);
        }
        return [
            'watchlist' => $watch,
            'haswatchlist' => !empty($watch),
            'watchmore' => max(0, $total - count($watch)),
            'heatmap' => $heatmap,
            'hasheatmap' => !empty($heatmap),
            'bloomheaders' => array_map(fn($l) => ['label' => get_string('bloom_' . $l, 'local_pulseboard')], bloom::LEVELS),
            'pseudonymised' => !$identities,
        ];
    }

    /**
     * Human text of a risk factor.
     *
     * @param string $key
     * @param array $f
     * @return string
     */
    public static function factor_detail(string $key, array $f): string {
        switch ($key) {
            case 'recency':
                return $f['value'] === null ? get_string('factor_recency_never', 'local_pulseboard')
                    : get_string(
                        'factor_recency_detail',
                        'local_pulseboard',
                        ['days' => (int)$f['value'], 'median' => format_float((float)($f['median'] ?? 0), 0)]
                    );
            case 'engagement':
                return $f['value'] === null
                    ? get_string('factor_engagement_none', 'local_pulseboard', (int)($f['recent'] ?? 0))
                    : get_string(
                        'factor_engagement_detail',
                        'local_pulseboard',
                        ['delta' => ($f['value'] > 0 ? '+' : '') . (int)$f['value'], 'recent' => (int)$f['recent'],
                        'prior' => (int)$f['prior']]
                    );
            case 'milestones':
                return get_string(
                    'factor_milestones_detail',
                    'local_pulseboard',
                    ['missing' => (int)$f['value'], 'due' => (int)($f['due'] ?? 0)]
                );
            case 'grades':
                return $f['value'] === null ? get_string('factor_grades_none', 'local_pulseboard')
                    : get_string('factor_grades_detail', 'local_pulseboard', (int)$f['value']);
        }
        return '';
    }

    /**
     * Roll-up of the courses below a category, or of the whole site.
     *
     * @param int $categoryid 0 for the site.
     * @return array{courses: array, totals: array, hidden: int, levels: array}
     */
    public static function rollup(int $categoryid): array {
        global $DB;
        $cache = \cache::make('local_pulseboard', 'department_rollups');
        // The names of courses can differ between languages.
        $key = $categoryid . '_' . current_language();
        $cached = $cache->get($key);
        if ($cached !== false) {
            return $cached;
        }
        $k = (int)(get_config('local_pulseboard', 'kanonymity') ?: 5);
        $limit = (int)(get_config('local_pulseboard', 'rollupcourses') ?: 200);
        if ($categoryid) {
            $path = $DB->get_field('course_categories', 'path', ['id' => $categoryid]);
            $courses = $DB->get_records_sql("SELECT c.id, c.fullname, c.shortname
                                               FROM {course} c
                                               JOIN {course_categories} cc ON cc.id = c.category
                                              WHERE (cc.id = :id OR " . $DB->sql_like('cc.path', ':path') . ") AND c.visible = 1
                                           ORDER BY c.sortorder", ['id' => $categoryid, 'path' => $path . '/%'], 0, $limit);
        } else {
            $courses = $DB->get_records_select(
                'course',
                'id <> ? AND visible = 1',
                [SITEID],
                'sortorder',
                'id, fullname, shortname',
                0,
                $limit
            );
        }
        $rows = [];
        $totals = ['students' => 0, 'active7' => 0, 'high' => 0, 'medium' => 0];
        $levelvalues = [];
        $hidden = 0;
        foreach ($courses as $c) {
            $f = self::course_figures((int)$c->id);
            if ($f['students'] < $k) {
                $hidden++;
                continue;
            }
            foreach (array_keys($totals) as $key) {
                $totals[$key] += $f[$key];
            }
            foreach ($f['levels'] as $level => $v) {
                if ($v !== null) {
                    $levelvalues[$level][] = $v;
                }
            }
            $rows[] = [
                'courseid' => (int)$c->id,
                'name' => format_string($c->fullname, true, ['context' => \context_course::instance($c->id),
                    'escape' => false]),
                'students' => $f['students'],
                'active7' => $f['active7'],
                'activepct' => self::pct($f['students'] ? $f['active7'] / $f['students'] : null),
                'high' => $f['high'],
                'highpct' => self::pct($f['students'] ? $f['high'] / $f['students'] : null),
                'mastery' => self::pct($f['mastery']),
                'sortkey' => $f['students'] ? $f['high'] / $f['students'] : 0,
            ];
        }
        usort($rows, fn($a, $b) => $b['sortkey'] <=> $a['sortkey']);
        $levels = [];
        foreach (bloom::LEVELS as $level) {
            $levels[$level] = isset($levelvalues[$level]) ? array_sum($levelvalues[$level]) / count($levelvalues[$level]) : null;
        }
        $result = ['courses' => $rows, 'totals' => $totals, 'hidden' => $hidden, 'levels' => $levels, 'k' => $k];
        $cache->set($key, $result);
        return $result;
    }

    /**
     * Category or site dashboard.
     *
     * @param int $categoryid 0 for the site.
     * @return array
     */
    public static function category(int $categoryid): array {
        $context = $categoryid ? \context_coursecat::instance($categoryid) : \context_system::instance();
        $r = self::rollup($categoryid);
        $levels = [];
        foreach (bloom::LEVELS as $level) {
            $v = $r['levels'][$level];
            $levels[] = ['label' => get_string('bloom_' . $level, 'local_pulseboard'), 'value' => self::pct($v),
                'width' => $v === null ? 0 : (int)round($v * 100), 'hasdata' => $v !== null, 'low' => $v !== null && $v < 0.5];
        }
        $t = $r['totals'];
        return [
            'categoryid' => $categoryid,
            'contextid' => $context->id,
            'kpis' => [
                ['label' => get_string('kpi_courses', 'local_pulseboard'), 'value' => count($r['courses'])],
                ['label' => get_string('kpi_students', 'local_pulseboard'), 'value' => $t['students']],
                ['label' => get_string('kpi_active7', 'local_pulseboard'), 'value' => $t['active7'],
                    'hint' => $t['students'] ? self::pct($t['active7'] / $t['students']) : ''],
                ['label' => get_string('kpi_high', 'local_pulseboard'), 'value' => $t['high'], 'alert' => $t['high'] > 0],
            ],
            'courses' => array_map(fn($c) => $c + ['url' => (new \moodle_url(
                '/local/pulseboard/index.php',
                ['courseid' => $c['courseid']]
            ))->out(false)], $r['courses']),
            'hascourses' => !empty($r['courses']),
            'hidden' => $r['hidden'],
            'k' => $r['k'],
            'levels' => $levels,
            'canexport' => has_capability('local/pulseboard:export', $context),
            'pdfurl' => (new \moodle_url('/local/pulseboard/export.php', ['categoryid' => $categoryid, 'format' => 'pdf']))
                ->out(false),
            'csvurl' => (new \moodle_url('/local/pulseboard/export.php', ['categoryid' => $categoryid, 'format' => 'csv']))
                ->out(false),
            'digestoptions' => digest_service::options($context),
            'candigest' => digest_service::can_subscribe($context),
        ];
    }
}
