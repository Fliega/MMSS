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

  @javascript
  Scenario: A teacher corrects a blueprint and writes it into the course
    Given "teacher1" has prepared the blueprint "Why p<0.05 is not enough" in the course "C1"
    And I am on the "Statistics A" "course" page logged in as "teacher1"
    And I navigate to "CourseForge" in current page administration
    And I click on "Why p<0.05 is not enough" "link"
    And I set the field "Section title" to "Averages & spread"
    And I click on "//button[@data-lcf-tab='questions']" "xpath_element"
    And I set the field with xpath "//input[@value='mu']" to "p<0.05"
    When I press "Save changes"
    Then I should see "Greek letter" in the "//div[@data-lcf-pane='questions']" "xpath_element"
    And I reload the page
    And the field "Section title" matches value "Averages & spread"
    And I click on "//button[@data-lcf-tab='questions']" "xpath_element"
    And "//input[@value='p<0.05']" "xpath_element" should be visible
    And I press "Forge live course and question bank"
    And I click on "Forge live course and question bank" "button" in the ".modal-footer" "css_element"
    And I should see "Forged"
    And I am on "Statistics A" course homepage
    And I should see "Averages & spread"
    And I should see "Lab report 1"

  @javascript
  Scenario: The login ends while a blueprint is edited
    Given "teacher1" has prepared the blueprint "Small samples" in the course "C1"
    And I am on the "Statistics A" "course" page logged in as "teacher1"
    And I navigate to "CourseForge" in current page administration
    And I click on "Small samples" "link"
    And I set the field "Section title" to "An evening of work"
    When the login of "teacher1" ends while CourseForge is open
    And I press "Save changes"
    Then I should see "You are no longer logged in"
    And I click on "Close" "button" in the "Error" "dialogue"
    And the field "Section title" matches value "An evening of work"
    And "teacher1" logs in again in another tab beside CourseForge
    And I press "Save changes"
    And I should see "Changes saved."
    And I reload the page
    And the field "Section title" matches value "An evening of work"

  @javascript
  Scenario: Somebody who may only prepare saves a blueprint but cannot forge it
    Given the following "roles" exist:
      | name   | shortname | context_course |
      | Helper | helper    | 1              |
    And the following "role capability" exists:
      | role                    | helper |
      | local/courseforge:use   | allow  |
      | moodle/course:view      | allow  |
    And the following "users" exist:
      | username | firstname | lastname |
      | helper1  | Hanna     | Brunner  |
    And the following "course enrolments" exist:
      | user    | course | role   |
      | helper1 | C1     | helper |
    And "teacher1" has prepared the blueprint "Small samples" in the course "C1"
    And I am on the "Statistics A" "course" page logged in as "helper1"
    And I navigate to "CourseForge" in current page administration
    And I click on "Small samples" "link"
    And I set the field "Section title" to "Corrected by Hanna"
    And "Forge live course and question bank" "button" should not exist
    When I press "Save changes"
    Then I should see "Changes saved."
    And I reload the page
    And the field "Section title" matches value "Corrected by Hanna"
