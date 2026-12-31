<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="Moodle Modular Studio Suite: three desks. CourseForge turns a syllabus into week 1 with a page, a quiz and a rubric. GradeFlow shows a submission beside its rubric. PulseBoard lists who has not visited for 12 days."></picture>

<p align="center">
<a href="https://github.com/Fliega/MMSS/archive/refs/heads/main.zip"><img src="docs/images/button-download.svg" width="182" alt="Download all three"></a>
<a href="docs/TEST_PLAN.md"><img src="docs/images/button-test.svg" width="158" alt="Test it yourself"></a>
</p>

A term at three desks. You prepare a course, you grade what comes back, and you notice who is falling behind. MMSS has one
Moodle plugin for each desk. Take one, two or all three.

| | |
|---|---|
| [CourseForge](courseforge/README.md) | Give it your PDF, slides or notes. It drafts sections, pages, questions and rubrics. You edit the draft, and only then is it written into the course. |
| [GradeFlow](gradeflow/README.md) | The submission on one side, the rubric on the other, and the next two submissions already loaded. Grades go into Moodle as usual. |
| [PulseBoard](pulseboard/README.md) | Who has not been here, missed a task or has low grades, with the reasons next to the name. You can write to them from the same page. |

**When they share a site,** they find each other. The rubrics of CourseForge fill the comment bank of GradeFlow, and
PulseBoard turns the scores into mastery per student and Bloom level. Remove one, and the others go on.

<details>
<summary><b>Where AI is used, and where not</b>: two of the three can use it, and only the provider you set up in Moodle</summary>

<br>

| | Sent to your AI provider | Without a provider |
|---|---|---|
| CourseForge | the text of your documents and your instructions. Personal data that it recognises is taken out first, which is no guarantee | no drafts |
| GradeFlow | rubric levels, notes and comments you picked, never the submission | everything except the feedback draft |
| PulseBoard | nothing | the risk score is a formula with weights you can change, not a trained model |

CourseForge sets a daily allowance per role and writes each call into a ledger.

</details>

### Install

Moodle 4.5 to 5.3, PHP 8.1 or later. Copy `courseforge`, `gradeflow` or `pulseboard` from the download into the folder `local`
of Moodle (`public/local` from 5.1), keep the names, and open *Site administration > Notifications*.

## Quality

<details>
<summary>175 unit tests, 220 submissions graded in a row, a course with 58,800 log entries. Not tried with paid AI services.</summary>

<br>

| What | How much (version 1.1.2 of CourseForge and PulseBoard, 1.1.1 of GradeFlow; the rows marked * were measured with 1.1.0) |
|---|---|
| Unit tests | 175 tests with 747 checks (71, 50 and 54 tests), Moodle 4.5 and 5.3, each on PostgreSQL and MariaDB |
| Browser tests | 19 scenarios with 303 steps in Chrome, Moodle 4.5 and 5.3; the versions before also in Firefox |
| JavaScript tests | 68 tests, also with a server that refuses, hangs or has ended the login |
| Size * | 240 students with 220 submissions graded one after the other; a course with 300 students and 58,800 log entries; 146 courses in one board pack |
| Figures * | Grades compared with the gradebook, activity and mastery compared with separate database counts |
| Local model * | Three blueprints with `qwen2.5:7b`, 115 to 154 seconds each |
| Failures * | AI server stopped, hanging, answering with an error, empty, or with malformed or malicious text; ended sessions; two people at once |
| Rights * | Every page as student, tutor of one group, tutor without a group, teacher, manager and administrator |
| Alone and together * | Each plugin without the other two, and all three together |
| Update * | From 1.0.2, 1.0.2 and 1.0.3 with 420 grades, 540 scores, blueprints, notes and subscriptions: unchanged by the update |

The figures of the trials come from the versions 1.0.3 (CourseForge, GradeFlow) and 1.0.4 (PulseBoard), before the corrections of this version.
Not tested: paid AI services, larger models, Safari, screen readers and real phones. Try it on your own site first; the
[test plan](docs/TEST_PLAN.md) has all cases and the measured times.

</details>

---

[Reference](docs/reference.md) | Changes: [CourseForge](courseforge/CHANGES.md), [GradeFlow](gradeflow/CHANGES.md), [PulseBoard](pulseboard/CHANGES.md) | [Upgrading](UPGRADING.md) | [Roadmap](ROADMAP.md) | [Help](SUPPORT.md) | [Security](SECURITY.md) | [Contribute](CONTRIBUTING.md) | [GPL v3 or later](LICENSE), by [Fliega](http://fliega.com), no warranty
