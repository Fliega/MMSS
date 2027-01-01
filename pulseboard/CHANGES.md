<!--
  local_pulseboard change log.
  @copyright 2026 Fliega {@link http://fliega.com}
  @author    Fliega
  @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->
# PulseBoard change log

## 1.1.4 (2027-01-01)

- The package contains the text of the GNU General Public License in the file `LICENSE`. It was only in the repository before.
- The links in `README.md` to the pages on help, security and upgrading also work in an installed copy.

## 1.1.3 (2027-01-01)

- When two requests failed at the same moment because the login had ended, one of them still reported an ended login after somebody
  had logged in again.

## 1.1.2 (2027-01-01)

- In separate groups, a group without participation, which only exists for messages, opened the figures of its members to a tutor.
- An ended login or a server that does not answer: the text of a nudge stays, and a message says what happened. It is sent once.
- The short form of a nudge kept no text after a "<", as in "n<30".
- Alerts and digests come in the language of the person who reads them.
- People who have left the course no longer come back into the mastery figures with the nightly run.
- Of two attempts of a student, the later one counts in every order of the background tasks.
- Entries of people whose account was deleted before the hourly run are left out.
- The first run after installation reads only the chosen number of days, also on a site that was quiet for weeks.
- Waiting tasks stop when PulseBoard is switched off.
- The subject of a digest no longer says "Weekly" for the ones that come every two or four weeks.

## 1.1.1 (2026-12-31)

- The factor *grades* compares the course total with the maximum of the work that was marked, as the gradebook does. It used the maximum of the whole course, so that
  students looked weak as long as work was still ungraded. The scores are right after the next nightly run.
- Percentages and scores that end on exactly one half are rounded up on every PHP version. PHP 8.4 rounded some of them down.

## 1.1.0 (2026-12-27)

First stable version. The code is the same as in 1.0.4.

- All browser tests also run in Firefox now.

## 1.0.4 (2026-12-26)

- Missed milestones were wrong in several cases, so that students looked at risk who were not. Work handed in by one member now counts for the whole team, also for members who are in a further group without participation, hidden activities do not count, and neither does work for which a student has an extension, an exception or no access.
- Students who had just enrolled were in the high band before they could open the course, and courses were scored before their start. New students are now measured from the start of the course or of their enrolment.
- After a second attempt, only the latest rubric counts for the mastery. The points of all attempts used to be added up.
- Mastery from deleted attempts, removed tags and withdrawn grades disappears with the next nightly run.
- The board pack prints course names in Greek, Cyrillic, Arabic, Thai, Tamil and other scripts. They used to be question marks. Chinese, Japanese and Korean names need a font of the site (`$CFG->pdfexportfont`), else they appear as boxes.
- One digest that cannot be built no longer holds back all others.
- Two teachers who send a nudge at the same moment no longer both reach the same student, and other pages open while many messages are sent.
- A course reset that unenrols students deletes what was stored about them.
- The explanations in the watchlist are readable on phones.
- On Moodle 4.5, secondary texts are dark enough to read, and select boxes, distances and font sizes look like on newer versions.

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
