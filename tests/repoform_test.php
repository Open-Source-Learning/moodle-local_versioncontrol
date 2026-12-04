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
 * Unit tests for the repo settings form.
 *
 * @package    local_versioncontrol
 * @copyright  2026, Andrew Hancox
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_versioncontrol;

/**
 * Unit tests for the repo settings form.
 *
 * @package    local_versioncontrol
 * @copyright  2026, Andrew Hancox
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_versioncontrol\repoform
 */
final class repoform_test extends \advanced_testcase {
    /**
     * Build the form for a repo the way managerepo.php does.
     *
     * @param repo $repo
     * @return repoform
     */
    private function get_form(repo $repo): repoform {
        return new repoform(null, ['persistent' => $repo]);
    }

    /**
     * A new repo is saved against the page's context, not a context posted in the form.
     */
    public function test_new_repo_ignores_posted_context(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $othercourse = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $context = \context_module::instance($page->cmid);

        $repo = new repo();
        $repo->set('instanceid', $context->id);
        $repo->set('instancetype', repo::INSTANCETYPE_COURSEMODULECONTEXT);

        repoform::mock_submit([
            'instanceid' => \context_course::instance($othercourse->id)->id,
            'instancetype' => repo::INSTANCETYPE_COURSECONTEXT,
            'trackingtype' => repo::TRACKINGTYPE_MANUAL,
        ]);
        $this->assertTrue($this->get_form($repo)->handlepostback());

        $repos = repo::get_records();
        $this->assertCount(1, $repos);
        $saved = reset($repos);
        $this->assertEquals($context->id, $saved->get('instanceid'));
        $this->assertEquals(repo::INSTANCETYPE_COURSEMODULECONTEXT, $saved->get('instancetype'));
    }

    /**
     * An existing repo cannot be moved to another context by editing the form.
     */
    public function test_existing_repo_cannot_be_moved(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $othercourse = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);

        $repo = new repo(0, (object) [
            'instanceid' => $context->id,
            'instancetype' => repo::INSTANCETYPE_COURSECONTEXT,
            'trackingtype' => repo::TRACKINGTYPE_NONE,
        ]);
        $repo->create();

        repoform::mock_submit([
            'id' => $repo->get('id'),
            'instanceid' => \context_course::instance($othercourse->id)->id,
            'instancetype' => repo::INSTANCETYPE_COURSECONTEXT,
            'trackingtype' => repo::TRACKINGTYPE_MANUAL,
        ]);
        $this->assertTrue($this->get_form($repo)->handlepostback());

        $repo->read();
        $this->assertEquals($context->id, $repo->get('instanceid'));
        $this->assertEquals(repo::TRACKINGTYPE_MANUAL, $repo->get('trackingtype'));
        $this->assertEquals(1, repo::count_records());
    }
}
