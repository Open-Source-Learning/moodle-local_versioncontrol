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
 * Freezes contexts that have uncommitted changes for users without a gradeable role.
 *
 * @package local_versioncontrol
 * @author Andrew Hancox <andrewdchancox@googlemail.com>
 * @author Open Source Learning <enquiries@opensourcelearning.co.uk>
 * @link https://opensourcelearning.co.uk
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright 2026, Andrew Hancox
 */

namespace local_versioncontrol;

use context;
use context_course;
use context_module;
use core\notification;
use core_user;

/**
 * Freezes contexts that have uncommitted changes for users without a gradeable role.
 *
 * Core context freezing is stored against the context and applies to everyone, which would stop learners
 * from submitting work. Instead, the context is frozen in memory for the current request only, and only
 * for users who do not have a gradeable role (as defined by the gradebookroles site setting) and are not
 * the user who made the uncommitted changes. Core context freezing must be enabled on the site, as that
 * is what makes has_capability() honour the frozen state.
 *
 * @package local_versioncontrol
 */
class contextlock {
    /** @var bool Whether the user has already been told the context is frozen during this request. */
    private static bool $notified = false;

    /**
     * Freeze the course and activity being accessed if required. Called from require_login().
     *
     * @param mixed $courseorid The course object or id passed to require_login().
     * @param mixed $cm The course module passed to require_login(), if any.
     */
    public static function apply_for_require_login($courseorid, $cm): void {
        global $USER;

        if (!repo::contextlockingavailable() || !isloggedin() || isguestuser()) {
            return;
        }

        $courseid = is_object($courseorid) ? $courseorid->id : (int) $courseorid;
        if (empty($courseid) || $courseid == SITEID) {
            return;
        }

        $contexts = [];
        if (!empty($cm->id)) {
            $contexts[repo::INSTANCETYPE_COURSEMODULECONTEXT] = context_module::instance($cm->id);
        }
        $contexts[repo::INSTANCETYPE_COURSECONTEXT] = context_course::instance($courseid);

        foreach ($contexts as $instancetype => $context) {
            $repo = self::get_freezing_repo($context, $instancetype, $USER->id);
            if ($repo) {
                self::freeze($context);
                self::notify($repo);
            }
        }
    }

    /**
     * Get the repository that requires the context to be frozen for the user, if there is one.
     *
     * @param context $context The context being accessed.
     * @param int $instancetype The repository instance type for the context.
     * @param int $userid The user accessing the context.
     * @return repo|null
     */
    public static function get_freezing_repo(context $context, int $instancetype, int $userid): ?repo {
        $repo = repo::get_record([
            'instancetype' => $instancetype,
            'instanceid' => $context->id,
            'trackingtype' => repo::TRACKINGTYPE_MANUAL,
            'contextlocking' => 1,
            'possiblechanges' => 1,
        ]);

        if (!$repo) {
            return null;
        }

        if ((int) $repo->get('lockedtouserid') === $userid) {
            return null;
        }

        if (self::has_gradeable_role($context, $userid)) {
            return null;
        }

        return $repo;
    }

    /**
     * Whether the user has a gradeable role (for example student) in the context or its parents.
     *
     * @param context $context The context.
     * @param int $userid The user.
     * @return bool
     */
    public static function has_gradeable_role(context $context, int $userid): bool {
        global $CFG;

        if (empty($CFG->gradebookroles)) {
            return false;
        }

        $gradeableroles = explode(',', $CFG->gradebookroles);
        foreach (get_user_roles($context, $userid) as $role) {
            if (in_array($role->roleid, $gradeableroles)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Freeze the context for the rest of this request, without storing it.
     *
     * The context instance is held in the context cache, so the same instance is used by later capability checks.
     *
     * @param context $context The context to freeze.
     */
    public static function freeze(context $context): void {
        $freeze = \Closure::bind(static function (\core\context $context): void {
            $context->_locked = true;
        }, null, \core\context::class);
        $freeze($context);
    }

    /**
     * Tell the user why the page is read-only.
     *
     * @param repo $repo The repository with uncommitted changes.
     */
    private static function notify(repo $repo): void {
        if (self::$notified || AJAX_SCRIPT || WS_SERVER || CLI_SCRIPT) {
            return;
        }
        self::$notified = true;

        $lockedtouserid = $repo->get('lockedtouserid');
        $user = $lockedtouserid ? core_user::get_user($lockedtouserid) : false;
        if ($user) {
            notification::info(get_string('contextfrozenbyuser', 'local_versioncontrol', fullname($user)));
        } else {
            notification::info(get_string('contextfrozen', 'local_versioncontrol'));
        }
    }
}
