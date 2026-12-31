# Moodle Modular Studio Suite: reference

## Features

### Shared data

- CourseForge tags questions and rubric criteria with Bloom levels and triggers an event when a blueprint is written.
- GradeFlow fills its comment bank from these rubrics and triggers an event with the scores per criterion.
- PulseBoard calculates mastery per student from both events and from quiz attempts on tagged questions.

### Suite panel

The settings page and the main page of each plugin show which of the other two are installed. Links appear only for users
who may open them.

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
