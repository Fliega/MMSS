# Moodle Modular Studio Suite (MMSS)

Three local plugins for Moodle: course creation from teaching material, grading of assignments, and learning analytics.

[![CI](https://github.com/Fliega/MMSS/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/MMSS/actions/workflows/ci.yml)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Plugins](#plugins) · [Compatibility](#compatibility) · [Installation](#installation) · [Roadmap](ROADMAP.md) ·
[Upgrading and public interfaces](UPGRADING.md) · [Support](SUPPORT.md)

![CourseForge studio with a staged course blueprint](docs/screenshots/courseforge-studio.svg)

## Overview

The suite covers three steps of teaching with Moodle. CourseForge prepares course content from existing documents,
GradeFlow provides a workspace for grading assignments, and PulseBoard shows activity, mastery and early warning signs.

Each plugin installs and works on its own, and none declares another as a dependency. When several are installed, they
detect each other and exchange data through Moodle events.

## Plugins

| Plugin | Component | Purpose |
| --- | --- | --- |
| [CourseForge](courseforge/README.md) | `local_courseforge` | Creates a course blueprint from teaching material with an AI provider. Teachers review it before it is written into the course. Includes allowances, redaction and an audit ledger. |
| [GradeFlow](gradeflow/README.md) | `local_gradeflow` | Grading workspace for assignments with submission and rubric side by side, keyboard shortcuts, a comment bank and a calibration report. |
| [PulseBoard](pulseboard/README.md) | `local_pulseboard` | Dashboards for courses, categories and the site, with mastery per Bloom level, a watchlist, messages to students, digests and PDF or CSV export. |

## Features

### Shared data

- CourseForge tags questions and rubric criteria with Bloom levels and triggers an event when a blueprint is written.
- GradeFlow fills its comment bank from these rubrics and triggers an event with the scores per criterion.
- PulseBoard calculates mastery per student from both events and from quiz attempts on tagged questions.

### Suite panel

The settings page and the main page of each plugin show which of the other two are installed. Links appear only for users
who may open them.

## Screenshots

The images are drawn mockups with example data. They show the layout of the pages in the Boost theme.

**GradeFlow workspace**

![GradeFlow workspace with a submission and the rubric side by side](docs/screenshots/gradeflow-workspace.svg)

**PulseBoard course dashboard**

![PulseBoard course dashboard with activity, mastery and watchlist](docs/screenshots/pulseboard-course.svg)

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

## Quality

Version 1.1.0 of all three plugins, 26 and 27 December 2026:

| What | How much |
| --- | --- |
| Unit tests | 136 tests with 595 checks (54, 43 and 39 tests), on Moodle 5.3 with PostgreSQL and MariaDB, and on Moodle 4.5 with PostgreSQL |
| Browser tests | 9 scenarios in Chrome and in Firefox on Moodle 5.3, in Chrome on Moodle 4.5 |
| Size | 240 students with 220 submissions graded one after the other; a course with 300 students and 58,800 log entries; 146 courses in one board pack |
| Figures | Grades compared with the gradebook, activity and mastery compared with separate database counts |
| Local model | Three blueprints with `qwen2.5:7b`, 115 to 154 seconds each |
| Failures | AI server stopped, hanging, answering with an error, empty, or with malformed or malicious text; ended sessions; two people at once |
| Rights | Every page as student, tutor of one group, tutor without a group, teacher, manager and administrator |
| Alone and together | Each plugin without the other two, and all three together |
| Update | From 1.0.2, 1.0.2 and 1.0.3 with 420 grades, 540 scores, blueprints, notes and subscriptions: unchanged by the update |

The code is the same as in the versions 1.0.3 (CourseForge, GradeFlow) and 1.0.4 (PulseBoard), from which the figures of the
trials come. Not tested: paid AI services, larger models, Safari, screen readers and real phones. These figures do not
replace a trial on your own site. The [test plan](docs/TEST_PLAN.md) has all cases, the test data and the measured times.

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

## Roadmap

Planned work is listed in [ROADMAP.md](ROADMAP.md).

## Support and contributing

- Questions, bug reports and feature requests: [SUPPORT.md](SUPPORT.md)
- Security problems: [SECURITY.md](SECURITY.md)
- Development and pull requests: [CONTRIBUTING.md](CONTRIBUTING.md)
- Version history: [CourseForge](courseforge/CHANGES.md), [GradeFlow](gradeflow/CHANGES.md), [PulseBoard](pulseboard/CHANGES.md)

## License

Copyright 2026 [Fliega](https://github.com/Fliega). Licensed under the [GNU General Public License v3 or later](LICENSE).
Provided without warranty; use at your own risk.
