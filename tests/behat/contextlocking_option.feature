@local @local_versioncontrol @javascript
Feature: The context locking option is only offered when context freezing is enabled
  In order to avoid offering an option that would have no effect
  As an administrator
  I should only be able to enable context locking when context freezing is enabled on the site

  Background:
    Given the following "course" exists:
      | fullname  | Course 1 |
      | shortname | C1       |
    And the following "activities" exist:
      | activity | name      | course |
      | book     | Test book | C1     |

  Scenario: The option is not offered when context freezing is disabled
    Given the following config values are set as admin:
      | contextlocking | 0 |
    When I am on the "Test book" "book activity" page logged in as "admin"
    And I navigate to "Version control" in current page administration
    Then "Freeze while changes are pending" "field" should not exist
    And I am on the "Test book" "book activity editing" page
    And "Freeze while changes are pending" "field" should not exist

  Scenario: The option is offered for manual tracking when context freezing is enabled
    Given the following config values are set as admin:
      | contextlocking | 1 |
    When I am on the "Test book" "book activity" page logged in as "admin"
    And I navigate to "Version control" in current page administration
    And I set the field "Tracking type" to "Automatic"
    Then "Freeze while changes are pending" "field" should not be visible
    And I set the field "Tracking type" to "Manual"
    And "Freeze while changes are pending" "field" should be visible
    And I set the field "Freeze while changes are pending" to "1"
    And I press "Save changes"
    And I navigate to "Version control" in current page administration
    And the field "Freeze while changes are pending" matches value "1"
    And I am on the "Test book" "book activity editing" page
    And I expand all fieldsets
    And the field "local_versioncontrol_trackingtype" matches value "Manual"
    And the field "Freeze while changes are pending" matches value "1"
