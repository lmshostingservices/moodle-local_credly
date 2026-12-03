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
 * Badge issuance report table.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_credly\output;

use local_credly\manager;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/tablelib.php');

/**
 * Badge issuance report table.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_table extends \table_sql {
    /** @var bool whether the viewer can retry */
    protected $canretry;

    /**
     * Constructor.
     *
     * @param string $uniqueid
     * @param \moodle_url $baseurl
     * @param string $status status filter ('' for all)
     * @param int $courseid course filter (0 for all)
     * @param string $credlystate Credly state filter ('' for all)
     */
    public function __construct(string $uniqueid, \moodle_url $baseurl, string $status, int $courseid, string $credlystate = '') {
        global $DB;
        parent::__construct($uniqueid);
        $this->canretry = has_capability('local/credly:retry', \context_system::instance());
        $columns = ['fullname', 'email', 'coursename', 'itemname', 'grade', 'templatename', 'credlybadgeid',
            'timeissued', 'status', 'credlystate', 'timeaccepted', 'errormessage'];
        $headers = [
            get_string('student', 'local_credly'),
            get_string('email'),
            get_string('course'),
            get_string('assessment', 'local_credly'),
            get_string('grade', 'local_credly'),
            get_string('badgename', 'local_credly'),
            get_string('badgeid', 'local_credly'),
            get_string('dateissued', 'local_credly'),
            get_string('status'),
            get_string('credlystate', 'local_credly'),
            get_string('timeaccepted', 'local_credly'),
            get_string('errordetails', 'local_credly'),
        ];
        if (!$this->is_downloading()) {
            $columns[] = 'actions';
            $headers[] = get_string('actions');
        }
        $this->define_columns($columns);
        $this->define_headers($headers);
        $this->define_baseurl($baseurl);
        $this->no_sorting('actions');
        $this->no_sorting('errormessage');
        $this->sortable(true, 'timemodified', SORT_DESC);
        $this->collapsible(false);
        $this->set_attribute('class', 'generaltable table-sm local-credly-report');

        $userfields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $fields = "i.*, u.email, {$userfields}, c.fullname AS coursename";
        $from = "{local_credly_issues} i
                 JOIN {user} u ON u.id = i.userid
            LEFT JOIN {course} c ON c.id = i.courseid";
        $where = '1 = 1';
        $params = [];
        if ($status !== '') {
            $where .= ' AND i.status = :status';
            $params['status'] = $status;
        }
        if ($credlystate !== '') {
            $where .= ' AND i.credlystate = :credlystate';
            $params['credlystate'] = $credlystate;
        }
        if ($courseid) {
            $where .= ' AND i.courseid = :courseid';
            $params['courseid'] = $courseid;
        }
        $this->set_sql($fields, $from, $where, $params);
        $this->set_count_sql("SELECT COUNT(1) FROM {local_credly_issues} i WHERE $where", $params);
    }

    /**
     * Allow sorting by the combined name column.
     *
     * @return string
     */
    public function get_sql_sort() {
        $sort = parent::get_sql_sort();
        return $sort ?: 'i.timemodified DESC';
    }

    /**
     * Student name.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_fullname($row) {
        if ($this->is_downloading()) {
            return fullname($row);
        }
        return \html_writer::link(
            new \moodle_url('/user/view.php', ['id' => $row->userid, 'course' => $row->courseid]),
            fullname($row)
        );
    }

    /**
     * Course name.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_coursename($row) {
        if ($row->coursename === null) {
            return get_string('coursedeleted', 'local_credly');
        }
        return format_string($row->coursename);
    }

    /**
     * Assessment name.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_itemname($row) {
        return format_string((string) $row->itemname);
    }

    /**
     * Grade and percentage.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_grade($row) {
        if ($row->grade === null) {
            return '-';
        }
        $out = format_float($row->grade, 2);
        if ($row->gradepercent !== null) {
            $out .= ' (' . format_float($row->gradepercent, 2) . '%)';
        }
        return $out;
    }

    /**
     * Badge name.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_templatename($row) {
        return format_string((string) $row->templatename);
    }

    /**
     * Credly badge id, linked to the badge.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_credlybadgeid($row) {
        if (!$row->credlybadgeid) {
            return '-';
        }
        if ($this->is_downloading() || !$row->badgeurl) {
            return $row->credlybadgeid . ($this->is_downloading() && $row->badgeurl ? ' ' . $row->badgeurl : '');
        }
        return \html_writer::link($row->badgeurl, s($row->credlybadgeid), ['target' => '_blank', 'rel' => 'noopener']);
    }

    /**
     * Badge state in Credly.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_credlystate($row) {
        if (empty($row->credlystate)) {
            return $row->status === \local_credly\manager::STATUS_ISSUED ? get_string('credlystate:unknown', 'local_credly') : '-';
        }
        return get_string('credlystate:' . $row->credlystate, 'local_credly');
    }

    /**
     * Date accepted in Credly.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_timeaccepted($row) {
        return $row->timeaccepted ? userdate($row->timeaccepted, get_string('strftimedatetimeshort', 'langconfig')) : '-';
    }

    /**
     * Date issued.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_timeissued($row) {
        return $row->timeissued ? userdate($row->timeissued, get_string('strftimedatetimeshort', 'langconfig')) : '-';
    }

    /**
     * Status badge.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_status($row) {
        $label = get_string('status:' . $row->status, 'local_credly');
        if ($this->is_downloading()) {
            return $label;
        }
        $classes = [
            manager::STATUS_ISSUED => 'bg-success text-white',
            manager::STATUS_FAILED => 'bg-danger text-white',
            manager::STATUS_PENDING => 'bg-info text-white',
            manager::STATUS_PROCESSING => 'bg-info text-white',
            manager::STATUS_CANCELLED => 'bg-secondary text-white',
        ];
        $out = \html_writer::span($label, 'badge ' . ($classes[$row->status] ?? 'bg-secondary'));
        if ($row->attempts > 1) {
            $out .= \html_writer::div(get_string('attempts', 'local_credly', $row->attempts), 'small text-muted');
        }
        return $out;
    }

    /**
     * Error details.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_errormessage($row) {
        if (!$row->errormessage || $row->status === manager::STATUS_ISSUED) {
            return '';
        }
        $text = ($row->errorcode ? '[' . $row->errorcode . '] ' : '') . $row->errormessage;
        return $this->is_downloading() ? $text : \html_writer::span(s($text), 'small');
    }

    /**
     * Retry button.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_actions($row) {
        global $OUTPUT;
        if (!$this->canretry || $row->status !== manager::STATUS_FAILED) {
            return '';
        }
        $url = new \moodle_url($this->baseurl, ['action' => 'retry', 'issueid' => $row->id, 'sesskey' => sesskey()]);
        return $OUTPUT->single_button($url, get_string('retry', 'local_credly'), 'post', ['primary' => false]);
    }
}
