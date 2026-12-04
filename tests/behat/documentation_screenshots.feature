@local @local_versioncontrol @local_versioncontrol_screenshots @javascript
Feature: Walk through the main uses of version control
  In order to document how version control is used
  As a teacher
  I need to track, commit, review and compare changes to an activity

  # This feature doubles as the source of the screenshots in the documentation. To regenerate them, run it with the
  # LOCAL_VERSIONCONTROL_SCREENSHOT_DIR environment variable set to the folder the images should be saved in.
  # Without the variable it runs as a normal test and no images are saved.

  Background:
    Given the following config values are set as admin:
      | contextlocking | 1 |
    And the following "categories" exist:
      | name                | idnumber   |
      | Compliance training | COMPLIANCE |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | pshah    | Priya     | Shah     | pshah@example.com    |
      | treid    | Tom       | Reid     | treid@example.com    |
      | learner1 | Sam       | Learner  | learner1@example.com |
    And the following "course" exists:
      | fullname    | Fire Safety Induction |
      | shortname   | FSI                   |
      | category    | COMPLIANCE            |
      | numsections | 1                     |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | pshah    | FSI    | editingteacher |
      | treid    | FSI    | editingteacher |
      | learner1 | FSI    | student        |
    And the following "activities" exist:
      | activity | name                 | course | idnumber | intro                                    | content                                                                                                                         |
      | page     | Evacuation procedure | FSI    | evac     | What to do when the fire alarm sounds.   | <p>When the alarm sounds, leave by the nearest exit.</p><p>Do not use the lifts.</p><p>Go to the assembly point in car park A.</p> |
    And the site is named "Northfield College" for documentation screenshots
    And I prepare the browser for documentation screenshots

  Scenario: Track, commit, review and compare changes to an activity
    # Site defaults.
    Given I log in as "admin"
    And I visit "/admin/settings.php?section=versioncontrolettings"
    And I hide "#adminsettings .form-item:not(#admin-autoenablefornewcourses):not(#admin-autoenableforactivitytype_assign):not(#admin-autoenableforactivitytype_book):not(#admin-autoenableforactivitytype_forum):not(#admin-autoenableforactivitytype_page):not(#admin-autoenableforactivitytype_quiz)" for documentation screenshots
    And I save a documentation screenshot "admin-settings" of "#region-main" "css_element"

    # Course level settings.
    And I am on "Fire Safety Induction" course homepage
    And I navigate to "Version control" in current page administration
    And I set the field "Tracking type" to "Manual"
    And I save a documentation screenshot "course-settings" of "#region-main" "css_element"

    # Turn on manual tracking with freezing for the activity, and commit the starting point.
    And I am on the "Evacuation procedure" "page activity" page
    And I navigate to "Version control" in current page administration
    And I set the field "Tracking type" to "Manual"
    And I set the field "Freeze while changes are pending" to "1"
    And I press "Save changes"
    And I click on "Commit to version control" "link" in the ".notifications" "css_element"
    And I set the field "Commit message (description of changes)" to "First version of the evacuation procedure"
    And I press "Save changes"
    # Commits are saved in the background by cron.
    And I run all adhoc tasks
    And I log out

    # Priya changes the activity, which leaves changes waiting to be committed.
    When I am on the "Evacuation procedure" "page activity editing" page logged in as "pshah"
    And I expand all fieldsets
    And I save a documentation screenshot "activity-settings" of "#id_versioncontrol" "css_element"
    And I set the field "Page content" to "<p>When the alarm sounds, leave by the nearest exit.</p><p>Do not use the lifts.</p><p>Go to the assembly point in car park B, next to the main gate.</p>"
    And I press "Save and display"
    Then I should see "You have made changes to this activity which have not been committed to version control"
    And I save a documentation screenshot "pending-changes"
    And I log out

    # Tom can see the activity but cannot change it until Priya commits.
    And I am on the "Evacuation procedure" "page activity" page logged in as "treid"
    And I should see "This is read-only until the changes made by Priya Shah have been committed to version control"
    And I save a documentation screenshot "frozen"
    And I log out

    # Learners are not affected.
    And I am on the "Evacuation procedure" "page activity" page logged in as "learner1"
    And I should not see "This is read-only"
    And I log out

    # Priya commits her change with a description.
    And I am on the "Evacuation procedure" "page activity" page logged in as "pshah"
    And I click on "Commit to version control" "link" in the ".notifications" "css_element"
    And I set the field "Commit message (description of changes)" to "Moved the assembly point to car park B"
    And I save a documentation screenshot "commit-form" of "#region-main" "css_element"
    And I press "Save changes"
    And I should see "Changes successfully committed"
    And I run all adhoc tasks

    # A second change, so there is some history to look at.
    And I am on the "Evacuation procedure" "page activity editing" page
    And I set the field "Name" to "Evacuation procedure and roll call"
    And I set the field "Page content" to "<p>When the alarm sounds, leave by the nearest exit.</p><p>Do not use the lifts.</p><p>Go to the assembly point in car park B, next to the main gate.</p><p>Your fire warden will take a roll call. Do not leave until they have accounted for you.</p>"
    And I press "Save and display"
    And I click on "Commit to version control" "link" in the ".notifications" "css_element"
    And I set the field "Commit message (description of changes)" to "Added the roll call step"
    And I press "Save changes"
    And I run all adhoc tasks

    # Review the history.
    And I navigate to "Version control" in current page administration
    And I should see "Added the roll call step"
    And I should see "Moved the assembly point to car park B"
    And I should see "First version of the evacuation procedure"
    And I save a documentation screenshot "history" of "#region-main" "css_element"

    # Look at what one change did.
    And I click on "View commit" "link" in the "Moved the assembly point to car park B" "table_row"
    And I wait until ".d2h-file-wrapper" "css_element" exists
    And I save a documentation screenshot "view-change" of "#region-main" "css_element"

    # Compare an old version with the current one.
    And I am on the "Evacuation procedure and roll call" "page activity" page
    And I navigate to "Version control" in current page administration
    And I click on "Compare to current version" "link" in the "First version of the evacuation procedure" "table_row"
    And I wait until ".d2h-file-wrapper" "css_element" exists
    And I save a documentation screenshot "compare-to-current" of "#region-main" "css_element"
