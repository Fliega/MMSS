<!--
  local_courseforge change log.
  @copyright 2026 Fliega {@link http://fliega.com}
  @author    Fliega
  @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->
# CourseForge change log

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
