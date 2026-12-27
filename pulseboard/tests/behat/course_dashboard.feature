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
