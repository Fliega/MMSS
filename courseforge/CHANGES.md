<!--
  local_courseforge change log.
  @copyright 2026 Fliega {@link http://fliega.com}
  @author    Fliega
  @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->
# CourseForge change log

## 1.1.4 (2027-01-01)

- The package contains the text of the GNU General Public License in the file `LICENSE`. It was only in the repository before.
- The links in `README.md` to the pages on help, security and upgrading also work in an installed copy.

## 1.1.3 (2027-01-01)

- When two requests failed at the same moment because the login had ended, one of them still reported an ended login after somebody
  had logged in again.

## 1.1.2 (2027-01-01)

- An ended login or a server that does not answer no longer opens the login page or blocks the studio. A message says what happened, and all
  changes stay on the page.
- Two people, or two tabs, no longer overwrite each other. The later one gets a message. The same holds for changes made while the AI writes a
  whole blueprint.
- What is typed while the blueprint is being saved is saved too. The open tab stays open, and an emptied number field is no longer a zero.
- Accepting the AI policy goes on with the action at once, and a double click no longer starts it twice.
- People who may prepare blueprints but not write them into the course have a button to save.
- The accepted answer "p<0.05" of a short answer question was stored in a form that no student could match. Questions written into a course
  before this version keep the old form; correct them in the question bank.
- Titles, names of templates and previews no longer end at a "<". They are plain text now, without filters.
- Two levels of a rubric with the same points: one of them vanished. The page asks for different points now.
- A blueprint that waits in the queue is not written when CourseForge was switched off meanwhile. When it fails, the person who started it
  gets the message too, without technical details.
- Messages of an AI provider that contain the address of its server are no longer shown.
- The daily allowance counts from midnight of the server. A new time zone in the profile no longer starts a new one.

## 1.1.1 (2026-12-31)

- The passage from the source beside a question starts with a whole word.
- Calls cost nothing as long as only on-premise providers are used. The ledger showed the price of an outside service for them.

## 1.1.0 (2026-12-27)

First stable version. The code is the same as in 1.0.3.

- All browser tests also run in Firefox now.

## 1.0.3 (2026-12-26)

- One activity or question that could not be used no longer discards the whole answer of the AI provider. It is left out, and the studio names it. Small faults in the format of an answer, such as a line break in a text or a comma too many, are repaired.
- A comparison such as "n<30" or "p<0.05" is kept in instructions, in the guidance of templates and in generated texts. The text after the sign used to be cut off.
- An AI server that never answers no longer holds a request open without end: a call ends after 10 minutes with a message. While the studio waits, other pages of the author open as usual.
- When somebody else changes a blueprint while one item is generated again, the new item no longer overwrites that change.
- Moving or removing an item whose change could not be saved is taken back on the page. Unsaved texts are saved before an item is generated again.
- Words with "ET" in capital letters, such as "PLANET", no longer cut off the text of a PDF page, and words in PDF files with separate letter positions keep their spaces.
- A typing error in the allowance of a role no longer switches AI off for that role; the stored value stays.
- Failed calls in the audit ledger have a label and are readable in dark mode.
- The links to the settings in the governance console appear only for people who may open them.
- The studio no longer scrolls sideways on phones. The list of file types below the upload field was wider than the screen.
- On Moodle 4.5, secondary texts are dark enough to read, and select boxes, distances and font sizes look like on newer versions.

## 1.0.2 (2026-12-25)

- The studio could end with an error when a blueprint was opened. It loads now.
- When the AI service cannot be reached, the page says so instead of ending with an error.
- Text after a sign such as "p<0.05" is no longer cut off in blueprints.
- The bar with the save and forge buttons belongs to the canvas, and the forge button appears only for people who may forge.

## 1.0.1 (2026-12-23)

Security and privacy release. Forging now also checks the core capabilities for sections, activities, grading forms and questions, and checks rights and allowance again when a queued blueprint is processed. AI calls and forge runs of one user are handled one after the other, so parallel requests cannot exceed the daily allowance, and a blueprint cannot be forged twice. Source documents that unpack to more than 20 MB are read only up to that limit. Delete and archive buttons and links to the other suite plugins appear only for users who may use them. The privacy provider covers tables kept from an earlier build.

## 1.0.0 (2026-12-14)

First release, for Moodle 4.5 LTS to 5.3. All milestones of the plan are included; see [ROADMAP.md](../ROADMAP.md) for the list and the differences from the specification.
