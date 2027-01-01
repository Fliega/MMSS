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

  @javascript
  Scenario: The login ends while a teacher writes feedback
    Given I am on the "Statistics A" "course" page logged in as "teacher1"
    And I navigate to "GradeFlow" in current page administration
    And I click on "Report 1" "link" in the "region-main" "region"
    And I should see "Report of Ann"
    And I set the field "Grade out of 100" to "64"
    And I set the field "lgf-feedback" to "Half an hour of work, p<0.05"
    When the login of "teacher1" ends while GradeFlow is open
    And I press "Save and next"
    Then I should see "You are no longer logged in"
    And I click on "Close" "button" in the "Error" "dialogue"
    And I should see "Report of Ann"
    And the field "lgf-feedback" matches value "Half an hour of work, p<0.05"
    And "teacher1" logs in again in another tab beside GradeFlow
    And I press "Save and next"
    And I should see "Report of Ben"
    And I reload the page
    And I should see "1 of 2 graded"
    And I press "Previous student"
    And the field "lgf-feedback" matches value "Half an hour of work, p<0.05"

  @javascript
  Scenario: A tutor of two groups reaches both, and nobody else
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | tutor1   | Timo      | Huber    | tutor1@example.com   |
      | student3 | Cleo      | Clark    | student3@example.com |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | tutor1   | C1     | teacher |
      | student3 | C1     | student |
    And the following "groups" exist:
      | name    | course | idnumber |
      | Monday  | C1     | G1       |
      | Tuesday | C1     | G2       |
      | Friday  | C1     | G3       |
    And the following "group members" exist:
      | user     | group |
      | student1 | G1    |
      | student2 | G2    |
      | student3 | G3    |
      | tutor1   | G1    |
      | tutor1   | G2    |
    And the following "activities" exist:
      | activity | course | name     | idnumber | assignsubmission_onlinetext_enabled | groupmode | submissiondrafts |
      | assign   | C1     | Report 2 | report2  | 1                                   | 1         | 0                |
    And the following "mod_assign > submissions" exist:
      | assign  | user     | onlinetext            |
      | report2 | student1 | Second report of Ann  |
      | report2 | student2 | Second report of Ben  |
      | report2 | student3 | Second report of Cleo |
    When I am on the "Statistics A" "course" page logged in as "tutor1"
    And I navigate to "GradeFlow" in current page administration
    And I click on "Report 2" "link" in the "region-main" "region"
    Then I should see "Second report of Ann"
    And I should not see "Ben Brown"
    And I select "Tuesday" from the "Separate groups" singleselect
    And I should see "Second report of Ben"
    And I should not see "Ann Adams"
    And I should not see "Cleo Clark"

  @javascript
  Scenario: Snippets and notes stay, and the student reads only the feedback
    Given I am on the "Statistics A" "course" page logged in as "teacher1"
    And I navigate to "GradeFlow" in current page administration
    And I click on "Report 1" "link" in the "region-main" "region"
    And I should see "Report of Ann"
    When I click on "Comment bank" "text"
    And I set the field "lgf-newsnippet" to "Explain why n<30 matters."
    And I click on "[data-action='lgf-addsnippet']" "css_element"
    And I click on "Explain why n<30 matters." "button"
    Then the field "lgf-feedback" matches value "Explain why n<30 matters."
    And I set the field "lgf-notetext" to "Ask Ann about the sample"
    And I click on "[data-action='lgf-addnote']" "css_element"
    And I should see "Ask Ann about the sample"
    And I set the field "Grade out of 100" to "58"
    And I press "Save and next"
    And I should see "Report of Ben"
    And I press "Previous student"
    And I should see "Ask Ann about the sample"
    And I log out
    And I am on the "Report 1" "assign activity" page logged in as "student1"
    And I should see "58.00"
    And I should see "Explain why n<30 matters."
    And I should not see "Ask Ann about the sample"

  @javascript
  Scenario: Blind marking shows a tutor numbers instead of names
    Given the following "users" exist:
      | username | firstname | lastname | email              |
      | tutor1   | Timo      | Huber    | tutor1@example.com |
    And the following "course enrolments" exist:
      | user   | course | role    |
      | tutor1 | C1     | teacher |
    And the following "activities" exist:
      | activity | course | name     | idnumber | assignsubmission_onlinetext_enabled | blindmarking | submissiondrafts |
      | assign   | C1     | Report 2 | report2  | 1                                   | 1            | 0                |
    And the following "mod_assign > submissions" exist:
      | assign  | user     | onlinetext      |
      | report2 | student1 | Anonymous words |
    When I am on the "Statistics A" "course" page logged in as "tutor1"
    And I navigate to "GradeFlow" in current page administration
    And I click on "Report 2" "link" in the "region-main" "region"
    Then I should see "Anonymous words"
    And I should see "Participant"
    And I should not see "Ann Adams"
    And I should not see "Ben Brown"

  @javascript
  Scenario: The report of a team is graded once for all its members
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student3 | Cleo      | Clark    | student3@example.com |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student3 | C1     | student |
    And the following "groups" exist:
      | name  | course | idnumber |
      | Lab 1 | C1     | G1       |
      | Lab 2 | C1     | G2       |
    And the following "group members" exist:
      | user     | group |
      | student1 | G1    |
      | student2 | G1    |
      | student3 | G2    |
    And the following "activities" exist:
      | activity | course | name     | idnumber | assignsubmission_onlinetext_enabled | assignfeedback_comments_enabled | teamsubmission | submissiondrafts |
      | assign   | C1     | Report 2 | report2  | 1                                   | 1                               | 1              | 0                |
    And the following "mod_assign > submissions" exist:
      | assign  | user     | onlinetext      |
      | report2 | student1 | Report of Lab 1 |
      | report2 | student3 | Report of Lab 2 |
    When I am on the "Statistics A" "course" page logged in as "teacher1"
    And I navigate to "GradeFlow" in current page administration
    And I click on "Report 2" "link" in the "region-main" "region"
    And I should see "Report of Lab 1"
    Then I should see "Ben Brown" in the "Team: Lab 1" "fieldset"
    And I should not see "Cleo Clark" in the "Team: Lab 1" "fieldset"
    And the field "Whole team (2)" matches value "1"
    And I set the field "Grade out of 100" to "68"
    And I set the field "lgf-feedback" to "Good, but n<30."
    And I press "Save and next"
    And I should see "Report of Lab 2"
    And I should see "2 of 3 graded"
    # One member gets another grade. From then on nothing is replaced without a question.
    And I click on "Ben Brown" "button"
    And I should see "Ben Brown" in the "#lgf-subhead" "css_element"
    And I set the field "Only this person" to "1"
    And I set the field "Grade out of 100" to "80"
    And I press "Save and next"
    And I should see "Report of Lab 2"
    And I click on "Ann Adams" "button"
    And I should see "Another grade or feedback: Ben Brown (80.00)"
    And the field "Only this person" matches value "1"
    And I set the field "Whole team (2)" to "1"
    And I set the field "Grade out of 100" to "75"
    And I press "Save and next"
    And I should see "Ben Brown: 80.00" in the "Replace the other grades?" "dialogue"
    And I click on "Cancel" "button" in the "Replace the other grades?" "dialogue"
    And I should see "Not saved"
    And I press "Save and next"
    And I click on "Replace and save" "button" in the "Replace the other grades?" "dialogue"
    And I should see "Report of Lab 2"
    And I log out
    And I am on the "Report 2" "assign activity" page logged in as "student2"
    And I should see "75.00"
    And I should see "Good, but n<30."

  @javascript @accessibility
  Scenario: A tutor who sees only a part of a team can grade nobody else
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | tutor1   | Timo      | Huber    | tutor1@example.com   |
    And the following "course enrolments" exist:
      | user   | course | role    |
      | tutor1 | C1     | teacher |
    And the following "groups" exist:
      | name   | course | idnumber |
      | Lab 1  | C1     | G1       |
      | Monday | C1     | G2       |
    And the following "group members" exist:
      | user     | group |
      | student1 | G1    |
      | student2 | G1    |
      | student1 | G2    |
      | tutor1   | G2    |
    And the following "groupings" exist:
      | name | course | idnumber |
      | Labs | C1     | GG1      |
    And the following "grouping groups" exist:
      | grouping | group |
      | GG1      | G1    |
    And the following "activities" exist:
      | activity | course | name     | idnumber | assignsubmission_onlinetext_enabled | teamsubmission | teamsubmissiongroupingid | groupmode | submissiondrafts |
      | assign   | C1     | Report 2 | report2  | 1                                   | 1              | GG1                      | 1         | 0                |
    And the following "mod_assign > submissions" exist:
      | assign  | user     | onlinetext      |
      | report2 | student1 | Report of Lab 1 |
    When I am on the "Statistics A" "course" page logged in as "tutor1"
    And I navigate to "GradeFlow" in current page administration
    And I click on "Report 2" "link" in the "region-main" "region"
    Then I should see "Report of Lab 1"
    And the "Whole team (2)" "field" should be disabled
    And I should see "Members you may not see or grade: 1."
    And I should not see "Ben Brown"
    And the page should meet accessibility standards

  Scenario: Students do not find GradeFlow in their course
    When I am on the "Statistics A" "course" page logged in as "student1"
    Then I should not see "GradeFlow"
