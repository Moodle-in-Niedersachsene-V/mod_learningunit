# Learning unit (mod_learningunit)

Activity module of Moodle in Niedersachsen e. V.: self-contained learning units made of pages and blocks.
Teachers build units by hand; optional AI assistance runs through the Moodle AI subsystem
(companion plugin `aiplacement_aiauthoring`). The unit works completely without AI.

## Status: build 2026112242 (release 0.22.0, alpha) – stage 4 (worksheets, flashcards, graphs, free text)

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
  - **Free text field**: learners write their own text; teachers read it and give feedback (see below)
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
- Backup and restore (pages, blocks, files, question bank and question references; progress, attempts and texts
  with user data), course reset, privacy API (progress, attempts, answers via the question engine, texts)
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
  Questions of the types true/false, multiple choice, short answer, numerical, matching, gap fill
  (`qtype_gapfill`, text fields or drop-down lists; drag and drop is shown as drop-down), Cloze
  (`qtype_multianswer` with short answer, numerical and drop-down fields) and drag and drop into text
  (`qtype_ddwtos`, word bank) are checked by the
  player (one try); other types are listed before the download and left out. Navigation mode, "next page only
  after answering" and page rules work as in Moodle; skipped pages do not count. The package reports
  `cmi.core.score.raw` (0–100), `cmi.core.lesson_status` (completed at the end of the way) and keeps progress
  and answers in `cmi.suspend_data` (up to 4000 characters).

## Worksheets

The block **Worksheet** is a text with fields that learners fill in directly in the text. Fields are written in
double square brackets; options are separated by `|`, ` # ` starts the feedback of an option:

- `[[answer]]`, `[[colour|color]]` – text field, every variant is accepted
- `[[!Berlin]]` – text field that respects upper and lower case
- `[[Paris|~Lyon # second largest city|~* # sorry]]` – `~` marks a typical mistake with its own feedback,
  `~*` stands for every other answer
- `[[#3,5]]`, `[[#3,5±0,1]]`, `[[#40|~4 # that would be mm]]` – number with optional tolerance and typical mistakes
- `[[Berlin|*Paris # Right!|Rome]]` – drop-down list, `*` marks the correct option

Two modes: learners **type into the fields** (Cloze question, `qtype_multianswer`) or **drag words from a word
bank** (drag and drop into text, `qtype_ddwtos`; every field is one word; additional words as distractors). Both
types are Moodle core. The block stores the teacher's text, the mode and the distractors as JSON (plain HTML of
earlier builds is still read) and is linked to the question in the category "Worksheets" of the unit's question
bank. Attempts, grading, page rules, backup/restore and the `.lu.zip` export work like for question blocks. A changed
worksheet creates a new question; the old one is deleted, or hidden if attempts use it (`mod_learningunit_questions_in_use`).
The hint shows the number of correct fields and clears the wrong ones for the next try. While learners may try again,
every field is marked green or red with its feedback (`classes/local/field_feedback.php`); Moodle's interactive behaviour
itself only reveals this when the question is finished. Feedback written directly after the correct answer is shown
for a correct field; feedback for wrong answers needs `~*` or `~mistake`. A case sensitive field also hints at upper
and lower case when only the case is wrong.

Teachers can **print** a worksheet (empty, with a name line and the word bank) or its **solution**; the browser
saves it as PDF. With AI, **"Draft with AI"** puts fields into the current text or writes a new worksheet; the
result is checked with the same rules before it is put into the editor. Worksheets have no files; pictures go into
an image block. The SCORM player runs worksheets too: Cloze questions (short answer, numerical and drop-down
fields) and drag and drop into text with a word bank (drag a word or click word and gap); after the check
every field is marked green or red with its feedback.

**Print a page**: in the editor overview every page has *Print page* and *Page with solution*. The print view
shows all blocks of the page in their order: text, notes (framed), images, video links, worksheets with lines,
flashcards as a table (backs only in the solution) and questions numbered as tasks. Multiple choice and true/false
get boxes, matching gets a list of answers, Cloze and drag and drop into text get lines and a word bank, other
types get answer lines; the solution ticks the boxes and fills in the answers (other types: Moodle's summary of
the correct response). STACK questions are only named, they need Moodle. Files of questions are served through
`mod_learningunit_question_preview_pluginfile` to teachers of the unit, only for questions used in it.

## Flashcards

Block type *Flashcards*: one card per line, front and back separated by a semicolon or a tab (rows of a
two-column table can be pasted). Up to 100 cards, each side plain text with up to 300 characters; course
filters (for example formulas) are applied in Moodle. Option *Shuffle cards* (default on).

Learners see one card, turn it over (click on the card or button *Turn over*) and choose *Knew it* or *Not
yet*. Cards they did not know come again at the end of the round. At the end they can start again with all
cards or only with the difficult ones. Nothing is stored or graded (no Leitner boxes yet). Without
JavaScript the cards are a list of `<details>` elements to unfold. The script `scorm/flashcards.js` is plain
JavaScript without AMD and is used in Moodle and in the SCORM player alike; the cards are part of the
`.lu.zip` export.

**Flashcards with AI**: topic, number of new cards (5 to 30), target group, page texts as material and the
option to keep the existing cards (their fronts are sent so that the AI does not repeat them). The AI returns
lines "front ; back"; numbering and other lines are dropped and every card is checked like a typed line. The
cards are put into the form and only saved with the block.

## Interactive graphs

Block type *Interactive graph*, drawn with [JSXGraph](https://jsxgraph.org) 1.14.4 (MIT or LGPL-3.0, shipped
in `thirdparty/jsxgraph`, see `thirdpartylibs.xml`; no external server). Templates:

- **Function graph with sliders**: a term such as `a*(x-d)^2+e`, `m*x+n` or `a*sin(b*x)`; one slider per
  parameter (name ; from ; to ; step ; start). Missing sliders are added when saving. Optional comparison graph
  (for example `x^2`, dashed). Learners move the sliders and see the graph and the term with the current values.
- **Line with slope triangle**: two draggable points (snap to whole numbers), slope triangle, slope and equation.
- **Points in a coordinate system**: up to ten points, optionally draggable, with their coordinates.

Visible range, grid and caption can be set. Terms are read by a small parser of our own (numbers, x, one-letter
parameters, `+ - * / ^`, brackets, `sqrt sin cos tan abs exp ln log pi`, implicit multiplication); they are never
run as code, in PHP (`classes/local/graph.php`, validation) or in the browser (`scorm/graph.js`). The script is
plain JavaScript without AMD and loads JSXGraph through RequireJS in Moodle and as a plain script in SCORM packages
(only packages with graphs contain JSXGraph). In the print view the graph is drawn with the start values.

**Tasks with a Check button** (optional): a task text above the graph and a target. Function graph: target
points the graph must pass through (shown as green crosses). Line: a linear target term. Points: target positions
(whole numbers). Learners press *Check* and get the feedback of the teacher or a default text. The form checks
that the task can be solved with the slider steps or whole-number points (search over at most 100,000 slider
states) and is not already solved at the start. Checking happens only in the browser; nothing is stored or graded,
and the targets are part of the page (formative use only). *Page with solution* prints the graph in a solved state.

**Graph with AI**: the teacher describes the graph and the task; the AI returns JSON with template, term, sliders,
range, task and targets. The answer is cleaned like stored settings; missing sliders are added; a task that cannot
be solved is dropped. The settings are put into the form and only saved with the block.

## Free text fields

Block type *Free text field*: learners write their own text (answer in full sentences, summary, reflection).
Settings: task (plain text), hint in the empty field, size (3 to 20 lines) and an optional limit of characters
(at most 20,000). The text is saved per learner in `learningunit_text`, in the background (button, when the field
is left, after ten seconds without typing, and before the learner leaves the page); without JavaScript the form
still works. The field belongs to its own form outside the response form of the questions. Words and characters
are counted below the field. Texts are not graded.

**Texts of the learners** (`texts.php`, capability `mod/learningunit:reviewtexts`): for each free text field all
learners of the selected group with their text, time and word count. Below each text the teacher writes feedback;
the learner sees it under the field. Separate groups are respected. All texts of a field can be printed or saved
as PDF. Course reset and the privacy API delete the texts.

In SCORM packages the text is kept in `cmi.suspend_data` (SCORM 1.2 allows 4,096 characters; if the texts do not
fit, progress and answers are saved without them and the learner is told) and as a copy in the browser storage.

## Save page as PDF

Below every page learners find *Save page as PDF*. It opens the page with Moodle's print layout (no menus) and the
print dialogue of the browser: blocks, saved answers, own texts (in full, not cut by the field), all flashcards as
a list and graphs. *Save as PDF* in the print dialogue keeps the page as a file. Unsaved texts are saved first.
SCORM packages have the same button.

## AI assistance (optional)

Only shown when `aiplacement_aiauthoring` is installed and enabled, a provider offers the action and the
teacher has the capability of the placement. AI tools switched off in the course or activity settings are
respected. Before the first request the teacher accepts the AI usage policy of the site.

- **Draft with AI** (text and note blocks): writes a new text or revises the text of the block. Options:
  length, target group, use the texts of the page as material. The draft is put into the editor and only
  saved with the block. The answer is cleaned to a few HTML tags without attributes.
- **Questions with AI** (per page, editor overview): core types multiple choice, true/false, short answer,
  numerical, matching, ordering, select missing words (`gapselect`), drag and drop into text (`ddwtos`) and – if
  installed – STACK (`qtype_stack`: up to 4 inputs, up to 3 PRTs with nodes for typical mistakes, question tests; checked by STACK on import), all-or-nothing multiple choice (`qtype_multichoiceset`), MTF (`qtype_mtf`), Kprim
  (`qtype_matrix`), drag-and-drop matching (`qtype_ddmatch`) and gap fill (`qtype_gapfill`). Types that need manual
  grading or their own syntax (free text, Formulas, CodeRunner, …) are not offered. The AI answers in JSON; every question is checked and shown for
  review. Selected questions are imported as Moodle XML into the category "AI questions" of the unit's
  question bank and added to the page as question blocks.
- **Graphic with AI (SVG)** (image block, needs only *Generate text*, so it works with Claude): the AI writes
  an SVG graphic (labelled diagrams, cycles, timelines, simple illustrations). The code is parsed without
  network access and entities and copied into a new document with an allow-list of drawing elements and
  presentation attributes; scripts, event handlers, `<style>`, images, `foreignObject` and links to anything
  outside the graphic are dropped. Then it is handled like an AI picture (preview, CC0, label).
- **Create picture with AI** (image block, needs a provider with *Generate image*): preview first; the
  picture is copied into the form with licence *Public domain* (CC0), author "AI-generated" and is
  permanently labelled "AI-generated" in the unit and the SCORM package. The label is bound to the content
  hash of the picture and disappears only when the picture is replaced.

Requests and page texts are placed between fixed delimiters; delimiters in them are removed, so text cannot
pose as instruction. Requests are limited to 2000 characters, page material to 6000. Drafts are kept in the
session for one hour only.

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
| `mod/learningunit:reviewtexts` | Module | teacher, editingteacher, manager (RISK_PERSONAL, RISK_SPAM) |
| `mod/learningunit:view` | Module | guest, student, teacher, editingteacher, manager |

## Security

- Every page script calls `require_login()` and checks the capability; forms use `moodleform`.
- Moving uses the session key; deleting asks for confirmation and checks the session key.
- Every page and block id is checked against the learning unit it is used with.
- Block content is printed with `format_text()`; files are served only to users who may view the unit.
- Settings of image and video blocks are stored as JSON, cleaned with `PARAM_TEXT` and printed with `s()`;
  video links must be absolute `http`/`https` URLs.
- Flashcards are stored as JSON with plain text (`PARAM_TEXT`), escaped with `s()` before the course filters
  run; the strings for the script are passed in an escaped data attribute.
- Texts of free text fields and the feedback are plain text (`PARAM_NOTAGS`, control characters removed, length
  limited) and always printed with `s()`. Saving checks login, session key, `mod/learningunit:attempt`, that the
  block belongs to the unit and that the learner may open its page. Feedback checks
  `mod/learningunit:reviewtexts`, the session key and that the learner is visible to the teacher (groups).
- AI: no provider is called directly; all checks (placement, capability, action, provider, course/activity
  setting, AI policy) are done by `aiplacement_aiauthoring`. AI answers are untrusted: text is reduced to an
  allow-list of tags without attributes and passed through `clean_text()`; questions are plain text, escaped
  before they become Moodle XML; AI pictures are only taken from the teacher's own draft area and checked by
  content hash.

## Privacy

The plugin stores which pages a user has viewed and when (`learningunit_progress`) and one attempt per user
with the marks (`learningunit_attempt`); the answers are stored by the question engine. Texts of free text
fields are stored with the feedback of the teacher and the teacher who wrote it (`learningunit_text`); teachers
with `mod/learningunit:reviewtexts` can read them. Export and deletion are handled by the privacy API; when a
teacher's data is deleted, the feedback stays with the learner without its author. Course reset and backups
without user data leave the texts out.

AI requests, the AI answers and the acceptance of the AI usage policy are stored by the Moodle AI subsystem,
not by this plugin. Requests are sent to the external AI provider configured by the site; do not enter
personal data of learners.

## Licence

GNU GPL v3 or later. Maintainer: Moodle in Niedersachsen e. V.
