@local @local_versioncontrol @javascript
Feature: Review the history of a course or activity
  In order to find a change
  As a teacher
  I need to be able to sort the list of changes

  Background:
    Given the following "course" exists:
      | fullname  | Course 1 |
      | shortname | C1       |
    And the following "activities" exist:
      | activity | name   | course | idnumber |
      | page     | Page 1 | C1     | page1    |
    And I am on the "Page 1" "page activity" page logged in as "admin"
    And I navigate to "Version control" in current page administration
    And I set the field "Tracking type" to "Manual"
    And I press "Save changes"
    And I click on "Commit to version control" "link" in the ".notifications" "css_element"
    And I set the field "Commit message (description of changes)" to "Bravo first change"
    And I press "Save changes"
    And I run all adhoc tasks
    And I am on the "Page 1" "page activity editing" page
    And I set the field "Name" to "Page 1 renamed"
    And I press "Save and display"
    And I click on "Commit to version control" "link" in the ".notifications" "css_element"
    And I set the field "Commit message (description of changes)" to "Alpha second change"
    And I press "Save changes"
    And I run all adhoc tasks

  Scenario: Sort the history by time and by commit message
    When I navigate to "Version control" in current page administration
    Then "Bravo first change" "text" should appear before "Alpha second change" "text"
    And I click on "Time" "link" in the ".generaltable thead" "css_element"
    And "Bravo first change" "text" should appear before "Alpha second change" "text"
    And I click on "Time" "link" in the ".generaltable thead" "css_element"
    And "Alpha second change" "text" should appear before "Bravo first change" "text"
    And I follow "Reset table preferences"
    And I click on "Commit message (description of changes)" "link" in the ".generaltable thead" "css_element"
    And "Alpha second change" "text" should appear before "Bravo first change" "text"
    And I click on "Commit message (description of changes)" "link" in the ".generaltable thead" "css_element"
    And "Bravo first change" "text" should appear before "Alpha second change" "text"
