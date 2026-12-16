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
 * Admin settings of GradeFlow.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    // One category groups the Modular Studio Suite; whichever suite plugin loads first creates it.
    if (!$ADMIN->locate('local_mmss')) {
        $ADMIN->add('localplugins', new admin_category('local_mmss', new lang_string('suite_category', 'local_gradeflow')));
    }
    $settings = new admin_settingpage('local_gradeflow', new lang_string('pluginname', 'local_gradeflow'));

    if ($ADMIN->fulltree) {
        $settings->add(new admin_setting_heading(
            'local_gradeflow/suite',
            '',
            \local_gradeflow\suite::render_panel(context_system::instance())
        ));

        $settings->add(new admin_setting_heading(
            'local_gradeflow/general',
            new lang_string('settings_general', 'local_gradeflow'),
            ''
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_gradeflow/enabled',
            new lang_string('enabled', 'local_gradeflow'),
            new lang_string('enabled_desc', 'local_gradeflow'),
            1
        ));
        $settings->add(new admin_setting_configtext(
            'local_gradeflow/prefetchdefault',
            new lang_string('prefetchdefault', 'local_gradeflow'),
            new lang_string('prefetchdefault_desc', 'local_gradeflow'),
            2,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            'local_gradeflow/prefetchmax',
            new lang_string('prefetchmax', 'local_gradeflow'),
            new lang_string('prefetchmax_desc', 'local_gradeflow'),
            5,
            PARAM_INT
        ));

        $settings->add(new admin_setting_heading(
            'local_gradeflow/comments',
            new lang_string('settings_comments', 'local_gradeflow'),
            ''
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_gradeflow/allowsitecomments',
            new lang_string('allowsitecomments', 'local_gradeflow'),
            new lang_string('allowsitecomments_desc', 'local_gradeflow'),
            0
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_gradeflow/seedfromcourseforge',
            new lang_string('seedfromcourseforge', 'local_gradeflow'),
            new lang_string('seedfromcourseforge_desc', 'local_gradeflow'),
            1
        ));

        $settings->add(new admin_setting_heading(
            'local_gradeflow/ai',
            new lang_string('settings_ai', 'local_gradeflow'),
            ''
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_gradeflow/aienabled',
            new lang_string('aienabled', 'local_gradeflow'),
            new lang_string('aienabled_desc', 'local_gradeflow'),
            1
        ));
        $settings->add(new admin_setting_configselect(
            'local_gradeflow/aitone',
            new lang_string('aitone', 'local_gradeflow'),
            new lang_string('aitone_desc', 'local_gradeflow'),
            'warm',
            [
                'warm' => new lang_string('tone_warm', 'local_gradeflow'),
                'neutral' => new lang_string('tone_neutral', 'local_gradeflow'),
                'concise' => new lang_string('tone_concise', 'local_gradeflow'),
            ]
        ));
        $settings->add(new admin_setting_configtext(
            'local_gradeflow/aidraftsperhour',
            new lang_string('aidraftsperhour', 'local_gradeflow'),
            new lang_string('aidraftsperhour_desc', 'local_gradeflow'),
            60,
            PARAM_INT
        ));

        $settings->add(new admin_setting_heading(
            'local_gradeflow/calibration',
            new lang_string('settings_calibration', 'local_gradeflow'),
            ''
        ));
        $settings->add(new admin_setting_configtext(
            'local_gradeflow/calibrationgap',
            new lang_string('calibrationgap', 'local_gradeflow'),
            new lang_string('calibrationgap_desc', 'local_gradeflow'),
            15,
            PARAM_INT
        ));
    }
    $ADMIN->add('local_mmss', $settings);
}
