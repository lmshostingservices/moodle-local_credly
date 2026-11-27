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
 * Ad hoc task that sends one badge to Credly.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_credly\task;

/**
 * Ad hoc task that sends one badge request to Credly, so grading is never delayed by the API.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class issue_badge extends \core\task\adhoc_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task:issuebadge', 'local_credly');
    }

    /**
     * Run the task.
     */
    public function execute() {
        $data = $this->get_custom_data();
        if (empty($data->issueid)) {
            return;
        }
        $status = \local_credly\manager::process_issue((int) $data->issueid, (int) ($data->retry ?? 0));
        mtrace('local_credly: issue ' . (int) $data->issueid . ' is now ' . $status);
    }
}
