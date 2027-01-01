# GradeFlow for Moodle

A local plugin that provides a grading workspace for Moodle assignments, with submission and rubric side by side and full
keyboard control. GradeFlow is part of the [Moodle Modular Studio Suite](https://github.com/Fliega/MMSS/blob/main/README.md).

[![CI](https://github.com/Fliega/MMSS/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/MMSS/actions/workflows/ci.yml)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [Compatibility](#compatibility) · [Installation](#installation) ·
[Keyboard shortcuts](#keyboard-shortcuts) · [Changelog](CHANGES.md) · [Support](https://github.com/Fliega/MMSS/blob/main/SUPPORT.md)

![Grading workspace with a submission and the rubric side by side](docs/screenshots/workspace.svg)

## Overview

Grading a large number of submissions involves repeated steps: opening the next submission, waiting for the file, finding
the rubric and writing similar comments. GradeFlow shows the submission next to the rubric and loads the next submissions
while the current one is being read.

Grades are saved through the assignment API of Moodle. The gradebook, the marking workflow and notifications therefore
behave as they do with the standard grader.

## Features

### Workspace

- PDF files in the viewer of the browser, online text inline, and other files as downloads
- Rubric or grade field with feedback next to the submission
- Submissions loaded ahead, two by default, including PDF files up to a memory limit
- Drafts of unsaved grades and feedback in the browser
- Private notes of the grader for a page of a submission
- In team assignments, one grade for the whole team or for one person, see [the reference](https://github.com/Fliega/MMSS/blob/main/docs/reference.md#grades-for-teams)

### Feedback

- Comment bank with personal, course and site snippets, search and usage counts
- Snippets from the rubrics of CourseForge
- Optional AI drafts from the selected levels, notes and snippets, with a choice of tone; a draft is used only when the
  grader saves it

### Quality

- Calibration report with the mean scores of the graders per rubric criterion; differences above a threshold are marked
- Support for blind marking: identities stay hidden and file names are replaced, unless the grader may view them

## Screenshots

The images are drawn mockups with example data. They show the layout of the pages in the Boost theme.

**Calibration report**

![Calibration report with mean scores per grader and criterion](docs/screenshots/calibration.svg)

## Compatibility

| | |
| --- | --- |
| Component | `local_gradeflow` |
| Install path | `local/gradeflow` |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL and MariaDB (tested) |
| Release | 1.1.0 |
| Dependencies | `mod_assign`. Optional: CourseForge and PulseBoard |

Feedback drafts require a text generation provider in the Moodle AI subsystem.

## Quality

Number and size of the tests, and what was not tested: see [Quality](https://github.com/Fliega/MMSS/blob/main/README.md#quality) in the README of the suite and its
[test plan](https://github.com/Fliega/MMSS/blob/main/docs/TEST_PLAN.md).

## Installation

1. Download this repository and copy the folder `gradeflow` to `local/gradeflow`
   (`public/local/gradeflow` in Moodle 5.1 and later).
2. Open *Site administration > Notifications* and complete the installation.
3. Open *Site administration > Plugins > Local plugins > Modular Studio Suite (MMSS) > GradeFlow*.

When the plugin is uninstalled, snippets, notes, preferences and caches are removed. Grades and feedback stay in the
assignments.

## Quick start

1. In a course, open *More > GradeFlow*. The page lists all assignments with their grading progress.
2. Select **Grade** next to an assignment, or open the *GradeFlow* tab in the navigation of the assignment.

### Keyboard shortcuts

| Key | Action |
| --- | --- |
| `J`, `K` | Next and previous student |
| `[`, `]` | Previous and next criterion |
| `1` to `9` | Select a level |
| `/` | Search the snippets |
| `Ctrl+Enter` or `Cmd+Enter` | Save, and open the next student if automatic advance is on |
| `Esc` | Leave a text field, so that the shortcuts work again |

## Configuration

| Setting | Default | Purpose |
| --- | --- | --- |
| Enable GradeFlow | On | Navigation, pages and web services |
| Students loaded ahead | 2 | Default that graders can change |
| Maximum students loaded ahead | 5 | Upper limit for graders |
| Site-wide snippets | Off | Site administrators can publish snippets for all graders |
| Fill comment banks from CourseForge rubrics | On | Adds level descriptions as course snippets |
| AI feedback drafts | On | Shows the button for drafts if a provider is available |
| Feedback tone | Warm | Default that graders can change |
| AI drafts per grader and hour | 60 | Limit when CourseForge is not used; 0 means no limit |
| Calibration gap | 15 % | Difference from which a criterion is marked |

## Capabilities

| Capability | Context | Default roles | Purpose |
| --- | --- | --- | --- |
| `local/gradeflow:grade` | Activity | Teacher, editing teacher, manager | Use the workspace (also needs `mod/assign:grade`) |
| `local/gradeflow:useai` | Activity | Editing teacher, manager | Request AI feedback drafts |
| `local/gradeflow:sharecomments` | Course | Editing teacher, manager | Publish snippets to the whole course |
| `local/gradeflow:calibrate` | Activity | Editing teacher, manager | View the calibration report |

## Web services

The workspace uses AJAX functions that require a logged-in session. No external service or token is created.

| Function | Parameters | Returns |
| --- | --- | --- |
| `local_gradeflow_get_manifest` | `cmid` | students in grading order with `submitted` and `graded` flags, totals |
| `local_gradeflow_get_submission` | `cmid`, `userid` | status, files (`name`, `url`, `mimetype`, `ispdf`), online text, current grade with `gradetime`, rubric state, notes, `team` in team assignments |
| `local_gradeflow_save_grade` | `cmid`, `userid`, `grade`, `levels`, `feedback`, `gradetime`, `wholeteam`, `members`, `replace` | saved grade, `gradetime`, `gradedcount`, `total`, `refused`, `conflicts`, `team` |
| `local_gradeflow_list_comments` | `cmid`, `query` | snippets with scope and usage |
| `local_gradeflow_save_comment` | `cmid`, `text`, `scope`, `hint`, `id` | the snippet |
| `local_gradeflow_use_comment` | `cmid`, `id` | `counted` |
| `local_gradeflow_delete_comment` | `cmid`, `id` | `deleted` |
| `local_gradeflow_save_note` | `cmid`, `userid`, `page`, `type`, `text` | notes of the submission |
| `local_gradeflow_delete_note` | `cmid`, `id` | `deleted` |
| `local_gradeflow_draft_feedback` | `cmid`, `userid`, `levels`, `notes`, `snippets` | draft `text` |
| `local_gradeflow_save_prefs` | `autoadvance`, `aitone`, `prefetchcount` | saved preferences |

## Security and privacy

- Snippets and notes are stored with their author, and preferences per grader. The Privacy API exports and deletes them.
  Shared snippets stay for the other graders: when the author is deleted or asks for deletion, only the name is removed.
- For a feedback draft, the AI provider receives the selected rubric levels, the notes and the snippets of the grader. The
  submission and its files are never sent. The name and e-mail address of the student are removed if a grader typed them.
- When CourseForge is available, drafts use its allowances, redaction and audit ledger.
- With separate groups, graders see only the students they may access. Events are anonymous during blind marking.

## Backup and restore

Course backups contain the course snippets. Notes are included when user data is included. Personal snippets belong to the
user and are not part of course backups.

## Integration with the suite

- The event `\local_gradeflow\event\rubric_graded` contains the scores per criterion and the Bloom tags. PulseBoard uses it
  for mastery.
- GradeFlow observes `\local_courseforge\event\blueprint_forged` and adds course snippets from the new rubrics.

The event data is described in [UPGRADING.md](https://github.com/Fliega/MMSS/blob/main/UPGRADING.md).

## Known limitations

- Notes refer to a page and are not drawn on the document. The *Annotate PDF* feedback type of Moodle can be used in
  addition.
- DOCX and other office files are offered as downloads and are not converted on the server.
- Saving waits for the server. Unsaved work is protected by drafts in the browser.
- Rubrics and point grades are supported. For assignments with a marking guide, a scale without a rubric or several
  markers, the workspace links to the standard grading page.
- A grade for the whole team needs a grader who may grade every member. Notes and annotated PDF files stay with the person they
  were made for.
- Blind marking hides names on the page, but the address of a submitted file contains its real name, and the web services contain
  the user id. The grading page of Moodle does the same.

## Roadmap

Planned work is listed in the [roadmap of the suite](https://github.com/Fliega/MMSS/blob/main/ROADMAP.md).

## Support and contributing

- Questions, bug reports and feature requests: [SUPPORT.md](https://github.com/Fliega/MMSS/blob/main/SUPPORT.md)
- Security problems: [SECURITY.md](https://github.com/Fliega/MMSS/blob/main/SECURITY.md)
- Development and pull requests: [CONTRIBUTING.md](https://github.com/Fliega/MMSS/blob/main/CONTRIBUTING.md)
- Version history: [CHANGES.md](CHANGES.md)

## License

Copyright 2026 [Fliega](http://fliega.com). Licensed under the [GNU General Public License v3 or later](LICENSE).
Provided without warranty; use at your own risk.
