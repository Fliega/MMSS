# Moodle Modular Studio Suite: reference

## Features

### Shared data

- CourseForge tags questions and rubric criteria with Bloom levels and triggers an event when a blueprint is written.
- GradeFlow fills its comment bank from these rubrics and triggers an event with the scores per criterion.
- PulseBoard calculates mastery per student from both events and from quiz attempts on tagged questions.

### Suite panel

The settings page and the main page of each plugin show which of the other two are installed. Links appear only for users
who may open them.

### Grades for teams

In an assignment where students submit in groups, GradeFlow shows the members of the team next to *Save and next*, and a choice:

- *Whole team*: every member gets the grade or the rubric, and the feedback. This is where the choice starts, as with *Apply grades and
  feedback to entire group* in Moodle.
- *Only this person*: the others keep what they have. The choice starts here when a member has another grade or feedback, or a grade that
  cannot be changed. The page says who it is.

What happens when the whole team is saved:

| Situation | Result |
| --- | --- |
| A member has another grade or feedback | Nothing is saved yet. A question shows the names and grades. It comes back when one of them changes again before the answer |
| A grade is locked, overridden or, from Moodle 5.2 on, already released | Nothing is saved, and the message names the person. Feedback alone can still be changed |
| The grader may not see or grade a member (separate groups, another marker) | *Whole team* is not available. The page gives the number of these members and no names |
| Somebody joined or left the team after the page was opened | Nothing is saved, and the page shows the new list. Who has left gets no grade |
| Moodle cannot write one of the grades | Nobody gets the new grade |

- Students in no team, or in several, belong to the default group of Moodle. They can get one grade together once that group has
  submitted, and not at all when the assignment requires a group.
- When all members have to submit, the list shows who did not. The grade is for them as well, as in Moodle.
- The gradebook, the log and the notifications treat every member like somebody who was graded alone. The marking workflow state stays as
  it is. The calibration report counts the grade once.
- Notes of the graders and annotated PDF files are not copied to the other members.

### Blind marking in GradeFlow

The list, the members of a team, file names and messages show "Participant 123" instead of names, and the name of a team is left out.
Two technical places still tell who it is, as on the grading page of Moodle: the address of a submitted file contains its real name, and
addresses and web services contain the user id. Ask students to leave their names out of file names if that matters.

## Compatibility

| | |
| --- | --- |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL and MariaDB (tested) |
| Release | CourseForge, GradeFlow and PulseBoard 1.1.0 |
| Dependencies | None. Optional: a text generation provider in the Moodle AI subsystem |

Only the generation of blueprints in CourseForge and the feedback drafts in GradeFlow use AI. All other functions work
without a provider.

## Installation

1. Download this repository and copy each plugin folder that is needed to the `local` directory of Moodle
   (`public/local` in Moodle 5.1 and later). The folder names stay the same.
2. Open *Site administration > Notifications* and complete the installation.
3. Configure the plugins under *Site administration > Plugins > Local plugins > Modular Studio Suite (MMSS)*.

| Folder | Install path |
| --- | --- |
| `courseforge/` | `local/courseforge` |
| `gradeflow/` | `local/gradeflow` |
| `pulseboard/` | `local/pulseboard` |

When a plugin is uninstalled, its tables, settings, files and caches are removed.

## Security and privacy

- Each plugin implements the Privacy API for the data it stores.
- CourseForge sends the redacted text of the uploaded documents and the instructions of the author to the AI provider.
- GradeFlow sends the selected rubric levels, notes and snippets of the grader for a feedback draft, not the submission.
- PulseBoard calculates its figures on the Moodle server and does not use AI.

The READMEs of the plugins describe capabilities, web services, stored data and limitations.
