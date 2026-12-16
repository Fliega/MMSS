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
 * Reconciles tables left behind by an earlier build of the same component.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge\local;

/**
 * Compares existing tables with install.xml during the first upgrade step.
 *
 * A site may carry an earlier or different build of this component under the same name. Then
 * install.xml never runs and old tables keep their old columns. Tables that differ are renamed
 * (the data is kept) and created again from install.xml; missing tables are created.
 *
 * @package    local_courseforge
 */
final class schema_guard {
    /** @var string Short prefix used for renamed legacy tables. */
    private const LEGACYPREFIX = 'lcfold_';

    /**
     * Bring the tables in line with install.xml.
     *
     * @return string[] Names of the legacy tables that were renamed.
     */
    public static function reconcile(): array {
        global $DB, $CFG;
        $dbman = $DB->get_manager();
        $file = \core_component::get_component_directory(self::component()) . '/db/install.xml';
        $xmldbfile = new \xmldb_file($file);
        if (!$xmldbfile->fileExists() || !$xmldbfile->loadXMLStructure()) {
            return [];
        }
        $renamed = [];
        foreach ($xmldbfile->getStructure()->getTables() as $table) {
            $name = $table->getName();
            if (!$dbman->table_exists($name)) {
                $dbman->install_one_table_from_xmldb_file($file, $name);
                continue;
            }
            $existing = array_keys($DB->get_columns($name, false));
            $expected = array_map(fn($f) => $f->getName(), $table->getFields());
            sort($existing);
            sort($expected);
            if ($existing === $expected) {
                continue;
            }
            $legacy = substr(self::LEGACYPREFIX . preg_replace('/^local_[a-z]+_/', '', $name), 0, 28);
            if ($dbman->table_exists($legacy)) {
                $dbman->drop_table(new \xmldb_table($legacy));
            }
            $dbman->rename_table(new \xmldb_table($name), $legacy);
            $dbman->install_one_table_from_xmldb_file($file, $name);
            $renamed[] = $legacy;
        }
        if ($renamed) {
            set_config('legacytables', implode(',', $renamed), self::component());
        }
        return $renamed;
    }

    /**
     * Drop legacy tables renamed by reconcile(); used on uninstall.
     */
    public static function drop_legacy(): void {
        global $DB;
        $dbman = $DB->get_manager();
        $list = (string)get_config(self::component(), 'legacytables');
        foreach (array_filter(explode(',', $list)) as $legacy) {
            $table = new \xmldb_table($legacy);
            if ($dbman->table_exists($table)) {
                $dbman->drop_table($table);
            }
        }
    }

    /**
     * Frankenstyle name of this plugin.
     *
     * @return string
     */
    private static function component(): string {
        return explode('\\', self::class)[0];
    }
}
