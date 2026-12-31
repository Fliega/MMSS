@local @local_pulseboard
Feature: Course dashboard of PulseBoard
  In order to talk to students who fall behind
  As a teacher
  I need a dashboard with the students at risk

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Petra     | Keller   | teacher1@example.com |
      | student1 | Ann       | Adams    | student1@example.com |
    And the following "courses" exist:
      | fullname     | shortname | startdate       |
      | Statistics A | C1        | ##60 days ago## |
    And the following "course enrolments" exist:
      | user     | course | role           | timestart       |
      | teacher1 | C1     | editingteacher | ##60 days ago## |
      | student1 | C1     | student        | ##60 days ago## |

  @javascript
  Scenario: A teacher writes to a student who never opened the course
    Given I am on the "Statistics A" "course" page logged in as "teacher1"
    And I run the scheduled task "\local_pulseboard\task\aggregate_logs_task"
    And I run the scheduled task "\local_pulseboard\task\compute_task"
    And I am on the "Statistics A" "course" page
    When I navigate to "PulseBoard" in current page administration
    Then I should see "Watchlist"
    And I should see "Ann Adams"
    And I click on "input[name='lpb-student']" "css_element"
    And I press "Send nudge"
    And I should see "Sent: 1. Skipped: 0."

  Scenario: Students do not find PulseBoard in their course
    When I am on the "Statistics A" "course" page logged in as "student1"
    Then I should not see "PulseBoard"

  @javascript
  Scenario: The login ends before a message is sent
    Given I am on the "Statistics A" "course" page logged in as "teacher1"
    And I run the scheduled task "\local_pulseboard\task\aggregate_logs_task"
    And I run the scheduled task "\local_pulseboard\task\compute_task"
    And I am on the "Statistics A" "course" page
    And I navigate to "PulseBoard" in current page administration
    And I click on "input[name='lpb-student']" "css_element"
    And I set the field "Message to the selected students" to "Hello Ann, shall we talk about chapter four?"
    When the login of "teacher1" ends while PulseBoard is open
    And I press "Send nudge"
    Then I should see "You are no longer logged in"
    And I click on "Close" "button" in the "Error" "dialogue"
    And the field "Message to the selected students" matches value "Hello Ann, shall we talk about chapter four?"
    And "teacher1" logs in again in another tab beside PulseBoard
    And I press "Send nudge"
    And I should see "Sent: 1. Skipped: 0."

  Scenario: A tutor who only shares a group for messages with a student does not find the student
    Given the following "users" exist:
      | username | firstname | lastname |
      | tutor1   | Tom       | Tanner   |
      | student2 | Ben       | Brown    |
    And the following "course enrolments" exist:
      | user     | course | role    | timestart       |
      | tutor1   | C1     | teacher | ##60 days ago## |
      | student2 | C1     | student | ##60 days ago## |
    And the following "groups" exist:
      | name       | course | idnumber | participation |
      | Tutorial 1 | C1     | G1       | 1             |
      | Chat       | C1     | G2       | 0             |
    And the following "group members" exist:
      | user     | group |
      | tutor1   | G1    |
      | student1 | G1    |
      | tutor1   | G2    |
      | student2 | G2    |
    And I am on the "Statistics A" "course editing" page logged in as "teacher1"
    And I expand all fieldsets
    And I set the field "Group mode" to "Separate groups"
    And I press "Save and display"
    And I log out
    And I run the scheduled task "\local_pulseboard\task\aggregate_logs_task"
    And I run the scheduled task "\local_pulseboard\task\compute_task"
    When I am on the "Statistics A" "course" page logged in as "tutor1"
    And I navigate to "PulseBoard" in current page administration
    Then I should see "Ann Adams"
    And I should not see "Ben Brown"

  @javascript
  Scenario: A teacher chooses a weekly digest
    Given I am on the "Statistics A" "course" page logged in as "teacher1"
    And I navigate to "PulseBoard" in current page administration
    When I set the field "Digest" to "Weekly"
    Then I should see "Digest saved."
    And I reload the page
    And the field "Digest" matches value "Weekly"
