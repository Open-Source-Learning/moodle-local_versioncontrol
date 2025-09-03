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
 * Event observers for local_versioncontrol.
 *
 * @package local_versioncontrol
 * @author Andrew Hancox <andrewdchancox@googlemail.com>
 * @author Open Source Learning <enquiries@opensourcelearning.co.uk>
 * @link https://opensourcelearning.co.uk
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright 2021, Andrew Hancox
 */

namespace local_versioncontrol;

use context_course;
use core\event\base;
use core\event\question_base;

/**
 * Event observers for local_versioncontrol.
 *
 * @package local_versioncontrol
 */
class eventhandlers {
    /**
     * Record a change to a course or activity against any repositories tracking it.
     *
     * @param base $event The event that caused the change.
     */
    public static function recordchange(base $event) {
        global $CFG;

        require_once("$CFG->dirroot/local/versioncontrol/lib.php");

        $cmrepo = repo::get_record([
                'instancetype' => repo::INSTANCETYPE_COURSEMODULECONTEXT,
                'instanceid'   => $event->contextid,
        ]);

        $coursecontext = context_course::instance($event->courseid);
        $courserepo = repo::get_record([
                'instancetype' => repo::INSTANCETYPE_COURSECONTEXT,
                'instanceid'   => $coursecontext->id,
        ]);

        $repos = [];
        if ($cmrepo) {
            $repos[] = $cmrepo;
        }
        if ($courserepo) {
            $repos[] = $courserepo;
        }

        if (empty($repos)) {
            return;
        }

        foreach ($repos as $repo) {
            $repo->queuecommitchangestask_from_event($event);
        }

        lib::showwarnings();
    }

    /**
     * Set up version control on a new course if enabled by default.
     *
     * @param base $event The course created event.
     */
    public static function setcoursedefaults(base $event) {
        $repo = repo::get_record(['instanceid' => $event->contextid, 'instancetype' => repo::INSTANCETYPE_COURSECONTEXT]);

        if (!empty($repo)) {
            return;
        }

        $defaultfornewcourses = get_config('local_versioncontrol', 'autoenablefornewcourses');

        if (empty($defaultfornewcourses) || $defaultfornewcourses == repo::TRACKINGTYPE_NONE) {
            return;
        }

        $repo = new repo();
        $repo->from_record((object)
        [
                'instanceid'      => $event->contextid,
                'instancetype'    => repo::INSTANCETYPE_COURSECONTEXT,
                'trackingtype'    => $defaultfornewcourses,
                'possiblechanges' => true,
                'lockedtouserid'  => $event->userid,
        ]);

        $repo->create();

        if (in_array($defaultfornewcourses, [repo::TRACKINGTYPE_AUTOMATIC, repo::TRACKINGTYPE_AUTOMATIC_NIGHTLY])) {
            $repo->queuecommitchangestask_from_event($event);
        }
    }

    /**
     * Record a change to a question against any quizzes using it.
     *
     * @param question_base $event The question event.
     */
    public static function questionchange(question_base $event) {
        global $DB;

        $questionid = $event->objectid;

        $reporecords = $DB->get_records_sql('select repo.* from {context} ctx
         inner join {course_modules} cm on cm.id = ctx.instanceid
         inner join {quiz_slots} qs on qs.quizid = cm.instance
         inner join {question_references} qr on qr.itemid = qs.id
         inner JOIN {question_bank_entries} qbe ON qbe.id = qr.questionbankentryid
         inner JOIN {question_versions} qv ON qv.questionbankentryid = qbe.id
         inner join {question} q on q.id = qv.questionid
         inner join {local_versioncontrol_repo} repo on repo.instanceid = ctx.id and repo.instancetype = :instancetype
         where q.id = :questionid', ['questionid' => $questionid, 'instancetype' => repo::INSTANCETYPE_COURSEMODULECONTEXT]);

        foreach ($reporecords as $reporecord) {
            $repo = new repo($reporecord->id);
            $repo->queuecommitchangestask_from_event($event, 0);
        }
    }
}
