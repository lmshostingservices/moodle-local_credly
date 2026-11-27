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
 * Course level Credly badge mappings.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/gradelib.php');

use local_credly\manager;

$courseid = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$mappingid = optional_param('mappingid', 0, PARAM_INT);

$course = get_course($courseid);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/credly:managecourse', $context);

$url = new moodle_url('/local/credly/course.php', ['id' => $course->id]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('coursebadges', 'local_credly') . ': ' . format_string($course->shortname));
$PAGE->set_heading(format_string($course->fullname));

if ($action === 'delete' && $mappingid) {
    $mapping = $DB->get_record('local_credly_mappings', ['id' => $mappingid, 'courseid' => $course->id], '*', MUST_EXIST);
    if (optional_param('confirm', 0, PARAM_BOOL) && confirm_sesskey()) {
        $DB->delete_records('local_credly_mappings', ['id' => $mapping->id]);
        redirect($url, get_string('mappingdeleted', 'local_credly'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('confirmdeletemapping', 'local_credly'),
        new moodle_url($url, ['action' => 'delete', 'mappingid' => $mapping->id, 'confirm' => 1, 'sesskey' => sesskey()]),
        $url
    );
    echo $OUTPUT->footer();
    exit;
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('coursebadges', 'local_credly'));
echo html_writer::tag('p', get_string('coursebadges_desc', 'local_credly'), ['class' => 'text-muted']);

if (!manager::is_enabled()) {
    echo $OUTPUT->notification(get_string('integrationdisabled', 'local_credly'), \core\output\notification::NOTIFY_WARNING);
}
if (!$DB->record_exists('local_credly_templates', ['available' => 1])) {
    echo $OUTPUT->notification(get_string('notemplates', 'local_credly'), \core\output\notification::NOTIFY_WARNING);
}

$mappings = $DB->get_records('local_credly_mappings', ['courseid' => $course->id], 'id');
$items = \local_credly\form\mapping_form::get_grade_items($course->id);

$table = new html_table();
$table->attributes['class'] = 'generaltable table-sm';
$table->head = [
    get_string('assessment', 'local_credly'),
    get_string('badgetemplate', 'local_credly'),
    get_string('passcriteria', 'local_credly'),
    get_string('autoissue', 'local_credly'),
    get_string('notifymapping', 'local_credly'),
    get_string('issuedcount', 'local_credly'),
    get_string('actions'),
];
foreach ($mappings as $m) {
    $item = $items[$m->gradeitemid] ?? null;
    $template = $DB->get_record('local_credly_templates', ['templateid' => $m->templateid]);
    $templatename = $template ? format_string($template->name) : s($m->templateid);
    if (!$template || !$template->available) {
        $templatename .= ' ' . html_writer::span(get_string('unavailable', 'local_credly'), 'badge bg-danger text-white');
    }
    if ((int) $m->passmode === manager::PASSMODE_ACTIVITY) {
        $criteria = get_string('passmode:activity', 'local_credly');
        if ($item) {
            $criteria .= ' (' . format_float($item->gradepass, 2) . ' / ' . format_float($item->grademax, 2) . ')';
        }
    } else {
        $criteria = get_string('passpercentvalue', 'local_credly', format_float($m->passpercent, 2));
    }
    $issued = $DB->count_records('local_credly_issues', ['mappingid' => $m->id, 'status' => manager::STATUS_ISSUED]);
    $failed = $DB->count_records('local_credly_issues', ['mappingid' => $m->id, 'status' => manager::STATUS_FAILED]);
    $counts = $issued . ($failed ? ' ' . html_writer::span(
        get_string('failedcount', 'local_credly', $failed),
        'badge bg-warning text-dark'
    ) : '');
    $actions = $OUTPUT->action_icon(
        new moodle_url('/local/credly/edit.php', ['courseid' => $course->id, 'id' => $m->id]),
        new pix_icon('t/edit', get_string('edit'))
    ) .
        $OUTPUT->action_icon(
            new moodle_url($url, ['action' => 'delete', 'mappingid' => $m->id]),
            new pix_icon('t/delete', get_string('delete'))
        );
    $table->data[] = [
        $item ? s(\local_credly\form\mapping_form::item_label($item)) :
            html_writer::span(get_string('activitymissing', 'local_credly'), 'text-danger'),
        $templatename,
        $criteria,
        $m->autoissue ? get_string('yes') : get_string('no'),
        $m->notify ? get_string('yes') : get_string('no'),
        $counts,
        $actions,
    ];
}
if ($table->data) {
    echo html_writer::table($table);
} else {
    echo $OUTPUT->notification(get_string('nomappings', 'local_credly'), \core\output\notification::NOTIFY_INFO);
}

echo $OUTPUT->single_button(
    new moodle_url('/local/credly/edit.php', ['courseid' => $course->id]),
    get_string('addmapping', 'local_credly'),
    'get',
    ['primary' => true]
);
if (has_capability('local/credly:viewreport', context_system::instance())) {
    echo ' ' . $OUTPUT->single_button(
        new moodle_url('/local/credly/report.php', ['courseid' => $course->id]),
        get_string('report', 'local_credly'),
        'get'
    );
}
echo $OUTPUT->footer();
