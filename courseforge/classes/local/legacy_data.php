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
 * Personal data in tables left over from an earlier build.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge\local;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Finds, exports and deletes personal data in the tables renamed by schema_guard.
 *
 * The plugin itself never reads these copies. Their layout is not known in advance, so the columns
 * that hold a user id are recognised by name. All rows are reported in the system context, and a row
 * is deleted as soon as one of the users it names is erased.
 *
 * @package    local_courseforge
 */
final class legacy_data {
    /** @var string Names of columns that hold a user id. */
    private const USERCOLUMN = '/^((user|student|teacher|grader|author|sender|creator|owner|relateduser|realuser)_?id'
        . '|usermodified|createdby|modifiedby)$/';

    /**
     * Leftover tables with the columns that hold a user id.
     *
     * @return array<string, string[]>
     */
    public static function tables(): array {
        global $DB;
        $dbman = $DB->get_manager();
        $tables = [];
        foreach (array_filter(explode(',', (string)get_config('local_courseforge', 'legacytables'))) as $name) {
            if (!$dbman->table_exists($name)) {
                continue;
            }
            $columns = [];
            foreach ($DB->get_columns($name) as $column) {
                if (in_array($column->meta_type, ['I', 'R'], true) && preg_match(self::USERCOLUMN, $column->name)) {
                    $columns[] = $column->name;
                }
            }
            if ($columns) {
                $tables[$name] = $columns;
            }
        }
        return $tables;
    }

    /**
     * Describe the leftover tables of this site.
     *
     * @param collection $collection
     */
    public static function add_metadata(collection $collection): void {
        foreach (self::tables() as $table => $columns) {
            $collection->add_database_table(
                $table,
                array_fill_keys($columns, 'privacy:metadata:legacy:userid'),
                'privacy:metadata:legacy'
            );
        }
    }

    /**
     * Add the system context when a leftover table names the user.
     *
     * @param contextlist $list
     * @param int $userid
     */
    public static function add_contexts(contextlist $list, int $userid): void {
        global $DB;
        foreach (self::tables() as $table => $columns) {
            foreach ($columns as $column) {
                if ($DB->record_exists($table, [$column => $userid])) {
                    $list->add_system_context();
                    return;
                }
            }
        }
    }

    /**
     * Add the users named in the leftover tables.
     *
     * @param userlist $userlist
     */
    public static function add_users(userlist $userlist): void {
        if ($userlist->get_context()->contextlevel != CONTEXT_SYSTEM) {
            return;
        }
        foreach (self::tables() as $table => $columns) {
            foreach ($columns as $column) {
                $userlist->add_from_sql($column, "SELECT $column FROM {{$table}} WHERE $column > 0", []);
            }
        }
    }

    /**
     * Export the rows that name a user.
     *
     * @param \context $context
     * @param int $userid
     */
    public static function export(\context $context, int $userid): void {
        global $DB;
        if ($context->contextlevel != CONTEXT_SYSTEM) {
            return;
        }
        foreach (self::tables() as $table => $columns) {
            [$where, $params] = self::where($columns, [$userid]);
            $rows = $DB->get_records_select($table, $where, $params, 'id');
            if ($rows) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_courseforge'), $table],
                    (object)['rows' => array_values($rows)]
                );
            }
        }
    }

    /**
     * Delete the rows of some users, or of all users.
     *
     * @param \context $context
     * @param int[]|null $userids Null for all users.
     */
    public static function delete(\context $context, ?array $userids = null): void {
        global $DB;
        if ($context->contextlevel != CONTEXT_SYSTEM || $userids === []) {
            return;
        }
        foreach (self::tables() as $table => $columns) {
            if ($userids === null) {
                $DB->delete_records($table);
                continue;
            }
            [$where, $params] = self::where($columns, $userids);
            $DB->delete_records_select($table, $where, $params);
        }
    }

    /**
     * Condition that matches rows naming one of the users in any column.
     *
     * @param string[] $columns
     * @param int[] $userids
     * @return array{0: string, 1: array}
     */
    private static function where(array $columns, array $userids): array {
        global $DB;
        $parts = [];
        $params = [];
        foreach ($columns as $column) {
            [$insql, $inparams] = $DB->get_in_or_equal($userids);
            $parts[] = "$column $insql";
            $params = array_merge($params, $inparams);
        }
        return [implode(' OR ', $parts), $params];
    }
}
