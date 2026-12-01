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
 * Administration settings for local_credly.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig || has_capability('local/credly:viewreport', context_system::instance())) {
    $ADMIN->add('localplugins', new admin_category('local_credly_category', get_string('pluginname', 'local_credly')));

    $settings = new admin_settingpage('local_credly', get_string('settings', 'local_credly'));
    if ($ADMIN->fulltree) {
        $templatesurl = new moodle_url('/local/credly/templates.php');
        $reporturl = new moodle_url('/local/credly/report.php');
        $settings->add(new admin_setting_heading(
            'local_credly/intro',
            '',
            get_string('settings:intro', 'local_credly', [
                'templates' => $templatesurl->out(),
                'report' => $reporturl->out(),
            ])
        ));

        $settings->add(new admin_setting_configcheckbox(
            'local_credly/enabled',
            get_string('enabled', 'local_credly'),
            get_string('enabled_desc', 'local_credly'),
            0
        ));

        $settings->add(new admin_setting_heading(
            'local_credly/apiheading',
            get_string('settings:api', 'local_credly'),
            get_string('settings:api_desc', 'local_credly')
        ));

        $settings->add(new admin_setting_configselect(
            'local_credly/environment',
            get_string('environment', 'local_credly'),
            get_string('environment_desc', 'local_credly'),
            'production',
            [
                'production' => get_string('environment:production', 'local_credly'),
                'sandbox' => get_string('environment:sandbox', 'local_credly'),
                'demo' => get_string('environment:demo', 'local_credly'),
            ]
        ));

        $settings->add(new admin_setting_configtext(
            'local_credly/organisationid',
            get_string('organisationid', 'local_credly'),
            get_string('organisationid_desc', 'local_credly'),
            '',
            PARAM_ALPHANUMEXT
        ));

        $settings->add(new admin_setting_configpasswordunmask(
            'local_credly/apitoken',
            get_string('apitoken', 'local_credly'),
            get_string('apitoken_desc', 'local_credly'),
            ''
        ));

        $settings->add(new admin_setting_heading(
            'local_credly/notifyheading',
            get_string('settings:notifications', 'local_credly'),
            ''
        ));

        $settings->add(new admin_setting_configcheckbox(
            'local_credly/notifystudents',
            get_string('notifystudents', 'local_credly'),
            get_string('notifystudents_desc', 'local_credly'),
            1
        ));

        $settings->add(new admin_setting_configcheckbox(
            'local_credly/suppresscredlyemail',
            get_string('suppresscredlyemail', 'local_credly'),
            get_string('suppresscredlyemail_desc', 'local_credly'),
            1
        ));

        $settings->add(new admin_setting_heading(
            'local_credly/issueheading',
            get_string('settings:issuing', 'local_credly'),
            ''
        ));

        $settings->add(new admin_setting_configtext(
            'local_credly/defaultpasspercent',
            get_string('defaultpasspercent', 'local_credly'),
            get_string('defaultpasspercent_desc', 'local_credly'),
            80,
            PARAM_FLOAT
        ));

        $settings->add(new admin_setting_configtext(
            'local_credly/maxretries',
            get_string('maxretries', 'local_credly'),
            get_string('maxretries_desc', 'local_credly'),
            5,
            PARAM_INT
        ));
    }
    $ADMIN->add('local_credly_category', $settings);

    $ADMIN->add('local_credly_category', new admin_externalpage(
        'local_credly_templates',
        get_string('templates', 'local_credly'),
        new moodle_url('/local/credly/templates.php'),
        'moodle/site:config'
    ));

    $ADMIN->add('local_credly_category', new admin_externalpage(
        'local_credly_report',
        get_string('report', 'local_credly'),
        new moodle_url('/local/credly/report.php'),
        'local/credly:viewreport'
    ));

    if (get_config('local_credly', 'environment') === 'demo') {
        $ADMIN->add('local_credly_category', new admin_externalpage(
            'local_credly_demo',
            get_string('demobadges', 'local_credly'),
            new moodle_url('/local/credly/demo.php'),
            'moodle/site:config'
        ));
    }
}
