@local @opensourcelearning @local_versioncontrol @mod @mod_quiz
Feature: Version control tracks changes to quizzes
  As a student
  In order to demonstrate what I know
  I need to be able to attempt quizzes

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email               |
      | student  | Student   | One      | student@example.com |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student  | C1     | student |
    And the following "question categories" exist:
      | contextlevel | reference | name           |
      | Course       | C1        | Test questions |
    And the following "questions" exist:
      | questioncategory | qtype       | name  | questiontext    |
      | Test questions   | truefalse   | TF1   | First question  |
      | Test questions   | truefalse   | TF2   | Second question |
      | Test questions   | truefalse   | TF3   | Third question  |
      | Test questions   | truefalse   | TF4   | Fourth question |
      | Test questions   | truefalse   | TF5   | Fifth question  |
      | Test questions   | truefalse   | TF6   | Sixth question  |
    And the following "activities" exist:
      | activity | name   | intro              | course | idnumber | grade | navmethod  |
      | quiz     | Quiz 1 | Quiz 1 description | C1     | quiz1    | 100   | free       |
    And quiz "Quiz 1" contains the following questions:
      | question | page | maxmark |
      | TF1      | 1    |         |
      | TF2      | 1    | 3.0     |

  @javascript
  Scenario: Attempt a quiz with a single unnamed section, review and re-attempt
    Given I log in as "admin"
    And I am on the "Quiz 1" "quiz activity" page
    Then I navigate to "Version control" in current page administration
    And I set the field "Tracking type" to "Manual"
    And I press "Save changes"
    Then I should see "You have made changes to this activity which have not been committed to version control"

    Given I click on "Commit to version control" "link" in the ".notifications" "css_element"
    And I set the following fields to these values:
      | Commit message (description of changes) | Initial commit |
    And I press "Save changes"
    Then I should not see "You have made changes to this activity which have not been committed to version control"
    Then I should see "Changes successfully committed"
    And I run all adhoc tasks

    Given I am on the "TF1" "core_question > edit" page
    And I set the following fields to these values:
      | Question text  | First question EDITED |
    And I press "Save changes"

    When I am on the "Quiz 1" "quiz activity" page
    Then I should see "You have made changes to this activity which have not been committed to version control"

    Given I click on "Commit to version control" "link" in the ".notifications" "css_element"
    And I set the following fields to these values:
      | Commit message (description of changes) | Edited question |
    And I press "Save changes"
    Then I should not see "You have made changes to this activity which have not been committed to version control"
    Then I should see "Changes successfully committed"
    And I run all adhoc tasks

    Then I navigate to "Version control" in current page administration
    And I should see "Admin User" in the "Initial commit" "table_row"
    And I should see "Admin User" in the "Edited question" "table_row"

    Then I click on "View commit" "link" in the "Edited question" "table_row"
    And I should see "First question EDITED" in the ".myDiffElement" "css_element"

    Given I am on the "TF3" "core_question > edit" page
    And I set the following fields to these values:
      | Question text  | Unused question EDITED |
    And I press "Save changes"
    When I am on the "Quiz 1" "quiz activity" page
    Then I should not see "You have made changes to this activity which have not been committed to version control"
