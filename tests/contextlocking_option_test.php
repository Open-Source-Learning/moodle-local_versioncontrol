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
 * Unit tests for the context locking option.
 *
 * @package    local_versioncontrol
 * @copyright  2026, Andrew Hancox
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_versioncontrol;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Unit tests for the context locking option.
 *
 * @package    local_versioncontrol
 * @copyright  2026, Andrew Hancox
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_versioncontrol\repo
 */
final class contextlocking_option_test extends \advanced_testcase {
    /**
     * The option is only available when context freezing is enabled on the site.
     */
    public function test_contextlockingavailable(): void {
        $this->resetAfterTest();

        set_config('contextlocking', 0);
        $this->assertFalse(repo::contextlockingavailable());

        set_config('contextlocking', 1);
        $this->assertTrue(repo::contextlockingavailable());
    }

    /**
     * The option is not added to forms when context freezing is disabled on the site.
     */
    public function test_add_contextlocking_element_disabled(): void {
        $this->resetAfterTest();
        set_config('contextlocking', 0);

        $mform = new \MoodleQuickForm('test', 'post', '');
        $this->assertFalse(repo::add_contextlocking_element($mform, 'contextlocking', 'trackingtype'));
        $this->assertFalse($mform->elementExists('contextlocking'));
    }

    /**
     * The option is added to forms when context freezing is enabled on the site.
     */
    public function test_add_contextlocking_element_enabled(): void {
        $this->resetAfterTest();
        set_config('contextlocking', 1);

        $mform = new \MoodleQuickForm('test', 'post', '');
        $this->assertTrue(repo::add_contextlocking_element($mform, 'contextlocking', 'trackingtype'));
        $this->assertTrue($mform->elementExists('contextlocking'));
    }

    /**
     * The option is saved when an activity's settings are saved.
     */
    public function test_coursemodule_edit_post_actions(): void {
        global $CFG;
        require_once($CFG->dirroot . '/local/versioncontrol/lib.php');

        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $book = $this->getDataGenerator()->create_module('book', ['course' => $course->id]);
        $context = \context_module::instance($book->cmid);

        $data = (object) [
            'coursemodule' => $book->cmid,
            'local_versioncontrol_trackingtype' => repo::TRACKINGTYPE_MANUAL,
            'local_versioncontrol_contextlocking' => 1,
        ];
        local_versioncontrol_coursemodule_edit_post_actions($data, $course);

        $repo = repo::get_record(['instancetype' => repo::INSTANCETYPE_COURSEMODULECONTEXT, 'instanceid' => $context->id]);
        $this->assertTrue((bool) $repo->get('contextlocking'));

        $data->local_versioncontrol_contextlocking = 0;
        local_versioncontrol_coursemodule_edit_post_actions($data, $course);

        $repo->read();
        $this->assertFalse((bool) $repo->get('contextlocking'));
    }
}
