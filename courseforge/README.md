# CourseForge for Moodle

A local plugin that turns teaching material into a course blueprint, which teachers review and edit before it is written
into the course. CourseForge is part of the [Moodle Modular Studio Suite](https://github.com/Fliega/MMSS/blob/main/README.md).

[![CI](https://github.com/Fliega/MMSS/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/MMSS/actions/workflows/ci.yml)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [Compatibility](#compatibility) · [Installation](#installation) ·
[Security and privacy](#security-and-privacy) · [Changelog](CHANGES.md) · [Support](https://github.com/Fliega/MMSS/blob/main/SUPPORT.md)

![Studio with a staged blueprint](docs/screenshots/studio.svg)

## Overview

Building a course from a syllabus includes copying text into pages, writing quiz questions and setting up rubrics.
CourseForge reads the documents, requests a structured blueprint from the AI provider of the site and shows it on a canvas.
Teachers edit, regenerate or remove single items. After the review, the blueprint is written into the course as Moodle
sections, activities, rubrics and questions.

Administrators control cost and data through allowances per role, redaction of personal data and an audit ledger.

## Features

### Blueprints

- Sources: PDF with a text layer, DOCX, PPTX, ODT, ODP, HTML, Markdown and plain text, read on the server
- Parameters for the pedagogical model (Bloom's taxonomy, constructive alignment, problem-based learning, CEFR levels),
  sections, level, language, outputs and instructions
- Prompt Library with shared templates
- Canvas with course structure, rubrics, question bank and source mapping; each item can be edited, regenerated or removed

### Course content

- Sections, pages, books and assignments with rubrics
- Multiple choice, true/false, short answer and essay questions in a question bank category of the course
- Bloom tags on questions, activities and rubric criteria
- Export of the staged questions as Moodle XML
- Large blueprints are processed in the background, with a notification at the end

### Governance

- Daily allowances for cost and items per role, and cost per call calculated from token counts
- Restricted sources, which are sent only when all enabled text generation providers are marked as on-premise
- Audit ledger with linked hashes, verification and CSV export

## Screenshots

The images are drawn mockups with example data. They show the layout of the pages in the Boost theme.

**AI governance console**

![Governance console with allowances and audit ledger](docs/screenshots/governance.svg)

## Compatibility

| | |
| --- | --- |
| Component | `local_courseforge` |
| Install path | `local/courseforge` |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL and MariaDB (tested) |
| Release | 1.1.0 |
| Dependencies | None. Optional: GradeFlow and PulseBoard |

Generating blueprints requires a text generation provider in the Moodle AI subsystem. Without one, the other functions
work, and the studio shows what is missing.

## Quality

Number and size of the tests, and what was not tested: see [Quality](https://github.com/Fliega/MMSS/blob/main/README.md#quality) in the README of the suite and its
[test plan](https://github.com/Fliega/MMSS/blob/main/docs/TEST_PLAN.md).

## Installation

1. Download this repository and copy the folder `courseforge` to `local/courseforge`
   (`public/local/courseforge` in Moodle 5.1 and later).
2. Open *Site administration > Notifications* and complete the installation.
3. Open *Site administration > Plugins > Local plugins > Modular Studio Suite (MMSS) > CourseForge*.

When the plugin is uninstalled, blueprints, templates, the audit ledger, files, settings and caches are removed. Content
that was already written into courses stays there.

## Quick start

1. Check the settings for redaction and on-premise providers.
2. Open the *AI governance console* in the same settings category and set the allowances of the roles.
3. In a course, open *More > CourseForge*, upload a document, select the outputs and select **Generate**.
4. Review the canvas and select **Forge**.

## Configuration

| Setting | Default | Purpose |
| --- | --- | --- |
| Enable CourseForge | On | Navigation, pages and tasks |
| Background forging above (items) | 25 | Larger blueprints are written by a background task |
| Maximum source characters per prompt | 60,000 | Longer documents are cut at this length |
| Maximum source file size | 20 MB | Limit for uploads |
| Personal data redaction | On | Removes personal data before AI calls |
| Matriculation number pattern | `\b\d{2}-\d{3}-\d{3}\b` | Pattern of numbers to remove |
| On-premise providers | Ollama | Providers that run inside the institution |
| Restricted sources stay on-premise | On | Refuses AI calls for restricted sources if an external provider is enabled |
| Currency and prices per 1,000 tokens | CHF, 0.0025 and 0.01 | Basis of the cost figures |
| Default daily cap | 10 | Daily allowance for users whose roles have none |
| Monthly institutional cap | 0 (hidden) | Reference value in the console, not enforced |
| Keep archived blueprints | 365 days | Retention of archived blueprints |
| Keep audit ledger rows | Unlimited | Retention of the ledger |

## Capabilities

| Capability | Context | Default roles | Purpose |
| --- | --- | --- | --- |
| `local/courseforge:use` | Course | Editing teacher, manager | Open the studio, generate and edit blueprints |
| `local/courseforge:forge` | Course | Editing teacher, manager | Write a blueprint into the live course. The user also needs the core capabilities for the created items: updating the course, adding the activity types, and adding questions and grading forms |
| `local/courseforge:managetemplates` | System | Course creator, manager | Manage shared Prompt Library templates |
| `local/courseforge:govern` | System | Manager | Governance console, allowances, audit ledger |
| `local/courseforge:bypassquota` | Course | Manager | Use AI without daily allowance limits |

## Web services

The studio uses AJAX functions that require a logged-in session. No external service or token is created.

| Function | Parameters | Returns |
| --- | --- | --- |
| `local_courseforge_generate_blueprint` | `blueprintid` | `status`, rendered `canvas` |
| `local_courseforge_regenerate_item` | `blueprintid`, `section`, `kind`, `index` | `status`, `canvas` |
| `local_courseforge_save_blueprint` | `blueprintid`, `document` (JSON) | `status`, `canvas` |
| `local_courseforge_forge_blueprint` | `blueprintid` | `status`, `queued`, `summary` |
| `local_courseforge_get_blueprint_status` | `blueprintid` | `status`, `summary` |

## Security and privacy

- The AI provider receives the text of the source documents and the instructions of the author. Before each call, e-mail
  addresses, phone numbers, IBANs, Swiss AHV numbers, matriculation numbers and names of course participants are removed.
- Redaction is a safeguard, not a guarantee. The names of people who do not take part in the course stay in the text, and a
  long number without spaces, such as 299792458, is taken for a phone number. Free text can contain personal data that the
  patterns do not recognise. In courses with more than 5,000 participants, only the names of 5,000 are checked.
- Blueprints, source documents and templates are stored with their author, and the audit ledger contains the user of each
  call. The Privacy API exports and deletes this data. After a deletion, the hashes of the ledger are calculated again.
- Writing a blueprint into a course also requires the Moodle capabilities for the created items.

## Backup and restore

Course backups contain the blueprints of the course with their source documents.

## Integration with the suite

- The event `\local_courseforge\event\blueprint_forged` contains the ids of the created assignments and the Bloom levels.
- GradeFlow uses it to fill the comment bank with the rubric level descriptions.
- PulseBoard uses it to calculate the mastery of the course again.

The event data is described in [UPGRADING.md](https://github.com/Fliega/MMSS/blob/main/UPGRADING.md).

## Known limitations

- Scanned PDF files without a text layer are not read. The older formats `.doc` and `.ppt` are not supported.
- Source documents are unpacked up to 20 MB of text and markup. Content beyond this limit is left out.
- Question types are limited to multiple choice, true/false, short answer and essay.
- Cost figures are estimates based on token counts and the configured prices.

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
