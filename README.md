# Course as code (local_coursecode)

Keeps a Moodle course and a folder of files in Git in sync, both ways. Content is plain HTML next to a YAML file; the export is deterministic (same course, same bytes), so Git diffs show real changes only.

Requires local_blueprint (Course blueprints), whose course model reads a course and writes it in place; this plugin is the file side.

## What it does

- **Push** (repo -> Moodle): creates or updates the course, its sections and activities (page, label, LTI, book) matched by idnumber.
- **Pull** (Moodle -> repo): writes the folder from the course, gives activities made in Moodle an idnumber, keeps YAML comments when the data did not change.
- **Conflict refusal**: per section the content hash of the last sync is kept; the side that changed wins, both sides changed = conflict, nothing of that course is written.
- **Code-only fields** (never read back from Moodle): `opens` (date restriction, `start [HH:MM]` = course start), `completion`, `requires`, `tooltype`, `visible`.
- **Built activities** (from files, never read back; rebuilt when the YAML entry or a referenced file changes, attempts are lost then): `quiz` (`questions:` Moodle XML; optional `attempts:`, `timelimit:` in minutes, `grade:` maximum grade, `gradepass:`, `behaviour:`, `review: marks` = only the marks and overall feedback after the attempt), `feedback` (`items:` rating, choice, text, label), `h5pactivity` (`package:` an H5P folder, zipped reproducibly), via `\local_coursecode\builder` (also lesson, glossary, resource for callers that build whole courses).
- **Step folders**: a section with `steps: <folder>` gets one page per file `<NN>-<slug>.html` (first line `<!-- step: {title: ...} -->`).

## Folder layout

```
<unit>/course.yaml               idnumber, shortname, fullname, category, format, sections
<unit>/sections/<key>.html       section summary
<unit>/activities/<idnumber>.html  page content / label text (+ activities/<idnumber>/ files)
<unit>/activities/<idnumber>/NN.html  book chapter N (+ NN/ files)
```

A folder is a unit when its `course.yaml` has `coursecode: true`, or when a provider defines it (this plugin's own `units`: local_blueprint's templates and modules).

## Content health

`/local/coursecode/health.php`: per course what is wrong or ageing in its content, worst course first (counts of High / Medium / Low), a drill-down per course with Fix (edit form) and Open links, CSV export. Who holds `local/coursecode:viewhealth` in a course (editing teachers, managers) sees that course; anyone else gets 403.

- Signals of this plugin, from the stored HTML of section summaries, pages, labels and book chapters: broken links (4xx), links without answer (no response or 5xx after two retries), redirecting links, empty pages and chapters, images without an `alt` attribute (`alt=""` counts as decorative), skipped heading levels, content whose last change is older than `healthstalemonths` (12, 0 = off).
- Links are requested only by the adhoc task `\local_coursecode\task\check_links` (button "Check links now"): HEAD, GET when refused, redirects followed by hand, one request per second per host; results cached in `local_coursecode_link`. The page never requests a link. Hosts in `healthlinkskip` (and those of the providers) are not requested.
- Other plugins add signals by shipping `classes/coursecode/health.php` (class `<component>\coursecode\health extends \local_coursecode\health\provider`): `signals()`, `course_issues($course, $content)`, optionally `site_issues()` (shown to holders of the capability at site level) and `link_skip_hosts()`. A plugin can report its own findings this way, e.g. a learning-goals plugin listing goals that have no question.

## Change requests

Someone who teaches a course fixes nothing in it directly (e.g. a run that is locked); they suggest a change and a reviewer decides. Suggest and review are capabilities: `local/coursecode:suggestchange` (teachers, also non-editing, and managers) and `local/coursecode:reviewchanges` (managers).

- **Suggest** (`change.php?cmid=`, "Suggest a change" in the header actions of an activity page, marked `data-stepbar` for course formats that hide the page header): what is wrong (required), the text now and the proposed text (optional; the text now is needed for a proposed text, an empty proposed text removes it), one screenshot (file area `changeshot`). Only in courses with a file side: the blueprint of a run (local_blueprint) or a course synced from files. The course is never changed.
- **Suggestion mode** (`amd/src/suggest.js`, JSON endpoint `suggest.php`): the header action is a "Suggest mode" toggle (`aria-pressed`), for holders of suggest or review capability in a course with a file side; participants get neither the toggle nor the script. A plugin that shows a page as content only (e.g. a presenter window) turns both off with the hook `\local_coursecode\hook\before_suggest_mode` (`disable()`). On: selected words in the page content get a floating "Suggest a change" button (Alt+Shift+S) that opens a dialog with the words in their context (read-only) and an editable copy, a note and one screenshot; a picture, code box or table is targeted by a click (or its own keyboard button). The anchor (`anchor` column, JSON) is a text quote in the style of the W3C Web Annotation TextQuoteSelector (exact words + 32 characters of context each side) plus the character offset as a hint, or a block (kind, position, short hash, label); `contenthash` is the sha1 of the activity's content at that time. The text both sides compare is the text projection of `change\anchor` (text nodes, entities decoded, white space runs as one space). Open suggestions of the page are highlighted (CSS Custom Highlight API) with a numbered marker button that shows the request; ones whose words are gone are listed as not placed. The old form stays for general suggestions (no place on the page).
- **Review** (`changes.php`, `changes.php?id=`): suggestions with an anchor show where on the page: the context with only the change highlighted (as whole words); reviewers see every request of the courses where they review, others their own suggestions; filter Open / Accepted / Rejected / All. Reject needs a comment. Accept may correct both texts first.
- **Accept with a text**: the activity's file is found in the clone of the content repository (`change\source`: a step file `<NN>-<slug>.html` or a page's `content:` file, the source course's unit first, then the others, e.g. a module); the text now is replaced exactly once (as written or HTML-escaped; a step file's header line is never touched); on a new branch `<changebranchprefix><id>-<activity>` from `changebase`, one commit in the name of who suggested it, pushed (forced: the branch belongs to the request); then a pull request through the GitHub REST API (`changeapi`, `changeghrepo`) whose body names course, activity, file, note, both texts, who suggested and accepted it, and the `changepreview` line (`{branch}`, `{branchq}`, `{repo}`). An open pull request of the branch is reused. Accept without a text keeps the request as an accepted note. Without `changerepo` Accept records the decision and names the file (from `coursesdir`) to change by hand. A failure (text not found or ambiguous, git, API) keeps the request open with the error; accept again. A suggestion with an anchor (and its text now unchanged by the reviewer) is applied at its place instead: the quote must be in the file exactly once with its context, and only the characters that differ are replaced (markup around and inside stays); a quote that changed or moved out of its context, or a change across markup, marks the request `needsedit` ("Needs manual edit", stays open) instead of guessing; "I changed the file by hand" then accepts it without a commit. Block suggestions are accepted as notes.
- git runs without a shell and never prompts; the clone is `moodledata/local_coursecode/repo`. The token (push over https and the API) comes from the environment variable named in `changetokenenv` (default `COURSECODE_GIT_TOKEN`; the name must start with `COURSECODE_`), never from the database (no token in backups or for admins); for an https remote it goes in as an environment header, never as an argument or into the clone's config.
- Tests use a local bare repository and `curl::mock_response()`, never a real pull request.
- Privacy API: requests (who suggested, note, texts, screenshot, reviewer and comment) per course; what was pushed (commit author, pull request) is outside Moodle.

## Providers

Other plugins add their per-course data as files by shipping `classes/coursecode/provider.php` (class `<component>\coursecode\provider extends \local_coursecode\provider`), loaded only when this plugin is installed: extra HTML fields of pages and books (e.g. a trainer-notes plugin: `*.notes.html`), course and section meta (e.g. a learning-goals plugin: `goals:`), or the step files of a course format; this plugin's own provider adds the built activity types, the template and module units and `{module: <name>}` section references. See `classes/provider.php`. The providers' fields and builders reach local_blueprint's course model through its hooks (`db/hooks.php`).

## Use

Settings: `coursesdir` (repo folder); `coursenav`: "Content health" and "Change requests" in the course navigation for holders of the capabilities (default on); symfony/yaml is bundled in `vendor/` (`thirdpartylibs.xml`, Moodle has no YAML parser); change requests: `changerepo`, `changebase`, `changepath`, `changebranchprefix`, `changeapi`, `changeghrepo`, `changetokenenv`, `changepreview`.

```
php local/coursecode/cli/content.php --push [--courses=<dir>] [--product=<subfolder>]
php local/coursecode/cli/content.php --pull     # log lines, then one JSON line {files, delete} for a writer
php local/coursecode/cli/content.php --record   # stdin: the writer's JSON; marks equal sections as synced
```

## Requirements

Moodle 5.2 or later (tested on 5.2 and 5.3), PHP 8.3 or later, [local_blueprint](https://github.com/nicroeschli/moodle-local_blueprint) 1.0.0 or later. `git` on the server only for change requests. symfony/yaml is bundled (`vendor/`, see `thirdpartylibs.xml`).

## Installation

Install local_blueprint first, then copy this plugin to `local/coursecode` (or install the ZIP under Site administration > Plugins > Install plugins) and run the upgrade. Set `coursesdir` to the folder of your course repository (a checkout readable by the web server).

## Capabilities

- `local/coursecode:viewhealth` (course; editing teacher, manager): the content health page of the course.
- `local/coursecode:suggestchange` (course; teacher, editing teacher, manager): suggest a change to an activity's content.
- `local/coursecode:reviewchanges` (course; manager): review change requests and turn them into a branch and pull request.

## Backup and restore

The build state of activities built from files (fingerprint and source) is backed up with the activity, so a copy of the course (template or run) knows which activities were built and rebuilds them from the same files. Change requests and the link check cache are not backed up.

## License

2026 Nicolas Roeschli. GNU GPL v3 or later, see https://www.gnu.org/copyleft/gpl.html. Bundled symfony/yaml, symfony/deprecation-contracts and symfony/polyfill-ctype: MIT (`vendor/`).
