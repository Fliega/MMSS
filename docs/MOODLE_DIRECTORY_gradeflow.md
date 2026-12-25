# Listing for the Moodle plugins directory

## Name

GradeFlow: assignment grading with rubrics and shortcuts

## Short summary

Faster assignment grading for Moodle 4.5 to 5.3: submission and rubric side by side, keyboard shortcuts, reusable feedback comments and a report that compares graders. Grades are saved in the normal assignment and gradebook.

## Description

With 120 reports to mark, much of the time goes into waiting for the next file, scrolling to the rubric and typing a comment for the tenth time. A second problem appears later: two tutors have read the same criterion differently. GradeFlow is a separate grading page for Moodle assignments that deals with both.

### The grading page

The submission is on one side, the rubric or grade field and the feedback on the other. PDF files open in the viewer of the browser, online text is shown directly, and other files are offered as downloads. While you read, the next submissions are loaded in the background.

Everything can be done from the keyboard: change student, move between criteria, choose a level, search a comment, save and go on. Unsaved grades and feedback are kept in the browser until you save, which helps when the connection drops.

### Reusable comments and notes

- Keep your own feedback snippets, or share them with all graders of a course
- Search the comment bank while grading and insert a snippet
- Attach a note to a page of a submission; other graders of the assignment can see it, students cannot

If the site setting is switched on, site administrators can also publish snippets for every grader.

### Comparing graders

The calibration report shows the number of submissions, mean grade and spread for each grader, and the mean score for each rubric criterion. Criteria with a large gap between graders are marked. A gap can have good reasons, for example different groups, so treat it as a topic for a moderation meeting.

### Grades stay in Moodle

GradeFlow keeps no grades of its own. It saves through the assignment activity, so the gradebook, grade history and marking workflow continue to work. With blind marking, names and file names stay hidden from graders who may not see them. In assignments with separate groups, graders see only the students they have access to.

### Who can use what

Non-editing teachers, editing teachers and managers can grade here if they are also allowed to grade the assignment. Sharing snippets with a course, the calibration report and AI drafts are reserved for editing teachers and managers by default. Students do not see the plugin.

### Stored data and GDPR

The plugin stores snippets, notes on submissions and the preferences of each grader in your Moodle database. Unsaved drafts are held in the browser of the grader, so shared computers need some care. The Privacy API is implemented: snippets, notes and preferences can be exported and deleted. When a grader's data is deleted, notes on students stay without the grader's name. Without AI drafts, no data leaves the site.

### Optional AI feedback drafts

If the administrator has set up a provider under Site administration > AI, a button can draft feedback. The request contains the chosen rubric levels, the notes and the snippets. The submission and its files are not sent, and the name and email address of the student are removed if a grader typed them. Other personal details in a note are not recognised, so leave them out. The text appears as a draft that the grader edits and saves. AI drafts can be switched off for the site.

### Suite

GradeFlow belongs to the Moodle Modular Studio Suite (MMSS). It needs neither of the other two plugins.

- `local_courseforge` (Optional): builds courses from teaching documents. Its rubric levels can be added to the comment bank, and its privacy filter and cost limits then also apply to AI feedback drafts.
- `local_pulseboard` (Optional): course dashboards. It uses rubric scores from GradeFlow to show results for each Bloom level.

### First steps

1. Install the plugin and complete the upgrade.
2. Check the settings under Site administration > Plugins > Local plugins > Modular Studio Suite (MMSS) > GradeFlow.
3. In a course, open GradeFlow in the course navigation and choose an assignment.
4. Open the list of keyboard shortcuts on the grading page.

### When to use the standard grader

- Assignments graded with a marking guide or a scale are not supported.
- Group submissions should be graded there too, because this page reads individual submissions.
- Notes belong to a page and cannot be drawn on the document. For that, use Annotate PDF in Moodle.
- Word and other office files are not converted for display.

GradeFlow is a beta release. Test it with a copy of a real assignment before a large marking round.

## Tags

assignment grading, rubric, marking, feedback comments, comment bank, keyboard shortcuts, moderation, grading workflow

## Links

- Source code: https://github.com/Fliega/MMSS
- Documentation: https://github.com/Fliega/MMSS#readme
- Issue tracker: https://github.com/Fliega/MMSS/issues
