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
 * Library callbacks for local_versioncontrol.
 *
 * @package local_versioncontrol
 * @author Andrew Hancox <andrewdchancox@googlemail.com>
 * @author Open Source Learning <enquiries@opensourcelearning.co.uk>
 * @link https://opensourcelearning.co.uk
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright 2021, Andrew Hancox
 */

use core\notification;
use local_versioncontrol\repo;

/**
 * Inject the competencies elements into all moodle module settings forms.
 *
 * @param moodleform $formwrapper The moodle quickforms wrapper object.
 * @param MoodleQuickForm $mform The actual form object (required to modify the form).
 */
function local_versioncontrol_coursemodule_standard_elements($formwrapper, $mform) {
    global $PAGE;

    if (!has_capability('local/versioncontrol:manage', $PAGE->context)) {
        return;
    }

    $repo = repo::get_record([
            'instancetype' => repo::INSTANCETYPE_COURSEMODULECONTEXT,
            'instanceid'   => $PAGE->context->id,
    ]);

    $mform->addElement('header', 'versioncontrol', get_string('pluginname', 'local_versioncontrol'));
    $mform->addElement(
        'select',
        'local_versioncontrol_trackingtype',
        get_string('trackingtype', 'local_versioncontrol'),
        repo::gettrackingtypes(),
        ['required' => 'required']
    );

    $defaultforactivity = get_config(
        'local_versioncontrol',
        'autoenableforactivitytype_' . $formwrapper->get_current()->modulename
    );
    if ($repo) {
        $default = $repo->get('trackingtype');
    } else if (!empty($formwrapper->get_coursemodule)) {
        $default = repo::TRACKINGTYPE_NONE;
    } else if (!empty($defaultforactivity)) {
        $default = $defaultforactivity;
    } else {
        $default = repo::TRACKINGTYPE_NONE;
    }

    $mform->setDefault('local_versioncontrol_trackingtype', $default);

    if (repo::add_contextlocking_element($mform, 'local_versioncontrol_contextlocking', 'local_versioncontrol_trackingtype')) {
        $mform->setDefault('local_versioncontrol_contextlocking', $repo ? $repo->get('contextlocking') : false);
    }
}

/**
 * Hook the add/edit of the course module.
 *
 * @param stdClass $data Data from the form submission.
 * @param stdClass $course The course.
 */
function local_versioncontrol_coursemodule_edit_post_actions($data, $course) {
    global $USER;

    if (!isset($data->local_versioncontrol_trackingtype)) {
        return $data;
    }

    $context = context_module::instance($data->coursemodule);
    $repo = repo::get_record([
            'instancetype' => repo::INSTANCETYPE_COURSEMODULECONTEXT,
            'instanceid'   => $context->id,
    ]);

    if (empty($repo) && $data->local_versioncontrol_trackingtype == repo::TRACKINGTYPE_NONE) {
        return $data;
    } else if (empty($repo)) {
        $repo = new repo();
        $repo->set('trackingtype', $data->local_versioncontrol_trackingtype);
        $repo->set('instancetype', repo::INSTANCETYPE_COURSEMODULECONTEXT);
        $repo->set('instanceid', $context->id);
        if (isset($data->local_versioncontrol_contextlocking)) {
            $repo->set('contextlocking', !empty($data->local_versioncontrol_contextlocking));
        }

        if ($repo->get('trackingtype') == repo::TRACKINGTYPE_MANUAL) {
            $repo->set('possiblechanges', true);
            $repo->set('lockedtouserid', $USER->id);
        }

        $repo->create();
    } else {
        $repo->set('trackingtype', $data->local_versioncontrol_trackingtype);
        if (isset($data->local_versioncontrol_contextlocking)) {
            $repo->set('contextlocking', !empty($data->local_versioncontrol_contextlocking));
        }
        $repo->update();
    }

    if (in_array($repo->get('trackingtype'), [repo::TRACKINGTYPE_AUTOMATIC, repo::TRACKINGTYPE_AUTOMATIC_NIGHTLY])) {
        $repo->queuecommitchangestask($USER->id, time());
    } else if ($repo->get('trackingtype') == repo::TRACKINGTYPE_MANUAL) {
        $repo->set('possiblechanges', true);
        $repo->set('lockedtouserid', $USER->id);
        $repo->update();
    }

    return $data;
}

/**
 * Freeze the course or activity being accessed if it has uncommitted changes.
 *
 * Called at the end of require_login(), which is as early in the page as the course and activity are known,
 * so the context is frozen before the page processes any submitted data.
 *
 * @param mixed $courseorid The course object or id.
 * @param bool $autologinguest Whether guests are logged in automatically.
 * @param mixed $cm The course module, if any.
 * @param bool $setwantsurltome Whether to set the wantsurl.
 * @param bool $preventredirect Whether redirects are prevented.
 */
function local_versioncontrol_after_require_login($courseorid, $autologinguest, $cm, $setwantsurltome, $preventredirect) {
    \local_versioncontrol\contextlock::apply_for_require_login($courseorid, $cm);
}

/**
 * Add version control links to the course and activity settings navigation.
 *
 * @param settings_navigation $nav The settings navigation object.
 * @param context $context The context of the current page.
 */
function local_versioncontrol_extend_settings_navigation(settings_navigation $nav, context $context) {
    if (!has_capability('local/versioncontrol:manage', $context)) {
        return;
    }

    if ($context->contextlevel == CONTEXT_MODULE) {
        $navigationnode = $nav->get('modulesettings');
        $instancetype = repo::INSTANCETYPE_COURSEMODULECONTEXT;
    } else if ($context->contextlevel == CONTEXT_COURSE) {
        $navigationnode = $nav->get('courseadmin');
        $instancetype = repo::INSTANCETYPE_COURSECONTEXT;
    } else {
        return;
    }

    if ($navigationnode) {
        $navigationnode->add(
            get_string('managerepo', 'local_versioncontrol'),
            new moodle_url(
                '/local/versioncontrol/managerepo.php',
                ['instanceid' => $context->id, 'instancetype' => $instancetype]
            )
        );

        $repo = repo::get_record([
                'instancetype' => $instancetype,
                'instanceid'   => $context->id,
        ]);

        if ($repo && $repo->get('trackingtype') == repo::TRACKINGTYPE_MANUAL) {
            $navigationnode->add(
                get_string('makecommit', 'local_versioncontrol'),
                new moodle_url(
                    '/local/versioncontrol/makecommit.php',
                    ['repo' => $repo->get('id')]
                )
            );
        }
    }
}
