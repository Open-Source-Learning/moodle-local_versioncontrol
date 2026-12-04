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
 * English language strings for local_versioncontrol.
 *
 * @package local_versioncontrol
 * @author Andrew Hancox <andrewdchancox@googlemail.com>
 * @author Open Source Learning <enquiries@opensourcelearning.co.uk>
 * @link https://opensourcelearning.co.uk
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright 2021, Andrew Hancox
 */

$string['addedline'] = 'Added line';
$string['autoenableforactivitytype'] = 'Default version control setting for new activities';
$string['autoenablefornewcourses'] = 'Default version control setting for new courses';
$string['changednew'] = 'Changed (new)';
$string['changedoriginal'] = 'Changed (original)';
$string['changesdetectedactivity'] = 'You have made changes to this activity which have not been committed to version control';
$string['changesdetectedcourse'] = 'You have made changes to this course which have not been committed to version control';
$string['commitforactivity'] = 'Commit changes to activity: {$a}';
$string['commitforcourse'] = 'Commit changes to course: {$a}';
$string['commitsuccess'] = 'Changes successfully committed';
$string['comparetohead'] = 'Compare to current version';
$string['contextfrozen'] = 'This is read-only until the pending changes have been committed to version control.';
$string['contextfrozenbyuser'] = 'This is read-only until the changes made by {$a} have been committed to version control.';
$string['contextlocking'] = 'Freeze while changes are pending';
$string['contextlocking_help'] = 'When enabled, once a change has been made the course or activity is frozen (read-only) for everyone except the person who made the change, until the changes are committed. Learners and other users with a gradeable role are not affected. Requires context freezing to be enabled on the site.';
$string['download'] = 'Download';
$string['initialcommit'] = 'Initial commit';
$string['invalidinstance'] = 'The repository does not match a supported course or activity context.';
$string['key'] = 'Key:';
$string['makecommit'] = 'Commit to version control';
$string['makecommitdetectedchanges'] = 'Commit detected changes to version control';
$string['makecommitnodetectedchanges'] = 'Commit to version control (no changes detected)';
$string['managerepo'] = 'Version control';
$string['managerepoforactivity'] = 'Version control for activity: {$a}';
$string['managerepoforcourse'] = 'Version control for course: {$a}';
$string['message'] = 'Commit message (description of changes)';
$string['messagecol'] = 'Commit message';
$string['nochanges'] = 'No changes were found to commit';
$string['nocommitmessage'] = 'No commit message';
$string['pluginname'] = 'Version control';
$string['privacy:metadata:local_versioncontrol_commit'] = 'Each change committed to version control for a course or activity.';
$string['privacy:metadata:local_versioncontrol_commit:message'] = 'The description of the change, which may include the IDs of users from the event log.';
$string['privacy:metadata:local_versioncontrol_commit:timecreated'] = 'The time the change was committed.';
$string['privacy:metadata:local_versioncontrol_commit:usermodified'] = 'The ID of the user who made the change.';
$string['privacy:metadata:local_versioncontrol_repo'] = 'The version control settings and pending changes for a course or activity.';
$string['privacy:metadata:local_versioncontrol_repo:lockedtouserid'] = 'The ID of the user whose uncommitted changes have frozen the course or activity.';
$string['privacy:metadata:local_versioncontrol_repo:pendinglogmessages'] = 'Descriptions of changes not yet committed, which may include the IDs of users from the event log.';
$string['removedline'] = 'Removed line';
$string['time'] = 'Time';
$string['trackingtype'] = 'Tracking type';
$string['trackingtype_10'] = 'None';
$string['trackingtype_20'] = 'Manual';
$string['trackingtype_30'] = 'Automatic';
$string['trackingtype_40'] = 'Automatic every midnight';
$string['versioncontrol:manage'] = 'Manage version control';
$string['versioncontrolettings'] = 'Settings';
$string['viewcommittoactivity'] = 'View change to activity: {$a}';
$string['viewcommittocourse'] = 'View change to course: {$a}';
$string['viewdetails'] = 'View commit';
