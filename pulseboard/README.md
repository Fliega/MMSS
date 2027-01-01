# PulseBoard for Moodle

A local plugin with learning analytics dashboards for courses, categories and the site, based on data that Moodle already
stores. PulseBoard is part of the [Moodle Modular Studio Suite](https://github.com/Fliega/MMSS/blob/main/README.md).

[![CI](https://github.com/Fliega/MMSS/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/MMSS/actions/workflows/ci.yml)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [Compatibility](#compatibility) · [Installation](#installation) ·
[Security and privacy](#security-and-privacy) · [Changelog](CHANGES.md) · [Support](https://github.com/Fliega/MMSS/blob/main/SUPPORT.md)

![Course dashboard with activity, mastery and watchlist](docs/screenshots/course.svg)

## Overview

PulseBoard reads the standard log in batches and stores the daily activity of each student. It combines this activity with
completion, deadlines and grades into a risk score that shows the factors behind it. Teachers can use it to find students
who may need support before the end of a course.

Questions, activities and rubric criteria with Bloom tags are used to calculate mastery per cognitive level. The score is a
heuristic with configurable weights. No model is trained, and the calculation takes place on the Moodle server.

## Features

### Course dashboard

- Active students, engagement trend and mastery per Bloom level in four bands
- Mastery heatmap per student
- Watchlist with the risk score and its factors: last access, engagement, missed milestones and grades
- Messages to selected students, called nudges, with a waiting period per course
- Notifications to teachers when a student moves into the high band

### Categories and site

- Dashboards for categories and the site; courses below a minimum number of students are left out
- Board pack as PDF and CSV
- Digests every week, every two weeks or every four weeks, for categories and the site with the board pack attached

### Data processing

- Log aggregation that continues where the last run stopped, with a limit per run
- Retention period for daily activity and nudges

## Screenshots

The images are drawn mockups with example data. They show the layout of the pages in the Boost theme.

**Category dashboard**

![Dashboard of a faculty with figures per course](docs/screenshots/faculty.svg)

## Compatibility

| | |
| --- | --- |
| Component | `local_pulseboard` |
| Install path | `local/pulseboard` |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL and MariaDB (tested) |
| Release | 1.1.0 |
| Dependencies | Standard log store (`logstore_standard`) and cron. Optional: CourseForge and GradeFlow |

Without the other plugins of the suite, mastery is calculated from quiz questions and activities that are tagged
`bloom:<level>` manually.

## Quality

Number and size of the tests, and what was not tested: see [Quality](https://github.com/Fliega/MMSS/blob/main/README.md#quality) in the README of the suite and its
[test plan](https://github.com/Fliega/MMSS/blob/main/docs/TEST_PLAN.md).

## Installation

1. Download this repository and copy the folder `pulseboard` to `local/pulseboard`
   (`public/local/pulseboard` in Moodle 5.1 and later).
2. Open *Site administration > Notifications* and complete the installation.
3. Open *Site administration > Plugins > Local plugins > Modular Studio Suite (MMSS) > PulseBoard*.

When the plugin is uninstalled, its tables, settings, caches and temporary files are removed. The standard log is not
changed.

## Quick start

1. Check the weights, the thresholds and the minimum number of students in the settings.
2. Wait for the scheduled tasks, or run them from the Moodle directory:

   ```bash
   php admin/cli/scheduled_task.php --execute='\local_pulseboard\task\aggregate_logs_task'
   php admin/cli/scheduled_task.php --execute='\local_pulseboard\task\compute_task'
   ```

3. In a course, open *More > PulseBoard*. Categories have a *PulseBoard* tab, and the site dashboard is under *Site
   administration > Reports*.

## Configuration

| Setting | Default | Purpose |
| --- | --- | --- |
| Enable PulseBoard | On | Navigation, pages and tasks |
| Days to read back on the first run | 30 | Start of the first aggregation |
| Log rows per run | 200,000 | Limit per aggregation run |
| Keep daily activity | 400 days | Retention of daily activity and nudges |
| Weights | 35, 25, 25, 15 | Last access, engagement, missed milestones, grades |
| Pass mark | 60 % | Course totals below it raise the score |
| Medium band and high band | 35 and 60 | Thresholds of the risk score |
| Alert teachers | On | Notification when a student moves into the high band |
| Minimum students per listed course | 5 | Smaller courses are left out of category and site figures |
| Watchlist length | 25 | Students in the watchlist and heatmap |
| Courses per roll-up | 200 | Limit for category and site dashboards |
| Nudge cool-down | 7 days | One nudge per student and course within this period |

### Scheduled tasks

| Task | Default schedule |
| --- | --- |
| Log aggregation | Every 30 minutes |
| Risk score and mastery | Daily after 02:00 |
| Digests | Monday at 07:00 |
| Cleanup | Daily after 04:00 |

## Capabilities

| Capability | Context | Default roles | Purpose |
| --- | --- | --- | --- |
| `local/pulseboard:viewcourse` | Course | Teacher, editing teacher, manager | Course dashboard |
| `local/pulseboard:viewwatchlist` | Course | Teacher, editing teacher, manager | Watchlist and heatmap |
| `local/pulseboard:viewidentities` | Course | Teacher, editing teacher, manager | Names instead of pseudonyms |
| `local/pulseboard:intervene` | Course | Editing teacher, manager | Send nudges |
| `local/pulseboard:viewdepartment` | Category | Manager | Faculty and department dashboards |
| `local/pulseboard:viewsite` | System | Manager | Site dashboard |
| `local/pulseboard:export` | Category | Manager | Board pack PDF and CSV |
| `local/pulseboard:receivedigest` | Course | Editing teacher, manager | Subscribe to digests |

## Web services

The dashboard uses AJAX functions that require a logged-in session. No external service or token is created.

| Function | Parameters | Returns |
| --- | --- | --- |
| `local_pulseboard_send_nudge` | `courseid`, `userids`, `message` | `sent`, `skipped` (cooldown, or not a student the sender may see) |
| `local_pulseboard_set_digest` | `contextid`, `frequency` (`off`, `weekly`, `biweekly`, `monthly`) | `subscribed` |

## Security and privacy

- The plugin stores daily activity counts, mastery, the risk score with its factors, nudges with sender and recipient, and
  digest subscriptions. The Privacy API exports and deletes this data.
- Students are shown with pseudonyms unless the viewer may see identities. The grades factor and the heatmap require the
  right to view all grades (`moodle/grade:viewall`).
- In courses with separate groups, teachers see only their own groups.
- Rubric scores of assignments with blind marking are left out until the identities are revealed.
- Dashboards above course level show no individual students and apply the minimum number of students per course.
- The data is not sent to external services.

## Backup and restore

Course backups contain mastery and nudges when user data is included. Daily activity and risk scores are not included; the
tasks calculate them again after a restore.

## Integration with the suite

- `\local_gradeflow\event\rubric_graded` updates the rubric mastery of the student.
- `\local_courseforge\event\blueprint_forged` starts a new calculation of the mastery of the course.
- Submitted quiz attempts are evaluated with the Bloom tags of the questions.

The event data is described in [UPGRADING.md](https://github.com/Fliega/MMSS/blob/main/UPGRADING.md).

## Known limitations

- The risk score is a heuristic and a starting point for a conversation with the student, not a prediction.
- The totals of categories and the site count enrolments: a student of three courses counts three times. They cover the
  courses up to the limit in *Courses per roll-up*.
- The fonts of Moodle have no Chinese, Japanese and Korean letters. For board packs with such course names, set a font for
  PDF files with `$CFG->pdfexportfont`.
- The dashboards have no filters for term, group or time period.
- Charts are bars with data tables and are not interactive.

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
