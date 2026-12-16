<!--
  local_gradeflow README.
  @copyright 2026 Fliega {@link https://github.com/Fliega}
  @author    Fliega
  @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->
# GradeFlow

A fast, keyboard-driven grading workspace for Moodle assignments. Part of the [MMSS suite](../README.md).

![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
![CI](https://github.com/Fliega/mmss/actions/workflows/ci.yml/badge.svg)
![License GPL v3+](https://img.shields.io/badge/license-GPL%20v3%2B-blue)

Grading a stack of 120 reports is mostly waiting and clicking: open the next submission, wait for the file, scroll to the rubric, retype the same comment. GradeFlow puts the submission and the rubric side by side, loads the next submissions while the grader reads the current one, and lets the grader do everything from the keyboard. Grades are written through the assignment API, so the gradebook, marking workflow and notifications behave as with the core grader.

## Features

- **Split-screen workspace**: submission files (PDF in the browser's viewer, other files as downloads, online text inline) next to the rubric or the grade field and feedback.
- **Prefetching**: the next N submissions (default 2, adjustable per grader within an admin limit) are loaded in the background, including PDFs as local object URLs with a memory cap.
- **Keyboard shortcuts**: `J`/`K` next and previous student, `[` `]` move between criteria, `1` to `9` pick a level, `/` search snippets, `Ctrl+Enter` save and go to the next student, `Esc` close panels.
- **Drafts** of unsaved grades and feedback are kept in the browser, so a lost connection does not lose work.
- **Comment bank** with personal, course and site snippets, usage counts and search. Snippets can be seeded from CourseForge rubrics.
- **Page notes**: graders pin private notes to a page of a submission and can pull them into an AI draft.
- **AI feedback drafts** through the Moodle AI subsystem, built from the selected levels, notes and snippets, with an hourly limit per grader and a choice of tone. Drafts are only suggestions; nothing is sent until the grader saves.
- **Calibration report** comparing graders' mean scores per rubric criterion, flagging gaps above a configurable threshold.
- Respects blind marking: identities stay hidden unless the grader may view blind details, and file names are replaced.
- Events for every action, full privacy provider, backup and restore of course snippets and (with user data) notes.

## Use cases

- A tutor team grades 300 lab reports in "Advanced Networking" with a shared course snippet set and checks consistency in the calibration report before releasing grades.
- Lena Müller grades essays in "Wissenschaftliches Schreiben" without touching the mouse and uses AI drafts as a starting point for longer feedback.

## Screenshots

![Grading workspace](docs/screenshots/workspace.svg)
![Calibration report](docs/screenshots/calibration.svg)

Mockups drawn to look like Moodle 5.x with the Boost theme.

## Requirements

- Moodle 4.5 LTS to 5.3, `mod_assign`.
- Optional: a text generation provider in the Moodle AI subsystem for feedback drafts.
- Optional: CourseForge (comment bank seeding) and PulseBoard (mastery from rubric grades). Both are detected at runtime.

## Installation

1. Copy this folder to `local/gradeflow` (`public/local/gradeflow` on Moodle 5.1+), or upload `gradeflow.zip` under Site administration > Plugins > Install plugins.
2. Run the upgrade from Site administration > Notifications.
3. Settings: Site administration > Plugins > Local plugins > Modular Studio Suite (MMSS) > GradeFlow.

### Quick start

1. In a course, open More > GradeFlow to see all assignments with grading progress.
2. Press Grade next to an assignment, or use the GradeFlow tab in the assignment's secondary navigation.
3. Open Keyboard shortcuts in the workspace for the key list.

### Uninstalling

Uninstall from Site administration > Plugins > Plugins overview. Snippets, notes, preferences and caches are removed. Grades and feedback stay in the assignments, because they were saved there.

## Capabilities

| Capability | Context | Default roles | Purpose |
|---|---|---|---|
| `local/gradeflow:grade` | module | teacher, editingteacher, manager | Use the workspace (also needs `mod/assign:grade`) |
| `local/gradeflow:useai` | module | editingteacher, manager | Request AI feedback drafts |
| `local/gradeflow:sharecomments` | course | editingteacher, manager | Publish snippets to the whole course |
| `local/gradeflow:calibrate` | module | editingteacher, manager | View the calibration report |

## Web services

Session AJAX functions used by the workspace (`ajax => true`, login required). No external service is created because there is no external consumer.

| Function | Parameters | Returns |
|---|---|---|
| `local_gradeflow_get_manifest` | `cmid` | students in grading order with `submitted` and `graded` flags, totals |
| `local_gradeflow_get_submission` | `cmid`, `userid` | status, files (`name`, `url`, `mimetype`, `ispdf`), online text, current grade, rubric state, notes |
| `local_gradeflow_save_grade` | `cmid`, `userid`, `grade`, `levels`, `feedback` | saved grade, `gradedcount`, `total` |
| `local_gradeflow_list_comments` | `cmid`, `query` | snippets with scope and usage |
| `local_gradeflow_save_comment` | `cmid`, `text`, `scope`, `hint`, `id` | the snippet |
| `local_gradeflow_use_comment` | `cmid`, `id` | `counted` |
| `local_gradeflow_delete_comment` | `cmid`, `id` | `deleted` |
| `local_gradeflow_save_note` | `cmid`, `userid`, `page`, `type`, `text` | notes of the submission |
| `local_gradeflow_delete_note` | `cmid`, `id` | `deleted` |
| `local_gradeflow_draft_feedback` | `cmid`, `userid`, `levels`, `notes`, `snippets` | draft `text` |
| `local_gradeflow_save_prefs` | `autoadvance`, `aitone`, `prefetchcount` | saved preferences |

Errors use the plugin's language strings, for example `error:rubricincomplete` or `error:ratelimit`.

## Privacy

Snippets and notes are stored with their author; preferences per grader. The privacy provider exports and deletes them for a user or a context. AI drafts send the rubric selection, the grader's notes and snippets to the AI provider, never the submission file. The student's name and e-mail address are removed from the prompt if a grader typed them into a note.

## Suite integration

- Fires `\local_gradeflow\event\rubric_graded` with per-criterion scores and Bloom tags; PulseBoard uses it for mastery.
- Listens to `\local_courseforge\event\blueprint_forged` and seeds course snippets from the new rubrics (setting `seedfromcourseforge`).

See [UPGRADING.md](../UPGRADING.md) for the payloads.

## Known limitations

- PDFs open in the browser's built-in viewer; notes are anchored to a page, not drawn on the document. For drawn annotations use core's "Annotate PDF" feedback plugin alongside.
- DOCX and other office files are offered as downloads, not converted on the server.
- Saving waits for the server; unsaved work is protected by local drafts rather than optimistic updates.
- Rubrics and point grades are supported. Assignments that use a marking guide or a scale should be graded in the core grader.

## Roadmap

See [ROADMAP.md](../ROADMAP.md).

## License

GNU GPL v3 or later. Author: [Fliega](https://github.com/Fliega).

Use at your own risk.
