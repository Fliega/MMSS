<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * English language strings for local_gradeflow.
 *
 * @package    local_gradeflow
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['actions'] = 'Actions';
$string['add'] = 'Add';
$string['aidraftsperhour'] = 'AI drafts per grader and hour';
$string['aidraftsperhour_desc'] = 'Upper limit of feedback drafts one grader can request in an hour. Protects the AI budget when a grader holds a key down. 0 means no limit.';
$string['aienabled'] = 'AI feedback drafts';
$string['aienabled_desc'] = 'Offer a "Draft feedback" button that turns the rubric selection and the grader\'s notes into feedback through the Moodle AI subsystem (generate text action). The student\'s name, the submission and its files are never sent. When CourseForge is installed, its PII redaction, on-premise routing and AI audit ledger are used as well. Needs a configured AI provider and the capability local/gradeflow:useai.';
$string['aitone'] = 'Feedback tone';
$string['aitone_desc'] = 'Default tone of AI drafts. Graders can change it for themselves in the workspace preferences.';
$string['allgraded'] = 'All submitted work is graded.';
$string['allowsitecomments'] = 'Site-wide snippets';
$string['allowsitecomments_desc'] = 'Allow site administrators to publish snippets to every grader on the site, for example standard wording of the examinations office.';
$string['assignment'] = 'Assignment';
$string['assignments'] = 'Assignments to grade';
$string['autoadvance'] = 'Open the next ungraded student after saving';
$string['backtoworkspace'] = 'Back to the grading workspace';
$string['blindmarking'] = 'Anonymous submissions';
$string['cachedef_ratelimit'] = 'AI feedback drafts per grader in the current hour';
$string['calibration'] = 'Calibration';
$string['calibration_intro'] = 'Compares the graders of this assignment. Criteria where the mean scores of two graders differ by {$a} % of the criterion maximum or more are marked for a moderation meeting.';
$string['calibration_none'] = 'No graded submissions yet.';
$string['calibrationfor'] = 'Calibration: {$a}';
$string['calibrationgap'] = 'Calibration gap (%)';
$string['calibrationgap_desc'] = 'Criteria where graders\' mean scores differ by at least this share of the criterion maximum are flagged in the calibration report.';
$string['commentbank'] = 'Comment bank';
$string['coregrading'] = 'Standard grading page';
$string['criterion'] = 'Criterion';
$string['criterionmeans'] = 'Mean points per criterion';
$string['discuss'] = 'Discuss';
$string['download'] = 'Download file';
$string['draftbusy'] = 'The draft for {$a} is still being written. Try again when it is ready.';
$string['drafted'] = 'Draft added. Read and adjust it before saving.';
$string['draftedother'] = 'The feedback draft for {$a} is ready. You find it when you open this learner again.';
$string['draftfeedback'] = 'Draft feedback';
$string['drafting'] = 'Drafting feedback…';
$string['draftoutdated'] = 'Unsaved changes from this browser restored. The grade was changed since then, so compare before saving.';
$string['draftrestored'] = 'Unsaved changes from this browser restored.';
$string['enabled'] = 'Enable GradeFlow';
$string['enabled_desc'] = 'When off, GradeFlow adds no navigation and its pages and web services refuse to run. Comment banks and notes are kept.';
$string['error:aidisabled'] = 'AI feedback drafts are switched off.';
$string['error:aifailed'] = 'The AI provider could not draft feedback: {$a}';
$string['error:busy'] = 'Somebody else is saving a grade for this learner right now. Try again in a moment.';
$string['error:connection'] = 'The server cannot be reached, so this did not work. What you typed is still on this page. Try again in a moment.';
$string['error:disabled'] = 'GradeFlow is switched off on this site.';
$string['error:gradechanged'] = 'Somebody else changed the grade or feedback of this learner while you had it open. The grade is now {$a->grade}, given by {$a->grader}. Yours was not saved, but your entries are still in the form. Save again to replace the other grade.';
$string['error:gradelocked'] = 'The grade of this learner cannot be changed: it is locked or overridden in the gradebook, or already released. Your grade was not saved.';
$string['error:graderange'] = 'Enter a grade between 0 and {$a}.';
$string['error:method'] = 'This assignment uses an advanced grading method other than a rubric, which GradeFlow cannot save.';
$string['error:multiplemarking'] = 'This assignment has several markers per learner, which GradeFlow cannot save.';
$string['error:nofeedback'] = 'Feedback comments are switched off in this assignment, so the text cannot be saved. Clear it, or enable feedback comments in the assignment settings.';
$string['error:notelength'] = 'Notes need between 1 and 1000 characters.';
$string['error:nothingtograde'] = 'This assignment has neither submissions nor a grade to give.';
$string['error:notparticipant'] = 'This user is not a participant of the assignment.';
$string['error:policy'] = 'Accept the AI usage policy of the site first. It is shown the first time you use an AI feature in Moodle.';
$string['error:ratelimit'] = 'You have reached the limit of {$a} AI drafts per hour. Try again later.';
$string['error:rubricincomplete'] = 'Select a level for every rubric criterion.';
$string['error:scale'] = 'This assignment is graded with a scale, which GradeFlow cannot save.';
$string['error:selectlevel'] = 'Select a level.';
$string['error:session'] = 'You are no longer logged in, so this did not work. What you typed is still on this page. Log in again in another tab, then come back here and try once more.';
$string['error:sitecommentsoff'] = 'Site-wide snippets are not allowed here.';
$string['error:snippetlength'] = 'Snippets need between 1 and 2000 characters.';
$string['error:teamhidden'] = 'The whole team cannot be graded here. Members you may not see or grade: {$a}. Nothing was saved. Choose "Only this person", or ask somebody who may grade all of them.';
$string['error:teamlocked'] = 'The whole team cannot get this grade. It is locked, overridden or already released for: {$a}. Nothing was saved, and your entries are still in the form.';
$string['error:teamnotsaved'] = 'Moodle did not accept the grade for every member of the team, so it was saved for nobody. Try again in a moment.';
$string['error:timeout'] = 'The server did not answer in time. What you typed is still on this page. Try again in a moment.';
$string['eventannotationcreated'] = 'GradeFlow note added';
$string['eventannotationdeleted'] = 'GradeFlow note deleted';
$string['eventcalibrationviewed'] = 'GradeFlow calibration report viewed';
$string['eventcommentbankseeded'] = 'GradeFlow comment bank filled from rubrics';
$string['eventcommentcreated'] = 'GradeFlow snippet created';
$string['eventcommentdeleted'] = 'GradeFlow snippet deleted';
$string['eventfeedbackdrafted'] = 'GradeFlow feedback drafted with AI';
$string['eventprefsupdated'] = 'GradeFlow preferences updated';
$string['eventrubricgraded'] = 'Submission graded with a rubric in GradeFlow';
$string['eventworkspaceviewed'] = 'GradeFlow workspace viewed';
$string['feedback'] = 'Feedback';
$string['filenumber'] = 'File {$a}';
$string['files'] = 'Submitted files';
$string['fromcourseforge'] = 'Taken from a rubric built with CourseForge';
$string['gap'] = 'Gap';
$string['graded'] = 'Graded';
$string['gradedcount'] = 'Graded';
$string['gradeflow:calibrate'] = 'View the GradeFlow calibration report';
$string['gradeflow:grade'] = 'Grade in the GradeFlow workspace';
$string['gradeflow:sharecomments'] = 'Share GradeFlow snippets with the course';
$string['gradeflow:useai'] = 'Draft feedback with AI in GradeFlow';
$string['gradeoutof'] = 'Grade out of {$a}';
$string['grader'] = 'Grader';
$string['grading'] = 'Grading';
$string['key_criterion'] = 'Previous or next rubric criterion';
$string['key_escape'] = 'Leave a text field so the shortcuts work again';
$string['key_level'] = 'Select that level of the active criterion and move on';
$string['key_nextprev'] = 'Next or previous student';
$string['key_save'] = 'Save and open the next student';
$string['key_search'] = 'Search the comment bank';
$string['meangrade'] = 'Mean grade (of {$a})';
$string['navigation'] = 'Student navigation';
$string['newnote'] = 'New note';
$string['newsnippet'] = 'New snippet';
$string['next'] = 'Next student';
$string['noassignments'] = 'There are no assignments you can grade in this course.';
$string['nonotes'] = 'No notes yet.';
$string['nosnippets'] = 'No snippets match.';
$string['nosubmission'] = 'Nothing has been submitted.';
$string['noteadded'] = 'Note added.';
$string['notedeleted'] = 'Note deleted.';
$string['notes'] = 'Notes';
$string['notes_help'] = 'Notes are for graders only. Students never see them. The page number of the PDF viewer is stored with the note.';
$string['notetype'] = 'Note type';
$string['notetype_issue'] = 'Issue';
$string['notetype_note'] = 'Note';
$string['notetype_praise'] = 'Praise';
$string['notsaved'] = 'Not saved';
$string['notsubmitted'] = 'Not submitted';
$string['openpulseboard'] = 'Course analytics in PulseBoard';
$string['page'] = 'Page';
$string['pagen'] = 'p. {$a}';
$string['pendingcount'] = '{$a} to grade';
$string['pluginname'] = 'GradeFlow';
$string['preferences'] = 'Preferences';
$string['prefetchcount'] = 'Students to load ahead';
$string['prefetchdefault'] = 'Students loaded ahead';
$string['prefetchdefault_desc'] = 'How many of the next submissions the workspace loads in the background, so moving on is instant. Graders can change it for themselves.';
$string['prefetchmax'] = 'Maximum students loaded ahead';
$string['prefetchmax_desc'] = 'Upper limit for the grader preference. Keep it low on busy sites: each student loaded ahead is one web service call.';
$string['prefssaved'] = 'Preferences saved.';
$string['previous'] = 'Previous student';
$string['privacy:metadata:annotations'] = 'Notes graders add to a submission.';
$string['privacy:metadata:annotations:graderid'] = 'The grader who wrote the note.';
$string['privacy:metadata:annotations:payloadjson'] = 'The text of the note.';
$string['privacy:metadata:annotations:userid'] = 'The student whose submission the note is about.';
$string['privacy:metadata:comments'] = 'Feedback snippets of the comment bank.';
$string['privacy:metadata:comments:snippettext'] = 'The snippet text.';
$string['privacy:metadata:comments:usagecount'] = 'How often the snippet was used.';
$string['privacy:metadata:comments:userid'] = 'The author of the snippet.';
$string['privacy:metadata:core_ai'] = 'Feedback drafts are produced by the Moodle AI subsystem from the rubric selection and the grader\'s notes. Student names are removed first.';
$string['privacy:metadata:legacy'] = 'Copy of a table of an earlier build, kept when the plugin was upgraded. The plugin does not read it.';
$string['privacy:metadata:legacy:userid'] = 'A user named in the row.';
$string['privacy:metadata:prefs'] = 'Grader preferences of the workspace.';
$string['privacy:metadata:prefs:aitone'] = 'Tone of AI feedback drafts.';
$string['privacy:metadata:prefs:autoadvance'] = 'Whether the next student opens after saving.';
$string['privacy:metadata:prefs:prefetchcount'] = 'How many students are loaded ahead.';
$string['privacy:metadata:prefs:userid'] = 'The grader.';
$string['privacy:metadata:timecreated'] = 'When the record was created.';
$string['progress'] = 'Progress';
$string['progresstext'] = '{$a->graded} of {$a->total} graded';
$string['rubric'] = 'Rubric';
$string['rubrictotal'] = '{$a->points} of {$a->max} rubric points';
$string['saveandnext'] = 'Save and next';
$string['saved'] = 'Saved.';
$string['savedgrade'] = 'Grade for {$a} saved.';
$string['savedpartly'] = 'Grade saved. Your latest changes, or a note you have not added yet, are not saved.';
$string['savedteam'] = 'Grade for the whole team saved. Members: {$a}.';
$string['scope'] = 'Share with';
$string['scope_course'] = 'Course';
$string['scope_personal'] = 'Only me';
$string['scope_site'] = 'Site';
$string['search'] = 'Search';
$string['seedfromcourseforge'] = 'Fill comment banks from CourseForge rubrics';
$string['seedfromcourseforge_desc'] = 'When CourseForge creates assignments with rubrics, add the level descriptions as course snippets so graders can reuse them. Has no effect without CourseForge.';
$string['settings_ai'] = 'AI feedback drafts';
$string['settings_calibration'] = 'Calibration';
$string['settings_comments'] = 'Comment bank';
$string['settings_general'] = 'General';
$string['shortcuts'] = 'Keyboard shortcuts';
$string['snippetadded'] = 'Snippet added.';
$string['snippetdeleted'] = 'Snippet deleted.';
$string['startgrading'] = 'Grade';
$string['status_draft'] = 'Draft';
$string['status_new'] = 'No submission';
$string['status_reopened'] = 'Reopened';
$string['status_submitted'] = 'Submitted';
$string['stddev'] = 'Standard deviation';
$string['students'] = 'Students';
$string['submissionfile'] = 'Submitted file';
$string['submitted'] = 'Submitted';
$string['suite_category'] = 'Modular Studio Suite (MMSS)';
$string['suite_desc_courseforge'] = 'Builds sections, books, pages, rubric assignments and Bloom-tagged question bank items from your teaching material, with human review before anything goes live.';
$string['suite_desc_gradeflow'] = 'Split-screen, keyboard-first grading for assignments with rubrics, a shared comment bank and AI feedback drafts that never see student names.';
$string['suite_desc_pulseboard'] = 'Course, faculty and site dashboards with Bloom mastery, an explainable early-warning watchlist, nudges, board packs and digests.';
$string['suite_disabled'] = 'Installed, switched off';
$string['suite_getmissing'] = 'Get the other suite plugins';
$string['suite_installed'] = 'Installed';
$string['suite_intro'] = 'Each plugin of the Moodle Modular Studio Suite works on its own. Installed together they share Bloom tags, rubric data and events: design in CourseForge, grade in GradeFlow, measure in PulseBoard.';
$string['suite_name_courseforge'] = 'CourseForge';
$string['suite_name_gradeflow'] = 'GradeFlow';
$string['suite_name_pulseboard'] = 'PulseBoard';
$string['suite_notinstalled'] = 'Not installed';
$string['suite_open'] = 'Open {$a}';
$string['suite_role_courseforge'] = 'Design and build';
$string['suite_role_gradeflow'] = 'Grade and coach';
$string['suite_role_pulseboard'] = 'Measure and intervene';
$string['suite_thisplugin'] = 'This plugin';
$string['suite_title'] = 'Moodle Modular Studio Suite';
$string['team'] = 'Team';
$string['teamchanged'] = 'Somebody joined or left the team while you had it open. Nothing was saved. Look at the list of members and save again.';
$string['teamdifferent'] = 'Another grade or feedback: {$a}. It stays unless you choose the whole team.';
$string['teamhidden'] = 'Members you may not see or grade: {$a}. So you can only grade this person.';
$string['teamlocked'] = 'grade locked';
$string['teammembers'] = 'Members of the team';
$string['teammissing'] = 'has not submitted yet';
$string['teamname'] = 'Team: {$a}';
$string['teamone'] = 'Only this person';
$string['teamreplace'] = 'Replace the other grades?';
$string['teamreplacebutton'] = 'Replace and save';
$string['teamreplacetext'] = 'These members have a grade or feedback of their own. It is replaced when you save for the whole team:';
$string['teamwhole'] = 'Whole team ({$a})';
$string['tone_concise'] = 'Concise';
$string['tone_neutral'] = 'Neutral';
$string['tone_warm'] = 'Warm and encouraging';
$string['workspace'] = 'Grading workspace';
