@local @local_gradeflow
Feature: Grading in the GradeFlow workspace
  In order to grade many submissions in a row
  As a teacher
  I need every grade to be saved for the right student

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Petra     | Keller   | teacher1@example.com |
      | student1 | Ann       | Adams    | student1@example.com |
      | student2 | Ben       | Brown    | student2@example.com |
    And the following "courses" exist:
      | fullname     | shortname |
      | Statistics A | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
    And the following "activities" exist:
      | activity | course | name     | idnumber | assignsubmission_onlinetext_enabled | assignfeedback_comments_enabled | submissiondrafts |
      | assign   | C1     | Report 1 | report1  | 1                                   | 1                               | 0                |
    And the following "mod_assign > submissions" exist:
      | assign  | user     | onlinetext           |
      | report1 | student1 | Report of Ann, n<30  |
      | report1 | student2 | Report of Ben, n>=30 |

  @javascript
  Scenario: A teacher grades one student after the other
    Given I am on the "Statistics A" "course" page logged in as "teacher1"
    When I navigate to "GradeFlow" in current page administration
    And I click on "Report 1" "link" in the "region-main" "region"
    Then I should see "Report of Ann"
    And I set the field "Grade out of 100" to "71.5"
    And I set the field "lgf-feedback" to "Good, but p<0.05 is not explained."
    And I press "Save and next"
    And I should see "Report of Ben"
    And the field "Grade out of 100" matches value ""
    And I press "Previous student"
    And I should see "Report of Ann"
    And the field "Grade out of 100" matches value "71.5"
    And the field "lgf-feedback" matches value "Good, but p<0.05 is not explained."

  @javascript
  Scenario: A grade above the maximum is refused
    Given I am on the "Statistics A" "course" page logged in as "teacher1"
    And I navigate to "GradeFlow" in current page administration
    And I click on "Report 1" "link" in the "region-main" "region"
    And I should see "Report of Ann"
    When I set the field "Grade out of 100" to "120"
    And I press "Save and next"
    Then I should see "Enter a grade between 0 and 100"
    And I should see "Report of Ann"

  @javascript
  Scenario: Unsaved feedback is still there after a new login
    Given I am on the "Statistics A" "course" page logged in as "teacher1"
    And I navigate to "GradeFlow" in current page administration
    And I click on "Report 1" "link" in the "region-main" "region"
    And I should see "Report of Ann"
    And I set the field "lgf-feedback" to "Half written"
    When I log out
    And I am on the "Statistics A" "course" page logged in as "teacher1"
    And I navigate to "GradeFlow" in current page administration
    And I click on "Report 1" "link" in the "region-main" "region"
    Then I should see "Report of Ann"
    And the field "lgf-feedback" matches value "Half written"

  @javascript
  Scenario: The next grader at the same computer does not get the draft of the first one
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher2 | Rolf      | Frei     | teacher2@example.com |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher2 | C1     | editingteacher |
    And I am on the "Statistics A" "course" page logged in as "teacher1"
    And I navigate to "GradeFlow" in current page administration
    And I click on "Report 1" "link" in the "region-main" "region"
    And I should see "Report of Ann"
    And I set the field "lgf-feedback" to "Half written by Petra"
    # Newer versions of Moodle empty the storage at a login, older ones do not.
    When "teacher2" logs in and the browser keeps the drafts of GradeFlow
    And I am on "Statistics A" course homepage
    And I navigate to "GradeFlow" in current page administration
    And I click on "Report 1" "link" in the "region-main" "region"
    And I should see "Report of Ann"
    Then the field "lgf-feedback" matches value ""
    And "teacher1" logs in and the browser keeps the drafts of GradeFlow
    And I am on "Statistics A" course homepage
    And I navigate to "GradeFlow" in current page administration
    And I click on "Report 1" "link" in the "region-main" "region"
    And I should see "Report of Ann"
    And the field "lgf-feedback" matches value "Half written by Petra"

  Scenario: Students do not find GradeFlow in their course
    When I am on the "Statistics A" "course" page logged in as "student1"
    Then I should not see "GradeFlow"
