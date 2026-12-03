# Learning unit (mod_learningunit)

Activity module of Moodle in Niedersachsen e. V.: self-contained learning units made of pages and blocks.
Teachers build units by hand; optional AI assistance through the Moodle AI subsystem follows in a later
version (companion plugin `aiplacement_aiauthoring`).

## Status: build 2026112218 (release 0.10.0, alpha) – stage 1f

- Activity "Learning unit" with name, description, maximum grade and the completion rule **View all pages**
  (Moodle's completion by grade and pass grade work as well)
- Editor (tab *Edit learning unit*): add, rename, move and delete pages; add, edit, move and delete blocks
- Block types:
  - **Text** and **Note** (highlighted "Remember" box), both with the Moodle text editor
  - **Image**: one picture with alternative text (or marked as decorative), caption and source/licence.
    The file picker offers every repository of the site: upload, the image pool (`repository_bildpool`),
    Wikimedia Commons (core repository, must be enabled by the administrator) and others. Author and licence
    of the file are shown below the picture; a text of the teacher can replace them. For pictures from
    Wikimedia Commons, author, licence and links to the licence and the file page are fetched from the
    Commons API when the block is saved (the core repository only passes a fixed, no longer existing licence).
    For pictures from the image pool, inserted with its direct link and the URL downloader, title, author
    and licence are fetched from the public pool address `<pool>/metadaten.php?id=<id>` (image pool 1.4.0 or
    later; setting *Image pool* under Site administration › Plugins › Activity modules › Learning unit,
    default `https://bilddb.moo-ni.de`) and also stored with the file. Without a known licence nothing is
    shown below the picture, because the author of a file is often only the person who uploaded it.
    Direct links (`FILE_EXTERNAL`) are not accepted: the picture is always copied into the unit, so it works
    in backups and exports.
  - **Video**: a link with title and caption, chosen with the file picker (for example
    `repository_peertubeoauth`) or pasted. The link goes through `format_text()`, so the media players of the
    site embed it; PeerTube links of the configured instance are turned into a player by the PeerTube repository.
    Without a matching player learners see a link.
  - **Question**: a question from the **question bank of the learning unit** (module context, link
    *Question bank* in the activity navigation); all Moodle question types that work in a quiz
- Columns: every block has a width (full, two thirds, half, one third); blocks fill rows one after
  another, on small screens they stack
- Learner view: one page at a time, table of contents, progress bar, previous/next navigation; questions use the behaviour
  *Interactive with multiple tries* (check, feedback, try again)
- Navigation mode (setting *Navigation*):
  - **Guided** (default): page by page; the table of contents shows all pages, viewed pages can be opened
    again, pages further ahead are locked (also when called directly by URL)
  - **Free**: every page can be opened from the table of contents; learners choose where to start
  - Teachers and guests can always open every page
- Optional rule (guided navigation): next page only after the questions of the current page are finished
- Next-page rules (guided navigation, button *Next-page rule* per page in the editor): the questions of this
  page or an earlier page (for example an entry test on page 1) decide where learners continue: if at least
  X % of the marks are reached go to page A, otherwise to page B (or the next page, or the end of the unit).
  Pages jumped over are marked as skipped in the table of contents; their questions do not count for the
  grade and the progress bar leaves them out. With free navigation rules are not used.
- Completion rules: *View all pages* and *Reach the end of the unit* (last page, or a page whose rule leads
  to the end; skipped pages are not needed)
- One attempt per learner; marks of all question blocks are scaled to the maximum grade and written to the gradebook
- Backup and restore (pages, blocks, files, question bank and question references; progress and attempts with
  user data), course reset, privacy API (progress, attempts, answers via the question engine)
- Editor hints: missing picture, missing licence, missing video link, and pictures in text blocks that are
  loaded from other servers (for example after copying text from a website)
- Events for every change of the content
- **Copy questions to a question bank of the course** (editor button): all questions of the unit's question
  bank are copied with Moodle XML into a new category named after the unit. The teacher chooses the target
  among the question banks (`mod_qbank`) of the course in which they may add questions; the shared bank of
  the course comes first (it is created if it does not exist). Repeated copies create new copies.
- **Export / import as `.lu.zip`** (editor buttons): the package contains `manifest.json` (pages, blocks,
  widths, rules, settings), `files/` (pictures of the blocks) and `questions.xml` (questions of the question
  blocks as Moodle XML). The import appends the pages to the current unit and puts the questions into a new
  category of its question bank; optionally the navigation settings are taken over.
- **SCORM 1.2 export** (editor button): one SCO with all pages (table of contents, columns, pictures, PeerTube
  and YouTube videos embedded, other videos as link) and a small player (`scorm/player.js`, `scorm/player.css`).
  Questions of the types true/false, multiple choice, short answer, numerical, matching and gap fill
  (`qtype_gapfill`, text fields or drop-down lists; drag and drop is shown as drop-down) are checked by the
  player (one try); other types are listed before the download and left out. Navigation mode, "next page only
  after answering" and page rules work as in Moodle; skipped pages do not count. The package reports
  `cmi.core.score.raw` (0–100), `cmi.core.lesson_status` (completed at the end of the way) and keeps progress
  and answers in `cmi.suspend_data` (up to 4000 characters).

Planned next builds: AI assistance (texts, questions,
AI images with CC0 licence and the label "AI generated"), export (`.lu.zip`, SCORM 1.2).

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
- Settings of image and video blocks are stored as JSON, cleaned with `PARAM_TEXT` and printed with `s()`;
  video links must be absolute `http`/`https` URLs.

## Privacy

The plugin stores which pages a user has viewed and when (`learningunit_progress`) and one attempt per user
with the marks (`learningunit_attempt`); the answers are stored by the question engine. Export and deletion
are handled by the privacy API.

## Licence

GNU GPL v3 or later. Maintainer: Moodle in Niedersachsen e. V.
