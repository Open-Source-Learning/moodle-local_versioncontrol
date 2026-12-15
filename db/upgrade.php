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
 * Upgrade steps for local_versioncontrol.
 *
 * @package local_versioncontrol
 * @author Andrew Hancox <andrewdchancox@googlemail.com>
 * @author Open Source Learning <enquiries@opensourcelearning.co.uk>
 * @link https://opensourcelearning.co.uk
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright 2021, Andrew Hancox
 */

/**
 * Upgrade local_versioncontrol.
 *
 * @param int $oldversion The version being upgraded from.
 * @return bool
 */
function xmldb_local_versioncontrol_upgrade($oldversion) {

    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2016052409) {
        // Define table message_popup_notifications to be created.
        $table = new xmldb_table('local_versioncontrol_commit');

        $field = new xmldb_field('message', XMLDB_TYPE_TEXT);

        // Conditionally launch add field lawfulbases.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Quiz savepoint reached.
        upgrade_plugin_savepoint(true, 2016052409, 'local', 'versioncontrol');
    }

    if ($oldversion < 2021020405) {
        global $CFG;

        $folders = glob($CFG->tempdir . '/local_versioncontrol_*');
        foreach ($folders as $tempfolder) {
            $files = glob($tempfolder . '/*');

            foreach ($files as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }

            rmdir($tempfolder);
        }

        upgrade_plugin_savepoint(true, 2021020405, 'local', 'versioncontrol');
    }

    if ($oldversion < 2025120800) {
        $table = new xmldb_table('local_versioncontrol_repo');

        $field = new xmldb_field('pendinglogmessages', XMLDB_TYPE_TEXT);

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_plugin_savepoint(true, 2025120800, 'local', 'versioncontrol');
    }

    if ($oldversion < 2026042800) {
        $DB->execute("delete
                                    from {local_versioncontrol_repo} lvr
                                    where
                                        trackingtype = 10
                                    and
                                        (select count(id) from {local_versioncontrol_commit} where repoid = lvr.id) = 0
                                        ");

        upgrade_plugin_savepoint(true, 2026042800, 'local', 'versioncontrol');
    }

    if ($oldversion < 2026111100) {
        // Track which user made the first uncommitted change to a manually tracked repository.
        $table = new xmldb_table('local_versioncontrol_repo');
        $field = new xmldb_field('lockedtouserid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'pendinglogmessages');

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_plugin_savepoint(true, 2026111100, 'local', 'versioncontrol');
    }

    if ($oldversion < 2026111101) {
        // Whether the context is frozen for non-gradeable users while there are uncommitted changes.
        $table = new xmldb_table('local_versioncontrol_repo');
        $field = new xmldb_field('contextlocking', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'lockedtouserid');

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_plugin_savepoint(true, 2026111101, 'local', 'versioncontrol');
    }

    if ($oldversion < 2026121500) {
        // Only one repo may track a context. Merge any duplicates into the oldest, which shares
        // the same git directory, then enforce it with a unique index.
        $duplicates = $DB->get_records_sql(
            'SELECT MIN(id) AS keepid, instancetype, instanceid
               FROM {local_versioncontrol_repo}
           GROUP BY instancetype, instanceid
             HAVING COUNT(id) > 1'
        );
        foreach ($duplicates as $duplicate) {
            $select = 'instancetype = :instancetype AND instanceid = :instanceid AND id <> :keepid';
            $params = (array) $duplicate;
            $extraids = $DB->get_fieldset_select('local_versioncontrol_repo', 'id', $select, $params);
            [$insql, $inparams] = $DB->get_in_or_equal($extraids, SQL_PARAMS_NAMED);
            $DB->set_field_select('local_versioncontrol_commit', 'repoid', $duplicate->keepid, "repoid $insql", $inparams);
            $DB->delete_records_select('local_versioncontrol_repo', "id $insql", $inparams);
        }

        $table = new xmldb_table('local_versioncontrol_repo');
        $index = new xmldb_index('instance', XMLDB_INDEX_UNIQUE, ['instancetype', 'instanceid']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        upgrade_plugin_savepoint(true, 2026121500, 'local', 'versioncontrol');
    }

    return true;
}
