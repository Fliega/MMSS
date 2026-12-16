<!--
  MMSS - Moodle Modular Studio Suite.
  @copyright 2026 Fliega {@link https://github.com/Fliega}
  @author    Fliega
  @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->
# MMSS - Moodle Modular Studio Suite

Three local plugins that cover the teaching cycle in Moodle: build a course, grade it, and see how students are doing.

![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
![CI](https://github.com/Fliega/mmss/actions/workflows/ci.yml/badge.svg)
![License GPL v3+](https://img.shields.io/badge/license-GPL%20v3%2B-blue)

| Plugin | Component | What it does |
|---|---|---|
| [CourseForge](courseforge/README.md) | `local_courseforge` | Turns syllabi and lecture material into a staged course blueprint (sections, pages, assignments with rubrics, Bloom-tagged questions), reviewed on a canvas and forged into the course. AI governance with role allowances, PII redaction and an audit ledger. |
| [GradeFlow](gradeflow/README.md) | `local_gradeflow` | A keyboard-driven grading workspace for assignments: submission and rubric side by side, next submissions prefetched, comment bank, page notes, AI feedback drafts and a calibration report. |
| [PulseBoard](pulseboard/README.md) | `local_pulseboard` | Course, faculty and site dashboards built from aggregated logs: Bloom mastery, an explainable at-risk watchlist with nudges, digests and a PDF board pack. |

Each plugin installs and works on its own. When the others are present they recognise each other at runtime and connect:

- CourseForge tags questions and rubric criteria with Bloom levels and fires `\local_courseforge\event\blueprint_forged`.
- GradeFlow seeds its comment bank from forged rubrics and fires `\local_gradeflow\event\rubric_graded` with per-criterion scores.
- PulseBoard turns both events (and quiz attempts on tagged questions) into Bloom mastery per student.

Every plugin shows a suite panel on its settings page and its main page that lists the other two, whether they are installed, and links to them.

![CourseForge studio](docs/screenshots/courseforge-studio.svg)
![GradeFlow workspace](docs/screenshots/gradeflow-workspace.svg)
![PulseBoard course dashboard](docs/screenshots/pulseboard-course.svg)

## Repository layout

```
courseforge/   -> install as local/courseforge
gradeflow/     -> install as local/gradeflow
pulseboard/    -> install as local/pulseboard
docs/          suite screenshots
ROADMAP.md     milestones for the suite and each plugin
UPGRADING.md   public APIs and the events the plugins share
```

There are no `$plugin->dependencies` between the three. Install any combination.

## Requirements

- Moodle 4.5 LTS to 5.3 (`$plugin->requires = 2024100700`).
- PHP as required by the Moodle release.
- AI features (CourseForge generation, GradeFlow feedback drafts) use the Moodle AI subsystem; configure at least one text generation provider. Everything else works without AI.

## Installation

1. Copy each plugin folder you want to `local/<name>` in your Moodle code (`public/local/<name>` on Moodle 5.1 and later), or upload the per-plugin zip under Site administration > Plugins > Install plugins.
2. Visit Site administration > Notifications to run the installer.
3. Settings are under Site administration > Plugins > Local plugins > Modular Studio Suite (MMSS).

Uninstall from Site administration > Plugins > Plugins overview. Each plugin removes its tables, settings, files and caches.

## Roadmap

See [ROADMAP.md](ROADMAP.md).

## Contributing

Issues and pull requests are welcome. Run the Moodle code checker (`moodle-extra`) and the PHPUnit suite of the plugin you change; CI runs `moodle-plugin-ci` for every plugin folder.

## License

GNU GPL v3 or later, see [LICENSE](LICENSE).

Author: [Fliega](https://github.com/Fliega)

Use at your own risk.
