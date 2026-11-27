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
 * Scheduled task that refreshes the Credly badge template list.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_credly\task;

/**
 * Scheduled task that refreshes the Credly badge template list.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_templates extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task:synctemplates', 'local_credly');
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
            $count = \local_credly\manager::sync_templates();
            mtrace("local_credly: synchronised {$count} badge templates.");
        } catch (\local_credly\api\api_exception $e) {
            mtrace('local_credly: template sync failed: ' . $e->apimessage);
        }
    }
}
