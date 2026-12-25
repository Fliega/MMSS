<!--
  local_courseforge change log.
  @copyright 2026 Fliega {@link https://github.com/Fliega}
  @author    Fliega
  @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->
# CourseForge change log

## 1.0.2 (2026-12-25)

- The studio could end with an error when a blueprint was opened. It loads now.
- When the AI service cannot be reached, the page says so instead of ending with an error.
- Text after a sign such as "p<0.05" is no longer cut off in blueprints.
- The bar with the save and forge buttons belongs to the canvas, and the forge button appears only for people who may forge.

## 1.0.1 (2026-12-23)

Security and privacy release. Forging now also checks the core capabilities for sections, activities, grading forms and questions, and checks rights and allowance again when a queued blueprint is processed. AI calls and forge runs of one user are handled one after the other, so parallel requests cannot exceed the daily allowance, and a blueprint cannot be forged twice. Source documents that unpack to more than 20 MB are read only up to that limit. Delete and archive buttons and links to the other suite plugins appear only for users who may use them. The privacy provider covers tables kept from an earlier build.

## 1.0.0 (2026-12-14)

First release, for Moodle 4.5 LTS to 5.3. All milestones of the plan are included; see [ROADMAP.md](../ROADMAP.md) for the list and the differences from the specification.
