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
 * Admin settings of CourseForge.
 *
 * @package    local_courseforge
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    // One category groups the Modular Studio Suite; whichever suite plugin loads first creates it.
    if (!$ADMIN->locate('local_mmss')) {
        $ADMIN->add('localplugins', new admin_category('local_mmss', new lang_string('suite_category', 'local_courseforge')));
    }
    $settings = new admin_settingpage('local_courseforge', new lang_string('pluginname', 'local_courseforge'));

    if ($ADMIN->fulltree) {
        $settings->add(new admin_setting_heading(
            'local_courseforge/suite',
            '',
            \local_courseforge\suite::render_panel(context_system::instance())
        ));

        $settings->add(new admin_setting_heading(
            'local_courseforge/general',
            new lang_string('settings_general', 'local_courseforge'),
            ''
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_courseforge/enabled',
            new lang_string('enabled', 'local_courseforge'),
            new lang_string('enabled_desc', 'local_courseforge'),
            1
        ));
        $settings->add(new admin_setting_configtext(
            'local_courseforge/asyncthreshold',
            new lang_string('asyncthreshold', 'local_courseforge'),
            new lang_string('asyncthreshold_desc', 'local_courseforge'),
            25,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            'local_courseforge/promptmaxchars',
            new lang_string('promptmaxchars', 'local_courseforge'),
            new lang_string('promptmaxchars_desc', 'local_courseforge'),
            60000,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configselect(
            'local_courseforge/maxsourcebytes',
            new lang_string('maxsourcebytes', 'local_courseforge'),
            new lang_string('maxsourcebytes_desc', 'local_courseforge'),
            20 * 1024 * 1024,
            get_max_upload_sizes($CFG->maxbytes)
        ));

        $settings->add(new admin_setting_heading(
            'local_courseforge/privacy',
            new lang_string('settings_privacy', 'local_courseforge'),
            ''
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_courseforge/piiredaction',
            new lang_string('piiredaction', 'local_courseforge'),
            new lang_string('piiredaction_desc', 'local_courseforge'),
            1
        ));
        $settings->add(new admin_setting_configtext(
            'local_courseforge/matriculationpattern',
            new lang_string('matriculationpattern', 'local_courseforge'),
            new lang_string('matriculationpattern_desc', 'local_courseforge'),
            '\b\d{2}-\d{3}-\d{3}\b',
            PARAM_RAW_TRIMMED
        ));
        $providers = [];
        foreach (core_component::get_plugin_list('aiprovider') as $name => $dir) {
            $providers['aiprovider_' . $name] = new lang_string('pluginname', 'aiprovider_' . $name);
        }
        $settings->add(new admin_setting_configmulticheckbox(
            'local_courseforge/localproviders',
            new lang_string('localproviders', 'local_courseforge'),
            new lang_string('localproviders_desc', 'local_courseforge'),
            ['aiprovider_ollama' => 1],
            $providers
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_courseforge/restrictedlocalonly',
            new lang_string('restrictedlocalonly', 'local_courseforge'),
            new lang_string('restrictedlocalonly_desc', 'local_courseforge'),
            1
        ));

        $settings->add(new admin_setting_heading(
            'local_courseforge/budget',
            new lang_string('settings_budget', 'local_courseforge'),
            ''
        ));
        $settings->add(new admin_setting_configselect(
            'local_courseforge/currency',
            new lang_string('currency', 'local_courseforge'),
            '',
            'CHF',
            ['CHF' => 'CHF', 'EUR' => 'EUR', 'USD' => 'USD', 'GBP' => 'GBP']
        ));
        $settings->add(new admin_setting_configtext(
            'local_courseforge/costperkprompt',
            new lang_string('costperkprompt', 'local_courseforge'),
            new lang_string('costperkprompt_desc', 'local_courseforge'),
            '0.0025',
            PARAM_FLOAT
        ));
        $settings->add(new admin_setting_configtext(
            'local_courseforge/costperkcompletion',
            new lang_string('costperkcompletion', 'local_courseforge'),
            new lang_string('costperkcompletion_desc', 'local_courseforge'),
            '0.01',
            PARAM_FLOAT
        ));
        $settings->add(new admin_setting_configtext(
            'local_courseforge/defaultdailycap',
            new lang_string('defaultdailycap', 'local_courseforge'),
            new lang_string('defaultdailycap_desc', 'local_courseforge'),
            '10',
            PARAM_FLOAT
        ));
        $settings->add(new admin_setting_configtext(
            'local_courseforge/monthlycap',
            new lang_string('monthlycap', 'local_courseforge'),
            new lang_string('monthlycap_desc', 'local_courseforge'),
            '0',
            PARAM_FLOAT
        ));

        $settings->add(new admin_setting_heading(
            'local_courseforge/retention',
            new lang_string('settings_retention', 'local_courseforge'),
            ''
        ));
        $settings->add(new admin_setting_configtext(
            'local_courseforge/archiveretention',
            new lang_string('archiveretention', 'local_courseforge'),
            new lang_string('archiveretention_desc', 'local_courseforge'),
            365,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            'local_courseforge/auditretention',
            new lang_string('auditretention', 'local_courseforge'),
            new lang_string('auditretention_desc', 'local_courseforge'),
            0,
            PARAM_INT
        ));
    }
    $ADMIN->add('local_mmss', $settings);
    $ADMIN->add('local_mmss', new admin_externalpage(
        'local_courseforge_governance',
        new lang_string('governance', 'local_courseforge'),
        new moodle_url('/local/courseforge/admin.php'),
        'local/courseforge:govern'
    ));
    $ADMIN->add('local_mmss', new admin_externalpage(
        'local_courseforge_templates',
        new lang_string('promptlibrary', 'local_courseforge'),
        new moodle_url('/local/courseforge/templates.php'),
        'local/courseforge:managetemplates'
    ));
}
