<!--
  MMSS roadmap.
  @copyright 2026 Fliega {@link https://github.com/Fliega}
  @author    Fliega
  @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->
# MMSS roadmap

The specifications planned the suite as a 12-week rollout in three phases, one plugin per phase, with CourseForge's own plan split into three phases and a suite expansion. Release 1.0.0 delivers all phases at once. The tables below list each milestone, what was built for it, and where the result differs from the plan.

Status: **Done** (in 1.0.0), **Changed** (delivered differently, see note), **Next** (planned after 1.0.0).

## Suite rollout (master plan, 12 weeks)

| Phase | Plan | Status |
|---|---|---|
| Phase 1, weeks 1 to 4: Anchor launch | Deploy CourseForge, connect the Moodle AI subsystem (external and on-premise providers), PDF and PPTX ingestion, staging canvas, question bank and rubric builders, governance console with role allowances | Done |
| Phase 2, weeks 5 to 8: Grading velocity | Deploy GradeFlow, split-screen workspace with N+2 prefetching, keyboard shortcuts, annotations, comment bank, CourseForge rubric import | Done, annotations Changed |
| Phase 3, weeks 9 to 12: Closed-loop analytics | Deploy PulseBoard, watermarked log backfill, Bloom mastery heatmaps, at-risk watchlist with nudges, scheduled board pack digests | Done, read-replica routing Changed |
| Cross-plugin | Runtime detection, cross-links on settings pages and UI, shared Bloom tags and contract events | Done |

## CourseForge (`local_courseforge`)

| Milestone | Delivered | Status |
|---|---|---|
| 1. Core engine and governance (weeks 1 to 3) | version.php, install.xml with legacy-schema guard, AI orchestrator on `core_ai`, PII redactor (e-mail, phone, IBAN, AHV, matriculation pattern, participant names), budget and quota manager with MUC, governance console, hash-chained audit ledger with verify and CSV export | Done |
| 2. Staging canvas and native builders (weeks 4 to 6) | Parser for PDF, DOCX, PPTX, ODT, ODP, HTML, Markdown and text; canvas with structure, rubrics, questions and source mapping; per-item regenerate; section, page, book, assignment, rubric and question builders; Moodle XML export; Prompt Library | Done |
| 3. QA, security and release (weeks 7 to 8) | PHPUnit suite (29 tests), privacy provider, backup and restore, events for every action, code checker clean, CI workflow | Done; Behat features Next, WCAG review by hand Next |
| 4. Suite expansion | GradeFlow and PulseBoard as standalone plugins with runtime cross-links | Done |

Budget enforcement uses the Moodle cache API (any store the site configures, Redis included) rather than a direct Redis connection, so it also works on sites without Redis.

## GradeFlow (`local_gradeflow`)

| Milestone | Delivered | Status |
|---|---|---|
| 1. Workspace | Course overview with progress, split-screen workspace, rubric and point grading through the assignment API, blind marking, local drafts | Done |
| 2. Speed | Prefetch of the next N submissions including PDFs (memory cap), keyboard shortcuts, auto-advance, per-grader preferences | Done |
| 3. Feedback | Comment bank (personal, course, site), page-anchored notes, AI feedback drafts with hourly limit and tone | Done |
| 4. Quality | Calibration report per criterion with a configurable gap | Done |
| 5. Suite | Comment bank seeded from CourseForge rubrics, `rubric_graded` event for PulseBoard | Done |
| Vector PDF annotations (PDF.js canvas) | Page-anchored notes in the browser's viewer instead; core's Annotate PDF can be used alongside | Changed |
| Server-side DOCX conversion | Files other than PDF are downloads | Next |
| Optimistic saves | Saves wait for the server; drafts protect unsaved work | Next |

## PulseBoard (`local_pulseboard`)

| Milestone | Delivered | Status |
|---|---|---|
| 1. Data pipeline | Watermarked log aggregation with backfill window and batch limit, daily rows per student, cleanup with retention | Done |
| 2. Mastery | Bloom mastery from quiz attempts, rubric grades (GradeFlow event and rubric fillings) and tagged activity completion; four bands | Done |
| 3. Early warning | Risk score with recency 35, engagement 25, milestones 25, grades 15; explainable factors; watchlist with pseudonyms; nudges with cooldown; high-band alerts | Done |
| 4. Leadership views | Category and site roll-ups with k-anonymity and caching, board pack PDF and CSV, digests (weekly, every two weeks, every four weeks) with the PDF attached | Done |
| Read-replica routing | Uses Moodle's own read-only replica support (`$CFG->dboptions['readonly']`) where the site configures it; no separate connection | Changed |
| Term, group and time-window filters | Not in 1.0.0 | Next |
| Interactive SVG charts | CSS bars with data tables in 1.0.0 | Next |

## After 1.0.0

1. Behat features for the main journeys of each plugin (generate and forge; grade with the keyboard; nudge from the watchlist), with accessibility checks.
2. GradeFlow: optimistic saves with a retry queue; DOCX preview through a document converter where the site has one.
3. PulseBoard: term, group and date filters; SVG charts with accessible tables.
4. CourseForge: more question types (matching, numerical) and OCR for scanned PDFs through a local converter.
5. Submission to the Moodle plugins directory, one entry per plugin.
