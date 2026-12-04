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
 * Privacy Subsystem implementation for local_versioncontrol.
 *
 * @package local_versioncontrol
 * @author Andrew Hancox <andrewdchancox@googlemail.com>
 * @author Open Source Learning <enquiries@opensourcelearning.co.uk>
 * @link https://opensourcelearning.co.uk
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright 2026, Andrew Hancox
 */

namespace local_versioncontrol\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy Subsystem implementation for local_versioncontrol.
 *
 * The plugin records which user made each commit and which user's changes are pending in a frozen context.
 * Deleting a user's data removes these links to the user, so the content history itself is kept.
 *
 * @package local_versioncontrol
 * @copyright 2026, Andrew Hancox
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describe the personal data stored by the plugin.
     *
     * @param collection $collection The collection to add metadata to.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_versioncontrol_commit', [
            'usermodified' => 'privacy:metadata:local_versioncontrol_commit:usermodified',
            'message' => 'privacy:metadata:local_versioncontrol_commit:message',
            'timecreated' => 'privacy:metadata:local_versioncontrol_commit:timecreated',
        ], 'privacy:metadata:local_versioncontrol_commit');

        $collection->add_database_table('local_versioncontrol_repo', [
            'lockedtouserid' => 'privacy:metadata:local_versioncontrol_repo:lockedtouserid',
            'pendinglogmessages' => 'privacy:metadata:local_versioncontrol_repo:pendinglogmessages',
        ], 'privacy:metadata:local_versioncontrol_repo');

        return $collection;
    }

    /**
     * Get the contexts that contain data for the user.
     *
     * @param int $userid The user.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();

        $sql = "SELECT ctx.id
                  FROM {context} ctx
                  JOIN {local_versioncontrol_repo} r ON r.instanceid = ctx.id
                  JOIN {local_versioncontrol_commit} c ON c.repoid = r.id
                 WHERE c.usermodified = :userid";
        $contextlist->add_from_sql($sql, ['userid' => $userid]);

        $sql = "SELECT ctx.id
                  FROM {context} ctx
                  JOIN {local_versioncontrol_repo} r ON r.instanceid = ctx.id
                 WHERE r.lockedtouserid = :userid";
        $contextlist->add_from_sql($sql, ['userid' => $userid]);

        return $contextlist;
    }

    /**
     * Get the users who have data in the context.
     *
     * @param userlist $userlist The userlist to add users to.
     */
    public static function get_users_in_context(userlist $userlist) {
        $params = ['contextid' => $userlist->get_context()->id];

        $sql = "SELECT c.usermodified
                  FROM {local_versioncontrol_repo} r
                  JOIN {local_versioncontrol_commit} c ON c.repoid = r.id
                 WHERE r.instanceid = :contextid";
        $userlist->add_from_sql('usermodified', $sql, $params);

        $sql = "SELECT r.lockedtouserid
                  FROM {local_versioncontrol_repo} r
                 WHERE r.instanceid = :contextid
                   AND r.lockedtouserid <> 0";
        $userlist->add_from_sql('lockedtouserid', $sql, $params);
    }

    /**
     * Export the user's data in the approved contexts.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;

        $userid = $contextlist->get_user()->id;
        $subcontext = [get_string('pluginname', 'local_versioncontrol')];

        foreach ($contextlist->get_contexts() as $context) {
            $sql = "SELECT c.*
                      FROM {local_versioncontrol_commit} c
                      JOIN {local_versioncontrol_repo} r ON r.id = c.repoid
                     WHERE r.instanceid = :contextid
                       AND c.usermodified = :userid
                  ORDER BY c.timecreated, c.id";
            $commits = $DB->get_records_sql($sql, ['contextid' => $context->id, 'userid' => $userid]);

            $data = (object) [];
            if ($commits) {
                $data->commits = array_values(array_map(fn($commit) => (object) [
                    'message' => $commit->message,
                    'githash' => $commit->githash,
                    'timecreated' => transform::datetime($commit->timecreated),
                ], $commits));
            }

            $pending = $DB->get_fieldset_select(
                'local_versioncontrol_repo',
                'pendinglogmessages',
                'instanceid = :contextid AND lockedtouserid = :userid',
                ['contextid' => $context->id, 'userid' => $userid]
            );
            if ($pending) {
                $data->pendingchanges = $pending;
            }

            if (!empty((array) $data)) {
                writer::with_context($context)->export_data($subcontext, $data);
            }
        }
    }

    /**
     * Remove the link to all users in the context.
     *
     * @param \context $context The context.
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;

        $DB->set_field_select(
            'local_versioncontrol_commit',
            'usermodified',
            0,
            'repoid IN (SELECT id FROM {local_versioncontrol_repo} WHERE instanceid = :contextid)',
            ['contextid' => $context->id]
        );
        $DB->set_field('local_versioncontrol_repo', 'lockedtouserid', 0, ['instanceid' => $context->id]);
    }

    /**
     * Remove the link to the user in the approved contexts.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            self::delete_user_links($context, [$userid]);
        }
    }

    /**
     * Remove the link to the approved users in the context.
     *
     * @param approved_userlist $userlist The approved users.
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        self::delete_user_links($userlist->get_context(), $userlist->get_userids());
    }

    /**
     * Anonymise the commits and pending changes of the users in the context.
     *
     * @param \context $context The context.
     * @param int[] $userids The users.
     */
    protected static function delete_user_links(\context $context, array $userids) {
        global $DB;

        if (empty($userids)) {
            return;
        }

        [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params = ['contextid' => $context->id] + $inparams;

        $DB->set_field_select(
            'local_versioncontrol_commit',
            'usermodified',
            0,
            "repoid IN (SELECT id FROM {local_versioncontrol_repo} WHERE instanceid = :contextid) AND usermodified $insql",
            $params
        );
        $DB->set_field_select(
            'local_versioncontrol_repo',
            'lockedtouserid',
            0,
            "instanceid = :contextid AND lockedtouserid $insql",
            $params
        );
    }
}
