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
 * Credly badge issuance report.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_credly\manager;

$status = optional_param('status', '', PARAM_ALPHA);
$courseid = optional_param('courseid', 0, PARAM_INT);
$credlystate = optional_param('credlystate', '', PARAM_ALPHA);
if (!in_array($credlystate, manager::CREDLY_STATES, true)) {
    $credlystate = '';
}
$action = optional_param('action', '', PARAM_ALPHA);
$download = optional_param('download', '', PARAM_ALPHA);

require_login();
admin_externalpage_setup('local_credly_report', '', ['status' => $status, 'courseid' => $courseid,
    'credlystate' => $credlystate]);
$context = context_system::instance();
require_capability('local/credly:viewreport', $context);

$baseurl = new moodle_url('/local/credly/report.php', ['status' => $status, 'courseid' => $courseid,
    'credlystate' => $credlystate]);

if ($action === 'retry' || $action === 'retryall') {
    require_sesskey();
    require_capability('local/credly:retry', $context);
    if ($action === 'retry') {
        $ok = manager::retry(required_param('issueid', PARAM_INT));
        redirect(
            $baseurl,
            get_string($ok ? 'retryqueued' : 'retrynotpossible', 'local_credly'),
            null,
            $ok ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_WARNING
        );
    }
    $params = ['status' => manager::STATUS_FAILED];
    $select = 'status = :status';
    if ($courseid) {
        $select .= ' AND courseid = :courseid';
        $params['courseid'] = $courseid;
    }
    $count = 0;
    foreach ($DB->get_fieldset_select('local_credly_issues', 'id', $select, $params) as $issueid) {
        $count += manager::retry((int) $issueid) ? 1 : 0;
    }
    redirect($baseurl, get_string('retryallqueued', 'local_credly', $count), null, \core\output\notification::NOTIFY_SUCCESS);
}

$table = new \local_credly\output\report_table('local_credly_report', $baseurl, $status, $courseid, $credlystate);
$table->is_downloading($download, 'credly-badges-' . date('Ymd'), get_string('report', 'local_credly'));

if (!$table->is_downloading()) {
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('report', 'local_credly'));

    $statuses = ['' => get_string('all')];
    foreach (
        [manager::STATUS_ISSUED, manager::STATUS_PENDING, manager::STATUS_PROCESSING, manager::STATUS_FAILED,
            manager::STATUS_CANCELLED] as $s
    ) {
        $statuses[$s] = get_string('status:' . $s, 'local_credly') . ' (' .
            $DB->count_records('local_credly_issues', ['status' => $s] + ($courseid ? ['courseid' => $courseid] : [])) . ')';
    }
    echo html_writer::start_div('d-flex flex-wrap align-items-center mb-3');
    $select = new single_select(
        new moodle_url('/local/credly/report.php', ['courseid' => $courseid, 'credlystate' => $credlystate]),
        'status',
        $statuses,
        $status,
        null
    );
    $select->set_label(get_string('filterstatus', 'local_credly'));
    echo $OUTPUT->render($select);
    $states = ['' => get_string('all')];
    foreach (manager::CREDLY_STATES as $s) {
        $states[$s] = get_string('credlystate:' . $s, 'local_credly') . ' (' .
            $DB->count_records('local_credly_issues', ['credlystate' => $s] + ($courseid ? ['courseid' => $courseid] : [])) . ')';
    }
    $stateselect = new single_select(
        new moodle_url('/local/credly/report.php', ['courseid' => $courseid, 'status' => $status]),
        'credlystate',
        $states,
        $credlystate,
        null
    );
    $stateselect->set_label(get_string('credlystate', 'local_credly'), ['class' => 'ml-3 ms-3']);
    echo $OUTPUT->render($stateselect);
    if ($courseid) {
        $coursename = $DB->get_field('course', 'fullname', ['id' => $courseid]);
        echo html_writer::span(get_string('filteredcourse', 'local_credly', format_string((string) $coursename)), 'ml-3 ms-3') .
            ' ' . html_writer::link(
                new moodle_url('/local/credly/report.php', ['status' => $status]),
                get_string('showallcourses', 'local_credly'),
                ['class' => 'ml-2 ms-2']
            );
    }
    $failed = $DB->count_records('local_credly_issues', ['status' => manager::STATUS_FAILED] +
        ($courseid ? ['courseid' => $courseid] : []));
    if ($failed && has_capability('local/credly:retry', $context)) {
        echo html_writer::div($OUTPUT->single_button(
            new moodle_url($baseurl, ['action' => 'retryall', 'sesskey' => sesskey()]),
            get_string('retryall', 'local_credly', $failed),
            'post'
        ), 'ml-auto ms-auto');
    }
    echo html_writer::end_div();
}

$table->out(50, true);

if (!$table->is_downloading()) {
    echo $OUTPUT->footer();
}
