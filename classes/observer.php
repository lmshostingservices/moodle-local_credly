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
 * Event observers for local_credly.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_credly;

/**
 * Event observers.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * A grade was recorded or changed (quizzes, assignments, manual grading, overrides, any graded activity).
     *
     * Only queues work; the Credly request runs in an ad hoc task.
     *
     * @param \core\event\user_graded $event
     */
    public static function user_graded(\core\event\user_graded $event): void {
        global $DB;
        $itemid = (int) ($event->other['itemid'] ?? 0);
        $userid = (int) $event->relateduserid;
        if (!$itemid || !$userid || !manager::is_enabled()) {
            return;
        }
        // Cheap check first so ungraded courses cost nothing.
        if (!$DB->record_exists('local_credly_mappings', ['gradeitemid' => $itemid, 'autoissue' => 1])) {
            return;
        }
        try {
            manager::evaluate_grade($itemid, $userid);
        } catch (\Throwable $e) {
            // Never break grading because of the badge integration.
            debugging('local_credly: could not evaluate grade: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Remove mappings for a deleted course. Issue records are kept for the report.
     *
     * @param \core\event\course_deleted $event
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        global $DB;
        $DB->delete_records('local_credly_mappings', ['courseid' => $event->courseid]);
    }

    /**
     * Remove mappings whose grade item no longer exists after an activity is deleted.
     *
     * @param \core\event\course_module_deleted $event
     */
    public static function course_module_deleted(\core\event\course_module_deleted $event): void {
        global $DB;
        $DB->delete_records_select(
            'local_credly_mappings',
            'courseid = :courseid AND gradeitemid NOT IN (SELECT id FROM {grade_items} WHERE courseid = :courseid2)',
            ['courseid' => $event->courseid, 'courseid2' => $event->courseid]
        );
    }
}
