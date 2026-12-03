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
 * Privacy provider for local_credly.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_credly\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\writer;

/**
 * Privacy provider: badge issuance records are stored per course, and name and email are sent to Credly.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describe the data stored and shared.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_credly_issues', [
            'userid' => 'privacy:metadata:issues:userid',
            'templatename' => 'privacy:metadata:issues:templatename',
            'itemname' => 'privacy:metadata:issues:itemname',
            'grade' => 'privacy:metadata:issues:grade',
            'status' => 'privacy:metadata:issues:status',
            'credlybadgeid' => 'privacy:metadata:issues:credlybadgeid',
            'badgeurl' => 'privacy:metadata:issues:badgeurl',
            'errormessage' => 'privacy:metadata:issues:errormessage',
            'timeissued' => 'privacy:metadata:issues:timeissued',
            'credlystate' => 'privacy:metadata:issues:credlystate',
            'timeaccepted' => 'privacy:metadata:issues:timeaccepted',
        ], 'privacy:metadata:issues');
        $collection->add_database_table('local_credly_mappings', [
            'usermodified' => 'privacy:metadata:mappings:usermodified',
        ], 'privacy:metadata:mappings');
        $collection->add_external_location_link('credly', [
            'firstname' => 'privacy:metadata:credly:firstname',
            'lastname' => 'privacy:metadata:credly:lastname',
            'email' => 'privacy:metadata:credly:email',
            'earnerid' => 'privacy:metadata:credly:earnerid',
        ], 'privacy:metadata:credly');
        return $collection;
    }

    /**
     * Course contexts holding issue records for the user.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $sql = "SELECT ctx.id
                  FROM {context} ctx
                  JOIN {local_credly_issues} i ON i.courseid = ctx.instanceid AND ctx.contextlevel = :courselevel
                 WHERE i.userid = :userid";
        $contextlist->add_from_sql($sql, ['courselevel' => CONTEXT_COURSE, 'userid' => $userid]);
        $sql = "SELECT ctx.id
                  FROM {context} ctx
                  JOIN {local_credly_mappings} m ON m.courseid = ctx.instanceid AND ctx.contextlevel = :courselevel
                 WHERE m.usermodified = :userid";
        $contextlist->add_from_sql($sql, ['courselevel' => CONTEXT_COURSE, 'userid' => $userid]);
        return $contextlist;
    }

    /**
     * Users with issue records in a course context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if (!$context instanceof \context_course) {
            return;
        }
        $userlist->add_from_sql(
            'userid',
            'SELECT userid FROM {local_credly_issues} WHERE courseid = :courseid',
            ['courseid' => $context->instanceid]
        );
        $userlist->add_from_sql(
            'usermodified',
            'SELECT usermodified FROM {local_credly_mappings} WHERE courseid = :courseid',
            ['courseid' => $context->instanceid]
        );
    }

    /**
     * Export the user's badge records.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = $contextlist->get_user()->id;
        \local_credly\api\demo::forget_users([(int) $userid]);
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_course) {
                continue;
            }
            $records = $DB->get_records('local_credly_issues', ['userid' => $userid, 'courseid' => $context->instanceid]);
            $data = [];
            foreach ($records as $r) {
                $data[] = (object) [
                    'badge' => $r->templatename,
                    'assessment' => $r->itemname,
                    'grade' => $r->grade,
                    'status' => $r->status,
                    'credlybadgeid' => $r->credlybadgeid,
                    'badgeurl' => $r->badgeurl,
                    'timeissued' => $r->timeissued ? transform::datetime($r->timeissued) : null,
                    'credlystate' => $r->credlystate,
                    'timeaccepted' => $r->timeaccepted ? transform::datetime($r->timeaccepted) : null,
                ];
            }
            $mappings = $DB->count_records('local_credly_mappings', ['usermodified' => $userid,
                'courseid' => $context->instanceid]);
            if ($data || $mappings) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_credly')],
                    (object) ['badges' => $data, 'mappingsmodified' => $mappings]
                );
            }
        }
    }

    /**
     * Delete all records in a course context.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        if ($context instanceof \context_course) {
            $DB->delete_records('local_credly_issues', ['courseid' => $context->instanceid]);
            $DB->set_field('local_credly_mappings', 'usermodified', 0, ['courseid' => $context->instanceid]);
        }
    }

    /**
     * Delete one user's records in the given contexts.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;
        $userid = $contextlist->get_user()->id;
        \local_credly\api\demo::forget_users([(int) $userid]);
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_course) {
                $DB->delete_records('local_credly_issues', ['userid' => $userid, 'courseid' => $context->instanceid]);
                $DB->set_field(
                    'local_credly_mappings',
                    'usermodified',
                    0,
                    ['usermodified' => $userid, 'courseid' => $context->instanceid]
                );
            }
        }
    }

    /**
     * Delete several users' records in a context.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;
        $context = $userlist->get_context();
        if (!$context instanceof \context_course || !$userlist->get_userids()) {
            return;
        }
        \local_credly\api\demo::forget_users(array_map('intval', $userlist->get_userids()));
        [$insql, $params] = $DB->get_in_or_equal($userlist->get_userids(), SQL_PARAMS_NAMED);
        $params['courseid'] = $context->instanceid;
        $DB->delete_records_select('local_credly_issues', "courseid = :courseid AND userid $insql", $params);
        $DB->set_field_select(
            'local_credly_mappings',
            'usermodified',
            0,
            "courseid = :courseid AND usermodified $insql",
            $params
        );
    }
}
