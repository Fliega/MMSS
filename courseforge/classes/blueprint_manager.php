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
 * Blueprint lifecycle: create, edit, generate, export and delete.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge;

use local_courseforge\event\blueprint_created;
use local_courseforge\event\blueprint_deleted;
use local_courseforge\event\blueprint_generated;
use local_courseforge\event\blueprint_updated;

/**
 * Manages blueprint records and their source files.
 *
 * @package    local_courseforge
 */
final class blueprint_manager {
    /** @var string File area for source documents (course context, itemid = blueprint id). */
    public const FILEAREA = 'source';

    /**
     * Load a blueprint with integer fields cast.
     *
     * @param int $id
     * @return \stdClass
     */
    public static function get(int $id): \stdClass {
        global $DB;
        return self::cast($DB->get_record('local_courseforge_blueprints', ['id' => $id], '*', MUST_EXIST));
    }

    /**
     * Cast database strings to ints where the code expects ints.
     *
     * @param \stdClass $r
     * @return \stdClass
     */
    public static function cast(\stdClass $r): \stdClass {
        foreach (
            ['id', 'courseid', 'userid', 'sectioncount', 'questionspersection', 'templateid', 'restricted',
                'timecreated', 'timemodified', 'timeforged'] as $f
        ) {
            if (isset($r->$f)) {
                $r->$f = (int)$r->$f;
            }
        }
        return $r;
    }

    /**
     * Decoded document, or null for a blueprint not generated yet.
     *
     * @param \stdClass $record
     * @return array|null
     */
    public static function document(\stdClass $record): ?array {
        if (empty($record->blueprintjson)) {
            return null;
        }
        $doc = json_decode($record->blueprintjson, true);
        return is_array($doc) ? $doc : null;
    }

    /**
     * Mark of the stored document. It changes with every saved change.
     *
     * @param \stdClass $record
     * @return string
     */
    public static function version(\stdClass $record): string {
        return md5((string)$record->blueprintjson);
    }

    /**
     * Throw when the document is no longer the one that a page was loaded with.
     *
     * @param \stdClass $record
     * @param string $version Empty when the caller does not know it.
     */
    public static function require_version(\stdClass $record, string $version): void {
        if ($version !== '' && $version !== self::version($record)) {
            throw new \moodle_exception('error:changedmeanwhile', 'local_courseforge');
        }
    }

    /**
     * Title as plain text, for places that escape it.
     *
     * @param \stdClass $record
     * @return string
     */
    public static function title(\stdClass $record): string {
        // Not format_string(), which drops the end of a title such as "Why p<0.05 is not enough".
        return schema_validator::text($record->title, 255);
    }

    /**
     * Create a draft blueprint.
     *
     * @param int $courseid
     * @param \stdClass $data Form data: title, instructions, pedagogymodel, difficulty, sectioncount,
     *     questionspersection, outputs (array), templateid, restricted, sourcefile (draft item id).
     * @return \stdClass
     */
    public static function create(int $courseid, \stdClass $data): \stdClass {
        global $DB, $USER;
        $now = time();
        $record = (object)[
            'courseid' => $courseid,
            'userid' => (int)$USER->id,
            'title' => schema_validator::text($data->title, 255),
            'instructions' => schema_validator::text($data->instructions ?? '', 20000),
            'pedagogymodel' => in_array($data->pedagogymodel ?? '', prompt_builder::MODELS) ? $data->pedagogymodel : 'bloom',
            'difficulty' => in_array($data->difficulty ?? '', prompt_builder::DIFFICULTIES) ? $data->difficulty : 'undergraduate',
            'sectioncount' => max(1, min(schema_validator::MAXSECTIONS, (int)($data->sectioncount ?? 4))),
            'questionspersection' => max(0, min(20, (int)($data->questionspersection ?? 5))),
            'outputs' => implode(',', array_intersect(['structure', 'questions', 'rubrics'], (array)($data->outputs ?? []))),
            'templateid' => (int)($data->templateid ?? 0),
            'restricted' => empty($data->restricted) ? 0 : 1,
            'status' => 'draft',
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        if ($record->outputs === '') {
            $record->outputs = 'structure,questions,rubrics';
        }
        $record->id = $DB->insert_record('local_courseforge_blueprints', $record);
        if (!empty($data->sourcefile)) {
            self::save_source($record, (int)$data->sourcefile);
        }
        $context = \context_course::instance($courseid);
        blueprint_created::fire($context, $record->id);
        return self::get($record->id);
    }

    /**
     * Move the uploaded source from the draft area into the blueprint area.
     *
     * @param \stdClass $record
     * @param int $draftitemid
     */
    public static function save_source(\stdClass $record, int $draftitemid): void {
        global $DB;
        $context = \context_course::instance($record->courseid);
        file_save_draft_area_files(
            $draftitemid,
            $context->id,
            'local_courseforge',
            self::FILEAREA,
            $record->id,
            self::file_options()
        );
        $file = self::source_file($record);
        $DB->update_record('local_courseforge_blueprints', (object)[
            'id' => $record->id,
            'sourcefilename' => $file ? $file->get_filename() : null,
            'sourcehash' => $file ? $file->get_contenthash() : null,
        ]);
    }

    /**
     * File picker options for the source document.
     *
     * @return array
     */
    public static function file_options(): array {
        return [
            'subdirs' => 0,
            'maxfiles' => 1,
            'maxbytes' => (int)get_config('local_courseforge', 'maxsourcebytes') ?: 20 * 1024 * 1024,
            'accepted_types' => document_parser::EXTENSIONS,
        ];
    }

    /**
     * The source document of a blueprint.
     *
     * @param \stdClass $record
     * @return \stored_file|null
     */
    public static function source_file(\stdClass $record): ?\stored_file {
        $context = \context_course::instance($record->courseid);
        $files = get_file_storage()->get_area_files(
            $context->id,
            'local_courseforge',
            self::FILEAREA,
            $record->id,
            'filename',
            false
        );
        return $files ? reset($files) : null;
    }

    /**
     * Parsed pages of the source document.
     *
     * @param \stdClass $record
     * @return array<int, string>
     */
    public static function source_pages(\stdClass $record): array {
        $file = self::source_file($record);
        return $file ? document_parser::parse_file($file)['pages'] : [];
    }

    /**
     * Save an edited document from the staging canvas.
     *
     * @param \stdClass $record
     * @param array $document
     * @param string $version Version the change is based on, empty when it is not known.
     * @return \stdClass Updated record.
     */
    public static function save_document(\stdClass $record, array $document, string $version = ''): \stdClass {
        global $DB;
        self::require_editable($record);
        $json = json_encode(schema_validator::validate_blueprint($document), JSON_UNESCAPED_UNICODE);
        if ($json !== $record->blueprintjson) {
            // The same document once more is no conflict: the first answer may have been lost on its way.
            self::require_version($record, $version);
        }
        $DB->update_record('local_courseforge_blueprints', (object)[
            'id' => $record->id,
            'blueprintjson' => $json,
            'timemodified' => time(),
        ]);
        blueprint_updated::fire(\context_course::instance($record->courseid), $record->id);
        return self::get($record->id);
    }

    /**
     * Generate the blueprint with AI.
     *
     * @param \stdClass $record
     * @param int $userid
     * @param string[]|null $dropped Gets the reasons why parts of the answer were left out.
     * @return \stdClass Updated record.
     */
    public static function generate(\stdClass $record, int $userid, ?array &$dropped = null): \stdClass {
        global $DB;
        self::require_editable($record);
        $context = \context_course::instance($record->courseid);
        $templateprompt = '';
        if ($record->templateid) {
            $template = $DB->get_record('local_courseforge_templates', ['id' => $record->templateid]);
            if ($template) {
                $templateprompt = $template->systemprompt;
                $DB->set_field(
                    'local_courseforge_templates',
                    'usagecount',
                    (int)$template->usagecount + 1,
                    ['id' => $template->id]
                );
            }
        }
        $pages = self::source_pages($record);
        $maxchars = (int)get_config('local_courseforge', 'promptmaxchars') ?: 60000;
        $payload = $pages ? "Source material:\n" . document_parser::to_prompt_text($pages, $maxchars) : '';
        $result = ai_orchestrator::generate(
            $context,
            $userid,
            prompt_builder::blueprint_prompt($record, $templateprompt),
            $payload,
            ['blueprintid' => $record->id, 'restricted' => (bool)$record->restricted, 'action' => 'generate']
        );
        $dropped = [];
        $document = schema_validator::validate_blueprint(schema_validator::decode($result['text']), $dropped);
        // The answer took a while. Somebody may have written the blueprint into the course in the meantime.
        $current = self::get((int)$record->id);
        self::require_editable($current);
        if (self::version($current) !== self::version($record)) {
            // Somebody has worked on it. That was not part of what the author agreed to replace.
            throw new \moodle_exception('error:changedwhilegenerating', 'local_courseforge');
        }
        if ($document['title'] === '') {
            $document['title'] = $record->title;
        }
        $DB->update_record('local_courseforge_blueprints', (object)[
            'id' => $record->id,
            'blueprintjson' => json_encode($document, JSON_UNESCAPED_UNICODE),
            'timemodified' => time(),
        ]);
        $counts = schema_validator::count_items($document);
        blueprint_generated::fire($context, $record->id, ['items' => $counts['total'], 'redacted' => $result['redacted']]);
        return self::get($record->id);
    }

    /**
     * Regenerate one activity or question.
     *
     * @param \stdClass $record
     * @param int $userid
     * @param int $section Section index from 0.
     * @param string $kind 'activity' or 'question'
     * @param int $index Item index from 0.
     * @return \stdClass Updated record.
     */
    public static function regenerate_item(\stdClass $record, int $userid, int $section, string $kind, int $index): \stdClass {
        global $DB;
        self::require_editable($record);
        $document = self::document($record);
        $list = $kind === 'question' ? 'questions' : 'activities';
        if (!isset($document['sections'][$section][$list][$index])) {
            throw new \moodle_exception('error:itemnotfound', 'local_courseforge');
        }
        $context = \context_course::instance($record->courseid);
        $title = $document['sections'][$section]['title'];
        $prompt = prompt_builder::item_prompt($record, $kind, $document['sections'][$section][$list][$index], $title);
        $result = ai_orchestrator::generate($context, $userid, $prompt, '', ['blueprintid' => $record->id,
            'restricted' => (bool)$record->restricted, 'action' => 'regenerate']);
        $item = schema_validator::decode($result['text']);
        $item = $kind === 'question' ? schema_validator::validate_question($item, $title)
            : schema_validator::validate_activity($item, $title);
        // Changes saved while the model was working stay. The item must still be the one that was sent.
        $record = self::get((int)$record->id);
        self::require_editable($record);
        $current = self::document($record);
        if (($current['sections'][$section][$list][$index] ?? null) !== $document['sections'][$section][$list][$index]) {
            throw new \moodle_exception('error:itemchanged', 'local_courseforge');
        }
        $document = $current;
        $document['sections'][$section][$list][$index] = $item;
        $DB->update_record('local_courseforge_blueprints', (object)[
            'id' => $record->id,
            'blueprintjson' => json_encode($document, JSON_UNESCAPED_UNICODE),
            'timemodified' => time(),
        ]);
        blueprint_generated::fire($context, $record->id, ['items' => 1, 'redacted' => $result['redacted']]);
        return self::get($record->id);
    }

    /**
     * Delete a blueprint and its source file.
     *
     * @param \stdClass $record
     */
    public static function delete(\stdClass $record): void {
        global $DB;
        $context = \context_course::instance($record->courseid);
        get_file_storage()->delete_area_files($context->id, 'local_courseforge', self::FILEAREA, $record->id);
        $DB->delete_records('local_courseforge_blueprints', ['id' => $record->id]);
        blueprint_deleted::fire($context, $record->id, [], null, $record);
    }

    /**
     * Archive a forged or unused blueprint.
     *
     * @param \stdClass $record
     */
    public static function archive(\stdClass $record): void {
        global $DB;
        $DB->update_record('local_courseforge_blueprints', (object)['id' => $record->id, 'status' => 'archived',
            'timemodified' => time()]);
        blueprint_updated::fire(\context_course::instance($record->courseid), $record->id, ['status' => 'archived']);
    }

    /**
     * Throw unless the blueprint can still be edited.
     *
     * @param \stdClass $record
     */
    public static function require_editable(\stdClass $record): void {
        if ($record->status !== 'draft') {
            throw new \moodle_exception('error:noteditable', 'local_courseforge');
        }
    }
}
