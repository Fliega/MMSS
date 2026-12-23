<!--
  local_courseforge README.
  @copyright 2026 Fliega {@link https://github.com/Fliega}
  @author    Fliega
  @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->
# CourseForge

AI course blueprints for Moodle, reviewed before anything reaches the course. Part of the [MMSS suite](../README.md).

![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
![CI](https://github.com/Fliega/mmss/actions/workflows/ci.yml/badge.svg)
![License GPL v3+](https://img.shields.io/badge/license-GPL%20v3%2B-blue)

Building a course from a syllabus takes days of copying text into pages, writing quiz questions and setting up rubrics. CourseForge reads the teaching material, asks the site's AI provider for a structured blueprint and stages it on a canvas. Teachers edit, regenerate or remove single items and then forge the result into native Moodle sections, activities, rubrics and question bank entries. Administrators keep control of cost and data through role allowances, PII redaction and a tamper-evident audit ledger.

## Features

- **Source ingestion** on the server: PDF with a text layer, DOCX, PPTX, ODT, ODP, HTML, Markdown and plain text.
- **Blueprint parameters**: pedagogical model (Bloom's taxonomy, constructive alignment, problem-based learning, CEFR language levels), number of sections, level, language, outputs and free instructions, plus templates from a shared Prompt Library.
- **Staging canvas** with tabs for course structure, rubrics, question bank and source mapping. Edit any item inline, regenerate one item, or drop it. Saved drafts are versioned per author.
- **Native builders**: sections, pages, books, assignments with advanced grading rubrics, and multiple choice, true/false, short answer and essay questions in a course question bank category. Large blueprints are forged by an ad hoc task with a notification when done.
- **Bloom tags** (`bloom:<level>`) on every question and activity, and `[bloom:<level>]` on rubric criteria, so GradeFlow and PulseBoard can report mastery per level.
- **Moodle XML export** of the staged question bank.
- **AI governance console**: daily cost and item allowances per role, a monthly spend reference, per-call cost from token counts, on-premise-only routing for restricted sources, and an audit ledger whose rows are hash-chained and can be verified and exported as CSV.
- **PII redaction** before every AI call: e-mail addresses, phone numbers, IBANs, AHV numbers, a configurable matriculation number pattern and the names of course participants.
- Events for every action, a full privacy provider, backup and restore of blueprints, scheduled cleanup with retention settings.

## Use cases

- A lecturer turns the PDF syllabus of "Grundlagen der Statistik" into twelve sections with pages, two assessed assignments with rubrics and forty tagged questions, then reviews them in an afternoon.
- An instructional design team shares Prompt Library templates so every new course in "Advanced Networking" follows the same structure.
- A data protection officer restricts exam material to the on-premise model and checks the audit ledger each month.

## Screenshots

![Studio with staged blueprint](docs/screenshots/studio.svg)
![Governance console](docs/screenshots/governance.svg)

Mockups drawn to look like Moodle 5.x with the Boost theme.

## Requirements

- Moodle 4.5 LTS to 5.3.
- A text generation provider in the Moodle AI subsystem (Site administration > General > AI). Without one, everything except generation works and the studio says what is missing.
- Optional: GradeFlow and PulseBoard from this repository. CourseForge detects them at runtime; there is no hard dependency.

## Installation

1. Copy this folder to `local/courseforge` (`public/local/courseforge` on Moodle 5.1+), or upload `courseforge.zip` under Site administration > Plugins > Install plugins.
2. Run the upgrade from Site administration > Notifications.
3. Open Site administration > Plugins > Local plugins > Modular Studio Suite (MMSS) > CourseForge.

### Quick start

1. Enable CourseForge and check the PII redaction and privacy settings.
2. Open the governance console (Site administration > Plugins > Local plugins > Modular Studio Suite (MMSS) > AI governance console) and set allowances for the editing teacher and manager roles.
3. In a course, open More > CourseForge, upload a document, pick outputs and press Generate.
4. Review the canvas, then press Forge.

### Uninstalling

Uninstall from Site administration > Plugins > Plugins overview. Blueprints, templates, the audit ledger, files, settings and caches are removed. Course content that was already forged stays in the courses.

## Capabilities

| Capability | Context | Default roles | Purpose |
|---|---|---|---|
| `local/courseforge:use` | course | editingteacher, manager | Open the studio, generate and edit blueprints |
| `local/courseforge:forge` | course | editingteacher, manager | Write a blueprint into the live course. The user also needs the core capabilities for the created items: updating the course, adding the activity types, and adding questions and grading forms |
| `local/courseforge:managetemplates` | system | coursecreator, manager | Manage shared Prompt Library templates |
| `local/courseforge:govern` | system | manager | Governance console, allowances, audit ledger |
| `local/courseforge:bypassquota` | course | manager | Use AI without daily allowance limits |

## Web services

Session AJAX functions for the studio (`ajax => true`, login required). There is no external consumer, so no service or token is created.

| Function | Parameters | Returns |
|---|---|---|
| `local_courseforge_generate_blueprint` | `blueprintid` | `status`, rendered `canvas` |
| `local_courseforge_regenerate_item` | `blueprintid`, `section`, `kind`, `index` | `status`, `canvas` |
| `local_courseforge_save_blueprint` | `blueprintid`, `document` (JSON) | `status`, `canvas` |
| `local_courseforge_forge_blueprint` | `blueprintid` | `status`, `queued`, `summary` |
| `local_courseforge_get_blueprint_status` | `blueprintid` | `status`, `summary` |

Errors are returned as Moodle exceptions with the plugin's language strings, for example `error:itemquota` when forging would exceed the daily item allowance.

## Privacy

CourseForge stores blueprints and templates per author and an audit ledger per user. The privacy provider exports and deletes them. Before any AI call, source text is redacted as configured; the provider metadata declares that prompts go to the configured AI providers.

## Suite integration

- Fires `\local_courseforge\event\blueprint_forged` with the ids of created assignments and the Bloom levels used.
- GradeFlow listens to it and seeds its comment bank with the rubric level descriptions.
- PulseBoard listens to it and rebuilds mastery for the course.

See [UPGRADING.md](../UPGRADING.md) for the event payloads.

## Known limitations

- Scanned PDFs without a text layer are not read (no OCR). Legacy `.doc` and `.ppt` files are not supported.
- Source documents are unpacked up to 20 MB of text and markup; what lies beyond is left out.
- Question types are limited to multiple choice, true/false, short answer and essay.
- Cost figures are estimates from token counts and the configured prices.

## Roadmap

See [ROADMAP.md](../ROADMAP.md).

## License

GNU GPL v3 or later. Author: [Fliega](https://github.com/Fliega).

Use at your own risk.
