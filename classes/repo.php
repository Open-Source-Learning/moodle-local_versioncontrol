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
 * Persistent representing a version controlled repository.
 *
 * @package local_versioncontrol
 * @author Andrew Hancox <andrewdchancox@googlemail.com>
 * @author Open Source Learning <enquiries@opensourcelearning.co.uk>
 * @link https://opensourcelearning.co.uk
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright 2021, Andrew Hancox
 */

namespace local_versioncontrol;

use backup;
use backup_controller;
use context;
use core\event\base;
use core\persistent;
use core_user;
use Cz\Git\GitRepository;
use local_versioncontrol\task\commitchanges_task;
use PharData;
use core\task\manager;

/**
 * Persistent representing a version controlled repository for a course or activity.
 *
 * @package local_versioncontrol
 */
class repo extends persistent {
    /**
     * Database table.
     */
    const TABLE = 'local_versioncontrol_repo';

    /** Repository tracks a course module context. */
    const INSTANCETYPE_COURSEMODULECONTEXT = 10;
    /** Repository tracks a course context. */
    const INSTANCETYPE_COURSECONTEXT = 20;

    /** Changes are not tracked. */
    const TRACKINGTYPE_NONE = 10;
    /** Changes are committed manually by the user. */
    const TRACKINGTYPE_MANUAL = 20;
    /** Changes are committed automatically as they happen. */
    const TRACKINGTYPE_AUTOMATIC = 30;
    /** Changes are committed automatically once a night. */
    const TRACKINGTYPE_AUTOMATIC_NIGHTLY = 40;

    /**
     * Get the available tracking types keyed by value, with human readable names.
     *
     * @return array
     */
    public static function gettrackingtypes() {
        $types = [];
        foreach (
            [
            self::TRACKINGTYPE_NONE,
            self::TRACKINGTYPE_MANUAL,
            self::TRACKINGTYPE_AUTOMATIC,
            self::TRACKINGTYPE_AUTOMATIC_NIGHTLY,
            ] as $type
        ) {
            $types[$type] = get_string('trackingtype_' . $type, 'local_versioncontrol');
        }
        return $types;
    }

    /**
     * Get the available tracking types keyed by the machine name used in the CLI.
     *
     * @return array
     */
    public static function gettrackingtypes_machinenames() {
        return [
                'none'   => self::TRACKINGTYPE_NONE,
                'manual' => self::TRACKINGTYPE_MANUAL,
                'auto'   => self::TRACKINGTYPE_AUTOMATIC,
                'autonightly'   => self::TRACKINGTYPE_AUTOMATIC_NIGHTLY,
        ];
    }

    /**
     * Return the definition of the properties of this model.
     *
     * @return array
     */
    protected static function define_properties() {
        return [
                'instancetype'    => [
                        'type'    => PARAM_INT,
                        'choices' => [self::INSTANCETYPE_COURSEMODULECONTEXT, self::INSTANCETYPE_COURSECONTEXT],
                ],
                'instanceid'      => [
                        'type' => PARAM_INT,
                ],
                'possiblechanges' => [
                        'type'    => PARAM_BOOL,
                        'default' => 0,
                ],
                'pendinglogmessages' => [
                        'type'    => PARAM_TEXT,
                        'default' => '',
                ],
                'lockedtouserid' => [
                        'type'    => PARAM_INT,
                        'default' => 0,
                ],
                'contextlocking' => [
                        'type'    => PARAM_BOOL,
                        'default' => false,
                ],
                'trackingtype'    => [
                        'type'    => PARAM_INT,
                        'choices' => [
                            self::TRACKINGTYPE_NONE,
                            self::TRACKINGTYPE_MANUAL,
                            self::TRACKINGTYPE_AUTOMATIC,
                            self::TRACKINGTYPE_AUTOMATIC_NIGHTLY,
                        ],
                        'default' => self::TRACKINGTYPE_NONE,
                ],
        ];
    }

    /**
     * Instance type for a context, or null if the context level is not supported.
     *
     * @param context $context
     * @return int|null
     */
    public static function instancetype_for_context(context $context): ?int {
        if ($context->contextlevel == CONTEXT_MODULE) {
            return self::INSTANCETYPE_COURSEMODULECONTEXT;
        }
        if ($context->contextlevel == CONTEXT_COURSE) {
            return self::INSTANCETYPE_COURSECONTEXT;
        }
        return null;
    }

    /**
     * The context must exist and match the instance type.
     *
     * @param int $value
     * @return true|\lang_string
     */
    protected function validate_instanceid($value) {
        $context = context::instance_by_id($value, IGNORE_MISSING);
        if (!$context || self::instancetype_for_context($context) !== (int) $this->raw_get('instancetype')) {
            return new \lang_string('invalidinstance', 'local_versioncontrol');
        }
        return true;
    }

    /**
     * Whether the repo's context still exists and matches its instance type.
     *
     * Repos saved before the instance type was validated may point at a context of the wrong level,
     * which would back up an unrelated course or activity, so they must not be used.
     *
     * @return bool
     */
    public function matches_context(): bool {
        $context = context::instance_by_id($this->get('instanceid'), IGNORE_MISSING);
        return $context && self::instancetype_for_context($context) === (int) $this->get('instancetype');
    }

    /**
     * Get the repo's context, throwing if it does not exist or does not match the instance type.
     *
     * @return context
     */
    public function get_matching_context(): context {
        if (!$this->matches_context()) {
            throw new \moodle_exception('invalidinstance', 'local_versioncontrol');
        }
        return context::instance_by_id($this->get('instanceid'));
    }

    /**
     * Make sure a value is a full git object id before it is passed to git.
     *
     * Shell escaping alone does not stop a value starting with "-" being read as a git option.
     *
     * @param string $githash
     */
    protected static function require_valid_githash(string $githash): void {
        if (!preg_match('/^[0-9a-f]{40}([0-9a-f]{24})?$/', $githash)) {
            throw new \coding_exception('Invalid git hash');
        }
    }

    /**
     * Whether context freezing is enabled on the site, which context locking relies on.
     *
     * @return bool
     */
    public static function contextlockingavailable(): bool {
        global $CFG;

        return !empty($CFG->contextlocking);
    }

    /**
     * Add the context locking option to a form, if context freezing is enabled on the site.
     *
     * The option only applies to manual tracking, so it is hidden for other tracking types.
     *
     * @param \MoodleQuickForm $mform The form to add the element to.
     * @param string $elementname Name of the context locking element.
     * @param string $trackingtypeelement Name of the tracking type element.
     * @return bool Whether the element was added.
     */
    public static function add_contextlocking_element(
        \MoodleQuickForm $mform,
        string $elementname,
        string $trackingtypeelement
    ): bool {
        if (!self::contextlockingavailable()) {
            return false;
        }

        $mform->addElement('advcheckbox', $elementname, get_string('contextlocking', 'local_versioncontrol'));
        $mform->addHelpButton($elementname, 'contextlocking', 'local_versioncontrol');
        $mform->setType($elementname, PARAM_BOOL);
        $mform->hideIf($elementname, $trackingtypeelement, 'neq', self::TRACKINGTYPE_MANUAL);

        return true;
    }

    /**
     * Get the path to the git repository on disk.
     *
     * @return string
     */
    private function getrepodirectory() {
        global $CFG;

        $contextid = $this->get('instanceid');
        $instancetype = $this->get('instancetype');
        return "$CFG->dataroot/local_versioncontrol/$instancetype/$contextid/";
    }

    /**
     * Record an event against the repository and queue a commit if tracking automatically.
     *
     * When tracking manually, the first uncommitted change locks the repository to the user who made it.
     *
     * @param base $event The event that caused the change.
     * @param int|null $lockedtouserid User to lock the repository to, defaults to the user who triggered the event.
     */
    public function queuecommitchangestask_from_event(base $event, ?int $lockedtouserid = null) {
        $messages = $this->get('pendinglogmessages');
        if (!empty($messages)) {
            $messages .= "\n";
        }

        $messages .= $event->get_description();
        $this->set('pendinglogmessages', $messages);

        if ($this->get('trackingtype') == self::TRACKINGTYPE_MANUAL && !$this->get('possiblechanges')) {
            $this->set('lockedtouserid', $lockedtouserid ?? (int) $event->userid);
        }
        $this->set('possiblechanges', true);

        $this->save();

        if (in_array($this->get('trackingtype'), [self::TRACKINGTYPE_AUTOMATIC, self::TRACKINGTYPE_AUTOMATIC_NIGHTLY])) {
            $this->queuecommitchangestask($event->userid, $event->timecreated);
        }
    }

    /**
     * Queue an adhoc task to commit the current state of the course or activity.
     *
     * @param int $userid The user the commit is attributed to.
     * @param int $timecreated The time of the change.
     * @param string|null $message The commit message.
     */
    public function queuecommitchangestask($userid, $timecreated, $message = null) {
        $task = new commitchanges_task();

        $nextruntime = null;
        if (
            commit::count_records(['repoid' => $this->get('id')])
            &&
            $this->get('trackingtype') == self::TRACKINGTYPE_AUTOMATIC_NIGHTLY
        ) {
            // Use the scheduled time so that every change made today queues an identical task,
            // which queue_adhoc_task then deduplicates.
            $nextruntime = usergetmidnight($timecreated + DAYSECS);
            $timecreated = $nextruntime;
        }

        $task->set_custom_data(['repoid'        => $this->get('id'),
                                'userid'        => $userid,
                                'committime'    => $timecreated,
                                'commitmessage' => $message, ]);

        if ($nextruntime) {
            $task->set_next_run_time($nextruntime);
        }

        manager::queue_adhoc_task($task, true);

        $this->set('possiblechanges', false);
        $this->set('lockedtouserid', 0);
        $this->update();
    }

    /**
     * Back up the course or activity and commit any changes to the git repository.
     *
     * @param int $userid The user the commit is attributed to.
     * @param int $timecreated The time of the change.
     * @param string|null $usermessage The commit message, defaults to the pending log messages.
     * @return commit|false The commit, or false if there were no changes.
     */
    public function commitchanges($userid, $timecreated, $usermessage = '') {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/local/versioncontrol/lib/IGit.php');
        require_once($CFG->dirroot . '/local/versioncontrol/lib/GitRepository.php');

        $contextid = $this->get('instanceid');
        $instancetype = $this->get('instancetype');

        $backuptype = null;
        if ($instancetype == self::INSTANCETYPE_COURSEMODULECONTEXT) {
            $backuptype = backup::TYPE_1ACTIVITY;
        } else if ($instancetype == self::INSTANCETYPE_COURSECONTEXT) {
            $backuptype = backup::TYPE_1COURSE;
        } else {
            throw new \moodle_exception('Unsupported repo type');
        }

        $tempfilename = 'backup' . '_' . $timecreated . '_' . $contextid . '_' . random_string(5);

        $context = $this->get_matching_context();

        $bc = new backup_controller(
            $backuptype,
            $context->instanceid,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            get_admin()->id
        );
        $bc->get_plan()->get_setting('anonymize')->set_value(true);
        $bc->get_plan()->get_setting('filename')->set_value($tempfilename);
        $bc->get_plan()->get_setting('users')->set_value(false);
        $bc->get_plan()->get_setting('logs')->set_value(false);
        $bc->execute_plan();
        $results = $bc->get_results();
        $bc->destroy();
        $file = $results['backup_destination'];

        $reporoot = $this->getrepodirectory();
        make_writable_directory($reporoot);

        $tempfolder = make_temp_directory('local_versioncontrol' . '_' . $timecreated . '_' . $contextid);
        $file->copy_content_to($tempfolder . '/' . $tempfilename . '.tar.gz');
        $file->delete();

        $files = glob($reporoot . '*');
        foreach ($files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        if (!file_exists($reporoot . ".git")) {
            $repo = GitRepository::init($reporoot);
        } else {
            $repo = new GitRepository($reporoot);
        }

        // Git refuses to commit without a committer identity, which the web server user often lacks.
        $noreplyuser = core_user::get_noreply_user();
        $repo->execute(['config', 'user.name', fullname($noreplyuser)]);
        $repo->execute(['config', 'user.email', $noreplyuser->email]);

        $tempfolder = rtrim($tempfolder, '/');
        $phar = new PharData($tempfolder . '/' . $tempfilename . '.tar.gz');
        $phar->decompress(); // Creates /path/to/my.tar.
        $phar->extractTo($reporoot, null, true);

        $files = glob($tempfolder . '/*');
        foreach ($files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        rmdir($tempfolder);

        $unwantedfiles = ['moodle_backup.log', '.ARCHIVE_INDEX'];
        foreach ($unwantedfiles as $unwantedfile) {
            $archiveindex = $reporoot . $unwantedfile;
            if (file_exists($archiveindex)) {
                unlink($archiveindex); // Delete file.
            }
        }

        if ($repo->filestatus('moodle_backup.xml') == 'M') {
            $repo->checkout('moodle_backup.xml');
        }

        if (!$repo->hasChanges()) {
            return false;
        }

        if (empty($usermessage)) {
            $message = $this->get('pendinglogmessages');
        } else {
            $message = $usermessage;
        }
        if (empty($message)) {
            $message = get_string('nocommitmessage', 'local_versioncontrol');
        }

        $lines = explode("\n", $message);
        if (count($lines) > 10) {
            $commitmessage = implode("\n", array_slice($lines, 0, 10));
            $commitmessage .= "\n...";
        } else {
            $commitmessage = $message;
        }

        // The author is recorded against the commit in the database rather than in the Git history,
        // so it can be removed for privacy requests without rewriting the repository.
        $githash = $repo->addAllChanges()->commit($commitmessage)->getLastCommitId();

        $changeset = new commit();
        $changeset->set('githash', $githash);
        $changeset->set('message', $message);
        $changeset->set('repoid', $this->get('id'));
        $changeset->save();

        $DB->update_record(commit::TABLE, (object)['id' => $changeset->get('id'), 'usermodified' => $userid]);

        $this->set('possiblechanges', false);
        $this->set('pendinglogmessages', '');
        $this->set('lockedtouserid', 0);

        $this->update();

        return $changeset;
    }

    /**
     * Write an archive of the repository at the given commit.
     *
     * @param commit $commit The commit to archive.
     * @param string $tempfile The path to write the archive to.
     * @return mixed
     */
    public function archive(commit $commit, string $tempfile) {
        global $CFG;

        require_once($CFG->dirroot . '/local/versioncontrol/lib/IGit.php');
        require_once($CFG->dirroot . '/local/versioncontrol/lib/GitRepository.php');

        self::require_valid_githash($commit->get('githash'));

        $repo = new GitRepository($this->getrepodirectory());
        return $repo->archive($commit->get('githash'), $tempfile);
    }

    /**
     * Get the diff for a commit, either against the previous commit or against HEAD.
     *
     * @param commit $commit The commit to get the changes for.
     * @param bool $comparetohead Whether to compare against HEAD rather than the previous commit.
     * @return string
     */
    public function getchangeset(commit $commit, $comparetohead) {
        global $CFG;

        require_once($CFG->dirroot . '/local/versioncontrol/lib/IGit.php');
        require_once($CFG->dirroot . '/local/versioncontrol/lib/GitRepository.php');

        if ($comparetohead) {
            $compareto = 'HEAD';
        } else {
            $previouscommitsinmoodle = commit::get_records_select('repoid = :repoid and id < :id', [
                    'repoid' => $commit->get('repoid'),
                    'id'     => $commit->get('id'),
            ], 'id desc');
            if (!$previouscommitsinmoodle) {
                $compareto = '4b825dc642cb6eb9a060e54bf8d69288fbee4904'; // Empty sha (prior to first commit).
            } else {
                $previouscommitinmoodle = reset($previouscommitsinmoodle);
                $compareto = $previouscommitinmoodle->get('githash');
            }
        }

        $githash = $commit->get('githash');
        self::require_valid_githash($githash);
        if ($compareto !== 'HEAD') {
            self::require_valid_githash($compareto);
        }

        $repo = new GitRepository($this->getrepodirectory());
        $changeset = $repo->getDiff($compareto, $githash);
        $changeset = html_entity_decode(implode("\n", $changeset));

        return $changeset;
    }
}
