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
 * Unit tests for (some of) mod/book/lib.php.
 *
 * @package    mod_book
 * @category   phpunit
 * @copyright  2015 Juan Leyva <juan@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_book;

use local_versioncontrol\commit;
use local_versioncontrol\repo;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/book/lib.php');

/**
 * Unit tests for (some of) mod/book/lib.php.
 *
 * @package    mod_book
 * @category   phpunit
 * @copyright  2015 Juan Leyva <juan@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class basics_test extends \advanced_testcase {

    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    public function test_automatic_change_tracking(): void {
        global $USER;

        $course = $this->getDataGenerator()->create_course();
        $book = $this->getDataGenerator()->create_module('book', array('course' => $course->id));
        $bookgenerator = $this->getDataGenerator()->get_plugin_generator('mod_book');
        $context = \context_module::instance($book->cmid);


        $chapter = $bookgenerator->create_chapter(array('bookid' => $book->id));
        \mod_book\event\chapter_created::create_from_chapter($book, $context, $chapter)->trigger();


        $persistent = new repo();
        $persistent->from_record((object)[
            'instancetype' => repo::INSTANCETYPE_COURSEMODULECONTEXT,
            'instanceid' => $context->id,
            'trackingtype' => repo::TRACKINGTYPE_AUTOMATIC,
        ]);
        $persistent->create();
        $persistent->queuecommitchangestask($USER->id, time(), get_string('initialcommit', 'local_versioncontrol'));

        $this->run_all_adhoc_tasks();

        $chapter2 = $bookgenerator->create_chapter(array('bookid' => $book->id));
        \mod_book\event\chapter_created::create_from_chapter($book, $context, $chapter2)->trigger();
        \mod_book\event\chapter_updated::create_from_chapter($book, $context, $chapter)->trigger();

        $this->run_all_adhoc_tasks();

        $commits = commit::get_records();

        $this->assertCount(2, $commits);

        $firstcommit = array_shift($commits);
        $secondcommit = array_shift($commits);
    }

    public function test_automaticnightly_change_tracking(): void {
        global $USER, $DB;

        $course = $this->getDataGenerator()->create_course();
        $book = $this->getDataGenerator()->create_module('book', array('course' => $course->id));
        $bookgenerator = $this->getDataGenerator()->get_plugin_generator('mod_book');
        $context = \context_module::instance($book->cmid);


        $chapter = $bookgenerator->create_chapter(array('bookid' => $book->id));
        \mod_book\event\chapter_created::create_from_chapter($book, $context, $chapter)->trigger();


        $persistent = new repo();
        $persistent->from_record((object)[
            'instancetype' => repo::INSTANCETYPE_COURSEMODULECONTEXT,
            'instanceid' => $context->id,
            'trackingtype' => repo::TRACKINGTYPE_AUTOMATIC_NIGHTLY,
        ]);
        $persistent->create();
        $persistent->queuecommitchangestask($USER->id, time(), get_string('initialcommit', 'local_versioncontrol'));

        $this->run_all_adhoc_tasks();

        $chapter2 = $bookgenerator->create_chapter(array('bookid' => $book->id));
        \mod_book\event\chapter_created::create_from_chapter($book, $context, $chapter2)->trigger();
        \mod_book\event\chapter_updated::create_from_chapter($book, $context, $chapter)->trigger();

        $this->run_all_adhoc_tasks();

        $this->assertCount(1, commit::get_records());

        $tasks = $DB->get_records('task_adhoc', []);
        $this->assertCount(1, $tasks);
    }
}
