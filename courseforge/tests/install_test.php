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
 * Checks the installed schema and defaults.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseforge;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_courseforge\local\schema_guard::class)]
/**
 * Install tests.
 *
 * @package    local_courseforge
 * @covers     \local_courseforge\local\schema_guard
 */
final class install_test extends \advanced_testcase {
    /**
     * Installed columns match install.xml and defaults exist.
     */
    public function test_schema_matches_install_xml(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $file = \core_component::get_plugin_directory('local', 'courseforge') . '/db/install.xml';
        $xmldb = new \xmldb_file($file);
        $this->assertTrue($xmldb->loadXMLStructure());
        foreach ($xmldb->getStructure()->getTables() as $table) {
            $expected = array_map(fn($f) => $f->getName(), $table->getFields());
            $actual = array_keys($DB->get_columns($table->getName(), false));
            sort($expected);
            sort($actual);
            $this->assertSame($expected, $actual, $table->getName());
        }
        $this->assertSame([], local\schema_guard::reconcile());
        $this->assertGreaterThan(0, $DB->count_records('local_courseforge_quotas'));
    }

    /**
     * A table from an older build is renamed and recreated.
     */
    public function test_reconcile_legacy_table(): void {
        global $DB;
        $this->resetAfterTest();
        $dbman = $DB->get_manager();
        $table = new \xmldb_table('local_courseforge_templates');
        $dbman->drop_table($table);
        $legacy = new \xmldb_table('local_courseforge_templates');
        $legacy->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $legacy->add_field('oldname', XMLDB_TYPE_CHAR, '100', null, null);
        $legacy->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $dbman->create_table($legacy);
        $renamed = local\schema_guard::reconcile();
        $this->assertSame(['lcfold_templates'], $renamed);
        $this->assertTrue($dbman->table_exists('lcfold_templates'));
        $this->assertArrayHasKey('systemprompt', $DB->get_columns('local_courseforge_templates', false));
        local\schema_guard::drop_legacy();
        $this->assertFalse($dbman->table_exists('lcfold_templates'));
    }
}
