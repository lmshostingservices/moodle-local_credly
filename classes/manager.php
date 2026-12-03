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
 * Badge issuing logic for local_credly.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_credly;

use local_credly\api\api_exception;
use local_credly\api\client;

defined('MOODLE_INTERNAL') || die();

require_once($GLOBALS['CFG']->libdir . '/gradelib.php');

/**
 * Decides when a badge is earned, queues it and talks to Credly.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class manager {
    /** Issue waiting to be sent to Credly. */
    public const STATUS_PENDING = 'pending';
    /** Issue currently being sent. */
    public const STATUS_PROCESSING = 'processing';
    /** Badge issued by Credly. */
    public const STATUS_ISSUED = 'issued';
    /** Request failed; an administrator can retry. */
    public const STATUS_FAILED = 'failed';
    /** Student no longer met the criteria when the request was processed. */
    public const STATUS_CANCELLED = 'cancelled';

    /** Pass using the activity's own grade to pass. */
    public const PASSMODE_ACTIVITY = 0;
    /** Pass using a custom percentage. */
    public const PASSMODE_CUSTOM = 1;

    /** Badge states reported by Credly. */
    public const CREDLY_STATES = ['pending', 'accepted', 'rejected', 'revoked'];

    /** Tolerance used when comparing grades. */
    public const EPSILON = 0.000001;

    /**
     * Whether the integration is switched on and configured.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        if (empty(get_config('local_credly', 'enabled'))) {
            return false;
        }
        if (client::is_demo()) {
            return true;
        }
        return (string) get_config('local_credly', 'apitoken') !== ''
            && (string) get_config('local_credly', 'organisationid') !== '';
    }

    /**
     * Check a newly recorded grade and queue any badge it earns.
     *
     * @param int $gradeitemid grade item id
     * @param int $userid student id
     * @return int[] ids of issue records queued
     */
    public static function evaluate_grade(int $gradeitemid, int $userid): array {
        global $DB;
        if (!self::is_enabled()) {
            return [];
        }
        $mappings = $DB->get_records('local_credly_mappings', ['gradeitemid' => $gradeitemid, 'autoissue' => 1]);
        if (!$mappings) {
            return [];
        }
        $gradeitem = \grade_item::fetch(['id' => $gradeitemid]);
        if (!$gradeitem) {
            return [];
        }
        $grade = \grade_grade::fetch(['itemid' => $gradeitemid, 'userid' => $userid]);
        $finalgrade = $grade ? $grade->finalgrade : null;

        $queued = [];
        foreach ($mappings as $mapping) {
            [$passed, $percent] = self::check_pass($mapping, $gradeitem, $finalgrade);
            if ($passed) {
                $issueid = self::queue_issue($mapping, $gradeitem, $userid, (float) $finalgrade, $percent);
                if ($issueid) {
                    $queued[] = $issueid;
                }
            }
        }
        return $queued;
    }

    /**
     * Work out whether a grade meets a mapping's pass criteria.
     *
     * @param \stdClass $mapping mapping record
     * @param \grade_item $gradeitem grade item
     * @param float|null $finalgrade the student's final grade
     * @return array [bool passed, float|null percentage]
     */
    public static function check_pass(\stdClass $mapping, \grade_item $gradeitem, $finalgrade): array {
        if ($finalgrade === null || $finalgrade === '') {
            return [false, null];
        }
        if (!in_array((int) $gradeitem->gradetype, [GRADE_TYPE_VALUE, GRADE_TYPE_SCALE])) {
            return [false, null];
        }
        $finalgrade = (float) $finalgrade;
        $min = (float) $gradeitem->grademin;
        $max = (float) $gradeitem->grademax;
        $percent = ($max > $min) ? round(($finalgrade - $min) / ($max - $min) * 100, 5) : null;

        if ((int) $mapping->passmode === self::PASSMODE_ACTIVITY) {
            $gradepass = (float) $gradeitem->gradepass;
            if ($gradepass <= 0) {
                // No grade to pass set on the activity: never issue automatically.
                return [false, $percent];
            }
            return [$finalgrade + self::EPSILON >= $gradepass, $percent];
        }
        if ($percent === null) {
            return [false, null];
        }
        return [$percent + self::EPSILON >= (float) $mapping->passpercent, $percent];
    }

    /**
     * Create (or reopen) an issue record and queue the background task.
     *
     * A student holds each badge template at most once, so this does nothing if a badge
     * for the template is already issued or on its way.
     *
     * @param \stdClass $mapping
     * @param \grade_item $gradeitem
     * @param int $userid
     * @param float $finalgrade
     * @param float|null $percent
     * @return int|null issue id when a task was queued
     */
    public static function queue_issue(
        \stdClass $mapping,
        \grade_item $gradeitem,
        int $userid,
        float $finalgrade,
        ?float $percent
    ): ?int {
        global $DB;
        $now = time();
        $template = $DB->get_record('local_credly_templates', ['templateid' => $mapping->templateid]);
        $existing = $DB->get_record('local_credly_issues', ['userid' => $userid, 'templateid' => $mapping->templateid]);
        if ($existing) {
            if ($existing->status !== self::STATUS_CANCELLED) {
                // Issued, already queued, or failed (failed requests are retried by an administrator).
                return null;
            }
            $existing->mappingid = $mapping->id;
            $existing->courseid = $mapping->courseid;
            $existing->gradeitemid = $gradeitem->id;
            $existing->itemname = $gradeitem->get_name();
            $existing->templatename = $template->name ?? $existing->templatename;
            $existing->grade = $finalgrade;
            $existing->gradepercent = $percent;
            $existing->status = self::STATUS_PENDING;
            $existing->errorcode = null;
            $existing->errormessage = null;
            $existing->timemodified = $now;
            $DB->update_record('local_credly_issues', $existing);
            $issueid = (int) $existing->id;
        } else {
            $record = (object) [
                'userid' => $userid,
                'templateid' => $mapping->templateid,
                'mappingid' => $mapping->id,
                'courseid' => $mapping->courseid,
                'gradeitemid' => $gradeitem->id,
                'templatename' => $template->name ?? $mapping->templateid,
                'itemname' => $gradeitem->get_name(),
                'grade' => $finalgrade,
                'gradepercent' => $percent,
                'status' => self::STATUS_PENDING,
                'attempts' => 0,
                'notified' => 0,
                'timecreated' => $now,
                'timemodified' => $now,
            ];
            try {
                $issueid = (int) $DB->insert_record('local_credly_issues', $record);
            } catch (\dml_write_exception $e) {
                // Another process created the record at the same moment (unique index userid + templateid).
                return null;
            }
        }
        self::queue_task($issueid);
        return $issueid;
    }

    /**
     * Queue the background task that sends an issue to Credly.
     *
     * @param int $issueid
     * @param int $retry automatic retry number
     * @param int $delay seconds to wait before running
     */
    public static function queue_task(int $issueid, int $retry = 0, int $delay = 0): void {
        $task = new task\issue_badge();
        $task->set_custom_data(['issueid' => $issueid, 'retry' => $retry]);
        $task->set_component('local_credly');
        if ($delay > 0) {
            $task->set_next_run_time(time() + $delay);
        }
        \core\task\manager::queue_adhoc_task($task);
    }

    /**
     * Send one issue to Credly. Runs in the background task.
     *
     * @param int $issueid
     * @param int $retry automatic retry number
     * @return string resulting status
     */
    public static function process_issue(int $issueid, int $retry = 0): string {
        global $DB;
        $lockfactory = \core\lock\lock_config::get_lock_factory('local_credly');
        $lock = $lockfactory->get_lock('issue_' . $issueid, 30);
        if (!$lock) {
            // Another process is handling it; try again shortly.
            self::queue_task($issueid, $retry, 120);
            return self::STATUS_PENDING;
        }
        try {
            return self::process_locked($issueid, $retry);
        } finally {
            $lock->release();
        }
    }

    /**
     * Body of process_issue, run while holding the issue lock.
     *
     * @param int $issueid
     * @param int $retry
     * @return string resulting status
     */
    protected static function process_locked(int $issueid, int $retry): string {
        global $DB;
        $issue = $DB->get_record('local_credly_issues', ['id' => $issueid]);
        if (!$issue) {
            return '';
        }
        if (!in_array($issue->status, [self::STATUS_PENDING, self::STATUS_PROCESSING], true)) {
            // Issued, failed or cancelled already: nothing to do (protects against duplicate tasks).
            return $issue->status;
        }
        // A record left in "processing" means an earlier run stopped part way through:
        // Credly may already have the badge, so we must look it up before posting again.
        $mustcheckcredly = ($issue->status === self::STATUS_PROCESSING) || ((int) $issue->attempts > 0);

        if (empty(get_config('local_credly', 'enabled'))) {
            return self::fail($issue, 'disabled', get_string('error:disabled', 'local_credly'));
        }

        // Eligibility.
        $user = $DB->get_record('user', ['id' => $issue->userid]);
        if (!$user || $user->deleted) {
            return self::set_status($issue, self::STATUS_CANCELLED, 'userdeleted', get_string('error:userdeleted', 'local_credly'));
        }
        if ($user->suspended) {
            return self::fail($issue, 'usersuspended', get_string('error:usersuspended', 'local_credly'));
        }
        $mapping = $DB->get_record('local_credly_mappings', ['id' => $issue->mappingid]);
        if (!$mapping) {
            return self::set_status(
                $issue,
                self::STATUS_CANCELLED,
                'mappingdeleted',
                get_string('error:mappingdeleted', 'local_credly')
            );
        }
        $gradeitem = \grade_item::fetch(['id' => $mapping->gradeitemid]);
        $grade = $gradeitem ? \grade_grade::fetch(['itemid' => $gradeitem->id, 'userid' => $user->id]) : null;
        [$passed, $percent] = $gradeitem ? self::check_pass($mapping, $gradeitem, $grade ? $grade->finalgrade : null)
            : [false, null];
        if (!$passed) {
            return self::set_status($issue, self::STATUS_CANCELLED, 'notpassed', get_string('error:notpassed', 'local_credly'));
        }
        $issue->grade = $grade->finalgrade;
        $issue->gradepercent = $percent;

        $email = trim((string) $user->email);
        if ($email === '' || !validate_email($email)) {
            return self::fail($issue, 'invalidemail', get_string('error:invalidemail', 'local_credly', s($email)));
        }
        $template = $DB->get_record('local_credly_templates', ['templateid' => $issue->templateid]);
        if ($template && !$template->available) {
            return self::fail($issue, 'templateunavailable', get_string('error:templateunavailable', 'local_credly'));
        }
        if ($template) {
            $issue->templatename = $template->name;
        }

        $issue->status = self::STATUS_PROCESSING;
        $issue->attempts = (int) $issue->attempts + 1;
        $issue->timemodified = time();
        $DB->update_record('local_credly_issues', $issue);

        $earnerid = self::earner_id((int) $user->id);
        try {
            $client = client::from_config()->set_issue_id((int) $issue->id);
            if ($mustcheckcredly) {
                $found = $client->find_badges($issue->templateid, $email, $earnerid);
                if ($found) {
                    return self::mark_issued($issue, $found[0], $mapping);
                }
            }
            $badge = $client->issue_badge([
                'recipient_email' => $email,
                'issued_to_first_name' => self::name_or_fallback($user->firstname, $email),
                'issued_to_last_name' => self::name_or_fallback($user->lastname, '-'),
                'badge_template_id' => $issue->templateid,
                'issued_at' => date('c'),
                'issuer_earner_id' => $earnerid,
                'suppress_badge_notification_email' => (bool) get_config('local_credly', 'suppresscredlyemail'),
            ]);
            if (empty($badge['id'])) {
                throw new api_exception(client::REASON_SERVER, 201, 'Credly response did not include a badge id', true);
            }
            return self::mark_issued($issue, $badge, $mapping);
        } catch (api_exception $e) {
            return self::handle_api_error($issue, $e, $retry, $email, $earnerid, $mapping);
        }
    }

    /**
     * Decide what to do after a failed API call.
     *
     * @param \stdClass $issue
     * @param api_exception $e
     * @param int $retry
     * @param string $email
     * @param string $earnerid
     * @param \stdClass $mapping
     * @return string resulting status
     */
    protected static function handle_api_error(
        \stdClass $issue,
        api_exception $e,
        int $retry,
        string $email,
        string $earnerid,
        \stdClass $mapping
    ): string {
        global $DB;
        $message = $e->apimessage;

        if ($e->reason === client::REASON_DUPLICATE) {
            // Credly says the student already has this badge: record it rather than fail.
            try {
                $found = client::from_config()->set_issue_id((int) $issue->id)->find_badges($issue->templateid, $email, $earnerid);
                if ($found) {
                    return self::mark_issued($issue, $found[0], $mapping);
                }
            } catch (api_exception $inner) {
                $message .= ' / ' . $inner->apimessage;
            }
            return self::fail($issue, 'duplicate', $message);
        }

        if (
            $e->reason === client::REASON_NOTFOUND
                || ($e->reason === client::REASON_VALIDATION && stripos($message, 'template') !== false)
        ) {
            if (
                $DB->record_exists('local_credly_templates', ['templateid' => $issue->templateid])
                    && $e->reason === client::REASON_NOTFOUND
            ) {
                $DB->set_field('local_credly_templates', 'available', 0, ['templateid' => $issue->templateid]);
            }
            return self::fail($issue, 'templateunavailable', get_string('error:templateunavailable', 'local_credly') .
                ' (' . $message . ')');
        }

        if ($e->is_retryable()) {
            $maxretries = (int) get_config('local_credly', 'maxretries');
            if ($retry < $maxretries) {
                $delay = min(DAYSECS, 300 * (2 ** $retry));
                // Still pending: the next attempt checks Credly for the badge before posting again,
                // so a request that timed out after Credly accepted it does not create a duplicate.
                self::set_status($issue, self::STATUS_PENDING, $e->reason, $message);
                self::queue_task((int) $issue->id, $retry + 1, $delay);
                return self::STATUS_PENDING;
            }
        }
        return self::fail($issue, $e->reason, $message);
    }

    /**
     * Store a successful issue and notify the student.
     *
     * @param \stdClass $issue
     * @param array $badge Credly badge data
     * @param \stdClass $mapping
     * @return string
     */
    protected static function mark_issued(\stdClass $issue, array $badge, \stdClass $mapping): string {
        global $DB;
        $issue->status = self::STATUS_ISSUED;
        $issue->credlybadgeid = \core_text::substr((string) $badge['id'], 0, 64);
        $issue->badgeurl = self::badge_url($badge);
        if (!empty($badge['badge_template']['name'])) {
            $issue->templatename = $badge['badge_template']['name'];
        }
        $issue->errorcode = null;
        $issue->errormessage = null;
        $issue->timeissued = time();
        $issue->timemodified = time();
        self::apply_credly_state($issue, $badge);
        $DB->update_record('local_credly_issues', $issue);
        self::notify($issue, $mapping);
        return self::STATUS_ISSUED;
    }

    /**
     * The best link to give the student for their badge.
     *
     * @param array $badge Credly badge data
     * @return string
     */
    public static function badge_url(array $badge): string {
        if (client::is_demo()) {
            return \local_credly\api\demo::badge_url((string) $badge['id']);
        }
        foreach (['accept_badge_url', 'badge_url', 'url'] as $field) {
            if (!empty($badge[$field]) && is_string($badge[$field]) && strpos($badge[$field], 'https://') === 0) {
                return $badge[$field];
            }
        }
        return client::get_site_url() . '/badges/' . rawurlencode((string) $badge['id']);
    }

    /**
     * Send the Moodle notification for an issued badge, if enabled.
     *
     * @param \stdClass $issue
     * @param \stdClass $mapping
     * @return bool whether a message was sent
     */
    public static function notify(\stdClass $issue, \stdClass $mapping): bool {
        global $DB;
        if ($issue->notified || empty(get_config('local_credly', 'notifystudents')) || empty($mapping->notify)) {
            return false;
        }
        $user = $DB->get_record('user', ['id' => $issue->userid, 'deleted' => 0]);
        $course = $DB->get_record('course', ['id' => $issue->courseid]);
        if (!$user || !$course) {
            return false;
        }
        $context = \context_course::instance($course->id);
        $a = (object) [
            'firstname' => $user->firstname,
            'coursename' => format_string($course->fullname, true, ['context' => $context]),
            'badgename' => format_string($issue->templatename, true, ['context' => $context]),
            'badgeurl' => $issue->badgeurl,
        ];
        $message = new \core\message\message();
        $message->component = 'local_credly';
        $message->name = 'badgeissued';
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->subject = get_string('notification:subject', 'local_credly', $a);
        $message->fullmessage = get_string('notification:body', 'local_credly', $a);
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = get_string('notification:bodyhtml', 'local_credly', (object) [
            'firstname' => s($a->firstname),
            'coursename' => $a->coursename,
            'badgename' => $a->badgename,
            'badgeurl' => s($a->badgeurl),
        ]);
        $message->smallmessage = get_string('notification:small', 'local_credly', $a);
        $message->notification = 1;
        $message->contexturl = $issue->badgeurl;
        $message->contexturlname = get_string('notification:linkname', 'local_credly');
        $message->courseid = $course->id;
        $sent = (bool) message_send($message);
        if ($sent) {
            $DB->set_field('local_credly_issues', 'notified', 1, ['id' => $issue->id]);
            $issue->notified = 1;
        }
        return $sent;
    }

    /**
     * Let an administrator retry a failed issue.
     *
     * @param int $issueid
     * @return bool true when the retry was queued
     */
    public static function retry(int $issueid): bool {
        global $DB;
        $issue = $DB->get_record('local_credly_issues', ['id' => $issueid]);
        if (!$issue || $issue->status !== self::STATUS_FAILED) {
            return false;
        }
        self::set_status($issue, self::STATUS_PENDING, null, null);
        self::queue_task($issueid);
        return true;
    }

    /**
     * Download the organisation's active templates into the local table.
     *
     * Templates no longer returned (archived or deleted in Credly) are kept but marked unavailable.
     *
     * @return int number of active templates
     */
    public static function sync_templates(): int {
        global $DB;
        $templates = client::from_config()->get_badge_templates();
        $now = time();
        $seen = [];
        foreach ($templates as $data) {
            if (empty($data['id'])) {
                continue;
            }
            $record = (object) [
                'templateid' => \core_text::substr((string) $data['id'], 0, 64),
                'name' => \core_text::substr((string) ($data['name'] ?? $data['id']), 0, 1333),
                'state' => \core_text::substr((string) ($data['state'] ?? 'active'), 0, 20),
                'imageurl' => $data['image_url'] ?? null,
                'url' => $data['url'] ?? null,
                'available' => ($data['state'] ?? 'active') === 'active' ? 1 : 0,
                'timesynced' => $now,
            ];
            if ($existing = $DB->get_record('local_credly_templates', ['templateid' => $record->templateid])) {
                $record->id = $existing->id;
                $DB->update_record('local_credly_templates', $record);
            } else {
                $DB->insert_record('local_credly_templates', $record);
            }
            $seen[] = $record->templateid;
        }
        if ($seen) {
            [$notin, $params] = $DB->get_in_or_equal($seen, SQL_PARAMS_NAMED, 't', false);
            $DB->set_field_select('local_credly_templates', 'available', 0, "templateid $notin", $params);
        } else {
            $DB->set_field('local_credly_templates', 'available', 0, []);
        }
        set_config('lastsync', $now, 'local_credly');
        return count($seen);
    }

    /**
     * Find passing grades whose badge was not queued (for example missed events) and queue them.
     *
     * Only grades changed after the mapping was created are considered, so adding a mapping does
     * not award badges for attempts made before it existed.
     *
     * @param int $limit maximum number of grades to check in one run
     * @return int number of issues queued
     */
    public static function catch_up(int $limit = 500): int {
        global $DB;
        if (!self::is_enabled()) {
            return 0;
        }
        $sql = "SELECT gg.id, gg.itemid, gg.userid
                  FROM {local_credly_mappings} m
                  JOIN {grade_grades} gg ON gg.itemid = m.gradeitemid
                 WHERE m.autoissue = 1
                   AND gg.finalgrade IS NOT NULL
                   AND COALESCE(gg.timemodified, 0) >= m.timecreated
                   AND NOT EXISTS (
                        SELECT 1
                          FROM {local_credly_issues} i
                         WHERE i.userid = gg.userid
                           AND i.templateid = m.templateid
                           AND i.status <> :cancelled)
              ORDER BY gg.id";
        $rs = $DB->get_recordset_sql($sql, ['cancelled' => self::STATUS_CANCELLED], 0, $limit);
        $queued = 0;
        $done = [];
        foreach ($rs as $row) {
            $key = $row->itemid . '-' . $row->userid;
            if (isset($done[$key])) {
                continue;
            }
            $done[$key] = true;
            $queued += count(self::evaluate_grade((int) $row->itemid, (int) $row->userid));
        }
        $rs->close();

        // Recover requests interrupted mid-flight (for example a PHP timeout while waiting for Credly).
        // The task looks the badge up in Credly before posting again, so this cannot create a duplicate.
        $stale = $DB->get_fieldset_select(
            'local_credly_issues',
            'id',
            'status = :status AND timemodified < :cutoff',
            ['status' => self::STATUS_PROCESSING, 'cutoff' => time() - HOURSECS]
        );
        foreach ($stale as $issueid) {
            self::queue_task((int) $issueid);
        }
        return $queued;
    }

    /**
     * Copy the badge state reported by Credly onto an issue record (not saved).
     *
     * @param \stdClass $issue
     * @param array $badge Credly badge data
     */
    protected static function apply_credly_state(\stdClass $issue, array $badge): void {
        $state = strtolower((string) ($badge['state'] ?? ''));
        if (in_array($state, self::CREDLY_STATES, true)) {
            $issue->credlystate = $state;
        }
        if ($state === 'accepted') {
            $accepted = !empty($badge['accepted_at']) ? strtotime((string) $badge['accepted_at']) : false;
            $issue->timeaccepted = $accepted ?: ($issue->timeaccepted ?? time());
        } else {
            $issue->timeaccepted = null;
        }
        $issue->timestatechecked = time();
    }

    /**
     * Ask Credly for the current state of issued badges (pending, accepted, rejected or revoked).
     *
     * Badges still waiting for the earner are checked on every run. Accepted badges are checked
     * again after a week so a later revocation shows up too. Rejected and revoked badges are final.
     *
     * @param int $limit maximum number of badges to check
     * @return int number of badges checked
     */
    public static function refresh_credly_states(int $limit = 200): int {
        global $DB;
        $sql = "status = :issued AND credlybadgeid IS NOT NULL
                AND (credlystate IS NULL OR credlystate = :pending
                     OR (credlystate = :accepted AND timestatechecked < :weekago))";
        $params = ['issued' => self::STATUS_ISSUED, 'pending' => 'pending', 'accepted' => 'accepted',
            'weekago' => time() - WEEKSECS];
        $issues = $DB->get_records_select('local_credly_issues', $sql, $params, 'timestatechecked ASC, id ASC', '*', 0, $limit);
        if (!$issues) {
            return 0;
        }
        $client = client::from_config();
        $checked = 0;
        foreach ($issues as $issue) {
            try {
                $badge = $client->set_issue_id((int) $issue->id)->get_badge((string) $issue->credlybadgeid);
            } catch (api_exception $e) {
                if ($e->reason === client::REASON_AUTH || $e->reason === client::REASON_RATELIMIT) {
                    break;
                }
                $DB->set_field('local_credly_issues', 'timestatechecked', time(), ['id' => $issue->id]);
                continue;
            }
            $update = (object) ['id' => $issue->id, 'timeaccepted' => $issue->timeaccepted];
            self::apply_credly_state($update, $badge);
            $DB->update_record('local_credly_issues', $update);
            $checked++;
        }
        return $checked;
    }

    /**
     * Stable, non-personal id sent to Credly as issuer_earner_id to help detect duplicates.
     *
     * @param int $userid
     * @return string
     */
    public static function earner_id(int $userid): string {
        global $CFG;
        return 'moodle-' . substr(sha1((string) ($CFG->siteidentifier ?? $CFG->wwwroot)), 0, 12) . '-' . $userid;
    }

    /**
     * Credly requires first and last names; fall back when a profile field is blank.
     *
     * @param string|null $value
     * @param string $fallback
     * @return string
     */
    protected static function name_or_fallback(?string $value, string $fallback): string {
        $value = trim((string) $value);
        return $value !== '' ? $value : $fallback;
    }

    /**
     * Mark an issue as failed.
     *
     * @param \stdClass $issue
     * @param string $code
     * @param string $message
     * @return string
     */
    protected static function fail(\stdClass $issue, string $code, string $message): string {
        return self::set_status($issue, self::STATUS_FAILED, $code, $message);
    }

    /**
     * Update the status of an issue.
     *
     * @param \stdClass $issue
     * @param string $status
     * @param string|null $code
     * @param string|null $message
     * @return string the status
     */
    protected static function set_status(\stdClass $issue, string $status, ?string $code, ?string $message): string {
        global $DB;
        $issue->status = $status;
        $issue->errorcode = $code === null ? null : \core_text::substr($code, 0, 40);
        $issue->errormessage = $message;
        $issue->timemodified = time();
        $DB->update_record('local_credly_issues', $issue);
        return $status;
    }
}
