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
 * Scheduled task that reads badge acceptance status from Credly.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_credly\task;

/**
 * Scheduled task that reads badge acceptance status (pending, accepted, rejected, revoked) from Credly.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class refresh_states extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task:refreshstates', 'local_credly');
    }

    /**
     * Run the task.
     */
    public function execute() {
        if (!\local_credly\manager::is_enabled()) {
            mtrace('local_credly: integration disabled or not configured.');
            return;
        }
        try {
            $count = \local_credly\manager::refresh_credly_states();
            mtrace("local_credly: checked the Credly status of {$count} badge(s).");
        } catch (\local_credly\api\api_exception $e) {
            mtrace('local_credly: status check failed: ' . $e->apimessage);
        }
    }
}
