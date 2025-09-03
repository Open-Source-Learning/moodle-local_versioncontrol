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
 * Unit tests for manually committing changes.
 *
 * @package    local_versioncontrol
 * @copyright  2025, Andrew Hancox
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_versioncontrol;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/book/lib.php');

/**
 * Unit tests for manually committing changes.
 *
 * @package    local_versioncontrol
 * @copyright  2025, Andrew Hancox
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_versioncontrol\repo
 */
final class commitchanges_test extends \advanced_testcase {
    /**
     * A manual change locks the repository to the user who made it until it is committed.
     */
    public function test_commit(): void {
        $this->resetAfterTest();

        $student = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course(['enablecomment' => 1]);

        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');

        $book = $this->getDataGenerator()->create_module('book', ['course' => $course->id]);
        $context = \context_module::instance($book->cmid);

        $bookgenerator = $this->getDataGenerator()->get_plugin_generator('mod_book');
        $bookgenerator->create_chapter(['bookid' => $book->id, 'pagenum' => 1]);

        $persistent = new repo();
        $persistent->from_record((object)[
            'instancetype' => repo::INSTANCETYPE_COURSEMODULECONTEXT,
            'instanceid' => $context->id,
            'possiblechanges' => true,
            'trackingtype' => repo::TRACKINGTYPE_MANUAL,
        ]);
        $persistent->create();

        $persistent->commitchanges($teacher->id, time(), 'initial commit');
        $this->assertFalse(repo::get_record(['id' => $persistent->get('id')])->get('possiblechanges'));

        $this->setUser($teacher);
        $chapter2 = $bookgenerator->create_chapter(['bookid' => $book->id, 'pagenum' => 2]);
        \mod_book\event\chapter_created::create_from_chapter($book, $context, $chapter2)->trigger();

        $repo = repo::get_record(['id' => $persistent->get('id')]);
        $this->assertTrue($repo->get('possiblechanges'));
        $this->assertEquals($teacher->id, $repo->get('lockedtouserid'));

        $repo->commitchanges($teacher->id, time(), 'chapter 2');

        $repo = repo::get_record(['id' => $persistent->get('id')]);
        $this->assertFalse($repo->get('possiblechanges'));
        $this->assertEquals(0, $repo->get('lockedtouserid'));
    }
}
