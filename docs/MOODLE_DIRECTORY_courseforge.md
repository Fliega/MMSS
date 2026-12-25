# Listing for the Moodle plugins directory

## Name

CourseForge: AI course builder with rubrics and questions

## Short summary

AI course creation from a syllabus or slides for Moodle 4.5 to 5.3. Teachers review a draft of sections, pages, assignments with rubrics and quiz questions, then add it to the course. Includes AI cost limits and an audit log.

## Description

A syllabus and a folder of slides already describe most of a course. Somebody still has to turn them into sections, pages, assignment rubrics and question bank entries, one form at a time. CourseForge has the AI provider of your site prepare a first version, and a teacher corrects it before anything is written to the course.

### From document to course

1. The teacher uploads a teaching document (PDF, Word, PowerPoint, OpenDocument, HTML, Markdown or plain text) or writes guidance.
2. They choose a teaching model, for example Bloom's taxonomy or problem-based learning, the number of sections, the level and the language.
3. CourseForge requests a draft and shows it on a review page with tabs for structure, rubrics, questions and sources.
4. Each item can be edited, requested again or removed.
5. One button creates the content in the course. Large drafts are built in the background, and the author gets a notification.

The result is ordinary Moodle content: sections, pages, books, assignments with rubrics, and multiple choice, true/false, short answer and essay questions. It stays when the plugin is removed. Questions can also be exported as Moodle XML.

### Control over AI use and cost

The AI governance console is meant for the people who answer for budget and data protection. They can set a daily cost and item allowance for each role, and block external AI providers for a role. Documents marked as restricted are refused unless every text generation provider on the site is listed as on-premise. An audit ledger records each request with tokens and estimated cost. Its rows are linked by checksums, so later changes can be detected, and it can be exported as CSV.

### Roles and permissions

Editing teachers and managers can open the studio and add drafts to a course. They also need the usual Moodle rights for the items they create. Course creators and managers maintain the shared Prompt Library. Only managers open the governance console, and by default the daily allowance does not apply to them. Students have no access to the plugin.

### What is sent to the AI provider

The administrator sets up the provider under Site administration > AI. A request contains the teacher's settings and instructions and the text of the document. Teachers have to accept the AI policy of the site first. Before sending, the plugin replaces email addresses, phone numbers, IBANs, Swiss AHV numbers, student numbers in a format you define, and the names of course participants. This filter works with patterns and will miss some personal data, so documents about individual people should not be uploaded.

### Data protection

Uploaded documents, drafts, templates and the audit ledger are stored on your Moodle site. The plugin implements the Privacy API for GDPR requests: it exports this data and deletes a person's drafts, documents and private templates. Entries in the ledger are kept without the user. You decide how long archived drafts and ledger entries stay.

### Suite

CourseForge is part of the Moodle Modular Studio Suite (MMSS). Each plugin works alone and finds the others when they are installed.

- `local_gradeflow` (Optional): grading workspace for assignments. It can take over rubric levels from CourseForge as comment snippets.
- `local_pulseboard` (Optional): course dashboards. They use the Bloom levels that CourseForge adds to questions, activities and rubric criteria.

### Installation

1. Install the plugin and set up a provider with text generation under Site administration > AI.
2. Open Site administration > Plugins > Local plugins > Modular Studio Suite (MMSS) > CourseForge and check the privacy and budget settings.
3. Set allowances for your roles in the AI governance console.
4. In a course, open CourseForge in the course navigation.

### Limits of this version

- This is a beta release. Try it on a test site first.
- Drafts cannot be generated without an AI provider.
- New activities are visible and new questions are ready for use as soon as they are created. Hide the course while you check it.
- AI drafts contain mistakes and need a review by a person who knows the subject.
- Scanned PDF files without a text layer, and old .doc and .ppt files, cannot be read.
- Costs are estimates based on the prices you enter.

## Tags

AI course creation, course builder, syllabus, rubrics, question generator, Bloom taxonomy, AI governance, instructional design

## Links

- Source code: https://github.com/Fliega/MMSS
- Documentation: https://github.com/Fliega/MMSS#readme
- Issue tracker: https://github.com/Fliega/MMSS/issues
