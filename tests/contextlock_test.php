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
 * Unit tests for freezing contexts with uncommitted changes.
 *
 * @package    local_versioncontrol
 * @copyright  2026, Andrew Hancox
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_versioncontrol;

/**
 * Unit tests for freezing contexts with uncommitted changes.
 *
 * @package    local_versioncontrol
 * @copyright  2026, Andrew Hancox
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_versioncontrol\contextlock
 */
final class contextlock_test extends \advanced_testcase {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \stdClass The forum. */
    private \stdClass $forum;

    /** @var \context_module The forum's context. */
    private \context_module $context;

    /** @var \stdClass Editing teacher who made the uncommitted changes. */
    private \stdClass $lockholder;

    /** @var \stdClass Another editing teacher. */
    private \stdClass $teacher;

    /** @var \stdClass A student. */
    private \stdClass $student;

    /**
     * Set up a course with a forum and some users.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        set_config('contextlocking', 1);

        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $this->forum = $generator->create_module('forum', ['course' => $this->course->id]);
        $this->context = \context_module::instance($this->forum->cmid);

        $this->lockholder = $generator->create_and_enrol($this->course, 'editingteacher');
        $this->teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        $this->student = $generator->create_and_enrol($this->course, 'student');
    }

    /**
     * Create a repository for a context.
     *
     * @param \context $context The context.
     * @param int $instancetype The repository instance type.
     * @param array $properties Properties to override.
     * @return repo
     */
    private function create_repo(\context $context, int $instancetype, array $properties = []): repo {
        $repo = new repo();
        $repo->from_record((object) array_merge([
            'instancetype' => $instancetype,
            'instanceid' => $context->id,
            'trackingtype' => repo::TRACKINGTYPE_MANUAL,
            'contextlocking' => true,
            'possiblechanges' => true,
            'lockedtouserid' => $this->lockholder->id,
        ], $properties));
        return $repo->create();
    }

    /**
     * Simulate the user calling require_login() for the forum, as at the start of a page.
     *
     * @param \stdClass $user The user.
     */
    private function access_forum_as(\stdClass $user): void {
        \core\context_helper::reset_caches();
        $this->setUser($user);
        $cm = get_fast_modinfo($this->course, $user->id)->get_cm($this->forum->cmid);
        contextlock::apply_for_require_login($this->course, $cm);

        // The context cache was reset, so use the instance capability checks will now see.
        $this->context = \context_module::instance($this->forum->cmid);
    }

    /**
     * Whether the user can start a discussion in the forum (a write capability).
     *
     * @param \stdClass $user The user.
     * @return bool
     */
    private function can_post(\stdClass $user): bool {
        return has_capability('mod/forum:startdiscussion', $this->context, $user);
    }

    /**
     * Other non-gradeable users are frozen out while there are uncommitted changes.
     */
    public function test_frozen_for_other_teachers(): void {
        $this->create_repo($this->context, repo::INSTANCETYPE_COURSEMODULECONTEXT);

        $this->access_forum_as($this->teacher);

        $this->assertTrue($this->context->locked);
        $this->assertFalse($this->can_post($this->teacher));
        // Read capabilities are unaffected.
        $this->assertTrue(has_capability('mod/forum:viewdiscussion', $this->context, $this->teacher));
    }

    /**
     * Learners are never frozen out.
     */
    public function test_not_frozen_for_learners(): void {
        $this->create_repo($this->context, repo::INSTANCETYPE_COURSEMODULECONTEXT);

        $this->access_forum_as($this->student);

        $this->assertFalse($this->context->locked);
        $this->assertTrue($this->can_post($this->student));
    }

    /**
     * A user with a gradeable role as well as a non-gradeable one is treated as a learner.
     */
    public function test_not_frozen_for_user_with_gradeable_role(): void {
        $this->create_repo($this->context, repo::INSTANCETYPE_COURSEMODULECONTEXT);
        $this->getDataGenerator()->enrol_user($this->teacher->id, $this->course->id, 'student');

        $this->access_forum_as($this->teacher);

        $this->assertFalse($this->context->locked);
    }

    /**
     * The user who made the uncommitted changes can carry on editing.
     */
    public function test_not_frozen_for_lock_holder(): void {
        $this->create_repo($this->context, repo::INSTANCETYPE_COURSEMODULECONTEXT);

        $this->access_forum_as($this->lockholder);

        $this->assertFalse($this->context->locked);
        $this->assertTrue($this->can_post($this->lockholder));
    }

    /**
     * Nothing is frozen when context freezing is disabled on the site.
     */
    public function test_not_frozen_when_site_feature_disabled(): void {
        $this->create_repo($this->context, repo::INSTANCETYPE_COURSEMODULECONTEXT);
        set_config('contextlocking', 0);

        $this->access_forum_as($this->teacher);

        $this->assertTrue($this->can_post($this->teacher));
    }

    /**
     * Nothing is frozen when the repository does not have context locking enabled.
     */
    public function test_not_frozen_when_option_disabled(): void {
        $this->create_repo($this->context, repo::INSTANCETYPE_COURSEMODULECONTEXT, ['contextlocking' => false]);

        $this->access_forum_as($this->teacher);

        $this->assertFalse($this->context->locked);
    }

    /**
     * Nothing is frozen when there are no uncommitted changes.
     */
    public function test_not_frozen_without_pending_changes(): void {
        $this->create_repo(
            $this->context,
            repo::INSTANCETYPE_COURSEMODULECONTEXT,
            ['possiblechanges' => false, 'lockedtouserid' => 0]
        );

        $this->access_forum_as($this->teacher);

        $this->assertFalse($this->context->locked);
    }

    /**
     * Only manual tracking can leave changes pending, so other tracking types are never frozen.
     */
    public function test_not_frozen_for_automatic_tracking(): void {
        $this->create_repo(
            $this->context,
            repo::INSTANCETYPE_COURSEMODULECONTEXT,
            ['trackingtype' => repo::TRACKINGTYPE_AUTOMATIC]
        );

        $this->access_forum_as($this->teacher);

        $this->assertFalse($this->context->locked);
    }

    /**
     * Uncommitted changes to the course freeze the course and its activities.
     */
    public function test_course_repo_freezes_activities(): void {
        $coursecontext = \context_course::instance($this->course->id);
        $this->create_repo($coursecontext, repo::INSTANCETYPE_COURSECONTEXT);

        $this->access_forum_as($this->teacher);
        $coursecontext = \context_course::instance($this->course->id);

        $this->assertTrue($coursecontext->locked);
        $this->assertTrue($this->context->locked);
        $this->assertFalse($this->can_post($this->teacher));
        $this->assertFalse(has_capability('moodle/course:update', $coursecontext, $this->teacher));
    }

    /**
     * When changes are pending without a known author (e.g. a shared question changed), all teachers are frozen.
     */
    public function test_frozen_for_everyone_without_lock_holder(): void {
        $this->create_repo($this->context, repo::INSTANCETYPE_COURSEMODULECONTEXT, ['lockedtouserid' => 0]);

        $this->access_forum_as($this->lockholder);

        $this->assertTrue($this->context->locked);
    }

    /**
     * The freeze is held in memory only, so it never affects other users or requests.
     */
    public function test_freeze_is_not_stored(): void {
        global $DB;

        $this->create_repo($this->context, repo::INSTANCETYPE_COURSEMODULECONTEXT);

        $this->access_forum_as($this->teacher);
        $this->assertTrue($this->context->locked);

        $this->assertEquals(0, $DB->get_field('context', 'locked', ['id' => $this->context->id]));
        \core\context_helper::reset_caches();
        $this->assertFalse(\context_module::instance($this->forum->cmid)->locked);
    }

    /**
     * Committing the changes lifts the freeze.
     */
    public function test_commit_lifts_freeze(): void {
        $repo = $this->create_repo($this->context, repo::INSTANCETYPE_COURSEMODULECONTEXT);
        $repo->commitchanges($this->lockholder->id, time(), 'Commit');

        $this->access_forum_as($this->teacher);

        $this->assertFalse($this->context->locked);
        $this->assertTrue($this->can_post($this->teacher));
    }

    /**
     * The freeze is applied by require_login(), before the page does anything else.
     */
    public function test_applied_by_require_login(): void {
        global $PAGE;

        $this->create_repo($this->context, repo::INSTANCETYPE_COURSEMODULECONTEXT);
        \core\context_helper::reset_caches();
        $this->setUser($this->teacher);
        $PAGE = new \moodle_page();

        $cm = get_coursemodule_from_id('forum', $this->forum->cmid);
        require_login($this->course, false, $cm, false, true);

        $this->assertTrue($PAGE->context->locked);
        $this->assertFalse(has_capability('mod/forum:startdiscussion', $PAGE->context));
    }
}
