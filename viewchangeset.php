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
 * Page to view or download the changes made in a commit.
 *
 * @package local_versioncontrol
 * @author Andrew Hancox <andrewdchancox@googlemail.com>
 * @author Open Source Learning <enquiries@opensourcelearning.co.uk>
 * @link https://opensourcelearning.co.uk
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright 2021, Andrew Hancox
 */

use local_versioncontrol\commit;
use local_versioncontrol\repo;

require_once(dirname(__FILE__) . '/../../config.php');

$commitid = required_param('commitid', PARAM_INT);
$comparetohead = optional_param('comparetohead', false, PARAM_BOOL);

$commit = new commit($commitid);
$repo = new repo($commit->get('repoid'));

$context = context::instance_by_id($repo->get('instanceid'));

require_login();
require_capability('local/versioncontrol:manage', $context);
\local_versioncontrol\lib::require_context_access($context);
$url = new moodle_url('/local/versioncontrol/viewchangeset.php', ['commitid' => $commitid]);

$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->set_pagelayout('admin');
if ($context->contextlevel == CONTEXT_MODULE) {
    [$course, $cm] = get_course_and_cm_from_cmid($context->instanceid);
    $title = get_string('viewcommittoactivity', 'local_versioncontrol', $cm->get_formatted_name());
    $PAGE->set_cm($cm);
    $redirect = new moodle_url($cm->url);
    $filename = $cm->modname . '_' . $cm->id;
} else if ($context->contextlevel == CONTEXT_COURSE) {
    $course = get_course($context->instanceid);
    $title = get_string('viewcommittocourse', 'local_versioncontrol', format_string($course->fullname));
    $PAGE->set_course($course);
    $redirect = new moodle_url("/course/view.php", ['id' => $course->id]);
    $filename = 'course_' . $course->id;
}
$PAGE->set_title($title);
$PAGE->set_heading($title);

if (optional_param('download', false, PARAM_BOOL)) {
    require_all_capabilities(\local_versioncontrol\lib::download_capabilities($context), $context);
    $tempdir = make_request_directory();
    $tempfile = $tempdir . '/plugin.zip';
    $repo->archive($commit, $tempfile);
    send_file($tempfile, $filename . '_' . substr($commit->get('githash'), 0, 12) . '.mbz', 0, 0, false, true);
    die();
}

$PAGE->requires->js(new moodle_url('/local/versioncontrol/lib/diff2html.js'));
$PAGE->requires->css(new moodle_url('/local/versioncontrol/lib/diff2html.min.css'));

\local_versioncontrol\lib::js_call_amd_suppress_warning(
    'local_versioncontrol/diffrenderer',
    'init',
    ['changeset' => $repo->getchangeset($commit, $comparetohead)]
);

echo $OUTPUT->header();

echo $PAGE->get_renderer('core')->render_from_template('local_versioncontrol/key', []);

echo html_writer::div('', 'myDiffElement', ['id' => 'myDiffElement']);

echo $OUTPUT->footer();
