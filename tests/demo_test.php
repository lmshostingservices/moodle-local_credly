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
 * Tests for Demo mode.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_credly;

use local_credly\api\client;
use local_credly\api\demo;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/gradelib.php');

/**
 * Demo mode simulates Credly inside Moodle and never makes a network request.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_credly\api\demo
 * @covers     \local_credly\api\client
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_credly\api\demo::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_credly\api\client::class)]
final class demo_test extends \advanced_testcase {
    /** Active demo template. */
    public const TEMPLATE = 'demo-0000-4000-8000-000000000001';

    /** @var \stdClass */
    protected $course;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('enabled', 1, 'local_credly');
        set_config('environment', 'demo', 'local_credly');
        set_config('maxretries', 5, 'local_credly');
        $this->course = $this->getDataGenerator()->create_course();
    }

    /**
     * Map an assignment to the demo template with an 80% pass mark.
     *
     * @return \stdClass assignment instance
     */
    protected function mapped_assignment(): \stdClass {
        global $DB;
        $mod = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id, 'grade' => 100]);
        $item = \grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'assign', 'iteminstance' => $mod->id,
            'courseid' => $this->course->id, 'itemnumber' => 0]);
        $DB->insert_record('local_credly_mappings', (object) [
            'courseid' => $this->course->id, 'gradeitemid' => $item->id, 'templateid' => self::TEMPLATE,
            'passmode' => manager::PASSMODE_CUSTOM, 'passpercent' => 80, 'autoissue' => 1, 'notify' => 1,
            'usermodified' => 2, 'timecreated' => time() - 10, 'timemodified' => time() - 10,
        ]);
        return $mod;
    }

    /**
     * Grade a student.
     *
     * @param \stdClass $mod
     * @param int $userid
     * @param float $grade
     */
    protected function grade(\stdClass $mod, int $userid, float $grade): void {
        grade_update('mod/assign', $this->course->id, 'mod', 'assign', $mod->id, 0, ['userid' => $userid, 'rawgrade' => $grade]);
    }

    /**
     * Run due ad hoc tasks (including delayed retries) quietly.
     */
    protected function run_tasks(): void {
        global $DB;
        $DB->set_field('task_adhoc', 'nextruntime', time() - 1, ['component' => 'local_credly']);
        ob_start();
        $this->runAdhocTasks();
        ob_end_clean();
    }

    public function test_demo_needs_no_credentials(): void {
        $this->assertTrue(manager::is_enabled());
        $this->assertTrue(client::is_demo());
        $this->assertSame(client::BASEURL_DEMO, client::get_base_url());
        $this->assertSame(4, client::from_config()->test_connection());
        $this->assertSame(3, manager::sync_templates());
    }

    public function test_demo_ignores_real_credentials_and_base_url_override(): void {
        global $CFG;
        set_config('apitoken', 'real-looking-token', 'local_credly');
        set_config('organisationid', 'real-org', 'local_credly');
        $CFG->local_credly_apibaseurl = 'https://example.com/v1';
        $this->assertSame(client::BASEURL_DEMO, client::get_base_url());
        $this->assertSame(4, client::from_config()->test_connection());
    }

    public function test_demo_issues_badge_once_with_link_inside_moodle(): void {
        global $DB;
        manager::sync_templates();
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student', ['email' => 'demo.student@example.com']);
        $mod = $this->mapped_assignment();
        $sink = $this->redirectMessages();
        $this->grade($mod, $student->id, 85);
        $this->run_tasks();

        $issue = $DB->get_record('local_credly_issues', ['userid' => $student->id]);
        $this->assertEquals(manager::STATUS_ISSUED, $issue->status);
        $this->assertStringStartsWith('demo-', $issue->credlybadgeid);
        $this->assertStringContainsString('/local/credly/demo.php?badge=', $issue->badgeurl);
        $this->assertCount(1, $sink->get_messages());

        $state = demo::get_state();
        $this->assertCount(1, $state['badges']);
        $this->assertStringNotContainsString('demo.student@example.com', (string) get_config('local_credly', 'demostate'));
        $this->assertStringNotContainsString($student->firstname, (string) get_config('local_credly', 'demostate'));

        // A second attempt never creates a second badge.
        $this->grade($mod, $student->id, 95);
        $this->run_tasks();
        $this->assertCount(1, demo::get_state()['badges']);
    }

    public function test_demo_outage_email_retries_then_issues(): void {
        global $DB;
        manager::sync_templates();
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student', ['email' => demo::OUTAGE_EMAIL]);
        $mod = $this->mapped_assignment();
        $this->grade($mod, $student->id, 90);
        for ($i = 0; $i < demo::OUTAGES; $i++) {
            $this->run_tasks();
            $status = $DB->get_field('local_credly_issues', 'status', ['userid' => $student->id]);
            $this->assertEquals(manager::STATUS_PENDING, $status);
        }
        $this->run_tasks();
        $this->assertEquals(manager::STATUS_ISSUED, $DB->get_field('local_credly_issues', 'status', ['userid' => $student->id]));
        $this->assertGreaterThanOrEqual(demo::OUTAGES, $DB->count_records('local_credly_log'));
    }

    public function test_demo_duplicate_is_recognised(): void {
        $client = client::from_config();
        $badge = ['recipient_email' => 'a@example.com', 'issued_to_first_name' => 'A', 'issued_to_last_name' => 'B',
            'badge_template_id' => self::TEMPLATE, 'issued_at' => date('c')];
        $client->issue_badge($badge);
        try {
            $client->issue_badge($badge);
            $this->fail('Duplicate badge was accepted');
        } catch (api\api_exception $e) {
            $this->assertSame(client::REASON_DUPLICATE, $e->reason);
        }
        $this->assertCount(1, $client->find_badges(self::TEMPLATE, 'A@example.com'));
    }

    public function test_demo_acceptance_status(): void {
        global $DB;
        manager::sync_templates();
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $mod = $this->mapped_assignment();
        $this->grade($mod, $student->id, 90);
        $this->run_tasks();
        $issue = $DB->get_record('local_credly_issues', ['userid' => $student->id]);
        $this->assertSame('pending', $issue->credlystate);
        $this->assertTrue(demo::accept($issue->credlybadgeid));
        $this->assertFalse(demo::accept($issue->credlybadgeid));
        $this->assertSame(1, manager::refresh_credly_states());
        $this->assertSame('accepted', $DB->get_field('local_credly_issues', 'credlystate', ['id' => $issue->id]));
    }

    public function test_reset_and_privacy_forget(): void {
        $client = client::from_config();
        $client->issue_badge(['recipient_email' => 'a@example.com', 'issued_to_first_name' => 'A', 'issued_to_last_name' => 'B',
            'badge_template_id' => self::TEMPLATE, 'issued_at' => date('c'), 'issuer_earner_id' => manager::earner_id(42)]);
        $client->issue_badge(['recipient_email' => 'c@example.com', 'issued_to_first_name' => 'C', 'issued_to_last_name' => 'D',
            'badge_template_id' => self::TEMPLATE, 'issued_at' => date('c'), 'issuer_earner_id' => manager::earner_id(43)]);
        demo::forget_users([42]);
        $this->assertCount(1, demo::get_state()['badges']);
        demo::reset();
        $this->assertCount(0, demo::get_state()['badges']);
        $this->assertSame(demo::OUTAGES, demo::get_state()['fail'][demo::OUTAGE_EMAIL]);
    }
}
