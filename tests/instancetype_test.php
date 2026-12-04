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
 * Tests that a repo's instance type must match its context.
 *
 * @package    local_versioncontrol
 * @copyright  2026, Andrew Hancox
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_versioncontrol\repo
 */
final class instancetype_test extends \advanced_testcase {
    /**
     * Data provider.
     *
     * @return array
     */
    public static function instancetype_provider(): array {
        return [
            ['module', repo::INSTANCETYPE_COURSEMODULECONTEXT, true],
            ['course', repo::INSTANCETYPE_COURSECONTEXT, true],
            ['module', repo::INSTANCETYPE_COURSECONTEXT, false],
            ['course', repo::INSTANCETYPE_COURSEMODULECONTEXT, false],
            ['category', repo::INSTANCETYPE_COURSECONTEXT, false],
        ];
    }

    /**
     * Only a matching context and instance type can be saved.
     *
     * @dataProvider instancetype_provider
     * @param string $contexttype
     * @param int $instancetype
     * @param bool $valid
     */
    public function test_instancetype_must_match_context(string $contexttype, int $instancetype, bool $valid): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $context = [
            'module' => \context_module::instance($page->cmid),
            'course' => \context_course::instance($course->id),
            'category' => \context_coursecat::instance($course->category),
        ][$contexttype];

        $repo = new repo(0, (object) [
            'instancetype' => $instancetype,
            'instanceid' => $context->id,
            'trackingtype' => repo::TRACKINGTYPE_MANUAL,
        ]);
        $this->assertSame($valid, $repo->is_valid());
    }
}
