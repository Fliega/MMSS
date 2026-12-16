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
 * Prompt Library templates.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge;

use local_courseforge\event\template_created;
use local_courseforge\event\template_deleted;
use local_courseforge\event\template_updated;

/**
 * Institutional prompt templates. System templates are shared with every author; private
 * templates are visible to their author only.
 *
 * @package    local_courseforge
 */
final class template_manager {
    /**
     * Templates the user may pick in the blueprint form.
     *
     * @param int $userid
     * @return array id => name
     */
    public static function options_for_user(int $userid): array {
        global $DB;
        $records = $DB->get_records_select(
            'local_courseforge_templates',
            "visibility = 'system' OR authorid = ?",
            [$userid],
            'usagecount DESC, name ASC',
            'id, name, category'
        );
        $options = [];
        foreach ($records as $r) {
            $options[(int)$r->id] = format_string($r->category ? $r->category . ': ' . $r->name : $r->name);
        }
        return $options;
    }

    /**
     * Templates listed on the management page.
     *
     * @param int $userid
     * @param bool $all Include other users' private templates.
     * @return \stdClass[]
     */
    public static function list(int $userid, bool $all): array {
        global $DB;
        if ($all) {
            return $DB->get_records('local_courseforge_templates', null, 'category, name');
        }
        return $DB->get_records_select(
            'local_courseforge_templates',
            "visibility = 'system' OR authorid = ?",
            [$userid],
            'category, name'
        );
    }

    /**
     * Create or update a template.
     *
     * @param \stdClass $data name, category, systemprompt, pedagogymodel, visibility, id (optional)
     * @return int Template id.
     */
    public static function save(\stdClass $data): int {
        global $DB, $USER;
        $record = (object)[
            'name' => \core_text::substr(trim($data->name), 0, 255),
            'category' => \core_text::substr(trim((string)($data->category ?? '')), 0, 100),
            'systemprompt' => trim($data->systemprompt),
            'pedagogymodel' => in_array($data->pedagogymodel ?? '', prompt_builder::MODELS) ? $data->pedagogymodel : 'bloom',
            'visibility' => ($data->visibility ?? '') === 'system' ? 'system' : 'private',
            'timemodified' => time(),
        ];
        $context = \context_system::instance();
        if (!empty($data->id)) {
            $record->id = (int)$data->id;
            $DB->update_record('local_courseforge_templates', $record);
            template_updated::fire($context, $record->id);
            return $record->id;
        }
        $record->authorid = (int)$USER->id;
        $record->usagecount = 0;
        $record->timecreated = $record->timemodified;
        $record->id = $DB->insert_record('local_courseforge_templates', $record);
        template_created::fire($context, $record->id);
        return $record->id;
    }

    /**
     * Delete a template. Blueprints keep working; they simply lose the link.
     *
     * @param int $id
     */
    public static function delete(int $id): void {
        global $DB;
        $record = $DB->get_record('local_courseforge_templates', ['id' => $id], '*', MUST_EXIST);
        $DB->delete_records('local_courseforge_templates', ['id' => $id]);
        $DB->set_field('local_courseforge_blueprints', 'templateid', 0, ['templateid' => $id]);
        template_deleted::fire(\context_system::instance(), $id, [], null, $record);
    }

    /**
     * Whether the user may edit a template.
     *
     * @param \stdClass $template
     * @param int $userid
     * @return bool
     */
    public static function can_edit(\stdClass $template, int $userid): bool {
        $context = \context_system::instance();
        if ((int)$template->authorid === $userid) {
            return true;
        }
        return has_capability('local/courseforge:govern', $context, $userid);
    }
}
