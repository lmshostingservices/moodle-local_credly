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
 * Add or edit a Credly badge mapping.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

$courseid = required_param('courseid', PARAM_INT);
$id = optional_param('id', 0, PARAM_INT);

$course = get_course($courseid);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/credly:managecourse', $context);

$returnurl = new moodle_url('/local/credly/course.php', ['id' => $course->id]);
$PAGE->set_url(new moodle_url('/local/credly/edit.php', ['courseid' => $course->id, 'id' => $id]));
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$title = $id ? get_string('editmapping', 'local_credly') : get_string('addmapping', 'local_credly');
$PAGE->set_title($title);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->navbar->add(get_string('coursebadges', 'local_credly'), $returnurl);
$PAGE->navbar->add($title);

$current = null;
if ($id) {
    $current = $DB->get_record('local_credly_mappings', ['id' => $id, 'courseid' => $course->id], '*', MUST_EXIST);
}

$form = new \local_credly\form\mapping_form(null, ['courseid' => $course->id, 'current' => $current]);
if ($current) {
    $form->set_data($current);
}

if ($form->is_cancelled()) {
    redirect($returnurl);
} else if ($data = $form->get_data()) {
    $now = time();
    $record = (object) [
        'courseid' => $course->id,
        'gradeitemid' => (int) $data->gradeitemid,
        'templateid' => $data->templateid,
        'passmode' => (int) $data->passmode,
        'passpercent' => (float) ($data->passpercent ?? 80),
        'autoissue' => (int) !empty($data->autoissue),
        'notify' => (int) !empty($data->notify),
        'usermodified' => $USER->id,
        'timemodified' => $now,
    ];
    if ($current) {
        $record->id = $current->id;
        $DB->update_record('local_credly_mappings', $record);
    } else {
        $record->timecreated = $now;
        $DB->insert_record('local_credly_mappings', $record);
    }
    redirect($returnurl, get_string('mappingsaved', 'local_credly'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
$form->display();
echo $OUTPUT->footer();
