@local @local_courseforge
Feature: Blueprints in CourseForge
  In order to prepare a course from teaching material
  As a teacher
  I need a list of blueprints that only teachers can open

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Petra     | Keller   | teacher1@example.com |
      | student1 | Ann       | Adams    | student1@example.com |
    And the following "courses" exist:
      | fullname     | shortname |
      | Statistics A | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |

  @javascript
  Scenario: A teacher creates a blueprint without an AI provider
    Given I am on the "Statistics A" "course" page logged in as "teacher1"
    When I navigate to "CourseForge" in current page administration
    And I set the field "Title" to "Small samples"
    And I set the field "Instructions" to "Explain why n<30 needs care."
    And I press "Create blueprint"
    Then I should see "Small samples"
    And I am on "Statistics A" course homepage
    And I navigate to "CourseForge" in current page administration
    And I should see "Small samples"
    And I should see "Draft"

  Scenario: Students do not find CourseForge in their course
    When I am on the "Statistics A" "course" page logged in as "student1"
    Then I should not see "CourseForge"
