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
 * English language strings for local_pulseboard.
 *
 * @package    local_pulseboard
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['backfilldays'] = 'Days to read back on the first run';
$string['backfilldays_desc'] = 'The first aggregation run starts at log entries this many days old, so dashboards have data from day one. Later runs continue where the last one stopped.';
$string['band_high'] = 'High';
$string['band_low'] = 'Low';
$string['band_medium'] = 'Medium';
$string['belowhalf'] = 'below 50 %';
$string['bloom_analyze'] = 'Analyse';
$string['bloom_apply'] = 'Apply';
$string['bloom_create'] = 'Create';
$string['bloom_evaluate'] = 'Evaluate';
$string['bloom_remember'] = 'Remember';
$string['bloom_understand'] = 'Understand';
$string['bloommastery'] = 'Mastery by Bloom level';
$string['boardpack_csv'] = 'Board pack (CSV)';
$string['boardpack_pdf'] = 'Board pack (PDF)';
$string['boardpack_title'] = 'PulseBoard board pack: {$a}';
$string['cachedef_course_heatmaps'] = 'Course dashboard figures';
$string['cachedef_department_rollups'] = 'Category and site roll-ups';
$string['coursedashboard'] = 'Course analytics';
$string['digest'] = 'Digest';
$string['digest_category'] = '{$a->name}: {$a->courses} courses with {$a->students} students. Active in the last 7 days: {$a->active}. Students in the high risk band: {$a->high}. Courses not shown because they have too few students: {$a->hidden}.';
$string['digest_course'] = '{$a->name}: {$a->students} students, {$a->active} active in the last 7 days. Watchlist: {$a->high} high, {$a->medium} medium. Average Bloom mastery: {$a->mastery}.';
$string['digest_freq_biweekly'] = 'Every two weeks';
$string['digest_freq_monthly'] = 'Every four weeks';
$string['digest_freq_off'] = 'Off';
$string['digest_freq_weekly'] = 'Weekly';
$string['digest_off'] = 'Digest switched off.';
$string['digest_on'] = 'Digest saved. It is sent on Monday mornings; faculty and site digests include the board pack PDF.';
$string['digest_subject'] = 'PulseBoard digest: {$a}';
$string['enabled'] = 'Enable PulseBoard';
$string['enabled_desc'] = 'When off, PulseBoard adds no navigation, its pages refuse to open and its tasks do nothing. Data is kept.';
$string['error:busy'] = 'Somebody else is sending messages in this course at the moment. Please try again in a minute.';
$string['error:connection'] = 'The server cannot be reached, so this did not work. What you typed is still on this page. Try again in a moment.';
$string['error:disabled'] = 'PulseBoard is switched off on this site.';
$string['error:nudgelength'] = 'Messages need between 1 and 2000 characters.';
$string['error:nudgeselect'] = 'Select at least one student and write a message.';
$string['error:session'] = 'You are no longer logged in, so this did not work. What you typed is still on this page. Log in again in another tab, then come back here and try once more.';
$string['error:timeout'] = 'The server did not answer in time. What you typed is still on this page. Try again in a moment.';
$string['etlbatch'] = 'Log rows per run';
$string['etlbatch_desc'] = 'Upper limit of log entries one aggregation run reads. A backlog is worked off over several runs.';
$string['eventboardpackexported'] = 'PulseBoard board pack exported';
$string['eventdashboardviewed'] = 'PulseBoard dashboard viewed';
$string['eventdigestsent'] = 'PulseBoard digest sent';
$string['eventdigestsubscribed'] = 'PulseBoard digest subscribed';
$string['eventdigestunsubscribed'] = 'PulseBoard digest unsubscribed';
$string['eventlogsaggregated'] = 'PulseBoard logs aggregated';
$string['eventmasteryupdated'] = 'PulseBoard Bloom mastery updated';
$string['eventnudgesent'] = 'PulseBoard nudge sent';
$string['eventriskcomputed'] = 'PulseBoard early-warning scores computed';
$string['factor_engagement'] = 'Engagement trend';
$string['factor_engagement_detail'] = '{$a->delta} % ({$a->recent} actions in the last 14 days, {$a->prior} in the 14 days before)';
$string['factor_engagement_none'] = '{$a} actions in the last 14 days, none in the 14 days before';
$string['factor_grades'] = 'Grades';
$string['factor_grades_detail'] = 'course total {$a} %';
$string['factor_grades_none'] = 'no course total yet';
$string['factor_milestones'] = 'Missed milestones';
$string['factor_milestones_detail'] = '{$a->missing} of {$a->due} assignments, quizzes and activities due in the last 60 days not done';
$string['factor_recency'] = 'Last access';
$string['factor_recency_detail'] = '{$a->days} days ago (cohort median {$a->median})';
$string['factor_recency_never'] = 'never opened the course';
$string['heatmap'] = 'Bloom mastery per student';
$string['hiddencourses'] = '{$a->count} courses with fewer than {$a->k} students are not listed, so individuals cannot be identified.';
$string['highthreshold'] = 'High band from';
$string['highthreshold_desc'] = 'Scores from this value (0 to 100) are in the high band. Teachers are alerted when a student moves into it.';
$string['kanonymity'] = 'Minimum students per listed course';
$string['kanonymity_desc'] = 'Category and site dashboards, digests and board packs leave out courses with fewer students than this (k-anonymity).';
$string['kpi_active7'] = 'Active in the last 7 days';
$string['kpi_courses'] = 'Courses';
$string['kpi_high'] = 'High risk';
$string['kpi_mastery'] = 'Bloom mastery';
$string['kpi_students'] = 'Students';
$string['lastcomputed'] = 'Scores from {$a}';
$string['mastery_atrisk'] = 'At risk (below 50 %)';
$string['mastery_developing'] = 'Developing (50 to 69 %)';
$string['mastery_exemplary'] = 'Exemplary (85 % and above)';
$string['mastery_proficient'] = 'Proficient (70 to 84 %)';
$string['masterybands'] = 'Students per mastery band';
$string['mediumthreshold'] = 'Medium band from';
$string['mediumthreshold_desc'] = 'Scores from this value are in the medium band and appear on the watchlist.';
$string['messageprovider:digest'] = 'PulseBoard digest';
$string['messageprovider:nudge'] = 'Messages from your teachers sent through PulseBoard';
$string['messageprovider:riskalert'] = 'Students who move into the high risk band';
$string['nextsteps'] = 'Next steps';
$string['nocourses'] = 'No courses with enough students yet.';
$string['nologstore'] = 'The standard log store is off, so PulseBoard cannot measure activity. Enable it under Site administration > Plugins > Logging.';
$string['nomastery'] = 'No Bloom data yet. Tag quiz questions and activities with bloom:apply, bloom:analyze and so on, or add [bloom:evaluate] to rubric criteria. CourseForge does this for the content it builds.';
$string['nudge_default'] = 'Hello, I noticed you have not been very active in the course lately. If something is in the way, let me know. I am happy to help.';
$string['nudge_help'] = 'Sent as a personal message from you. Students who got a nudge in this course within the cool-down period are skipped.';
$string['nudge_label'] = 'Message to the selected students';
$string['nudge_result'] = 'Sent: {$a->sent}. Skipped: {$a->skipped}.';
$string['nudge_send'] = 'Send nudge';
$string['nudge_subject'] = 'A message about {$a}';
$string['nudgecooldown'] = 'Nudge cool-down (days)';
$string['nudgecooldown_desc'] = 'A student gets at most one nudge per course within this many days, whoever sends it. 0 switches the limit off.';
$string['passpercent'] = 'Pass mark (%)';
$string['passpercent_desc'] = 'Course totals below this share of the maximum add points to the grades signal; 0 % adds all of them.';
$string['pluginname'] = 'PulseBoard';
$string['privacy:metadata:core_message'] = 'Nudges, digests and alerts are sent through the Moodle messaging system.';
$string['privacy:metadata:courseid'] = 'The course.';
$string['privacy:metadata:daily'] = 'Number of actions per student, course and day, counted from the standard log.';
$string['privacy:metadata:daily:contributions'] = 'Number of actions that day that created or changed something.';
$string['privacy:metadata:daily:daystart'] = 'The day.';
$string['privacy:metadata:daily:events'] = 'Number of actions that day.';
$string['privacy:metadata:daily:views'] = 'Number of pages viewed that day.';
$string['privacy:metadata:digests'] = 'Subscriptions to the weekly digest of a dashboard.';
$string['privacy:metadata:digests:contextid'] = 'The course, category or site the digest is about.';
$string['privacy:metadata:digests:frequency'] = 'How often the digest is sent.';
$string['privacy:metadata:digests:lastsent'] = 'When the last digest was sent.';
$string['privacy:metadata:legacy'] = 'Copy of a table of an earlier build, kept when the plugin was upgraded. The plugin does not read it.';
$string['privacy:metadata:legacy:userid'] = 'A user named in the row.';
$string['privacy:metadata:mastery'] = 'Mastery of a student per activity and Bloom level.';
$string['privacy:metadata:mastery:bloomlevel'] = 'The Bloom level.';
$string['privacy:metadata:mastery:cmid'] = 'The activity the score comes from.';
$string['privacy:metadata:mastery:score'] = 'The share of points reached.';
$string['privacy:metadata:mastery:source'] = 'Whether the score comes from a quiz, a rubric or activity completion.';
$string['privacy:metadata:mastery:weight'] = 'Points or items behind the score.';
$string['privacy:metadata:nudges'] = 'Nudges sent to students.';
$string['privacy:metadata:nudges:riskscore'] = 'The early-warning score of the student when the nudge was sent.';
$string['privacy:metadata:nudges:senderid'] = 'The teacher who sent the nudge.';
$string['privacy:metadata:risk'] = 'The latest early-warning score of a student in a course.';
$string['privacy:metadata:risk:band'] = 'The band of the score: low, medium or high.';
$string['privacy:metadata:risk:factorsjson'] = 'Points and values of each factor.';
$string['privacy:metadata:risk:score'] = 'The score from 0 to 100.';
$string['privacy:metadata:risk:timecomputed'] = 'When the score was computed.';
$string['privacy:metadata:timecreated'] = 'When the record was created.';
$string['privacy:metadata:timemodified'] = 'When the record was last changed.';
$string['privacy:metadata:userid'] = 'The user the record is about.';
$string['pseudonym'] = 'Student {$a}';
$string['pseudonymised'] = 'Names are replaced by stable pseudonyms.';
$string['pulseboard:export'] = 'Export PulseBoard board packs';
$string['pulseboard:intervene'] = 'Send PulseBoard nudges to students';
$string['pulseboard:receivedigest'] = 'Receive PulseBoard digests';
$string['pulseboard:viewcourse'] = 'View the PulseBoard course dashboard';
$string['pulseboard:viewdepartment'] = 'View PulseBoard faculty and department dashboards';
$string['pulseboard:viewidentities'] = 'See student names on the PulseBoard watchlist';
$string['pulseboard:viewsite'] = 'View the PulseBoard site dashboard';
$string['pulseboard:viewwatchlist'] = 'View the PulseBoard watchlist of a course';
$string['retentiondays'] = 'Keep daily activity for (days)';
$string['retentiondays_desc'] = 'Daily activity rows and nudge records older than this are deleted. 0 keeps them.';
$string['riskalert_body'] = '{$a->count} students in {$a->course} moved into the high risk band since the last run.';
$string['riskalert_subject'] = 'PulseBoard watchlist: {$a}';
$string['riskalerts'] = 'Alert teachers';
$string['riskalerts_desc'] = 'Send a notification to teachers who can see the watchlist when students move into the high band.';
$string['riskscore'] = 'Risk';
$string['rollupcourses'] = 'Courses per roll-up';
$string['rollupcourses_desc'] = 'Upper limit of courses a category or site roll-up reads. Keep it moderate on large sites; the figures are cached.';
$string['rollupdashboard'] = '{$a} analytics';
$string['scope_category'] = 'Faculty';
$string['scope_course'] = 'Course';
$string['scope_site'] = 'Site';
$string['selectall'] = 'Select all students';
$string['selectstudent'] = 'Select {$a}';
$string['settings_general'] = 'General';
$string['settings_privacy'] = 'Privacy and scale';
$string['settings_risk'] = 'Early warning';
$string['settings_risk_desc'] = 'The score is the sum of four signals. Weights are scaled to a total of 100, so 35/25/25/15 and 7/5/5/3 give the same result.';
$string['sitedashboard'] = 'PulseBoard site analytics';
$string['student'] = 'Student';
$string['subcategories'] = 'Subcategories';
$string['suggest_courseforge'] = 'Build practice material for the weakest level ({$a}) in CourseForge';
$string['suggest_gradeflow'] = 'Grade open submissions in GradeFlow';
$string['suggest_tags'] = 'Bloom tags on questions, activities and rubric criteria make mastery more precise.';
$string['suggest_watchlist'] = 'Check the watchlist and send a nudge';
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
$string['task_aggregate'] = 'PulseBoard: aggregate activity logs';
$string['task_cleanup'] = 'PulseBoard: delete old activity data';
$string['task_compute'] = 'PulseBoard: compute mastery and early-warning scores';
$string['task_digest'] = 'PulseBoard: send weekly digests';
$string['watchlist'] = 'Watchlist';
$string['watchlist_empty'] = 'No students in the medium or high band.';
$string['watchlist_intro'] = 'Students in the medium and high band, with the factors behind the score. The score is a prompt to talk, not a judgement.';
$string['watchlistsize'] = 'Watchlist length';
$string['watchlistsize_desc'] = 'Students shown on the watchlist and in the heatmap of a course dashboard.';
$string['watchmore'] = '{$a} more students in the medium band are not shown.';
$string['weight'] = 'Weight: {$a}';
$string['weightengagement_desc'] = 'Actions in the last 14 days compared with the 14 days before. A drop of 100 % gives all points.';
$string['weightgrades_desc'] = 'Course total below the pass mark.';
$string['weightmilestones_desc'] = 'Share of assignments, quizzes and activities with an expected completion date due in the last 60 days that the student has not done. Hidden activities, activities the student cannot open and work with an extension do not count.';
$string['weightrecency_desc'] = 'Days since the student last opened the course. No points up to the cohort median (at least 3 days), all points 11 days beyond it. For a student who never opened the course, the days since the start of the course or of the enrolment count.';
$string['why'] = 'Why';
