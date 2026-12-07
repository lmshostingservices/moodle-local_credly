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
 * Tests for the badge issuing workflow.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_credly;

use local_credly\api\client;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/fake_credly.php');
require_once($CFG->libdir . '/gradelib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_credly\manager::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_credly\observer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_credly\api\client::class)]
/**
 * Tests for the assessment-to-badge workflow against a fake Credly API.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_credly\manager
 * @covers     \local_credly\observer
 * @covers     \local_credly\api\client
 */
final class manager_test extends \advanced_testcase {
    /** Template used in tests. */
    public const TEMPLATE = 'aaaaaaaa-1111-4111-8111-aaaaaaaaaaaa';

    /** @var fake_credly */
    protected $credly;
    /** @var \stdClass */
    protected $course;
    /** @var \stdClass */
    protected $student;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('enabled', 1, 'local_credly');
        set_config('organisationid', 'org-test', 'local_credly');
        set_config('apitoken', 'secret-token', 'local_credly');
        set_config('environment', 'sandbox', 'local_credly');
        set_config('notifystudents', 1, 'local_credly');
        set_config('suppresscredlyemail', 1, 'local_credly');
        set_config('maxretries', 2, 'local_credly');

        $this->credly = new fake_credly();
        $this->credly->templates[self::TEMPLATE] = ['id' => self::TEMPLATE, 'name' => 'Workshop Graduate', 'state' => 'active'];
        client::set_test_handler($this->credly);
        manager::sync_templates();

        $this->course = $this->getDataGenerator()->create_course(['fullname' => 'First Aid Workshop']);
        $this->student = $this->getDataGenerator()->create_and_enrol(
            $this->course,
            'student',
            ['firstname' => 'Sam', 'lastname' => 'Student', 'email' => 'sam.student@example.com']
        );
    }

    protected function tearDown(): void {
        client::set_test_handler(null);
        parent::tearDown();
    }

    /**
     * Create a graded activity (out of 100 by default) and map it.
     *
     * @param string $modname
     * @param array $mapping overrides
     * @param array $modoptions
     * @return array [module instance, grade_item, mapping]
     */
    protected function make_mapped_activity(string $modname = 'assign', array $mapping = [], array $modoptions = []): array {
        global $DB;
        $mod = $this->getDataGenerator()->create_module($modname, ['course' => $this->course->id, 'grade' => 100] + $modoptions);
        $item = \grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => $modname, 'iteminstance' => $mod->id,
            'courseid' => $this->course->id, 'itemnumber' => 0]);
        $record = (object) ($mapping + [
            'courseid' => $this->course->id,
            'gradeitemid' => $item->id,
            'templateid' => self::TEMPLATE,
            'passmode' => manager::PASSMODE_CUSTOM,
            'passpercent' => 80,
            'autoissue' => 1,
            'notify' => 1,
            'usermodified' => 2,
            'timecreated' => time() - 10,
            'timemodified' => time() - 10,
        ]);
        $record->id = $DB->insert_record('local_credly_mappings', $record);
        return [$mod, $item, $record];
    }

    /**
     * Give a grade as the activity would (raw grade through the gradebook API).
     *
     * @param string $modname
     * @param \stdClass $mod
     * @param float $grade
     * @param int|null $userid
     */
    protected function grade(string $modname, \stdClass $mod, float $grade, ?int $userid = null): void {
        grade_update(
            'mod/' . $modname,
            $this->course->id,
            'mod',
            $modname,
            $mod->id,
            0,
            ['userid' => $userid ?? $this->student->id, 'rawgrade' => $grade]
        );
    }

    /**
     * Get the student's issue record.
     *
     * @return \stdClass|false
     */
    protected function issue() {
        global $DB;
        return $DB->get_record('local_credly_issues', ['userid' => $this->student->id, 'templateid' => self::TEMPLATE]);
    }

    public function test_79_percent_does_not_issue(): void {
        [$mod] = $this->make_mapped_activity();
        $this->grade('assign', $mod, 79);
        $this->run_tasks();
        $this->assertFalse($this->issue());
        $this->assertSame(0, $this->credly->post_count());
    }

    public function test_79_99_percent_does_not_issue(): void {
        [$mod] = $this->make_mapped_activity();
        $this->grade('assign', $mod, 79.99);
        $this->run_tasks();
        $this->assertFalse($this->issue());
    }

    public function test_80_percent_issues_badge_and_notifies(): void {
        [$mod] = $this->make_mapped_activity();
        $sink = $this->redirectMessages();
        $this->grade('assign', $mod, 80);

        // Grading only queues a task: no API call while the grade is saved.
        $this->assertSame(0, $this->credly->post_count());
        $this->assertEquals(manager::STATUS_PENDING, $this->issue()->status);

        $this->run_tasks();
        $issue = $this->issue();
        $this->assertEquals(manager::STATUS_ISSUED, $issue->status);
        $this->assertNotEmpty($issue->credlybadgeid);
        $this->assertStringStartsWith('https://www.credly.com/badges/', $issue->badgeurl);
        $this->assertEquals('Workshop Graduate', $issue->templatename);
        $this->assertEquals(80, (float) $issue->gradepercent);
        $this->assertNotEmpty($issue->timeissued);

        $this->assertSame(1, $this->credly->post_count());
        $body = $this->credly->requests[array_key_last($this->credly->requests)][2];
        $this->assertSame('sam.student@example.com', $body['recipient_email']);
        $this->assertSame('Sam', $body['issued_to_first_name']);
        $this->assertSame('Student', $body['issued_to_last_name']);
        $this->assertSame(self::TEMPLATE, $body['badge_template_id']);
        $this->assertTrue($body['suppress_badge_notification_email']);
        $this->assertEqualsCanonicalizing(['recipient_email', 'issued_to_first_name', 'issued_to_last_name',
            'badge_template_id', 'issued_at', 'issuer_earner_id', 'suppress_badge_notification_email'], array_keys($body));
        $this->assertStringStartsWith(
            'https://sandbox-api.credly.com/v1/organizations/org-test/badges',
            $this->credly->requests[array_key_last($this->credly->requests)][1]
        );

        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame('Congratulations! You have earned your digital badge', $messages[0]->subject);
        $this->assertStringContainsString('Hi Sam,', $messages[0]->fullmessage);
        $this->assertStringContainsString('First Aid Workshop', $messages[0]->fullmessage);
        $this->assertStringContainsString('Workshop Graduate', $messages[0]->fullmessage);
        $this->assertStringContainsString($issue->badgeurl, $messages[0]->fullmessage);
        $this->assertEquals(1, $this->issue()->notified);
    }

    public function test_100_percent_issues(): void {
        [$mod] = $this->make_mapped_activity();
        $this->grade('assign', $mod, 100);
        $this->run_tasks();
        $this->assertEquals(manager::STATUS_ISSUED, $this->issue()->status);
    }

    public function test_repeated_attempts_do_not_duplicate(): void {
        [$mod] = $this->make_mapped_activity();
        $sink = $this->redirectMessages();
        $this->grade('assign', $mod, 85);
        $this->run_tasks();
        $this->grade('assign', $mod, 95);
        $this->grade('assign', $mod, 90);
        $this->run_tasks();
        manager::catch_up();
        $this->run_tasks();
        $this->assertSame(1, $this->credly->post_count());
        $this->assertCount(1, $sink->get_messages());
    }

    public function test_same_badge_on_two_assessments_issued_once(): void {
        [$mod1] = $this->make_mapped_activity();
        [$mod2] = $this->make_mapped_activity();
        $this->grade('assign', $mod1, 90);
        $this->grade('assign', $mod2, 90);
        $this->run_tasks();
        $this->assertSame(1, $this->credly->post_count());
    }

    public function test_fail_then_pass_issues(): void {
        [$mod] = $this->make_mapped_activity();
        $this->grade('assign', $mod, 50);
        $this->run_tasks();
        $this->assertFalse($this->issue());
        $this->grade('assign', $mod, 82);
        $this->run_tasks();
        $this->assertEquals(manager::STATUS_ISSUED, $this->issue()->status);
    }

    public function test_grade_lowered_before_sending_cancels(): void {
        [$mod] = $this->make_mapped_activity();
        $this->grade('assign', $mod, 85);
        $this->grade('assign', $mod, 40);
        $this->run_tasks();
        $this->assertEquals(manager::STATUS_CANCELLED, $this->issue()->status);
        $this->assertSame(0, $this->credly->post_count());
        // Passing again later reopens the record.
        $this->grade('assign', $mod, 88);
        $this->run_tasks();
        $this->assertEquals(manager::STATUS_ISSUED, $this->issue()->status);
    }

    public function test_manual_grade_override_in_gradebook(): void {
        [$mod, $item] = $this->make_mapped_activity();
        $this->grade('assign', $mod, 60);
        $this->run_tasks();
        $this->assertFalse($this->issue());
        // A teacher overrides the grade in the gradebook.
        $gradeitem = \grade_item::fetch(['id' => $item->id]);
        $gradeitem->update_final_grade($this->student->id, 81, 'gradebook');
        $this->run_tasks();
        $this->assertEquals(manager::STATUS_ISSUED, $this->issue()->status);
    }

    public function test_activity_grade_to_pass_mode(): void {
        [$mod, $item] = $this->make_mapped_activity('assign', ['passmode' => manager::PASSMODE_ACTIVITY]);
        $item->gradepass = 70;
        $item->update();
        $this->grade('assign', $mod, 69.5);
        $this->run_tasks();
        $this->assertFalse($this->issue());
        $this->grade('assign', $mod, 70);
        $this->run_tasks();
        $this->assertEquals(manager::STATUS_ISSUED, $this->issue()->status);
    }

    public function test_activity_mode_without_grade_to_pass_never_issues(): void {
        [$mod] = $this->make_mapped_activity('assign', ['passmode' => manager::PASSMODE_ACTIVITY]);
        $this->grade('assign', $mod, 100);
        $this->run_tasks();
        $this->assertFalse($this->issue());
    }

    public function test_quiz_with_non_100_maximum(): void {
        global $DB;
        [$quiz, $item] = $this->make_mapped_activity('quiz', [], ['sumgrades' => 10]);
        $item->grademax = 10;
        $item->update();
        $this->grade('quiz', $quiz, 7.9);
        $this->run_tasks();
        $this->assertFalse($this->issue());
        $this->grade('quiz', $quiz, 8);
        $this->run_tasks();
        $this->assertEquals(manager::STATUS_ISSUED, $this->issue()->status);
        $this->assertEquals(8, (float) $this->issue()->grade);
    }

    public function test_other_graded_activity_lesson(): void {
        // Any activity that writes to the gradebook works the same way (this is how the
        // LMS Labs AI Knowledge Check is supported): here a lesson.
        $this->setAdminUser();
        [$lesson] = $this->make_mapped_activity('lesson');
        $this->grade('lesson', $lesson, 92);
        $this->run_tasks();
        $this->assertEquals(manager::STATUS_ISSUED, $this->issue()->status);
    }

    public function test_autoissue_off_does_nothing(): void {
        [$mod] = $this->make_mapped_activity('assign', ['autoissue' => 0]);
        $this->grade('assign', $mod, 95);
        $this->run_tasks();
        $this->assertFalse($this->issue());
    }

    public function test_plugin_disabled_does_nothing(): void {
        set_config('enabled', 0, 'local_credly');
        [$mod] = $this->make_mapped_activity();
        $this->grade('assign', $mod, 95);
        $this->run_tasks();
        $this->assertFalse($this->issue());
    }

    public function test_notifications_off(): void {
        [$mod] = $this->make_mapped_activity('assign', ['notify' => 0]);
        $sink = $this->redirectMessages();
        $this->grade('assign', $mod, 95);
        $this->run_tasks();
        $this->assertEquals(manager::STATUS_ISSUED, $this->issue()->status);
        $this->assertCount(0, $sink->get_messages());
    }

    public function test_credly_email_used_when_not_suppressed(): void {
        set_config('suppresscredlyemail', 0, 'local_credly');
        [$mod] = $this->make_mapped_activity();
        $this->grade('assign', $mod, 95);
        $this->run_tasks();
        $body = $this->credly->requests[array_key_last($this->credly->requests)][2];
        $this->assertFalse($body['suppress_badge_notification_email']);
    }

    public function test_timeout_after_credly_created_badge_does_not_duplicate(): void {
        [$mod] = $this->make_mapped_activity();
        $sink = $this->redirectMessages();
        $this->credly->postqueue = ['timeout-after-create'];
        $this->grade('assign', $mod, 90);
        $this->run_tasks();
        $issue = $this->issue();
        $this->assertEquals(manager::STATUS_PENDING, $issue->status);
        $this->assertEquals(client::REASON_NETWORK, $issue->errorcode);

        // The retry is scheduled in the future; run it now.
        $this->run_delayed_tasks();
        $issue = $this->issue();
        $this->assertEquals(manager::STATUS_ISSUED, $issue->status);
        $this->assertSame(1, $this->credly->post_count(), 'The retry must find the badge instead of posting again');
        $this->assertCount(1, $this->credly->badges);
        $this->assertCount(1, $sink->get_messages());
    }

    public function test_outage_retries_then_succeeds(): void {
        [$mod] = $this->make_mapped_activity();
        $this->credly->postqueue = [[503, '<html>Service Unavailable</html>']];
        $this->grade('assign', $mod, 90);
        $this->run_tasks();
        $this->assertEquals(manager::STATUS_PENDING, $this->issue()->status);
        $this->run_delayed_tasks();
        $this->assertEquals(manager::STATUS_ISSUED, $this->issue()->status);
        $this->assertCount(1, $this->credly->badges);
    }

    public function test_rate_limit_exhausts_retries_then_admin_retry(): void {
        global $DB;
        [$mod] = $this->make_mapped_activity();
        $limited = [429, json_encode(['message' => 'Rate limit exceeded'])];
        $this->credly->postqueue = [$limited, $limited, $limited];
        $this->grade('assign', $mod, 90);
        $this->run_tasks();
        $this->run_delayed_tasks();
        $this->run_delayed_tasks();
        $issue = $this->issue();
        $this->assertEquals(manager::STATUS_FAILED, $issue->status);
        $this->assertEquals(client::REASON_RATELIMIT, $issue->errorcode);
        $this->assertEquals(3, $issue->attempts);
        $this->assertGreaterThanOrEqual(3, $DB->count_records('local_credly_log', ['httpcode' => 429]));

        // Administrator presses Retry.
        $this->assertTrue(manager::retry((int) $issue->id));
        $this->run_tasks();
        $this->assertEquals(manager::STATUS_ISSUED, $this->issue()->status);
        $this->assertCount(1, $this->credly->badges);
    }

    public function test_invalid_credentials_fail_and_are_logged(): void {
        global $DB;
        [$mod] = $this->make_mapped_activity();
        $this->credly->postqueue = [[401, json_encode(['message' => 'You need to sign in before continuing.'])]];
        $this->grade('assign', $mod, 90);
        $this->run_tasks();
        $issue = $this->issue();
        $this->assertEquals(manager::STATUS_FAILED, $issue->status);
        $this->assertEquals(client::REASON_AUTH, $issue->errorcode);
        $this->assertStringContainsString('sign in', $issue->errormessage);
        $log = $DB->get_record('local_credly_log', ['issueid' => $issue->id, 'httpcode' => 401]);
        $this->assertNotEmpty($log);
        $this->assertStringNotContainsString('secret-token', json_encode($DB->get_records('local_credly_log')));
    }

    public function test_deleted_template_fails_and_is_marked_unavailable(): void {
        global $DB;
        [$mod] = $this->make_mapped_activity();
        unset($this->credly->templates[self::TEMPLATE]);
        $this->grade('assign', $mod, 90);
        $this->run_tasks();
        $this->assertEquals(manager::STATUS_FAILED, $this->issue()->status);
        $this->assertEquals('templateunavailable', $this->issue()->errorcode);
        $this->assertEquals(0, $DB->get_field('local_credly_templates', 'available', ['templateid' => self::TEMPLATE]));
    }

    public function test_template_archived_by_sync(): void {
        global $DB;
        [$mod] = $this->make_mapped_activity();
        unset($this->credly->templates[self::TEMPLATE]);
        manager::sync_templates();
        $this->grade('assign', $mod, 90);
        $this->run_tasks();
        $this->assertEquals('templateunavailable', $this->issue()->errorcode);
        $this->assertSame(0, $this->credly->post_count());
    }

    public function test_invalid_email_fails_without_calling_credly(): void {
        global $DB;
        [$mod] = $this->make_mapped_activity();
        $DB->set_field('user', 'email', 'not-an-email', ['id' => $this->student->id]);
        $this->grade('assign', $mod, 90);
        $this->run_tasks();
        $this->assertEquals(manager::STATUS_FAILED, $this->issue()->status);
        $this->assertEquals('invalidemail', $this->issue()->errorcode);
        $this->assertSame(0, $this->credly->post_count());

        // After the email is fixed an administrator can retry.
        $DB->set_field('user', 'email', 'sam.fixed@example.com', ['id' => $this->student->id]);
        manager::retry((int) $this->issue()->id);
        $this->run_tasks();
        $this->assertEquals(manager::STATUS_ISSUED, $this->issue()->status);
    }

    public function test_credly_validation_error_for_email(): void {
        [$mod] = $this->make_mapped_activity();
        $this->credly->postqueue = [[422, json_encode(['message' => 'Validation failed: Recipient email is invalid',
            'errors' => [['attribute' => 'recipient_email', 'messages' => ['is invalid']]]])]];
        $this->grade('assign', $mod, 90);
        $this->run_tasks();
        $issue = $this->issue();
        $this->assertEquals(manager::STATUS_FAILED, $issue->status);
        $this->assertEquals(client::REASON_VALIDATION, $issue->errorcode);
        $this->assertStringContainsString('recipient_email: is invalid', $issue->errormessage);
    }

    public function test_badge_already_in_credly_is_recorded_not_duplicated(): void {
        // The student was already given this badge outside Moodle (for example by the existing LMS).
        $this->credly->badges['existing-1'] = ['id' => 'existing-1', 'state' => 'accepted',
            'recipient_email' => 'sam.student@example.com', 'badge_template_id' => self::TEMPLATE,
            'badge_url' => 'https://www.credly.com/badges/existing-1'];
        [$mod] = $this->make_mapped_activity();
        $this->grade('assign', $mod, 90);
        $this->run_tasks();
        $issue = $this->issue();
        $this->assertEquals(manager::STATUS_ISSUED, $issue->status);
        $this->assertEquals('existing-1', $issue->credlybadgeid);
        $this->assertCount(1, $this->credly->badges);
    }

    public function test_failed_student_never_gets_badge_from_catch_up(): void {
        [$mod] = $this->make_mapped_activity();
        $this->grade('assign', $mod, 79);
        manager::catch_up();
        $this->run_tasks();
        $this->assertFalse($this->issue());
    }

    public function test_catch_up_finds_missed_pass(): void {
        global $DB;
        [$mod, $item] = $this->make_mapped_activity();
        // Simulate a grade written without the event (e.g. a direct import) by removing the queued work.
        $this->grade('assign', $mod, 90);
        $DB->delete_records('local_credly_issues');
        $DB->delete_records('task_adhoc', ['component' => 'local_credly']);
        $this->assertSame(1, manager::catch_up());
        $this->run_tasks();
        $this->assertEquals(manager::STATUS_ISSUED, $this->issue()->status);
    }

    public function test_catch_up_ignores_grades_before_mapping(): void {
        global $DB;
        [$mod, $item, $mapping] = $this->make_mapped_activity();
        $this->grade('assign', $mod, 90);
        $DB->delete_records('local_credly_issues');
        $DB->delete_records('task_adhoc', ['component' => 'local_credly']);
        $DB->set_field('local_credly_mappings', 'timecreated', time() + 100, ['id' => $mapping->id]);
        $this->assertSame(0, manager::catch_up());
    }

    public function test_interrupted_request_is_recovered_without_duplicate(): void {
        global $DB;
        [$mod] = $this->make_mapped_activity();
        $this->credly->postqueue = ['timeout-after-create'];
        $this->grade('assign', $mod, 90);
        $DB->delete_records('task_adhoc', ['component' => 'local_credly']);
        // Simulate PHP dying mid-request: Credly created the badge but Moodle still says "processing".
        $issue = $this->issue();
        $this->credly->postqueue = [];
        $this->credly->badges['x'] = ['id' => 'x', 'state' => 'pending', 'recipient_email' => 'sam.student@example.com',
            'badge_template_id' => self::TEMPLATE];
        $DB->update_record('local_credly_issues', (object) ['id' => $issue->id, 'status' => manager::STATUS_PROCESSING,
            'timemodified' => time() - 2 * HOURSECS, 'attempts' => 1]);
        manager::catch_up();
        $this->run_tasks();
        $this->assertEquals(manager::STATUS_ISSUED, $this->issue()->status);
        $this->assertEquals('x', $this->issue()->credlybadgeid);
        $this->assertSame(0, $this->credly->post_count());
    }

    public function test_suspended_user_fails(): void {
        global $DB;
        [$mod] = $this->make_mapped_activity();
        $DB->set_field('user', 'suspended', 1, ['id' => $this->student->id]);
        $this->grade('assign', $mod, 90);
        $this->run_tasks();
        $this->assertEquals('usersuspended', $this->issue()->errorcode);
        $this->assertSame(0, $this->credly->post_count());
    }

    public function test_retry_only_failed(): void {
        [$mod] = $this->make_mapped_activity();
        $this->grade('assign', $mod, 90);
        $this->run_tasks();
        $this->assertFalse(manager::retry((int) $this->issue()->id));
    }

    public function test_new_badge_is_pending_in_credly(): void {
        [$mod] = $this->make_mapped_activity();
        $this->grade('assign', $mod, 90);
        $this->run_tasks();
        $issue = $this->issue();
        $this->assertSame('pending', $issue->credlystate);
        $this->assertNull($issue->timeaccepted);
        $this->assertGreaterThan(0, (int) $issue->timestatechecked);
    }

    public function test_refresh_states_records_acceptance_rejection_and_revocation(): void {
        global $DB;
        [$mod] = $this->make_mapped_activity();
        $this->grade('assign', $mod, 90);
        $this->run_tasks();
        $issue = $this->issue();

        // Still pending: stays pending.
        $this->assertSame(1, manager::refresh_credly_states());
        $this->assertSame('pending', $this->issue()->credlystate);

        // The earner accepts on Credly.
        $this->credly->badges[$issue->credlybadgeid]['state'] = 'accepted';
        $this->credly->badges[$issue->credlybadgeid]['accepted_at'] = '2026-12-03T09:30:00+08:00';
        $this->assertSame(1, manager::refresh_credly_states());
        $issue = $this->issue();
        $this->assertSame('accepted', $issue->credlystate);
        $this->assertEquals(strtotime('2026-12-03T09:30:00+08:00'), $issue->timeaccepted);

        // Accepted badges are not re-checked within a week.
        $this->assertSame(0, manager::refresh_credly_states());

        // After a week they are, so a revocation shows up.
        $DB->set_field('local_credly_issues', 'timestatechecked', time() - WEEKSECS - 1, ['id' => $issue->id]);
        $this->credly->badges[$issue->credlybadgeid]['state'] = 'revoked';
        $this->assertSame(1, manager::refresh_credly_states());
        $this->assertSame('revoked', $this->issue()->credlystate);
        $this->assertNull($this->issue()->timeaccepted);

        // Revoked is final: no more requests.
        $DB->set_field('local_credly_issues', 'timestatechecked', 0, ['id' => $issue->id]);
        $this->assertSame(0, manager::refresh_credly_states());
    }

    public function test_refresh_states_skips_failed_lookups_and_stops_on_auth_error(): void {
        global $DB;
        [$mod] = $this->make_mapped_activity();
        $this->grade('assign', $mod, 90);
        $this->run_tasks();
        $issue = $this->issue();
        // Badge deleted in Credly: lookup 404s, record keeps its state but is marked checked.
        unset($this->credly->badges[$issue->credlybadgeid]);
        $DB->set_field('local_credly_issues', 'timestatechecked', 0, ['id' => $issue->id]);
        $this->assertSame(0, manager::refresh_credly_states());
        $this->assertSame('pending', $this->issue()->credlystate);
        $this->assertGreaterThan(0, (int) $this->issue()->timestatechecked);

        $this->credly->getresponse = [401, json_encode(['message' => 'You specified an invalid authorization token.'])];
        $this->assertSame(0, manager::refresh_credly_states());
    }

    public function test_connection_and_template_sync(): void {
        global $DB;
        $this->credly->templates['bbbb'] = ['id' => 'bbbb', 'name' => 'Advanced', 'state' => 'active',
            'image_url' => 'https://images.credly.com/x.png'];
        $this->assertSame(2, client::from_config()->test_connection());
        $this->assertSame(2, manager::sync_templates());
        $this->assertEquals(2, $DB->count_records('local_credly_templates', ['available' => 1]));
        $first = $this->credly->requests[array_key_last($this->credly->requests)];
        $this->assertStringContainsString('filter=state%3A%3Aactive', $first[1]);

        $this->credly->getresponse = [401, json_encode(['message' => 'You need to sign in before continuing.'])];
        try {
            client::from_config()->test_connection();
            $this->fail('Expected exception');
        } catch (\local_credly\api\api_exception $e) {
            $this->assertEquals(client::REASON_AUTH, $e->reason);
        }
    }

    public function test_not_configured(): void {
        set_config('apitoken', '', 'local_credly');
        $this->assertFalse(manager::is_enabled());
        $this->expectException(\local_credly\api\api_exception::class);
        client::from_config();
    }

    public function test_http_is_refused(): void {
        $this->expectException(\coding_exception::class);
        new client('http://api.credly.com/v1', 'x', 'y');
    }

    /**
     * Run ad hoc tasks that were scheduled in the future (automatic retries).
     */
    protected function run_delayed_tasks(): void {
        global $DB;
        $DB->set_field('task_adhoc', 'nextruntime', time() - 1, ['component' => 'local_credly']);
        $this->run_tasks();
    }

    /**
     * Run due ad hoc tasks, hiding their progress output.
     */
    protected function run_tasks(): void {
        ob_start();
        $this->runAdhocTasks();
        ob_end_clean();
    }
}
