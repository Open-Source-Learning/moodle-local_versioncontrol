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

/**
 * Privacy provider tests for local_versioncontrol.
 *
 * @package    local_versioncontrol
 * @copyright  2026, Andrew Hancox
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_versioncontrol\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use local_versioncontrol\repo;

/**
 * Privacy provider tests for local_versioncontrol.
 *
 * @package    local_versioncontrol
 * @copyright  2026, Andrew Hancox
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_versioncontrol\privacy\provider
 */
final class provider_test extends provider_testcase {
    /** @var \stdClass User who made commits in both courses. */
    private \stdClass $user1;

    /** @var \stdClass User who made a commit in course 1 and has pending changes in course 2. */
    private \stdClass $user2;

    /** @var \context_course */
    private \context_course $context1;

    /** @var \context_course */
    private \context_course $context2;

    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $this->user1 = $generator->create_user();
        $this->user2 = $generator->create_user();
        $this->context1 = \context_course::instance($generator->create_course()->id);
        $this->context2 = \context_course::instance($generator->create_course()->id);

        $repo1 = $this->create_repo($this->context1, 0, '');
        $repo2 = $this->create_repo($this->context2, $this->user2->id, 'Pending change by user 2');

        $this->create_commit($repo1, $this->user1->id, 'Commit 1 by user 1');
        $this->create_commit($repo1, $this->user2->id, 'Commit by user 2');
        $this->create_commit($repo2, $this->user1->id, 'Commit 2 by user 1');
    }

    /**
     * Create a repository record for a context.
     *
     * @param \context $context The context.
     * @param int $lockedtouserid The user whose changes are pending.
     * @param string $pendinglogmessages The pending change descriptions.
     * @return int The repository id.
     */
    private function create_repo(\context $context, int $lockedtouserid, string $pendinglogmessages): int {
        global $DB;

        return $DB->insert_record('local_versioncontrol_repo', (object) [
            'possiblechanges' => $lockedtouserid ? 1 : 0,
            'pendinglogmessages' => $pendinglogmessages,
            'lockedtouserid' => $lockedtouserid,
            'contextlocking' => 1,
            'instancetype' => repo::INSTANCETYPE_COURSECONTEXT,
            'instanceid' => $context->id,
            'trackingtype' => repo::TRACKINGTYPE_MANUAL,
        ]);
    }

    /**
     * Create a commit record.
     *
     * @param int $repoid The repository.
     * @param int $userid The user who made the commit.
     * @param string $message The commit message.
     */
    private function create_commit(int $repoid, int $userid, string $message): void {
        global $DB;

        $DB->insert_record('local_versioncontrol_commit', (object) [
            'message' => $message,
            'githash' => sha1($message),
            'repoid' => $repoid,
            'usermodified' => $userid,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
    }

    public function test_get_contexts_for_userid(): void {
        $contextids = provider::get_contexts_for_userid($this->user1->id)->get_contextids();
        $this->assertEqualsCanonicalizing([$this->context1->id, $this->context2->id], $contextids);

        $contextids = provider::get_contexts_for_userid($this->user2->id)->get_contextids();
        $this->assertEqualsCanonicalizing([$this->context1->id, $this->context2->id], $contextids);

        $other = $this->getDataGenerator()->create_user();
        $this->assertEmpty(provider::get_contexts_for_userid($other->id)->get_contextids());
    }

    public function test_get_users_in_context(): void {
        $userlist = new userlist($this->context1, 'local_versioncontrol');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$this->user1->id, $this->user2->id], $userlist->get_userids());

        $userlist = new userlist($this->context2, 'local_versioncontrol');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$this->user1->id, $this->user2->id], $userlist->get_userids());
    }

    public function test_export_user_data(): void {
        $subcontext = [get_string('pluginname', 'local_versioncontrol')];

        $this->export_context_data_for_user($this->user2->id, $this->context1, 'local_versioncontrol');
        $data = writer::with_context($this->context1)->get_data($subcontext);
        $this->assertCount(1, $data->commits);
        $this->assertEquals('Commit by user 2', $data->commits[0]->message);
        $this->assertObjectNotHasProperty('pendingchanges', $data);

        writer::reset();
        $this->export_context_data_for_user($this->user2->id, $this->context2, 'local_versioncontrol');
        $data = writer::with_context($this->context2)->get_data($subcontext);
        $this->assertObjectNotHasProperty('commits', $data);
        $this->assertEquals(['Pending change by user 2'], $data->pendingchanges);
    }

    public function test_delete_data_for_all_users_in_context(): void {
        global $DB;

        provider::delete_data_for_all_users_in_context($this->context2);

        $this->assertFalse($DB->record_exists_select('local_versioncontrol_repo', 'lockedtouserid <> 0'));
        $commit = $DB->get_record('local_versioncontrol_commit', ['githash' => sha1('Commit 2 by user 1')]);
        // The commit itself is kept but no longer linked to the user, and other contexts are untouched.
        $this->assertEquals(0, $commit->usermodified);
        $this->assertEquals(2, $DB->count_records_select('local_versioncontrol_commit', 'usermodified <> 0'));
    }

    public function test_delete_data_for_user(): void {
        global $DB;

        $contextlist = new approved_contextlist($this->user2, 'local_versioncontrol', [$this->context1->id, $this->context2->id]);
        provider::delete_data_for_user($contextlist);

        $this->assertFalse($DB->record_exists('local_versioncontrol_commit', ['usermodified' => $this->user2->id]));
        $this->assertFalse($DB->record_exists('local_versioncontrol_repo', ['lockedtouserid' => $this->user2->id]));
        $this->assertEquals(2, $DB->count_records('local_versioncontrol_commit', ['usermodified' => $this->user1->id]));
        $this->assertEquals(3, $DB->count_records('local_versioncontrol_commit'));
    }

    public function test_delete_data_for_users(): void {
        global $DB;

        $userlist = new approved_userlist($this->context1, 'local_versioncontrol', [$this->user1->id]);
        provider::delete_data_for_users($userlist);

        $commit1 = $DB->get_record('local_versioncontrol_commit', ['githash' => sha1('Commit 1 by user 1')]);
        $commit2 = $DB->get_record('local_versioncontrol_commit', ['githash' => sha1('Commit 2 by user 1')]);
        $this->assertEquals(0, $commit1->usermodified);
        $this->assertEquals($this->user1->id, $commit2->usermodified);
        $this->assertTrue($DB->record_exists('local_versioncontrol_commit', ['usermodified' => $this->user2->id]));
        $this->assertTrue($DB->record_exists('local_versioncontrol_repo', ['lockedtouserid' => $this->user2->id]));
    }
}
