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
 * Library callbacks for local_credly.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Add the "Credly badges" link to the course navigation for users who can manage mappings.
 *
 * @param navigation_node $navigation course node
 * @param stdClass $course course record
 * @param context_course $context course context
 */
function local_credly_extend_navigation_course(navigation_node $navigation, stdClass $course, context_course $context) {
    if ($course->id == SITEID || !has_capability('local/credly:managecourse', $context)) {
        return;
    }
    $url = new moodle_url('/local/credly/course.php', ['id' => $course->id]);
    $navigation->add(
        get_string('coursebadges', 'local_credly'),
        $url,
        navigation_node::TYPE_SETTING,
        null,
        'local_credly',
        new pix_icon('i/badge', '')
    );
}
