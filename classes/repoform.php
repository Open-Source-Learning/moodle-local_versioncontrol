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
 * Form used to configure version control for a course or activity.
 *
 * @package local_versioncontrol
 * @author Andrew Hancox <andrewdchancox@googlemail.com>
 * @author Open Source Learning <enquiries@opensourcelearning.co.uk>
 * @link https://opensourcelearning.co.uk
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright 2021, Andrew Hancox
 */

namespace local_versioncontrol;

use core\form\persistent;

/**
 * Form used to configure version control for a course or activity.
 *
 * @package local_versioncontrol
 */
class repoform extends persistent {
    /** @var string Persistent class name. */
    protected static $persistentclass = 'local_versioncontrol\\repo';

    /**
     * Form definition.
     */
    public function definition() {
        $mform = $this->_form;

        // These identify the repo the page was opened for. They are constants so that a
        // tampered submission cannot point the repo at a different context.
        $persistent = $this->get_persistent();

        $mform->addElement('hidden', 'instancetype');
        $mform->setType('instancetype', PARAM_INT);
        $mform->setConstant('instancetype', $persistent->get('instancetype'));

        $mform->addElement('hidden', 'instanceid');
        $mform->setType('instanceid', PARAM_INT);
        $mform->setConstant('instanceid', $persistent->get('instanceid'));

        $mform->addElement(
            'select',
            'trackingtype',
            get_string('trackingtype', 'local_versioncontrol'),
            repo::gettrackingtypes(),
            ['required' => 'required']
        );

        repo::add_contextlocking_element($mform, 'contextlocking', 'trackingtype');

        $this->add_action_buttons();
    }

    /**
     * Save the submitted form data and queue a commit if required.
     *
     * @return bool True if the form was submitted and saved.
     */
    public function handlepostback() {
        global $USER;

        $datacleaned = $this->get_data();

        if (!$datacleaned) {
            return false;
        }

        $persistent = $this->get_persistent();

        // Never take the repo's identity from the submission, whatever the form returned.
        $datacleaned->id = $persistent->get('id');
        $datacleaned->instanceid = $persistent->get('instanceid');
        $datacleaned->instancetype = $persistent->get('instancetype');

        if (empty($persistent->get('id'))) {
            unset($datacleaned->id);
            $persistent = new repo();
            $persistent->from_record($datacleaned);
            $persistent->set('pendinglogmessages', get_string('initialcommit', 'local_versioncontrol'));
            $persistent->create();
        } else {
            $persistent->from_record($datacleaned);
            $persistent->update();
        }

        if (in_array($persistent->get('trackingtype'), [repo::TRACKINGTYPE_AUTOMATIC, repo::TRACKINGTYPE_AUTOMATIC_NIGHTLY])) {
            $persistent->queuecommitchangestask($USER->id, time());
        } else if ($persistent->get('trackingtype') == repo::TRACKINGTYPE_MANUAL) {
            $persistent->set('possiblechanges', true);
            $persistent->set('lockedtouserid', $USER->id);
            $persistent->update();
        }

        return true;
    }
}
