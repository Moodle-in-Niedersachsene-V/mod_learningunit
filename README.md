# Learning unit (mod_learningunit)

Activity module of Moodle in Niedersachsen e. V.: self-contained learning units made of pages and blocks.
Teachers build units by hand; optional AI assistance through the Moodle AI subsystem follows in a later
version (companion plugin `aiplacement_aiauthoring`).

## Status: build 2026112202 (release 0.1.1, alpha) – stage 1a

- Activity "Learning unit" with name, description and the completion rule **View all pages**
- Editor (tab *Edit learning unit*): add, rename, move and delete pages; add, edit, move and delete blocks
- Block types: **Text** and **Note** (highlighted "Remember" box), both with the Moodle text editor
  (pictures, links and media can already be inserted there)
- Learner view: one page at a time, progress bar, previous/next navigation
- Progress per page and user, completion when all pages have been viewed
- Backup and restore (pages, blocks, files; progress with user data), course reset, privacy API
- Events for every change of the content

Planned next builds: image block (upload, image pool, Wikimedia Commons, AI image), video block
(PeerTube, links), question blocks with the Moodle question engine (attempts, feedback, grading),
then AI assistance, export (`.lu.zip`, SCORM 1.2) and copying questions to the course question bank.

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
