<!--
  MMSS upgrade notes and public interfaces.
  @copyright 2026 Fliega {@link https://github.com/Fliega}
  @author    Fliega
  @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->
# Upgrading and public interfaces

This file lists what other code may rely on: the events the plugins share, the Bloom tag convention and the suite helper. Anything not listed here is internal and may change without notice. Changes to the items below are announced here with the release that makes them.

## 1.0.0

First release of all three plugins. No upgrade steps from earlier public versions.

If a site has an earlier build of a plugin with a different table layout, the first upgrade step renames the differing tables (`lcfold_*`, `lgfold_*`, `lpbold_*`, data kept), creates them again from `install.xml`, and the uninstaller drops the renamed copies.

## 1.0.1

- `\local_gradeflow\event\rubric_graded` and the other GradeFlow events in an assignment are anonymous (`anonymous = 1`) while blind marking is on and the identities are not revealed. Observers that store scores per student should ignore anonymous events. PulseBoard does, and reads the rubric scores after the identities are revealed.
- `suite::can_open()` is new. The suite panel links a sibling only when the user may open it.
- `local_pulseboard_send_nudge` accepts and returns the numbers shown on the dashboard instead of user ids when the sender may not see identities.

## Bloom tag convention

- Questions and activities: a core tag `bloom:<level>`.
- Rubric criteria: the description ends with `[bloom:<level>]`.
- Levels, lowest to highest: `remember`, `understand`, `apply`, `analyze`, `evaluate`, `create`. British spellings (`analyse`) are accepted on input.

The convention works without CourseForge; tagging by hand is enough for PulseBoard.

## Events

### `\local_courseforge\event\blueprint_forged`

Fired in the course context after a blueprint was written into the course.

| Field | Content |
|---|---|
| `objectid` | blueprint id (`local_courseforge_blueprints`) |
| `courseid` | target course |
| `userid` | author, or 0 when forged by the ad hoc task (`other['automatic']` is then true) |
| `other['sections']`, `other['activities']`, `other['questions']` | counts of created items |
| `other['assigncmids']` | course module ids of created assignments (int[]) |
| `other['categoryids']` | question bank categories used (int[]) |
| `other['bloom']` | map of level to number of tagged items |

Observed by GradeFlow (comment bank seeding) and PulseBoard (mastery rebuild).

### `\local_gradeflow\event\rubric_graded`

Fired in the assignment's module context after a rubric grade was saved in GradeFlow.

| Field | Content |
|---|---|
| `objectid` | `assign_grades` id |
| `relateduserid` | the student |
| `userid` | the grader |
| `anonymous` | 1 while the assignment uses blind marking and the identities are not revealed |
| `other['criterion_scores']` | list of `{criterionid, score, maxscore, bloom}`; `bloom` is null for untagged criteria |

Observed by PulseBoard (criterion mastery).

## Suite helper

Each plugin ships `\local_<plugin>\suite` with the same static methods:

- `is_installed(string $name): bool` and `is_available(string $name): bool` (installed and enabled), where `$name` is `courseforge`, `gradeflow` or `pulseboard`.
- `entry_url(string $name, \context $context): ?\moodle_url`: where a user in that context would open the sibling, or null.
- `can_open(string $name, \context $context): bool`: whether the current user has the capability for that page. Call it only for available members.
- `render_panel(\context $context, bool $compact = false): string`: the suite panel shown on settings and main pages.

The helpers only use `core_component` and plugin config; none of the plugins declares another as a dependency.
