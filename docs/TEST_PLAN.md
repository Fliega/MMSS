# Test plan of the suite

Tester: ______  Date: ______  Versions: ______  Browser: ______  Site: ______

One part for each plugin: CourseForge (TP-1xx), GradeFlow (TP-2xx), PulseBoard (TP-3xx), and all three together (TP-4xx). Tick
the boxes in your own copy. "Auto" names the automatic test that covers the case as well.

## Setup

- Moodle 4.5 to 5.3, PHP 8.1 or later, PostgreSQL or MariaDB. Debugging level DEVELOPER, as the scripts below need it.
- For CourseForge and the feedback drafts: a text provider in *Site administration > AI*. A local model is enough, for example
  Ollama with `qwen2.5:7b` through the OpenAI API provider. Turn on the action *Generate text*.
- Teachers accept the AI policy when Moodle asks for it.
- Allow the background tasks: run `php admin/cli/cron.php`, or the single tasks named in the cases. From Moodle 5.1 on, the paths
  start with `public/admin`.

Two scripts create the courses. Run them from the Moodle root, in `public` from Moodle 5.1 on:

```bash
php local/gradeflow/tests/fixtures/seed_grading.php --password=<password for the new users>
php local/pulseboard/tests/fixtures/seed_activity.php --password=<password for the new users>
```

Both print the names of the users and the addresses of the pages. Each run creates a new course, and the names end with the time
of the run. CourseForge is tested in the course of the second script.

## Test data

| What | Name | For |
|---|---|---|
| Course 1 | "Statistics A & B ...", 240 students in separate groups | GradeFlow |
| Graders | `teacher...`, `second...`, `tutor...` (one group of 40), `nogroup...` (no group) | roles, two graders |
| Assignments | rubric, blind marking, marking workflow, team, scale, no submission; 220 submissions with PDF files and texts | grading |
| Rubric | "Uses the right test" 6, "Explains p<0.05" 8, "Language & form" 6 points | signs, calibration |
| Course 2 | "Biostatistics A & B ...", 300 students in groups of 50, 58,800 log entries of four weeks | PulseBoard, CourseForge |
| Teachers | `pbteacher...`, `pbsecond...`, `pbtutor...` (Lab 1), `pbnogroup...` | roles, nudges |
| Students | `p1x...` to `p300x...`, some never in the course, some silent for weeks | watchlist |
| Text for CourseForge | a text file of a page: "A sample with n<30 is small. A result with p<0.05 is called significant. ..." | blueprints |

For the outages, a small server that accepts a connection and never answers is needed, for example `nc -lk 8903`. Enter its address
in the provider.

## Automatic tests

| What | Command, from the Moodle root | Passed when |
|---|---|---|
| Unit tests | `vendor/bin/phpunit --testsuite local_courseforge_testsuite`, also `local_gradeflow_testsuite`, `local_pulseboard_testsuite` | no failure, nothing skipped |
| One test | `vendor/bin/phpunit --filter test_two_graders local/gradeflow/tests/grading_service_test.php` | OK |
| Browser tests | `php admin/tool/behat/cli/run.php --tags=@local_gradeflow`, also the other two | all scenarios passed |
| JavaScript | `node --test '*/tests/js/*.test.mjs'` in the root of the repository, Node 22.15 or newer | no failure |
| Code | `moodle-plugin-ci phpcs --max-warnings 0`, also `phplint`, `phpmd`, `phpdoc`, `validate`, `savepoints`, `mustache`, `grunt` | no error, no warning |

The tests use neither a network nor a model.

## Short round

- [ ] TP-101 As `pbteacher`, *More > CourseForge*, new blueprint "Small samples" with the text file, two sections, three questions.
  The studio opens with an estimate of the cost.
- [ ] TP-102 *Generate*. After one to three minutes the canvas shows sections, activities, questions and rubrics.
- [ ] TP-103 Change a title, move a section down, reload: both are kept.
- [ ] TP-104 *Forge*. The course has the new sections, and the question bank the questions.
- [ ] TP-201 As `teacher`, *More > GradeFlow* lists six assignments with 220 submissions for the first one.
- [ ] TP-202 Open the assignment with the rubric, select levels with `1` to `3`, save with Ctrl+Enter. The next student opens.
- [ ] TP-203 Press `K`: levels and feedback are there. The standard grader shows the same grade.
- [ ] TP-204 As `tutor`, only 40 students are listed. As `nogroup`, none.
- [ ] TP-301 Run the tasks *aggregate activity logs* and *compute mastery*. As `pbteacher`, *More > PulseBoard* shows 300 students.
- [ ] TP-302 The watchlist names the factors of each student. Nobody appears because of the hidden or the extended work.
- [ ] TP-303 Select a student, *Send nudge*: "Sent: 1. Skipped: 0." A second attempt is skipped.
- [ ] TP-304 As `pbtutor`, the dashboard shows the 50 students of Lab 1. As `pbnogroup`, none.
- [ ] TP-401 As a student, none of the three appears in the course, and their addresses are refused.

## CourseForge

### Teacher

- [ ] TP-110 Instructions "Explain why n<30 needs care & what p<0.05 means". The text is complete on the page and in what the
  provider receives.
- [ ] TP-111 PDF, DOCX, PPTX, ODT and a text file as source: *Source mapping* shows readable text, words are not glued together,
  and nothing is missing after "PLANET". Auto: `document_parser_test`.
- [ ] TP-112 An answer with one unknown type of activity: the rest is on the canvas, and the message names the part that was left out.
  Auto: `schema_validator_test`.
- [ ] TP-113 An answer with a line break inside a text or a comma too many is read. Auto: `schema_validator_test`.
- [ ] TP-114 An answer with `<script>` and `<img src=x onerror=...>`: nothing runs, neither on the canvas nor in the course.
- [ ] TP-115 Change a title and choose *Regenerate* for a question of the same section at once: the title is kept.
- [ ] TP-116 While an item is generated again, delete it in a second window. The answer replaces no other item.
- [ ] TP-117 *Download Moodle XML*, import the file in another course: the same questions with their tags.
- [ ] TP-118 More items than *Forge in the background from* (setting): the page says "Forging", and changes by itself after the ad
  hoc task. A notification arrives.
- [ ] TP-119 Forge twice from two windows: the content is there once. Auto: `mutex_test`.
- [ ] TP-143 Mapping of a question to its page: the passage starts with a whole word. *Automatic: test_excerpt*

### Manager and refused access

- [ ] TP-125 *AI governance console*: change the allowance of teachers to 12.25, then to "7.5 CHF". The second entry changes nothing.
  Auto: `test_quota_manager`.
- [ ] TP-126 *Verify integrity* says the ledger is intact. Change `costamount` of one row in the database: the row is named.
- [ ] TP-127 *Export CSV* opens in a spreadsheet, with one line per call.
- [ ] TP-128 As a manager without the right to change the site, no link leads to a refused page.
- [ ] TP-129 *Prompt library*: add a template with the guidance "Use samples of n<30 and explain p<0.05", edit it, use it, delete it.
  Auto: `test_template_guidance`.
- [ ] TP-130 As a student, a tutor and a teacher of another course, call the five web services of the README with the number of a
  blueprint: refused every time. Auto: `forge_access_test`.
- [ ] TP-131 Allowance 0 for the role: *Generate* is refused with a reason.
- [ ] TP-144 Mark the only provider as on-premise and generate a blueprint: the ledger shows the tokens and a cost of 0. *Automatic: test_local_models_cost_nothing*
- [ ] TP-146 `pbteacher` and `pbsecond` open the same blueprint. Both change a title and save: the second one is told that somebody has
  changed it, and keeps the text on the page. Auto: `test_two_people_at_once`.
- [ ] TP-147 *Generate* everything again, and save a change as `pbsecond` meanwhile: the change is not replaced. Auto:
  `test_work_during_generation`.
- [ ] TP-148 A role that may prepare blueprints but not write them into the course: *Save* is there, *Forge* is not. Auto:
  `blueprint.feature`.
- [ ] TP-149 Short answer question with the accepted answer "p<0.05": forge it, take the quiz and type exactly this: right. Auto:
  `test_comparisons_survive`.
- [ ] TP-150 Two levels of a criterion with 3 points: saving asks for different points and names the criterion. Auto:
  `test_levels_with_the_same_points`.
- [ ] TP-151 Forge into the queue, switch CourseForge off, run cron: nothing is written, and the person who started it gets a message.
  Auto: `test_switched_off_before_the_task`.
- [ ] TP-152 Use up the allowance, then change the time zone of the profile to Auckland: still refused. Auto:
  `test_allowance_and_time_zones`.
- [ ] TP-153 A person who has never accepted the AI policy presses *Generate* and accepts: the work starts without a second click. Auto:
  `studio.test.mjs`.

### Outages

- [ ] TP-135 Provider stopped, answering 503, with an empty answer, or with plain text: one readable message each, the blueprint stays
  as it was. Auto: `test_server_down`.
- [ ] TP-136 Provider never answers: another page of the course opens within two seconds. After ten minutes the studio shows a message.
- [ ] TP-137 Change a title, log out in a second window, then move a section: a message says that you are logged out, and the title is
  still there. Log in again in the second window and save: both changes are kept. Auto: `blueprint.feature`.
- [ ] TP-145 Turn the network off and save: a message, nothing on the page is lost, and saving works again afterwards. Auto:
  `studio.test.mjs`.

### Data

- [ ] TP-140 Look at the request in the log of the model: names of participants, e-mail addresses and phone numbers are replaced. A
  name of somebody outside the course stays, see "Security and privacy" of the README. Auto: `pii_redactor_test`.
- [ ] TP-141 Export and delete the data of a teacher. The ledger is still intact afterwards. Auto: `privacy_provider_test`.

### Layout

- [ ] TP-142 Open the studio of a course at 390 pixels, light and dark. The page does not scroll sideways, and long names below
  *Accepted file types* go on in the next line.

## GradeFlow

### Teacher

- [ ] TP-210 Feedback "Good, but p<0.05 is not explained": complete in the workspace, in the standard grader and for the student.
  Auto: `grading.feature`.
- [ ] TP-211 Save and press `J` three times quickly. The grade belongs to the student who was open, and the page ends at the third.
- [ ] TP-212 Grade without a rubric: 19,5 and 19.5 are the same, 21 of 20 is refused with a message, an empty field removes the grade.
  Auto: `test_clear_grade`.
- [ ] TP-213 Type feedback, close the window without saving, open the student again: the text is back.
- [ ] TP-214 *Draft feedback*, and go to the next student before the answer arrives. The next student gets no text.
- [ ] TP-215 A student with the name "Mark": the draft keeps the word "marking". Auto: `test_prompt_keeps_other_words`.
- [ ] TP-216 Snippet "Check n<30 & <script>alert(1)</script>" for the course: shown as text, `second` sees it as well.
- [ ] TP-217 Note on page 2 of a PDF file: only graders see it.
- [ ] TP-218 Calibration after two graders worked on the same assignment: means as in your own calculation, large gaps have the label
  "Discuss", also readable in dark mode.
- [ ] TP-219 Give a student the first name `<b>Ann</b>`: the list and the page show the name with its signs, not in bold, and the message
  after saving as well. Auto: `test_name_with_markup`.

### Two graders, locked grades

- [ ] TP-220 `teacher` and `second` open the same student. Both save. The second one gets "Not saved" with the name of the first, and
  the first grade is still stored. Saving again replaces it. Auto: `test_two_graders`.
- [ ] TP-221 Lock or override the grade in the gradebook, then save: the page says that it was not saved. Auto: `test_locked_grade`.
- [ ] TP-222 Marking workflow, state *Released*, Moodle 5.2 or later: the same. Older versions let graders change released grades.
- [ ] TP-223 Scale without a rubric, marking guide, several markers: a hint with a link to the standard page instead of a grade
  field. Auto: `test_unsupported_methods`.
- [ ] TP-224 Give the assignment with the scale a rubric. The most points give "Pass with distinction", the fewest "Not yet", the
  same in the workspace, in the standard grader and in the gradebook. Auto: `test_rubric_with_scale`.
- [ ] TP-225 `second` has a student open. `teacher` gives 15, then empties the grade and leaves the feedback. `second` saves: the
  message says that the grade is "-", not 0.00. Auto: `test_two_graders_and_no_grade`.

### Groups, teams, blind marking

- [ ] TP-230 Team assignment: every member shows the submission of the team. Auto: `test_team_submission`.
- [ ] TP-234 Team assignment with *Require students to click the submit button*. One member of Lab 1 submits, and another member is
  also in a group for which *Enable participation* is off. All 40 are "Submitted". Grade the one who submitted: 39 stay to
  grade, in the list and on the overview. Allow another attempt: nobody is graded any more. Auto:
  `test_team_members_wait_for_a_grade`.
- [ ] TP-254 Team assignment, a team without grades: the members are listed next to *Save and next*, and *Whole team* is selected. Save 15
  with "Good, but n<30". The list shows all of them as graded, each of them reads grade and feedback, and the log has one entry per
  member. Auto: `test_whole_team`, `grading.feature`.
- [ ] TP-255 Give one member 18 with *Only this person*, then open another one: *Only this person* is selected, and the page names the
  member with 18.00. Choose *Whole team*, save 16: a question shows the name and 18.00. *Cancel*, the Escape key and the cross save
  nothing. *Replace and save* gives everybody 16. Auto: `test_different_grade`, `grader.test.mjs`.
- [ ] TP-256 The same with equal grades and other feedback for one member: the question comes as well. Auto:
  `test_different_feedback`.
- [ ] TP-257 While that question is open, `second` gives the member 12. *Replace and save* asks again, now with 12.00. Auto:
  `grader.test.mjs`.
- [ ] TP-258 Lock, override or release (marking workflow, Moodle 5.2 or later) the grade of one member, then save another grade for the team: a message with
  this name, and nobody has the new grade. Auto: `test_locked_member`.
- [ ] TP-259 Separate groups, `tutor` sees two of three members: *Whole team (3)* cannot be selected, the page says "1" and no name. The same
  with marker allocation when one member has another marker. Auto: `test_members_out_of_sight`, `test_members_of_another_marker`.
- [ ] TP-260 Open a member, take another one out of the team in a second tab, save: nothing is saved, and the list is shorter. Save again:
  the person who left has no grade. Auto: `test_team_that_changes`.
- [ ] TP-261 Two students without a team. Before one of them submits, there is no choice. Afterwards both belong to "Default group". With
  *Require group to make submission* there is no choice again. Auto: `test_people_without_a_team`.
- [ ] TP-262 *Require all group members submit*, one of 40 has submitted: the others have the label "has not submitted yet", and all
  get the grade. Auto: `test_everybody_has_to_submit`.
- [ ] TP-263 Grade to pass 12, attempts reopened until pass. Save 10 for a team: every member has 10 in the gradebook, and the team has one
  new attempt, not one for each member. Auto: `test_next_attempt`.
- [ ] TP-264 Team assignment with blind marking, as `tutor`: list, question and messages have participant numbers and no name of the team.
  Auto: `test_blind_marking`.
- [ ] TP-265 In the standard grader, write feedback with a picture for one member only. In GradeFlow, save for the whole team: every member
  sees the picture. Auto: `test_picture_in_feedback`.
- [ ] TP-266 Choose *Only this person*, type feedback, press `J` and `K`: text and choice are back. Auto: `grader.test.mjs`.
- [ ] TP-267 Save a team and press `J` at once, so that the next member is open before the answer: this member shows the new grade, and
  what you typed there is kept. Auto: `grader.test.mjs`.
- [ ] TP-268 Calibration report: a team of three with the same rubric counts as one. Auto: `test_calibration_counts_a_team_once`.
- [ ] TP-231 Blind marking: neither the list, file names on the page nor the messages contain a name. Addresses of files and web services
  do, see the reference.
- [ ] TP-232 As `tutor`, call `local_gradeflow_get_submission`, `save_grade`, `save_note` and `draft_feedback` for a student of another
  group: refused. Auto: `access_test`.
- [ ] TP-233 Suspend a student who has a grade. The progress on the overview no longer counts that person.

### Outages and data

- [ ] TP-240 Log out in a second window, then save: a message says that you are logged out, text and levels stay. Log in again in the
  second window and save.
  Auto: `grading.feature`.
- [ ] TP-243 Moodle 4.5, one browser: `teacher` types feedback without saving and logs out. `second` logs in and opens the same
  student: the field is empty. `teacher` logs in again: the text is back. Auto: `grading.feature`.
- [ ] TP-247 Turn the network off and save: a message, nothing is lost, and saving works again afterwards. Auto: `grader.test.mjs`.
- [ ] TP-248 With a slow connection, save and go on typing: the grade is saved, a line says that the latest changes are not, and the next
  student does not open. Auto: `grader.test.mjs`.
- [ ] TP-249 Type a note without adding it and load the page again: it is back. Auto: `grading.feature`.
- [ ] TP-250 Hold Ctrl+Enter for two seconds, and hold `2`: one student is saved, one criterion is filled in. Auto: `grader.test.mjs`.
- [ ] TP-251 Save, and cut the connection before the answer comes. Save the same again: no word of another grader. Auto:
  `test_saving_the_same_again`.
- [ ] TP-252 With the filter for emoticons on, open feedback with ":-)" and save it again: it is still ":-)". Auto:
  `test_feedback_without_filters`.
- [ ] TP-253 Put `tutor` into a second group. Open a student of the first one, choose the second group in another tab, save: it works.
  Auto: `test_group_changed_in_another_tab`.
- [ ] TP-241 Provider never answers: the draft ends after five minutes with a message, other pages open meanwhile.
- [ ] TP-242 Course reset with *Delete all submissions*: the notes are gone, the course snippets stay. Auto: `test_course_reset`.
- [ ] TP-244 Put a note on submissions in two courses and delete the first course, once with the recycle bin turned off and once
  through the recycle bin. When the course is really gone, `local_gradeflow_annotations` has no row of its assignments, and the
  notes of the other course are complete. Auto: `test_course_deletion`.
- [ ] TP-245 Install GradeFlow 1.0.2, put notes on submissions, delete one of two courses and update. The rows of the deleted course
  are gone, those of the other one are unchanged.
- [ ] TP-246 As an administrator who also grades, create a personal, a course and a site snippet. Approve a deletion request for this
  person: the personal one is gone, the other two are still offered to `second` and have no author. Deleting an account does the
  same. Auto: `privacy_provider_test`.

## PulseBoard

### Figures

- [ ] TP-310 Compare events, active students and last access with your own count in `logstore_standard_log`. A second run of the task
  adds nothing.
- [ ] TP-311 Work of a team, handed in by one member: nobody of the team has missed it, also not a member who
  is in a second group for which *Enable participation* is off. Auto: `figures_test`.
- [ ] TP-312 Hidden work, an extension, an exception for a group, a restriction: not missed by those concerned. Auto: `figures_test`.
- [ ] TP-313 Enrol a student today: not in the high band tomorrow. A course that starts next week has no watchlist and no alert.
  Auto: `figures_test`.
- [ ] TP-314 Grade a second attempt with the rubric: the mastery follows the second attempt. Delete the attempt and run the task: the
  mastery is gone. Auto: `figures_test`.
- [ ] TP-315 Category dashboard and site dashboard: courses with fewer than five students are missing.
- [ ] TP-334 Course with two sheets of 20 points, empty marks left out, one sheet marked with 15: the factor *grades* shows 75 % and adds no points. Count empty marks as zero: it
  shows 38 %. *Automatic: test_course_total*

- [ ] TP-335 Unenrol a student who has mastery figures, then run *compute mastery*: the figures are gone and stay away. Auto:
  `test_no_figures_after_leaving`.
- [ ] TP-336 Two attempts of a student, and the tasks of both run in the wrong order: the later attempt counts. Auto:
  `test_attempts_in_another_order`.

### Nudges, digests, board pack

- [ ] TP-337 Log out in a second window, then send a nudge: a message, and the text stays. Auto: `course_dashboard.feature`.
- [ ] TP-338 `pbsecond` uses the site in German: the alert and the digest are in German, those of `pbteacher` in English. Auto:
  `test_language_of_the_reader`.
- [ ] TP-339 Nudge with "Read chapter 4, n<30 matters": the notification shows the whole sentence. Auto: `test_nudge_with_comparisons`.
- [ ] TP-320 Nudge with "<b>Hello</b> & p<0.05": the student reads exactly this text, in the message and in the mail.
- [ ] TP-321 `pbteacher` and `pbsecond` send to the same 50 students at the same moment: 50 messages, each student has one.
- [ ] TP-322 An empty message or nobody selected: the page says what is missing.
- [ ] TP-323 Subscribe to the weekly digest of the course and of the category, run the task on a Monday twice: one mail each, the
  category with a PDF file.
- [ ] TP-324 Board pack as PDF and CSV for a category with courses named in Cyrillic, Arabic, Thai and Tamil: readable. Chinese and
  Korean names need a font of the site.
- [ ] TP-325 As a teacher without *View all grades*, the watchlist and the alert leave out the grades.

### Refused access and data

- [ ] TP-340 A group without *Enable participation* holds `pbtutor` and students of Lab 2: they are missing on the dashboard, in digest and
  alert, and cannot get a nudge from `pbtutor`. Auto: `test_group_without_participation`.
- [ ] TP-341 Hand in a quiz, switch PulseBoard off, run cron: no new figures. Auto: `test_switched_off_before_the_task`.
- [ ] TP-330 As `pbtutor`, `pbnogroup`, a student, and a teacher of another course, call `local_pulseboard_send_nudge`: refused, or only
  the own group is reached.
- [ ] TP-331 Course reset that unenrols the students: no row about them is left. Auto: `test_course_reset`.
- [ ] TP-332 Export and delete the data of a student. Auto: `privacy_provider_test`.
- [ ] TP-333 390 pixels wide: the factors in the watchlist are readable, and the table scrolls inside its card.

## Together

- [ ] TP-410 Forge a blueprint with an assignment: GradeFlow offers snippets from its rubric. Grade it with the rubric: PulseBoard shows
  the mastery of the levels.
- [ ] TP-411 Install each plugin without the other two, open all its pages and run cron: no error.
- [ ] TP-412 Turn each plugin off in its settings: no menu entries, the pages and services say so, the tasks end at once.
- [ ] TP-413 Back up the course with users, restore it, back up the copy and restore that one: blueprints, snippets, notes, mastery and
  nudges have the same numbers three times. Auto: `backup_restore_test` of each plugin.
- [ ] TP-414 Install the versions before this one, work with them, update: grades, blueprints and subscriptions are unchanged. The scores
  of PulseBoard change with the next nightly run: in course 2, the hidden assignment is no longer due (3 instead of 4), and the
  members of Lab 2 to 6 have not missed the report of the lab. In course 1, students who were enrolled today and have not been
  there drop from medium or high to low. Unsaved drafts in the browser are gone.
- [ ] TP-415 Main pages at 390, 768, 1366 and 1920 pixels, light and dark: nothing is cut off, the browser console is empty.
- [ ] TP-416 The same pages on Moodle 4.5 at 390 and 1366 pixels, beside those of Moodle 5.3. Grey texts are readable, badges have a colour,
  select boxes have a border, and no text for screen readers ("New snippet", "Section title", "Actions") is visible on the page.
- [ ] TP-417 Build the package of each plugin, for CourseForge with `git archive -o courseforge.zip HEAD courseforge`. Each has its own
  `LICENSE` with the full text of the GPL, and the links in its `README.md` open a page. Auto: the job "Package contents" of the
  workflow.

## Real test

Both courses of the scripts on one site with about 150 other courses, a local model on a laptop, Chrome. Work through the short
round, then the cases by role, then the outages. Measure and compare:

| Figure | Measured, 26 December 2026 | Limit |
|---|---|---|
| Blueprint with 2 sections and 3 questions each, qwen2.5:7b, three runs | 115 to 154 s, all usable | 10 minutes |
| Studio with a stand-in that answers at once | 1.5 s | 5 s |
| Forge in the background | 1.8 s | 1 minute |
| Another page while the model hangs | 0.7 s | 2 s |
| List of 240 students for grading | 13 to 106 ms | 1 s |
| Save one grade with a rubric | 26 to 140 ms | 1 s |
| 220 submissions graded one after the other | 5.1 s, all 220 right in the gradebook | 1 minute |
| Add up 68,225 log entries | 2.7 s | 2 minutes |
| Scores of 1,678 students in 7 courses | 2.2 s | 2 minutes |
| Dashboard with 300 students | 20 database queries | 50 |
| Board pack of the site, 146 courses | 0.7 s | 10 s |
| 50 nudges, two teachers at once | 3.2 s, nobody twice | 30 s |
| Reset of both courses | 5.4 s | 1 minute |

CourseForge 1.0.3, GradeFlow 1.0.3, PulseBoard 1.0.4 on one laptop with Docker, Moodle 5.3, PHP 8.3 and PostgreSQL 18.

## Tracing a bug

- CourseForge: `local_courseforge_audit` has a row for each call with model, tokens and state. `status` of
  `local_courseforge_blueprints` is `queued` for long when cron does not run.
- GradeFlow: compare with `assign_grades` (`grader`, `timemodified`). Drafts are in the browser (local storage and the
  database `local_gradeflow`); try a private window.
- PulseBoard: *Site administration > Server > Tasks > Task logs*. The task names courses that failed. `local_pulseboard_risk` keeps the
  factors of each score.
- Everything: the browser console and the answer of `lib/ajax/service.php` with debugging on.
- For a report: versions of the plugin, Moodle and database, role and group mode, type of the assignment or question, the steps, and the
  text of the message. No names of students.
