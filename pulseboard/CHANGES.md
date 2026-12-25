<!--
  local_pulseboard change log.
  @copyright 2026 Fliega {@link https://github.com/Fliega}
  @author    Fliega
  @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->
# PulseBoard change log

## 1.0.3 (2026-12-25)

- The overview and the export no longer end with an error or a debugging message.
- The course digest leaves the grades factor out of the watchlist numbers when its recipient may not view all grades, like the dashboard does.
- Messages to learners keep text such as "p<0.05" and are shown as written.
- Names with characters such as `&` are shown correctly.

## 1.0.2 (2026-12-25)

Privacy release.

- The alert about students who move into the high band counts only the students its recipient may see. In courses with separate groups it counted the whole course, also for teachers limited to their own groups. Teachers who may see none of these students get no alert.
- For teachers without the right to view all grades, the alert leaves out the grades factor, like the watchlist does.

## 1.0.1 (2026-12-23)

Security and privacy release. In courses with separate groups, teachers without access to all groups now see figures, watchlist, heatmap and digest of their own groups only and can nudge only those students. Students whose enrolment ended or is suspended no longer appear on the watchlist. The grades factor and the per-student mastery need the right to view all grades (`moodle/grade:viewall`). Rubric scores of assignments with blind marking are not linked to students until the identities are revealed; scores stored earlier are removed by the upgrade. Pages with pseudonyms no longer contain user ids, course digests stop when the subscriber can no longer open the course, and suite links appear only for users who may open them. The privacy provider lists every stored field and covers tables kept from an earlier build.

## 1.0.0 (2026-12-14)

First release, for Moodle 4.5 LTS to 5.3. All milestones of the plan are included; see [ROADMAP.md](../ROADMAP.md) for the list and the differences from the specification.
