@local @local_coursecode @javascript
Feature: Suggest a change in place
  In order to fix course content without editing a locked course
  As a trainer
  I need to point at the words on the page and say what they should be, and a reviewer turns that into a commit

  Background:
    Given the local_coursecode folder "demo" is pushed
    And the local_coursecode folder "demo" is a local content repository
    And the following "users" exist:
      | username  | firstname | lastname |
      | trainer1  | Tina      | Trainer  |
      | reviewer1 | Rita      | Reviewer |
      | student1  | Sam       | Student  |
    And the following "course enrolments" exist:
      | user      | course  | role    |
      | trainer1  | CC-DEMO | teacher |
      | reviewer1 | CC-DEMO | manager |
      | student1  | CC-DEMO | student |

  Scenario: Select words, suggest new ones, see them marked, accept them into a commit
    Given I am on the "Welcome" "page activity" page logged in as "trainer1"
    When I press "Suggest mode"
    And I select "comes from the course folder" in the activity content
    And I press "Suggest a change"
    And the field "Your version" matches value "comes from the course folder"
    And I set the field "Your version" to "comes from the course files"
    And I press "Save"
    Then "Suggestion 1 (Open): folder → files" "button" should exist
    And I log out
    And I am logged in as "reviewer1"
    And I visit "/local/coursecode/changes.php"
    And I should see "files" in the "[data-change-context] ins" "css_element"
    And I click on "Review" "link"
    And I press "Accept"
    And I should see "Accepted"
    And the change request branch in the local content repository contains "<p>This page comes from the course files.</p>"

  Scenario: A participant has no suggest mode
    Given I am on the "Welcome" "page activity" page logged in as "student1"
    Then "Suggest mode" "button" should not exist
