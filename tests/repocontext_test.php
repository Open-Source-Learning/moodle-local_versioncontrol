<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_versioncontrol;

use local_versioncontrol\task\commitchanges_task;

/**
 * Tests that repos whose instance type does not match their context are never used.
 *
 * @package    local_versioncontrol
 * @copyright  2026, Andrew Hancox
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_versioncontrol\repo
 * @covers     \local_versioncontrol\task\commitchanges_task
 */
final class repocontext_test extends \advanced_testcase {
    /**
     * Insert a repo for a course context with the activity instance type, as could be saved before validation.
     *
     * @return repo
     */
    private function create_mismatched_repo(): repo {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_module('page', ['course' => $course->id]);

        $id = $DB->insert_record(repo::TABLE, (object) [
            'instancetype' => repo::INSTANCETYPE_COURSEMODULECONTEXT,
            'instanceid' => \context_course::instance($course->id)->id,
            'trackingtype' => repo::TRACKINGTYPE_AUTOMATIC,
            'possiblechanges' => 0,
            'pendinglogmessages' => '',
            'lockedtouserid' => 0,
            'contextlocking' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => 0,
        ]);

        return new repo($id);
    }

    public function test_mismatched_repo_is_not_committed(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $repo = $this->create_mismatched_repo();
        $this->assertFalse($repo->matches_context());

        $task = new commitchanges_task();
        $task->set_custom_data([
            'repoid' => $repo->get('id'),
            'userid' => get_admin()->id,
            'committime' => time(),
            'commitmessage' => 'Test',
        ]);
        $this->expectOutputRegex('/does not match its context/');
        $task->execute();

        $this->assertSame(0, commit::count_records(['repoid' => $repo->get('id')]));
    }

    public function test_mismatched_repo_cannot_be_committed_directly(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $repo = $this->create_mismatched_repo();

        $this->expectException(\moodle_exception::class);
        $repo->commitchanges(get_admin()->id, time(), 'Test');
    }

    public function test_matching_repo_returns_context(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $repo = new repo(0, (object) [
            'instancetype' => repo::INSTANCETYPE_COURSECONTEXT,
            'instanceid' => $context->id,
            'trackingtype' => repo::TRACKINGTYPE_MANUAL,
        ]);
        $repo->create();

        $this->assertTrue($repo->matches_context());
        $this->assertEquals($context->id, $repo->get_matching_context()->id);
    }
}
