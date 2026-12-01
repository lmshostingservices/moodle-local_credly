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
 * Credly connection test and badge template synchronisation.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_credly\api\api_exception;
use local_credly\api\client;
use local_credly\manager;

require_login();
admin_externalpage_setup('local_credly_templates');
require_capability('moodle/site:config', context_system::instance());
$action = optional_param('action', '', PARAM_ALPHA);
$url = new moodle_url('/local/credly/templates.php');

$notice = null;
if ($action && confirm_sesskey()) {
    try {
        if ($action === 'test') {
            $count = client::from_config()->test_connection();
            $notice = [get_string('connectionok', 'local_credly', $count), \core\output\notification::NOTIFY_SUCCESS];
        } else if ($action === 'sync') {
            $count = manager::sync_templates();
            $notice = [get_string('syncok', 'local_credly', $count), \core\output\notification::NOTIFY_SUCCESS];
        }
    } catch (api_exception $e) {
        $key = $e->reason === client::REASON_AUTH ? 'connectionauth' : 'connectionfailed';
        $notice = [get_string($key, 'local_credly', s($e->apimessage)), \core\output\notification::NOTIFY_ERROR];
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('templates', 'local_credly'));

if ($notice) {
    echo $OUTPUT->notification($notice[0], $notice[1]);
}
if (!get_config('local_credly', 'enabled')) {
    echo $OUTPUT->notification(get_string('integrationdisabled', 'local_credly'), \core\output\notification::NOTIFY_WARNING);
}
$env = get_config('local_credly', 'environment');
$env = in_array($env, ['sandbox', 'demo'], true) ? $env : 'production';
if ($env === 'demo') {
    echo $OUTPUT->notification(
        get_string('demonotice', 'local_credly') . ' ' .
        html_writer::link(new moodle_url('/local/credly/demo.php'), get_string('demobadges', 'local_credly')),
        \core\output\notification::NOTIFY_INFO
    );
}
echo html_writer::tag('p', get_string('currentenvironment', 'local_credly', get_string('environment:' . $env, 'local_credly')) .
    ' &middot; ' . s(client::get_base_url()));

echo html_writer::start_div('mb-3');
echo $OUTPUT->single_button(
    new moodle_url($url, ['action' => 'test', 'sesskey' => sesskey()]),
    get_string('testconnection', 'local_credly'),
    'post'
);
echo ' ';
echo $OUTPUT->single_button(
    new moodle_url($url, ['action' => 'sync', 'sesskey' => sesskey()]),
    get_string('synctemplates', 'local_credly'),
    'post',
    ['primary' => true]
);
echo html_writer::end_div();

$lastsync = get_config('local_credly', 'lastsync');
echo html_writer::tag('p', get_string(
    'lastsync',
    'local_credly',
    $lastsync ? userdate($lastsync) : get_string('never')
), ['class' => 'text-muted']);

$templates = $DB->get_records('local_credly_templates', null, 'available DESC, name');
if ($templates) {
    $table = new html_table();
    $table->attributes['class'] = 'generaltable table-sm';
    $table->head = ['', get_string('name'), get_string('templateid', 'local_credly'), get_string('status'),
        get_string('mappingscount', 'local_credly')];
    foreach ($templates as $t) {
        $img = '';
        if ($t->imageurl && strpos($t->imageurl, 'https://') === 0) {
            $img = html_writer::empty_tag('img', ['src' => $t->imageurl, 'alt' => '', 'width' => 40, 'height' => 40]);
        }
        $status = $t->available
            ? html_writer::span(get_string('available', 'local_credly'), 'badge bg-success text-white')
            : html_writer::span(get_string('unavailable', 'local_credly'), 'badge bg-danger text-white');
        $table->data[] = [$img, format_string($t->name), html_writer::tag('code', s($t->templateid)), $status,
            $DB->count_records('local_credly_mappings', ['templateid' => $t->templateid])];
    }
    echo html_writer::table($table);
} else {
    echo $OUTPUT->notification(get_string('notemplates', 'local_credly'), \core\output\notification::NOTIFY_INFO);
}
echo $OUTPUT->footer();
