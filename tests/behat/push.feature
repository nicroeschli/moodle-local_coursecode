@local @local_coursecode
Feature: Course as code
  In order to keep course content in Git
  As a course author
  I need a course folder to become a Moodle course that participants can use

  Scenario: A pushed course folder is a course with its sections and pages
    Given the local_coursecode folder "demo" is pushed
    And the following "users" exist:
      | username | firstname | lastname |
      | student1 | Student   | One      |
    And the following "course enrolments" exist:
      | user     | course  | role    |
      | student1 | CC-DEMO | student |
    When I am on the "CC-DEMO" "Course" page logged in as "student1"
    Then I should see "Introduction"
    And I should see "What this course is about."
    And I click on "Welcome" "link" in the "region-main" "region"
    And I should see "This page comes from the course folder."
