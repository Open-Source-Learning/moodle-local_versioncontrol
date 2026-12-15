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
 * Helper functions for local_versioncontrol.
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
use core\notification;
use html_writer;
use moodle_url;

/**
 * Helper functions for local_versioncontrol.
 *
 * @package local_versioncontrol
 */
class lib {
    /**
     * Check the current user can reach the course or activity a repo belongs to.
     *
     * The plugin's pages call require_login() without a course so that context locking is not
     * applied to them, so this does the enrolment and visibility checks that would otherwise be missed.
     *
     * @param \context $context A course or module context.
     */
    public static function require_context_access(\context $context): void {
        if ($context->contextlevel == CONTEXT_MODULE) {
            [$course, $cm] = get_course_and_cm_from_cmid($context->instanceid);
            if (!can_access_course($course) || !$cm->uservisible) {
                throw new \require_login_exception('Activity is not available');
            }
        } else if ($context->contextlevel == CONTEXT_COURSE) {
            $course = get_course($context->instanceid);
            if (!can_access_course($course)) {
                throw new \require_login_exception('Course is not available');
            }
        } else {
            throw new \moodle_exception('invalidinstance', 'local_versioncontrol');
        }
    }

    /**
     * The capabilities needed to download a backup of the course or activity in a context.
     *
     * The archive is built by the admin, so it is gated on the same capabilities core requires
     * to make and download a backup.
     *
     * @param \context $context A course or module context.
     * @return string[]
     */
    public static function download_capabilities(\context $context): array {
        if ($context->contextlevel == CONTEXT_MODULE) {
            return ['moodle/backup:backupactivity', 'moodle/backup:downloadfile'];
        }
        return ['moodle/backup:backupcourse', 'moodle/backup:downloadfile'];
    }

    /**
     * Whether the current user can download a backup of the course or activity in a context.
     *
     * @param \context $context A course or module context.
     * @return bool
     */
    public static function can_download(\context $context): bool {
        return has_all_capabilities(self::download_capabilities($context), $context);
    }

    /**
     * Call an AMD module without triggering the developer debugging warning about large parameters.
     *
     * @param string $fullmodule The AMD module name.
     * @param string|null $func The function to call.
     * @param array $params Parameters to pass to the function.
     */
    public static function js_call_amd_suppress_warning($fullmodule, $func = null, $params = []) {
        global $CFG, $PAGE;

        $temp = $CFG->debugdeveloper;
        $CFG->debugdeveloper = false;

        $PAGE->requires->js_call_amd($fullmodule, $func, $params);

        $CFG->debugdeveloper = $temp;
    }

    /**
     * Show a notification prompting the user to commit if there are uncommitted changes.
     */
    public static function showwarnings() {
        global $PAGE, $SESSION;

        static $debounced;

        if ($debounced == true) {
            return;
        }
        $debounced = true;

        $context = $PAGE->context;

        if (!has_capability('local/versioncontrol:manage', $context)) {
            return;
        }

        if ($PAGE->pagetype == 'local-versioncontrol-makecommit') {
            return;
        }

        // Have we already done notifications (on this page load or a previous one).
        if (isset($SESSION->notifications)) {
            foreach ($SESSION->notifications as $notification) {
                if (strpos($notification->message, 'makecommit.php') !== false) {
                    return;
                }
            }
        }

        if ($context->contextlevel == CONTEXT_MODULE) {
            $cmrepo = repo::get_record([
                'instancetype'    => repo::INSTANCETYPE_COURSEMODULECONTEXT,
                'instanceid'      => $context->id,
                'possiblechanges' => true,
            ]);
        }

        $coursecontext = context_course::instance($PAGE->course->id);
        $courserepo = repo::get_record([
            'instancetype'    => repo::INSTANCETYPE_COURSECONTEXT,
            'instanceid'      => $coursecontext->id,
            'possiblechanges' => true,
        ]);

        $repos = [];
        if (!empty($cmrepo)) {
            $repos[] = $cmrepo;
        }
        if (!empty($courserepo)) {
            $repos[] = $courserepo;
        }

        foreach ($repos as $repo) {
            if ($repo->get('instancetype') == repo::INSTANCETYPE_COURSECONTEXT) {
                $str = 'changesdetectedcourse';
            } else if ($repo->get('instancetype') == repo::INSTANCETYPE_COURSEMODULECONTEXT) {
                $str = 'changesdetectedactivity';
            }

            notification::warning(
                get_string($str, 'local_versioncontrol')
                .
                ": "
                .
                html_writer::link(
                    new moodle_url(
                        '/local/versioncontrol/makecommit.php',
                        ['repo' => $repo->get('id')]
                    ),
                    get_string('makecommit', 'local_versioncontrol')
                )
            );
        }
    }
}
