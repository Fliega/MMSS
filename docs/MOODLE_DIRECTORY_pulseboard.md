# Listing for the Moodle plugins directory

## Name

PulseBoard: learning analytics dashboard for courses

## Short summary

Learning analytics for Moodle 4.5 to 5.3: course dashboards with activity, Bloom levels and an explained watchlist of students who may need support, plus department reports as PDF or CSV. Works with Moodle logs, without AI.

## Description

In a course with 200 people, a student who stops logging in is easily overlooked until the exam. The information is in the Moodle logs, but nobody reads those every week. PulseBoard summarises them for teachers and gives departments figures without names.

### In the course

- Number of active students and the trend of activity
- Results for each level of Bloom's taxonomy, from tagged quiz questions, rubric criteria and activities
- A table of these results for each student, for people who may view all grades
- A watchlist of students who may need support

### How to read the watchlist

The score from 0 to 100 is a simple calculation from four signals: days since the last visit, change in activity over two weeks, missed due dates, and a course total below the pass mark. The points for each signal are shown next to the student. Administrators can change the weights and limits.

The score is a hint to look closer and perhaps ask how things are going. It is no prediction and no assessment. A student may be ill, may work offline or may have an extension, which the calculation does not consider. It should never be used for grades, admission or other decisions about a person.

Teachers can write a short message to selected students. A waiting period, seven days by default, prevents several messages to the same student. Teachers are told how many of the students they may see moved into the high band; this alert can be switched off.

### For departments and the whole site

Category and site dashboards combine courses and never list individual students. Courses with fewer than five students are left out by default. The figures can be downloaded as a PDF or CSV file, or sent as a digest every week, every two weeks or every four weeks.

### Data protection comes first

PulseBoard creates new personal data about students. In your Moodle database, it stores daily activity counts, results for each Bloom level, the watchlist score with its reasons, messages sent from the watchlist, and digest subscriptions. All calculations run on your server, and nothing is sent to an outside service or an AI provider.

Once installed, it calculates scores for all visible courses with recent activity. There is no setting to exclude single courses or students. Before you switch it on for real courses, involve your data protection officer, clarify the legal basis under the GDPR, and tell students which data is used and why. Many institutions also need the agreement of a staff or student body.

Daily counts and message records are deleted after 400 days by default. Scores and Bloom results have no such limit. The Privacy API is implemented, so the data of a person can be exported and deleted. For a student who is still active in a course, the nightly task then calculates new values.

### Who sees names

By default, non-editing teachers, editing teachers and managers see the course dashboard and the watchlist with names. Remove the capability `local/pulseboard:viewidentities` from a role, and it sees pseudonyms. Only editing teachers and managers can send messages. In courses with separate groups, teachers see only their own groups. Category and site dashboards are for managers. Students have no view of their own score in the plugin.

### Suite

PulseBoard is one of three plugins of the Moodle Modular Studio Suite (MMSS) and runs without the others.

- `local_courseforge` (Optional): builds courses from teaching documents and adds Bloom levels to questions, activities and rubrics.
- `local_gradeflow` (Optional): grading workspace for assignments. It passes on rubric scores as soon as a grade is saved.

Without them, add tags such as bloom:apply to questions and activities yourself.

### Setup

1. Agree on the use with your data protection officer.
2. Install the plugin. The standard log store and cron must be running.
3. Check weights, limits, minimum course size and alerts under Site administration > Plugins > Local plugins > Modular Studio Suite (MMSS) > PulseBoard.
4. After the first night, open PulseBoard in the navigation of a course. The site dashboard is under Site administration > Reports.

### Known limits

- This is a beta release.
- The dashboards have no filters for term, group or period yet.
- Activity in Moodle is not the same as learning. Work outside Moodle does not appear.

## Tags

learning analytics, course dashboard, student engagement, early warning, student support, Bloom taxonomy, course reports, retention

## Links

- Source code: https://github.com/Fliega/MMSS
- Documentation: https://github.com/Fliega/MMSS#readme
- Issue tracker: https://github.com/Fliega/MMSS/issues
