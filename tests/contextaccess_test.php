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
 * Unit tests for the course and activity access check used by the plugin's pages.
 *
 * @package    local_versioncontrol
 * @copyright  2026, Andrew Hancox
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_versioncontrol;

/**
 * Unit tests for the course and activity access check used by the plugin's pages.
 *
 * @package    local_versioncontrol
 * @copyright  2026, Andrew Hancox
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_versioncontrol\lib::require_context_access
 */
final class contextaccess_test extends \advanced_testcase {
    /**
     * An enrolled teacher can reach the course and its activities.
     */
    public function test_enrolled_teacher_has_access(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);

        lib::require_context_access(\context_course::instance($course->id));
        lib::require_context_access(\context_module::instance($page->cmid));
        $this->assertTrue(true);
    }

    /**
     * A user who is not enrolled and cannot view the course is refused.
     */
    public function test_unenrolled_user_is_refused(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        $this->expectException(\require_login_exception::class);
        lib::require_context_access(\context_course::instance($course->id));
    }

    /**
     * An activity the user cannot see is refused.
     */
    public function test_hidden_activity_is_refused(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'visible' => 0]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);

        $this->expectException(\require_login_exception::class);
        lib::require_context_access(\context_module::instance($page->cmid));
    }

    /**
     * Contexts other than course and module are refused.
     */
    public function test_other_context_is_refused(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $this->expectException(\moodle_exception::class);
        lib::require_context_access(\context_system::instance());
    }
}
