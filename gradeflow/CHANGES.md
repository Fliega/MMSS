<!--
  local_gradeflow change log.
  @copyright 2026 Fliega {@link http://fliega.com}
  @author    Fliega
  @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->
# GradeFlow change log

## 1.2.1 (2027-01-01)

- The package contains the text of the GNU General Public License in the file `LICENSE`. It was only in the repository before.
- The links in `README.md` to the pages on help, security and upgrading also work in an installed copy.

## 1.2.0 (2027-01-01)

- In a team assignment, one grade can be saved for the whole team. The page lists the members beside the button, and the choice "Whole
  team" or "Only this person". It starts with the whole team, unless a member has another grade or feedback, or a grade that is locked.
- A different grade or feedback of a member is replaced only after a question that shows names and grades. Either all members get the new
  grade or nobody does.
- The calibration report counts a grade that a grader gave to several members of a team once, not once for each member.
- With a rubric and "Reopened: automatically until pass", the event for PulseBoard had no grade when saving opened the next attempt.
- When two requests failed at the same moment because the login had ended, one of them still reported an ended login after somebody
  had logged in again.

## 1.1.1 (2027-01-01)

- An ended login or a server that does not answer no longer opens the login page or blocks the page. A message says what happened, and grade,
  feedback and note stay.
- What is typed while a grade is being saved is kept, and the next student opens only when everything is saved.
- A note that was typed but not added comes back like the feedback.
- Keys held down and double clicks act once. Enter in the field of a note or snippet adds it, instead of saving the grade.
- Saving again after a lost answer no longer reports that somebody else has changed the grade.
- Feedback is shown for editing without text filters. They were saved into the feedback before.
- A tutor with two groups can save, also after the group was changed in another tab.
- An older answer no longer replaces the result of a newer search in the comment bank.

## 1.1.0 (2026-12-27)

First stable version. The code is the same as in 1.0.3.

- All browser tests also run in Firefox now.

## 1.0.3 (2026-12-26)

- Two graders of the same student no longer overwrite each other without notice. The second one sees who changed the grade, and can save again to replace it.
- When Moodle refuses a grade because it is locked, overridden in the gradebook or already released, the page says so. It used to report the grade as saved.
- An emptied grade field removes the grade. The old grade used to stay.
- Moving on to the next student while a grade was being saved could delete the draft of that student and mark the wrong person as graded. An AI draft could end up in the feedback of the next student. Both are fixed, and quick steps with J and K always end at the right student.
- The workspace shows the work of a team for all its members. It used to be empty. Members who did not hand in themselves count as submitted as well, in the list and in the progress on the overview, so "All submitted work is graded" no longer appears too early.
- Assignments with a scale and no rubric, with a marking guide or with several markers show a link to the standard grading page, because GradeFlow cannot save their grades.
- Unsaved work was lost when a grader had to log in again: from Moodle 5.3 on, the storage it was kept in is emptied at every
  login. A second copy in the browser now brings it back.
- A participant whose name looks like markup, such as `<b>Ann</b>`, no longer blocks the grading page. It ended with "Invalid response value detected" for all participants.
- On Moodle 4.5, secondary texts are dark enough to read, and select boxes, distances and font sizes look like on newer versions.
- Unsaved work belongs to one grader. Before Moodle 5.3, the next grader at the same computer got the unsaved feedback of the
  first one. Drafts from before this update do not say who wrote them, so they are deleted when the workspace opens: save
  open work before updating.
- The marked rows of the calibration report are readable in dark mode.
- The progress on the overview counts only people who are enrolled at the moment.
- The state of a submission is readable next to long names in the list.
- Feedback drafts end after 5 minutes when the AI server does not answer, do not block other pages, and leave out the name of the student only where it is a word of its own.
- A course reset that deletes the submissions deletes the notes on them as well.
- When a whole course is deleted, the notes on the submissions of its assignments are deleted as well. They used to stay in the
  database. The update removes those that earlier versions left behind; notes of existing assignments are not touched.
- A deletion request of one grader deleted the snippets that this person had shared with the course or the whole site. Now they
  stay without an author, as after the deletion of the account. Personal snippets are deleted.

## 1.0.2 (2026-12-25)

- Saving a grade keeps the remarks in a rubric and the formatting of existing feedback.
- When feedback comments are switched off in the assignment, a message says that the text cannot be saved.
- Reopened attempts are listed and graded with their latest attempt.
- The progress figures of assignments with separate groups cover only the learners the grader may see.
- Notes, snippets and drafts keep text such as "p<0.05". Names with special characters are shown as text everywhere.

## 1.0.1 (2026-12-23)

Security and privacy release. In assignments with separate groups, graders who belong to no group and may not access all groups no longer get a student list. Notes can be deleted only for students on the grader's own list. Site-wide snippets can be published only by site administrators, as the setting says. Events in assignments with blind marking are anonymous until the identities are revealed. Links to the other suite plugins appear only for users who may open them. The privacy provider covers tables kept from an earlier build.

## 1.0.0 (2026-12-14)

First release, for Moodle 4.5 LTS to 5.3. All milestones of the plan are included; see [ROADMAP.md](../ROADMAP.md) for the list and the differences from the specification.
