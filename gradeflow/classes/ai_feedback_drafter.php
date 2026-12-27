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
 * Drafts student feedback from rubric selections with the Moodle AI subsystem.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_gradeflow;

use core_ai\aiactions\generate_text;
use core_ai\manager;
use local_gradeflow\event\feedback_drafted;

/**
 * Turns the grader's own judgement (selected rubric levels, notes, chosen snippets) into a draft
 * the grader edits before saving. The prompt never contains the student's name, e-mail or id:
 * the learner is always "the student", whether or not blind marking is on.
 *
 * When CourseForge is installed, the call goes through its orchestrator and shares its role
 * allowances, redaction and audit ledger. Otherwise GradeFlow calls the AI subsystem itself with
 * an hourly per-user limit.
 *
 * @package    local_gradeflow
 */
final class ai_feedback_drafter {
    /** @var int Seconds one draft may take. The AI subsystem has no limit of its own. */
    public const TIMELIMIT = 300;

    /**
     * Whether drafting can be offered.
     *
     * @param \context $context
     * @return bool
     */
    public static function is_available(\context $context): bool {
        if (!get_config('local_gradeflow', 'aienabled') || !has_capability('local/gradeflow:useai', $context)) {
            return false;
        }
        if (!class_exists(manager::class) || !class_exists(generate_text::class)) {
            return false;
        }
        return \core\di::get(manager::class)->is_action_available(generate_text::class);
    }

    /**
     * Build the prompt.
     *
     * @param array $criteria Rubric state with selections (from assignment::rubric_state plus chosen level ids).
     * @param array $levels criterionid => levelid
     * @param string $notes Grader notes.
     * @param string[] $snippets Chosen comment bank snippets.
     * @param string $tone warm, neutral or concise
     * @param \stdClass $student Used only to strip the name if a grader typed it.
     * @return string
     */
    public static function build_prompt(
        array $criteria,
        array $levels,
        string $notes,
        array $snippets,
        string $tone,
        \stdClass $student
    ): string {
        $task = [
            'Write feedback to a student on an assignment, addressed as "you". Use only the evidence below; do not add '
                . 'criteria, grades or facts that are not listed. Start with strengths, then the most important '
                . 'improvements as concrete next steps. No greeting, no sign-off, plain text, at most 180 words.',
            'Tone: ' . ['warm' => 'warm and encouraging', 'neutral' => 'neutral and factual',
                'concise' => 'short and direct'][$tone] . '.',
        ];
        $lines = [];
        foreach ($criteria as $c) {
            $chosen = null;
            foreach ($c['levels'] as $l) {
                if ((int)($levels[$c['id']] ?? 0) === $l['id']) {
                    $chosen = $l;
                }
            }
            if ($chosen) {
                $lines[] = sprintf(
                    'Criterion: %s. Achieved level: %s (%s of %s points).',
                    trim(html_to_text($c['description'], 0, false)),
                    trim(html_to_text($chosen['definition'], 0, false)),
                    format_float($chosen['score'], 1),
                    format_float($c['maxscore'], 1)
                );
            }
        }
        foreach ($snippets as $s) {
            $lines[] = 'Grader comment: ' . trim($s);
        }
        if (trim($notes) !== '') {
            $lines[] = 'Grader notes: ' . trim($notes);
        }
        $evidence = fix_utf8(implode("\n", $lines));
        // Graders sometimes type the name into notes; remove it.
        foreach ([fullname($student), $student->firstname, $student->lastname, $student->email] as $identity) {
            $identity = trim((string)$identity);
            if (\core_text::strlen($identity) > 1) {
                // Whole words only, with an "s" behind: "Ann" must not change "planning". Scripts without spaces have no words.
                $flags = \core_text::strlen($identity) > 2 ? 'iu' : 'u';
                $pattern = preg_quote($identity, '~');
                if (preg_match('~^[\p{Latin}\p{Greek}\p{Cyrillic}]~u', $identity)) {
                    $pattern = '(?<![\p{L}\p{N}])' . $pattern . '(?=s?(?![\p{L}\p{N}]))';
                }
                $evidence = preg_replace('~' . $pattern . '~' . $flags, 'the student', $evidence) ?? $evidence;
            }
        }
        return implode("\n", $task) . "\n" . $evidence;
    }

    /**
     * Generate a draft.
     *
     * @param assignment $assignment
     * @param int $userid Student.
     * @param array $levels criterionid => levelid
     * @param string $notes
     * @param string[] $snippets
     * @return string Draft text.
     */
    public static function draft(assignment $assignment, int $userid, array $levels, string $notes, array $snippets): string {
        global $USER;
        $assignment->require_grader();
        require_capability('local/gradeflow:useai', $assignment->context);
        if (!get_config('local_gradeflow', 'aienabled')) {
            throw new \moodle_exception('error:aidisabled', 'local_gradeflow');
        }
        $student = \core_user::get_user($userid, '*', MUST_EXIST);
        $rubric = $assignment->rubric();
        $criteria = $rubric ? $assignment->rubric_state($rubric, 0) : [];
        $tone = prefs::get((int)$USER->id)['aitone'];
        $prompt = self::build_prompt($criteria, $levels, $notes, $snippets, $tone, $student);

        if (suite::is_available('courseforge') && class_exists('\local_courseforge\ai_orchestrator')) {
            $result = \local_courseforge\ai_orchestrator::generate(
                $assignment->context,
                (int)$USER->id,
                $prompt,
                '',
                ['component' => 'local_gradeflow', 'action' => 'feedback']
            );
            $text = $result['text'];
        } else {
            self::check_rate_limit((int)$USER->id);
            if (!manager::get_user_policy_status((int)$USER->id)) {
                throw new \moodle_exception('error:policy', 'local_gradeflow');
            }
            $action = new generate_text(contextid: (int)$assignment->context->id, userid: (int)$USER->id, prompttext: $prompt);
            $response = null;
            $error = get_string('serverconnection', 'error');
            $client = \core\di::get(\core\http_client::class);
            $options = ['timeout' => self::TIMELIMIT, 'connect_timeout' => 10] + $client->getConfig();
            \core\di::set(\core\http_client::class, new \core\http_client($options));
            \core_php_time_limit::raise(self::TIMELIMIT + 60);
            try {
                $response = \core\di::get(manager::class)->process_action($action);
                $error = (string)$response->get_errormessage();
            } catch (\Throwable $e) {
                // Providers throw when the server cannot be reached. The message holds its address, so it is not shown.
                debugging('GradeFlow AI request failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            } finally {
                \core\di::set(\core\http_client::class, $client);
            }
            if (!$response || !$response->get_success()) {
                throw new \moodle_exception('error:aifailed', 'local_gradeflow', '', s($error));
            }
            $text = (string)($response->get_response_data()['generatedcontent'] ?? '');
        }
        feedback_drafted::fire($assignment->context, null, [], $userid);
        // Only tags are removed: strip_tags() would also cut the text after "p<0.05".
        $text = fix_utf8($text);
        do {
            // Taking a tag out can join its neighbours to a new one.
            $before = $text;
            $text = preg_replace('~</?[a-z][^<>]*>~i', '', $before);
        } while ($text !== $before);
        return trim($text);
    }

    /**
     * Hourly per-user limit for sites without CourseForge.
     *
     * @param int $userid
     */
    private static function check_rate_limit(int $userid): void {
        $limit = (int)get_config('local_gradeflow', 'aidraftsperhour');
        if ($limit <= 0) {
            return;
        }
        $cache = \cache::make('local_gradeflow', 'ratelimit');
        $key = 'u' . $userid . '_' . date('YmdH');
        $factory = \core\lock\lock_config::get_lock_factory('local_gradeflow');
        $lock = $factory->get_lock('ratelimit_' . $userid, 5);
        try {
            $count = (int)$cache->get($key);
            if ($count >= $limit) {
                throw new \moodle_exception('error:ratelimit', 'local_gradeflow', '', $limit);
            }
            $cache->set($key, $count + 1);
        } finally {
            if ($lock) {
                $lock->release();
            }
        }
    }
}
