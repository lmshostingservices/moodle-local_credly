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
 * End-to-end tests with real quiz attempts and assignment grading.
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
require_once($CFG->dirroot . '/mod/assign/locallib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

/**
 * End-to-end tests: a real quiz attempt and real assignment marking lead to a badge.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_credly\observer
 * @covers     \local_credly\manager
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_credly\observer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_credly\manager::class)]
final class integration_test extends \advanced_testcase {
    /** Template id. */
    public const TEMPLATE = 'cccccccc-2222-4222-8222-cccccccccccc';

    /** @var fake_credly */
    protected $credly;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('enabled', 1, 'local_credly');
        set_config('organisationid', 'org-test', 'local_credly');
        set_config('apitoken', 'token', 'local_credly');
        set_config('notifystudents', 1, 'local_credly');
        set_config('suppresscredlyemail', 1, 'local_credly');
        set_config('maxretries', 3, 'local_credly');
        $this->credly = new fake_credly();
        $this->credly->templates[self::TEMPLATE] = ['id' => self::TEMPLATE, 'name' => 'Certified Workshop Badge',
            'state' => 'active'];
        client::set_test_handler($this->credly);
        manager::sync_templates();
    }

    protected function tearDown(): void {
        client::set_test_handler(null);
        parent::tearDown();
    }

    /**
     * Map a grade item to the template.
     *
     * @param int $courseid
     * @param int $gradeitemid
     * @param array $overrides
     */
    protected function map(int $courseid, int $gradeitemid, array $overrides = []): void {
        global $DB;
        $DB->insert_record('local_credly_mappings', (object) ($overrides + [
            'courseid' => $courseid, 'gradeitemid' => $gradeitemid, 'templateid' => self::TEMPLATE,
            'passmode' => manager::PASSMODE_CUSTOM, 'passpercent' => 80, 'autoissue' => 1, 'notify' => 1,
            'usermodified' => 2, 'timecreated' => time() - 10, 'timemodified' => time() - 10,
        ]));
    }

    /**
     * Run due ad hoc tasks quietly.
     */
    protected function run_tasks(): void {
        ob_start();
        $this->runAdhocTasks();
        ob_end_clean();
    }

    public function test_quiz_attempts_fail_then_pass_then_no_duplicate(): void {
        global $DB;
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['fullname' => 'Workshop Course']);
        $student = $generator->create_and_enrol($course, 'student', ['email' => 'quizstudent@example.com']);

        $quizgen = $generator->get_plugin_generator('mod_quiz');
        $quiz = $quizgen->create_instance(['course' => $course->id, 'grade' => 100, 'sumgrades' => 5,
            'grademethod' => QUIZ_GRADEHIGHEST, 'attempts' => 0]);
        $questiongen = $generator->get_plugin_generator('core_question');
        $cat = $questiongen->create_question_category();
        for ($i = 0; $i < 5; $i++) {
            $q = $questiongen->create_question('truefalse', null, ['category' => $cat->id]);
            quiz_add_quiz_question($q->id, $quiz);
        }
        $item = \grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'quiz', 'iteminstance' => $quiz->id]);
        $this->map($course->id, $item->id);
        $sink = $this->redirectMessages();

        // Attempt 1: 3 of 5 correct = 60%. No badge.
        $this->setUser($student);
        $attempt = $quizgen->create_attempt($quiz->id, $student->id);
        $quizgen->submit_responses(
            $attempt->id,
            [1 => 'True', 2 => 'True', 3 => 'True', 4 => 'False', 5 => 'False'],
            false,
            true
        );
        $this->run_tasks();
        $this->assertFalse($DB->record_exists('local_credly_issues', ['userid' => $student->id]));

        // Attempt 2: 4 of 5 correct = 80%. Badge issued.
        $this->setUser($student);
        $attempt = $quizgen->create_attempt($quiz->id, $student->id);
        $quizgen->submit_responses(
            $attempt->id,
            [1 => 'True', 2 => 'True', 3 => 'True', 4 => 'True', 5 => 'False'],
            false,
            true
        );
        $this->run_tasks();
        $issue = $DB->get_record('local_credly_issues', ['userid' => $student->id]);
        $this->assertEquals(manager::STATUS_ISSUED, $issue->status);
        $this->assertEquals(80, (float) $issue->gradepercent);

        // Attempt 3: 100%. Still only one badge and one notification.
        $this->setUser($student);
        $attempt = $quizgen->create_attempt($quiz->id, $student->id);
        $quizgen->submit_responses(
            $attempt->id,
            [1 => 'True', 2 => 'True', 3 => 'True', 4 => 'True', 5 => 'True'],
            false,
            true
        );
        $this->run_tasks();
        $this->assertSame(1, $this->credly->post_count());
        $this->assertCount(1, $sink->get_messages());
    }

    public function test_manually_graded_assignment(): void {
        global $DB;
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $pass = $generator->create_and_enrol($course, 'student', ['email' => 'pass@example.com']);
        $fail = $generator->create_and_enrol($course, 'student', ['email' => 'fail@example.com']);
        $instance = $generator->create_module('assign', ['course' => $course->id, 'grade' => 100]);
        $cm = get_coursemodule_from_instance('assign', $instance->id);
        $assign = new \assign(\context_module::instance($cm->id), $cm, $course);
        $item = \grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'assign', 'iteminstance' => $instance->id]);
        $this->map($course->id, $item->id);

        $this->setUser($teacher);
        $assign->save_grade($pass->id, (object) ['grade' => 80, 'attemptnumber' => -1, 'applytoall' => 0,
            'sendstudentnotifications' => 0]);
        $assign->save_grade($fail->id, (object) ['grade' => 79, 'attemptnumber' => -1, 'applytoall' => 0,
            'sendstudentnotifications' => 0]);
        $this->run_tasks();

        $this->assertEquals(
            manager::STATUS_ISSUED,
            $DB->get_field('local_credly_issues', 'status', ['userid' => $pass->id])
        );
        $this->assertFalse($DB->record_exists('local_credly_issues', ['userid' => $fail->id]));
        $this->assertSame(1, $this->credly->post_count());
    }

    public function test_deleting_course_removes_mappings_keeps_records(): void {
        global $DB;
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $mod = $this->getDataGenerator()->create_module('assign', ['course' => $course->id, 'grade' => 100]);
        $item = \grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'assign', 'iteminstance' => $mod->id]);
        $this->map($course->id, $item->id);
        grade_update('mod/assign', $course->id, 'mod', 'assign', $mod->id, 0, ['userid' => $student->id, 'rawgrade' => 90]);
        $this->run_tasks();
        ob_start();
        delete_course($course, false);
        ob_end_clean();
        $this->assertEquals(0, $DB->count_records('local_credly_mappings'));
        $this->assertEquals(1, $DB->count_records('local_credly_issues'));
    }
}
