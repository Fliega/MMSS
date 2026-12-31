# Listing for the Moodle Marketplace

## Name

PulseBoard: learning analytics dashboard for courses

## Short summary

Learning analytics for Moodle 4.5 to 5.3: see which students have stopped coming, missed work or have low grades, with the reasons beside each name. With course and department dashboards, messages and PDF reports. No AI, no outside service.

## Description

`Local plugin [local/pulseboard]`

Who has stopped coming to the course, and since when? PulseBoard shows teachers a short list of students to ask how things are going, with the reasons beside each name. It is part of the Modular Studio Suite and works alone.

**Highlights**

- **Watchlist**: last visit, activity, missing work and grades, each with its points
- **No black box**: a simple sum you can read and change, calculated on your server without AI
- **Write to students**: send a message from the list, at most one per course in seven days
- **Trend**: how active the class was over the weeks
- **Bloom levels**: do they remember things but fail to apply them?
- **Departments**: figures for a category or the site as PDF or CSV, without names
- **With local_courseforge**: courses built there have the Bloom levels already
- **With local_gradeflow**: rubric scores given there count as soon as they are saved. Both plugins are optional

*Limits: Counts clicks in Moodle, not learning, so never use it for a grade or a decision about a person. Bloom levels need tags. Not yet tried in Safari or on real phones.*

## Pictures

The first picture is the header drawing of the README as a still PNG. The others are screenshots of a running Moodle, in this order:

1. Moodle Modular Studio Suite: three desks. CourseForge turns a syllabus into week 1 with a page, a quiz and a rubric. GradeFlow shows a submission beside its rubric. PulseBoard lists who has not visited for 12 days.
2. The PulseBoard page of a statistics course: 18 students, 14 active in the last week, 2 with a high score. Bars show the results by Bloom level, with Apply as the weakest, and next to them are suggestions.
3. The watchlist with four students. Each has a score and the reasons beside it: days since the last visit, fewer actions than before, missing work and the course total, each with its points.
4. One student on the watchlist is ticked, and the teacher has written a personal message about two missing exercise sheets in the field below. The button to send it is under the text.
5. A table with the results of each student by Bloom level. Most reach 100 percent for Remember and Understand, while red and blue cells show that Apply and Analyse are harder for them.
6. The dashboard of a faculty with five courses and 69 students. For each course it shows active students, how many have a high score and the average result, without the name of any student.

## Tags

learning analytics, course dashboard, student engagement, early warning, student support, Bloom taxonomy, course reports, retention

## Links

- Source code: https://github.com/Fliega/MMSS
- Documentation: https://github.com/Fliega/MMSS#readme
- Issue tracker: https://github.com/Fliega/MMSS/issues
