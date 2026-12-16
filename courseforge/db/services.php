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
 * Web service definitions of CourseForge.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_courseforge_generate_blueprint' => [
        'classname' => \local_courseforge\external\generate_blueprint::class,
        'description' => 'Generate a blueprint with the Moodle AI subsystem.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/courseforge:use',
    ],
    'local_courseforge_save_blueprint' => [
        'classname' => \local_courseforge\external\save_blueprint::class,
        'description' => 'Save the edited staging canvas of a blueprint.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/courseforge:use',
    ],
    'local_courseforge_regenerate_item' => [
        'classname' => \local_courseforge\external\regenerate_item::class,
        'description' => 'Regenerate one activity or question of a blueprint.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/courseforge:use',
    ],
    'local_courseforge_forge_blueprint' => [
        'classname' => \local_courseforge\external\forge_blueprint::class,
        'description' => 'Create the sections, activities, rubrics and questions of a blueprint in the course.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/courseforge:forge',
    ],
    'local_courseforge_get_blueprint_status' => [
        'classname' => \local_courseforge\external\get_blueprint_status::class,
        'description' => 'Status and forge summary of a blueprint.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/courseforge:use',
    ],
];
