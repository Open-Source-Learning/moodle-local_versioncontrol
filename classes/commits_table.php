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
 * Table listing the commits made to a repository.
 *
 * @package local_versioncontrol
 * @author Andrew Hancox <andrewdchancox@googlemail.com>
 * @author Open Source Learning <enquiries@opensourcelearning.co.uk>
 * @link https://opensourcelearning.co.uk
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright 2021, Andrew Hancox
 */

namespace local_versioncontrol;

use moodle_url;
use table_sql;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/lib/tablelib.php');
require_once($CFG->dirroot . '/user/profile/lib.php');

/**
 * Table listing the commits made to a repository.
 *
 * @package local_versioncontrol
 */
class commits_table extends table_sql {
    /** @var array Filter parameters for the table. */
    private mixed $filterparams;

    /** @var bool Whether the current user can download backups from the table. */
    private bool $candownload;

    /**
     * Constructor.
     *
     * @param array $filterparams Filter parameters, must include repoid.
     * @param string $sortcolumn The default sort column.
     * @param \context|null $context The repo's context, used to decide whether backups can be downloaded.
     */
    public function __construct($filterparams, $sortcolumn, ?\context $context = null) {
        parent::__construct('managecommits_table');

        $this->candownload = $context && lib::can_download($context);

        $this->filterparams = $filterparams;

        $this->define_columns(['timecreated', 'message', 'fullname', 'actions']);
        $this->define_headers([
                get_string('time', 'local_versioncontrol'),
                get_string('message', 'local_versioncontrol'),
                'unused',
                '',
        ]);
        $this->collapsible(false);
        $this->sortable(true);
        $this->no_sorting('actions');
        $this->pageable(true);
        $this->is_downloadable(false);
        $this->sort_default_column = $sortcolumn;
        $this->useridfield = 'usermodified';

        $usernamesql = \core_user\fields::for_name()->get_sql('u')->selects;
        $this->set_sql(
            "c.id, c.timecreated, c.usermodified, c.message $usernamesql",
            '{local_versioncontrol_commit} c
                left join {user} u on u.id = c.usermodified',
            'repoid = :repoid',
            ['repoid' => $filterparams['repoid']]
        );
    }

    /**
     * Render the message column.
     *
     * @param \stdClass $commit The row.
     * @return string
     */
    public function col_message($commit) {
        // FORMAT_PLAIN escapes any HTML and keeps the line breaks.
        return format_text($commit->message, FORMAT_PLAIN);
    }

    /**
     * Render the time the commit was made.
     *
     * @param \stdClass $commit The row.
     * @return string
     */
    public function col_timecreated($commit) {
        if (empty($commit->timecreated)) {
            return '';
        }

        return userdate_htmltime($commit->timecreated);
    }

    /**
     * Render the actions column.
     *
     * @param \stdClass $commit The row.
     * @return string
     */
    public function col_actions($commit) {
        global $OUTPUT;

        $out = '';
        if ($this->candownload) {
            $icon = $OUTPUT->pix_icon('t/download', get_string('download', 'local_versioncontrol'));
            $url = new moodle_url('/local/versioncontrol/viewchangeset.php', ['commitid' => $commit->id, 'download' => true]);
            $out .= $OUTPUT->action_link($url, $icon);
        }

        $icon = $OUTPUT->pix_icon('t/viewdetails', get_string('viewdetails', 'local_versioncontrol'));
        $url = new moodle_url('/local/versioncontrol/viewchangeset.php', ['commitid' => $commit->id]);
        $out .= $OUTPUT->action_link($url, $icon);

        if ($this->currentrow < ($this->totalrows - 1)) {
            $icon = $OUTPUT->pix_icon('t/copy', get_string('comparetohead', 'local_versioncontrol'));
            $url = new moodle_url('/local/versioncontrol/viewchangeset.php', ['commitid' => $commit->id, 'comparetohead' => true]);
            $out .= $OUTPUT->action_link($url, $icon);
        }

        return $out;
    }
}
