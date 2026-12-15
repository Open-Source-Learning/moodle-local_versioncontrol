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
 * Tests that only one repo can track a context.
 *
 * @package    local_versioncontrol
 * @copyright  2026, Andrew Hancox
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_versioncontrol\repo
 */
final class uniquerepo_test extends \advanced_testcase {
    public function test_only_one_repo_per_context(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $record = (object) [
            'instancetype' => repo::INSTANCETYPE_COURSECONTEXT,
            'instanceid' => $context->id,
            'trackingtype' => repo::TRACKINGTYPE_MANUAL,
        ];
        (new repo(0, $record))->create();

        $this->expectException(\dml_write_exception::class);
        (new repo(0, $record))->create();
    }
}
