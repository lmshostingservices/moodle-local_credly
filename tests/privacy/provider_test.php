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
 * Privacy provider tests.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_credly\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_credly\privacy\provider::class)]
/**
 * Privacy provider tests.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_credly\privacy\provider
 */
final class provider_test extends provider_testcase {
    /**
     * Insert an issue record.
     *
     * @param int $userid
     * @param int $courseid
     */
    protected function add_issue(int $userid, int $courseid): void {
        global $DB;
        $DB->insert_record('local_credly_issues', (object) [
            'userid' => $userid, 'templateid' => 't1', 'mappingid' => 1, 'courseid' => $courseid, 'gradeitemid' => 1,
            'templatename' => 'Badge', 'itemname' => 'Quiz', 'grade' => 90, 'status' => 'issued',
            'credlybadgeid' => 'abc', 'badgeurl' => 'https://www.credly.com/badges/abc', 'timecreated' => time(),
            'timemodified' => time(), 'timeissued' => time(),
        ]);
    }

    public function test_metadata(): void {
        $collection = provider::get_metadata(new \core_privacy\local\metadata\collection('local_credly'));
        $this->assertCount(3, $collection->get_collection());
    }

    public function test_export_and_delete(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $u1 = $this->getDataGenerator()->create_user();
        $u2 = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user();
        $this->add_issue($u1->id, $course->id);
        $this->add_issue($u2->id, $course->id);
        $DB->insert_record('local_credly_mappings', (object) ['courseid' => $course->id, 'gradeitemid' => 1,
            'templateid' => 't1', 'usermodified' => $teacher->id]);
        $context = \context_course::instance($course->id);

        $this->assertEquals([$context->id], provider::get_contexts_for_userid($u1->id)->get_contextids());
        $this->assertEquals([$context->id], provider::get_contexts_for_userid($teacher->id)->get_contextids());

        $userlist = new userlist($context, 'local_credly');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$u1->id, $u2->id, $teacher->id], $userlist->get_userids());

        provider::export_user_data(new approved_contextlist($u1, 'local_credly', [$context->id]));
        $data = writer::with_context($context)->get_data([get_string('pluginname', 'local_credly')]);
        $this->assertEquals('abc', $data->badges[0]->credlybadgeid);

        provider::delete_data_for_user(new approved_contextlist($u1, 'local_credly', [$context->id]));
        $this->assertFalse($DB->record_exists('local_credly_issues', ['userid' => $u1->id]));
        $this->assertTrue($DB->record_exists('local_credly_issues', ['userid' => $u2->id]));

        provider::delete_data_for_users(new approved_userlist($context, 'local_credly', [$u2->id, $teacher->id]));
        $this->assertEquals(0, $DB->count_records('local_credly_issues'));
        $this->assertEquals(0, $DB->count_records('local_credly_mappings', ['usermodified' => $teacher->id]));

        $this->add_issue($u1->id, $course->id);
        provider::delete_data_for_all_users_in_context($context);
        $this->assertEquals(0, $DB->count_records('local_credly_issues'));
    }
}
