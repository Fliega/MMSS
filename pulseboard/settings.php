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
 * Admin settings of PulseBoard.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    // One category groups the Modular Studio Suite; whichever suite plugin loads first creates it.
    if (!$ADMIN->locate('local_mmss')) {
        $ADMIN->add('localplugins', new admin_category('local_mmss', new lang_string('suite_category', 'local_pulseboard')));
    }
    $settings = new admin_settingpage('local_pulseboard', new lang_string('pluginname', 'local_pulseboard'));

    if ($ADMIN->fulltree) {
        $settings->add(new admin_setting_heading(
            'local_pulseboard/suite',
            '',
            \local_pulseboard\suite::render_panel(context_system::instance())
        ));

        $settings->add(new admin_setting_heading(
            'local_pulseboard/general',
            new lang_string('settings_general', 'local_pulseboard'),
            ''
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_pulseboard/enabled',
            new lang_string('enabled', 'local_pulseboard'),
            new lang_string('enabled_desc', 'local_pulseboard'),
            1
        ));
        $settings->add(new admin_setting_configtext(
            'local_pulseboard/backfilldays',
            new lang_string('backfilldays', 'local_pulseboard'),
            new lang_string('backfilldays_desc', 'local_pulseboard'),
            30,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            'local_pulseboard/etlbatch',
            new lang_string('etlbatch', 'local_pulseboard'),
            new lang_string('etlbatch_desc', 'local_pulseboard'),
            200000,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            'local_pulseboard/retentiondays',
            new lang_string('retentiondays', 'local_pulseboard'),
            new lang_string('retentiondays_desc', 'local_pulseboard'),
            400,
            PARAM_INT
        ));

        $settings->add(new admin_setting_heading(
            'local_pulseboard/risk',
            new lang_string('settings_risk', 'local_pulseboard'),
            new lang_string('settings_risk_desc', 'local_pulseboard')
        ));
        foreach (\local_pulseboard\risk_scorer::DEFAULTWEIGHTS as $key => $default) {
            $settings->add(new admin_setting_configtext(
                'local_pulseboard/weight' . $key,
                new lang_string('weight', 'local_pulseboard', new lang_string('factor_' . $key, 'local_pulseboard')),
                new lang_string('weight' . $key . '_desc', 'local_pulseboard'),
                $default,
                PARAM_INT
            ));
        }
        $settings->add(new admin_setting_configtext(
            'local_pulseboard/passpercent',
            new lang_string('passpercent', 'local_pulseboard'),
            new lang_string('passpercent_desc', 'local_pulseboard'),
            60,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            'local_pulseboard/mediumthreshold',
            new lang_string('mediumthreshold', 'local_pulseboard'),
            new lang_string('mediumthreshold_desc', 'local_pulseboard'),
            35,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            'local_pulseboard/highthreshold',
            new lang_string('highthreshold', 'local_pulseboard'),
            new lang_string('highthreshold_desc', 'local_pulseboard'),
            60,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_pulseboard/riskalerts',
            new lang_string('riskalerts', 'local_pulseboard'),
            new lang_string('riskalerts_desc', 'local_pulseboard'),
            1
        ));

        $settings->add(new admin_setting_heading(
            'local_pulseboard/privacy',
            new lang_string('settings_privacy', 'local_pulseboard'),
            ''
        ));
        $settings->add(new admin_setting_configtext(
            'local_pulseboard/kanonymity',
            new lang_string('kanonymity', 'local_pulseboard'),
            new lang_string('kanonymity_desc', 'local_pulseboard'),
            5,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            'local_pulseboard/watchlistsize',
            new lang_string('watchlistsize', 'local_pulseboard'),
            new lang_string('watchlistsize_desc', 'local_pulseboard'),
            25,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            'local_pulseboard/rollupcourses',
            new lang_string('rollupcourses', 'local_pulseboard'),
            new lang_string('rollupcourses_desc', 'local_pulseboard'),
            200,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            'local_pulseboard/nudgecooldown',
            new lang_string('nudgecooldown', 'local_pulseboard'),
            new lang_string('nudgecooldown_desc', 'local_pulseboard'),
            7,
            PARAM_INT
        ));
    }
    $ADMIN->add('local_mmss', $settings);
    $ADMIN->add('reports', new admin_externalpage(
        'local_pulseboard_site',
        new lang_string('sitedashboard', 'local_pulseboard'),
        new moodle_url('/local/pulseboard/index.php'),
        'local/pulseboard:viewsite'
    ));
}
