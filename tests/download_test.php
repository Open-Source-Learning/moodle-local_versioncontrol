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

/**
 * Tests that downloading a backup needs the core backup capabilities.
 *
 * @package    local_versioncontrol
 * @copyright  2026, Andrew Hancox
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_versioncontrol\lib
 */
final class download_test extends \advanced_testcase {
    public function test_download_needs_backup_capabilities(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $coursecontext = \context_course::instance($course->id);
        $modcontext = \context_module::instance($page->cmid);

        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);

        $this->assertTrue(lib::can_download($coursecontext));
        $this->assertTrue(lib::can_download($modcontext));

        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('moodle/backup:downloadfile', CAP_PROHIBIT, $roleid, $coursecontext->id);

        $this->assertTrue(has_capability('local/versioncontrol:manage', $modcontext));
        $this->assertFalse(lib::can_download($coursecontext));
        $this->assertFalse(lib::can_download($modcontext));
    }
}
