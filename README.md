# Learning unit (mod_learningunit)

Activity module of Moodle in Niedersachsen e. V.: self-contained learning units made of pages and blocks.
Teachers build units by hand; optional AI assistance through the Moodle AI subsystem follows in a later
version (companion plugin `aiplacement_aiauthoring`).

## Status: build 2026112203 (release 0.2.0, alpha) – stage 1b

- Activity "Learning unit" with name, description, maximum grade and the completion rule **View all pages**
  (Moodle's completion by grade and pass grade work as well)
- Editor (tab *Edit learning unit*): add, rename, move and delete pages; add, edit, move and delete blocks
- Block types:
  - **Text** and **Note** (highlighted "Remember" box), both with the Moodle text editor
  - **Question**: a question from the **question bank of the learning unit** (module context, link
    *Question bank* in the activity navigation); all Moodle question types that work in a quiz
- Learner view: one page at a time, progress bar, previous/next navigation; questions use the behaviour
  *Interactive with multiple tries* (check, feedback, try again)
- Optional rule: next page only after the questions of the current page are finished
- One attempt per learner; marks of all question blocks are scaled to the maximum grade and written to the gradebook
- Backup and restore (pages, blocks, files, question bank and question references; progress and attempts with
  user data), course reset, privacy API (progress, attempts, answers via the question engine)
- Events for every change of the content

Planned next builds: image block (upload, image pool, Wikimedia Commons, AI image), video block
(PeerTube, links), then AI assistance, export (`.lu.zip`, SCORM 1.2) and copying questions to the course
question bank.

## Requirements

- Moodle 5.1 to 5.3
- PHP 8.2, 8.3 or 8.4 (Moodle 5.3 itself requires PHP 8.3 or later)
- MariaDB, MySQL or PostgreSQL

## Installation

Copy the folder `learningunit` to `mod/` (Moodle 5.1 and later: `public/mod/`) and visit
*Site administration > Notifications*.

## Capabilities

| Capability | Context | Default |
|---|---|---|
| `mod/learningunit:addinstance` | Course | editingteacher, manager |
| `mod/learningunit:attempt` | Module | student, teacher, editingteacher, manager |
| `mod/learningunit:manage` | Module | editingteacher, manager |
| `mod/learningunit:view` | Module | guest, student, teacher, editingteacher, manager |

## Security

- Every page script calls `require_login()` and checks the capability; forms use `moodleform`.
- Moving uses the session key; deleting asks for confirmation and checks the session key.
- Every page and block id is checked against the learning unit it is used with.
- Block content is printed with `format_text()`; files are served only to users who may view the unit.

## Privacy

The plugin stores which pages a user has viewed and when (`learningunit_progress`).
Export and deletion are handled by the privacy API.

## Licence

GNU GPL v3 or later. Maintainer: Moodle in Niedersachsen e. V.
