<!--
  local_pulseboard README.
  @copyright 2026 Fliega {@link https://github.com/Fliega}
  @author    Fliega
  @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->
# PulseBoard

Learning analytics for teachers, departments and leadership, built on data Moodle already has. Part of the [MMSS suite](../README.md).

![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
![CI](https://github.com/Fliega/mmss/actions/workflows/ci.yml/badge.svg)
![License GPL v3+](https://img.shields.io/badge/license-GPL%20v3%2B-blue)

Teachers usually find out that a student has dropped off when the exam results come in. PulseBoard reads the standard log in small batches, keeps daily activity per student, and combines it with completion, deadlines and grades into an explainable risk score. It also turns Bloom-tagged quiz questions and rubric criteria into mastery per cognitive level, so a course can see whether students can apply and analyse, not only remember.

## Features

- **Course dashboard**: active students, engagement trend, mastery per Bloom level (Exemplary, Proficient, Developing, At risk) and a per-student mastery heatmap.
- **Early-warning watchlist**: score from four weighted signals (recency 35, engagement 25, missed milestones 25, grades 15, all adjustable), shown with the factors behind it. Pseudonymous unless the viewer may see identities. The grades signal and the heatmap need the right to view all grades. In courses with separate groups, teachers see only their own groups.
- **Nudges**: send a message to selected students through Moodle messaging, with a per-course cooldown.
- **Risk alerts** to teachers when a student moves into the high band.
- **Faculty and site dashboards**: category and site roll-ups with k-anonymity (courses below the minimum cohort size are left out) and cached figures.
- **Digests**: teachers and leads subscribe per course, category or site, weekly, every two weeks or every four weeks. Category and site digests carry the board pack as a PDF attachment.
- **Board pack** export as PDF and CSV (formula characters neutralised).
- **Watermarked log aggregation** with a backfill window and a batch limit, so large logs are processed over several runs without long locks.
- Events for every action, full privacy provider, backup and restore of mastery and nudges.

## Use cases

- James Carter sees on Monday that six students of "Grundlagen der Statistik" have not opened the course for ten days, checks why, and nudges them in one step.
- A dean receives the faculty board pack every four weeks and compares engagement across programmes without seeing individual students.
- A programme lead checks whether the "Advanced Networking" labs actually move students from Understand to Apply.

## Screenshots

![Course dashboard](docs/screenshots/course.svg)
![Faculty dashboard](docs/screenshots/faculty.svg)

Mockups drawn to look like Moodle 5.x with the Boost theme.

## Requirements

- Moodle 4.5 LTS to 5.3 with the standard log store enabled (`logstore_standard`).
- Cron running; the dashboards fill after the first aggregation run.
- Optional: CourseForge (Bloom tags on generated content) and GradeFlow (rubric mastery). Without them, mastery comes from quiz questions and activities tagged `bloom:<level>` by hand.

## Installation

1. Copy this folder to `local/pulseboard` (`public/local/pulseboard` on Moodle 5.1+), or upload `pulseboard.zip` under Site administration > Plugins > Install plugins.
2. Run the upgrade from Site administration > Notifications.
3. Settings: Site administration > Plugins > Local plugins > Modular Studio Suite (MMSS) > PulseBoard.

### Quick start

1. Check the risk weights, thresholds and k-anonymity value in the settings.
2. Let cron run the aggregation task once (or run `admin/cli/scheduled_task.php --execute='\local_pulseboard\task\aggregate_logs_task'`), then the compute task.
3. In a course, open More > PulseBoard. Category pages get a PulseBoard tab for users with the department capability, and the site dashboard is under Site administration > Reports.

Scheduled tasks: log aggregation every 30 minutes, risk and mastery at 02:00, digests on Monday at 07:00, cleanup daily. All can be changed under Scheduled tasks.

### Uninstalling

Uninstall from Site administration > Plugins > Plugins overview. All PulseBoard tables, settings, caches and temporary files are removed. The standard log is not touched.

## Capabilities

| Capability | Context | Default roles | Purpose |
|---|---|---|---|
| `local/pulseboard:viewcourse` | course | teacher, editingteacher, manager | Course dashboard |
| `local/pulseboard:viewwatchlist` | course | teacher, editingteacher, manager | Watchlist and heatmap |
| `local/pulseboard:viewidentities` | course | teacher, editingteacher, manager | Names instead of pseudonyms |
| `local/pulseboard:intervene` | course | editingteacher, manager | Send nudges |
| `local/pulseboard:viewdepartment` | category | manager | Faculty and department dashboards |
| `local/pulseboard:viewsite` | system | manager | Site dashboard |
| `local/pulseboard:export` | category | manager | Board pack PDF and CSV |
| `local/pulseboard:receivedigest` | course | editingteacher, manager | Subscribe to digests |

## Web services

Session AJAX functions (`ajax => true`, login required). No external service is created.

| Function | Parameters | Returns |
|---|---|---|
| `local_pulseboard_send_nudge` | `courseid`, `userids`, `message` | `sent`, `skipped` (cooldown, or not a student the sender may see) |
| `local_pulseboard_set_digest` | `contextid`, `frequency` (`off`, `weekly`, `biweekly`, `monthly`) | `subscribed` |

## Privacy

PulseBoard stores derived data per student (daily activity counts, mastery, risk score and factors), nudges with sender and recipient, and digest subscriptions. The privacy provider exports and deletes all of them. Rubric scores of assignments with blind marking are left out until the identities are revealed. Roll-ups above course level never show individuals and respect the k-anonymity setting.

## Suite integration

- Listens to `\local_gradeflow\event\rubric_graded` and updates rubric mastery for the student.
- Listens to `\local_courseforge\event\blueprint_forged` and rebuilds mastery for the course.
- Listens to quiz attempt submissions and reads Bloom tags on the questions.

See [UPGRADING.md](../UPGRADING.md) for the payloads.

## Known limitations

- No filters by term, group or time window on the dashboards yet.
- Charts are CSS bars with data tables rather than interactive SVG charts.
- Daily activity and risk scores are derived data and are not part of course backups; they are rebuilt by the tasks after a restore.
- The risk score is a heuristic to start a conversation, not a prediction model.

## Roadmap

See [ROADMAP.md](../ROADMAP.md).

## License

GNU GPL v3 or later. Author: [Fliega](https://github.com/Fliega).

Use at your own risk.
