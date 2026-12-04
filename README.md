# Version control for Moodle

Keep a full history of every course and activity. See exactly what changed, who changed it and why, compare any
version with the current one, download old versions, and stop colleagues overwriting each other's unfinished work.

**[Read the documentation](https://open-source-learning.github.io/moodle-local_versioncontrol/)** for a full
walkthrough with screenshots.

## Requirements

- Moodle 4.5 to 5.3.
- The `git` command line tool, installed on every web server and every server that runs cron.
- Moodle's cron running regularly.

## Installation

- Install Git on your servers.
- Install the plugin from *Site administration > Plugins > Install plugins*, or unzip it into `local/versioncontrol`.
- Log in as an administrator and complete the upgrade.

## Getting started

- To track a course or activity, open it and choose *Version control*, or use the *Version control* section of an
  activity's settings.
- To track new courses or activities of a particular type by default, go to *Site administration > Plugins >
  Local plugins > Version control > Settings*.
- To turn on tracking for existing activities, use the command line script in `cli/bulkoperations.php`.

See the [documentation](https://open-source-learning.github.io/moodle-local_versioncontrol/) for details of each
tracking type, freezing, reviewing and comparing versions, and privacy.

## Support

Please report bugs and suggest improvements in the
[issue tracker](https://github.com/Open-Source-Learning/moodle-local_versioncontrol/issues).

If the plugin is useful to you, please consider
[making a donation](https://buy.stripe.com/dRmdR96Vi10a5qt2yV2VG02) to support its development.

## Author

The plugin has been written and is currently maintained by
[Andrew Hancox](https://www.linkedin.com/in/andrewdchancox/) on behalf of
[Open Source Learning](https://opensourcelearning.co.uk).
