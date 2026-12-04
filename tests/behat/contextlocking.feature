@local @local_versioncontrol @javascript
Feature: Activities with uncommitted changes are frozen for other teachers
  In order to stop teachers overwriting each other's uncommitted changes
  As a teacher
  I need an activity to be read-only for other teachers until my changes are committed, without affecting learners

  Background:
    Given the following config values are set as admin:
      | contextlocking | 1 |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Teacher   | One      |
      | teacher2 | Teacher   | Two      |
      | student1 | Student   | One      |
    And the following "course" exists:
      | fullname  | Course 1 |
      | shortname | C1       |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | teacher2 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity | name    | course | idnumber |
      | forum    | Forum 1 | C1     | forum1   |
    # Enabling manual tracking leaves the initial version pending, so commit it.
    And I am on the "Forum 1" "forum activity" page logged in as "admin"
    And I navigate to "Version control" in current page administration
    And I set the field "Tracking type" to "Manual"
    And I set the field "Freeze while changes are pending" to "1"
    And I press "Save changes"
    And I click on "Commit to version control" "link" in the ".notifications" "css_element"
    And I set the field "Commit message (description of changes)" to "Initial commit"
    And I press "Save changes"
    And I log out

  Scenario: Uncommitted changes freeze the activity for other teachers but not for learners
    # Teacher 1 changes the forum, which leaves changes pending a commit.
    Given I am on the "Forum 1" "forum activity editing" page logged in as "teacher1"
    And I set the field "Forum name" to "Forum 1 edited"
    And I press "Save and display"
    And I should see "You have made changes to this activity which have not been committed to version control"
    And I should see "Add discussion topic"
    And I log out

    # Teacher 2 sees the forum read-only.
    When I am on the "Forum 1 edited" "forum activity" page logged in as "teacher2"
    Then I should see "This is read-only until the changes made by Teacher One have been committed to version control"
    And I should not see "Add discussion topic"
    And I log out

    # Learners are unaffected.
    And I am on the "Forum 1 edited" "forum activity" page logged in as "student1"
    And I should not see "This is read-only"
    And I should see "Add discussion topic"
    And I log out

    # Once teacher 1 commits, teacher 2 can edit again.
    And I am on the "Forum 1 edited" "forum activity" page logged in as "teacher1"
    And I click on "Commit to version control" "link" in the ".notifications" "css_element"
    And I set the field "Commit message (description of changes)" to "Renamed forum"
    And I press "Save changes"
    And I log out
    And I am on the "Forum 1 edited" "forum activity" page logged in as "teacher2"
    And I should not see "This is read-only"
    And I should see "Add discussion topic"

  Scenario: Nothing is frozen when context freezing is disabled on the site
    Given I am on the "Forum 1" "forum activity editing" page logged in as "teacher1"
    And I set the field "Forum name" to "Forum 1 edited"
    And I press "Save and display"
    And I should see "You have made changes to this activity which have not been committed to version control"
    And I log out
    And the following config values are set as admin:
      | contextlocking | 0 |
    # Teacher 2 can still change the settings and post, despite teacher 1's uncommitted changes.
    When I am on the "Forum 1 edited" "forum activity editing" page logged in as "teacher2"
    Then I should not see "This is read-only"
    And I set the field "Forum name" to "Forum 1 edited by teacher 2"
    And I press "Save and display"
    And I should see "Forum 1 edited by teacher 2"
    And I add a new discussion to "Forum 1 edited by teacher 2" forum with:
      | Subject | Posted by teacher 2 |
      | Message | Not frozen          |
    And I should see "Posted by teacher 2"

  Scenario: Nothing is frozen when the activity does not have freezing enabled
    # Context freezing is still enabled on the site, but not for this activity.
    Given I am on the "Forum 1" "forum activity" page logged in as "admin"
    And I navigate to "Version control" in current page administration
    And I set the field "Freeze while changes are pending" to "0"
    And I press "Save changes"
    And I log out
    And I am on the "Forum 1" "forum activity editing" page logged in as "teacher1"
    And I set the field "Forum name" to "Forum 1 edited"
    And I press "Save and display"
    And I should see "You have made changes to this activity which have not been committed to version control"
    And I log out
    # Teacher 2 can still change the settings and post, despite teacher 1's uncommitted changes.
    When I am on the "Forum 1 edited" "forum activity editing" page logged in as "teacher2"
    Then I should not see "This is read-only"
    And I set the field "Forum name" to "Forum 1 edited by teacher 2"
    And I press "Save and display"
    And I should see "Forum 1 edited by teacher 2"
    And I add a new discussion to "Forum 1 edited by teacher 2" forum with:
      | Subject | Posted by teacher 2 |
      | Message | Not frozen          |
    And I should see "Posted by teacher 2"
