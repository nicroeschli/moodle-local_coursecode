# Course as code (local_coursecode)

[![Moodle Plugin CI](https://github.com/nicroeschli/moodle-local_coursecode/actions/workflows/ci.yml/badge.svg)](https://github.com/nicroeschli/moodle-local_coursecode/actions/workflows/ci.yml)

Course content that lives only in a Moodle database cannot be reviewed, diffed or reused like code, and nobody sees which pages have gone stale. This plugin keeps a course and a folder of plain files in Git in sync, reports what is wrong or ageing in course content, and turns a teacher's suggested fix into a Git branch and a GitHub pull request.

It has three parts:

1. **Two-way Git/YAML sync.** Content is plain HTML next to a YAML file. The export is deterministic (same course, same bytes), so Git diffs show real changes only.
2. **Content health.** A report of broken links, empty pages, missing alt text and stale content. It works on any course, without Git.
3. **Change requests.** Teachers suggest a change on the page itself. A reviewer accepts it, and the plugin creates a branch, a commit and a pull request.

Requires [local_blueprint](https://github.com/nicroeschli/moodle-local_blueprint), whose course model reads a course and writes it in place. This plugin is the file side.

## Screenshots

**Content health** (`/local/coursecode/health.php`): what is wrong or ageing in each course, worst first.

![Content health report listing courses with High, Medium and Low counts](docs/coursecode-1-health.png)

**One course in detail**, with Fix and Open links for every finding.

![Content health of one course: broken link, image without alt text, empty page, skipped heading level, stale page](docs/coursecode-2-health-course.png)

**Suggest mode**: a teacher selects words on the page and proposes a better text.

![Suggest a change dialog on a page, with the selected text, the proposed version and a note](docs/coursecode-3-suggest-change.png)

**Change requests**: open suggestions of all courses where you review.

![Change requests list with an inline suggestion and a general suggestion](docs/coursecode-4-change-requests.png)

**Review**: accept (with Git configured: branch, commit and pull request on the course files) or reject with a comment.

![Review of a change request: text now, proposed text, accept or reject](docs/coursecode-5-review.png)

## Quick start

1. Install local_blueprint, then this plugin.
2. Set `coursesdir` to a checkout of your course repository, readable by the web server.
3. Add a folder with a `course.yaml` (see Folder layout) and run `php local/coursecode/cli/content.php --push`.
4. Open `/local/coursecode/health.php` for the content health report. This step needs no repository.

## Core features

### Sync

- **Push** (repo to Moodle): creates or updates the course, its sections and its activities (page, label, LTI, book), matched by idnumber.
- **Pull** (Moodle to repo): writes the folder from the course, gives activities made in Moodle an idnumber, and keeps YAML comments when the data did not change.
- **Conflict refusal**: per section the content hash of the last sync is kept. The side that changed wins. If both sides changed, that is a conflict and nothing of that course is written.

### Code-only fields

These are never read back from Moodle: `opens` (date restriction, `start [HH:MM]` = course start), `completion`, `requires`, `tooltype`, `visible`.

### Built activities

Built from files and never read back. An activity is rebuilt when its YAML entry or a referenced file changes, and attempts are lost then.

- `quiz`: `questions:` (Moodle XML file). Optional `attempts:` (0 = unlimited), `timelimit:` (minutes), `grade:` (maximum grade, default 10), `gradepass:`, `behaviour:` (question behaviour, default `immediatefeedback`), `review: marks` (after the attempt only the marks and the overall feedback are shown).
- `feedback`: `items:` (rating, choice, text, label).
- `h5pactivity`: `package:` (an H5P folder, zipped reproducibly).
- `\local_coursecode\builder` also builds lesson, glossary and resource for callers that build whole courses.

### Step folders

A section with `steps: <folder>` gets one page per file `<NN>-<slug>.html`. The first line of each file is `<!-- step: {title: ...} -->`.

## Folder layout

```
<unit>/course.yaml                     idnumber, shortname, fullname, category, format, sections
<unit>/sections/<key>.html             section summary
<unit>/activities/<idnumber>.html      page content or label text (+ activities/<idnumber>/ files)
<unit>/activities/<idnumber>/NN.html   book chapter N (+ NN/ files)
```

A folder is a unit when its `course.yaml` has `coursecode: true`, or when a provider defines it (this plugin's own provider supplies local_blueprint's templates and modules).

A minimal `course.yaml` with one section, one page and one built quiz:

```yaml
coursecode: true
idnumber: demo-course
shortname: DEMO
fullname: Demo course
category: Demo
format: topics
sections:
  - key: intro
    title: Introduction
    summary: sections/intro.html
    activities:
      - type: page
        idnumber: demo-welcome
        name: Welcome
        content: activities/demo-welcome.html
      - type: quiz
        idnumber: demo-check
        name: Check
        questions: questions.xml
        attempts: 2
        timelimit: 10
```

`idnumber`, `shortname`, `fullname` and `category` are required. Every section needs a `key`. Paths are relative to the unit folder and may not leave it.

## Content health

`/local/coursecode/health.php` lists, per course, what is wrong or ageing in its content, worst course first (counts of High, Medium and Low). Each course has a drill-down with Fix (edit form) and Open links, and the list exports to CSV. Whoever holds `local/coursecode:viewhealth` in a course sees that course. Anyone else gets 403.

### Signals

Taken from the stored HTML of section summaries, pages, labels and book chapters:

- broken links (4xx), links without an answer (no response or 5xx after two retries), redirecting links
- empty pages and chapters
- images without an `alt` attribute (`alt=""` counts as decorative)
- skipped heading levels
- content last changed more than `healthstalemonths` ago (default 12, 0 = off)

### Link check

- Links are requested only by the adhoc task `\local_coursecode\task\check_links`, started with the button "Check links now". The health page itself never requests a link.
- The task sends HEAD, falls back to GET when refused, follows redirects by hand, and makes one request per second per host.
- Hosts matching `healthlinkskip`, and hosts named by providers, are listed but not requested.

## Change requests

Someone who teaches a course does not edit it directly (for example when the run is locked). They suggest a change and a reviewer decides. The suggest and review actions only exist in courses with a file side: the run of a blueprint (local_blueprint) or a course synced from files. The course itself is never changed by a suggestion.

### Suggest mode

The activity page gets a "Suggest mode" toggle in its header actions. It is shown to holders of `local/coursecode:suggestchange` or `local/coursecode:reviewchanges`. Participants get neither the toggle nor the script.

With the mode on:

- Selected words in the page content get a floating "Suggest a change" button (Alt+Shift+S). It opens a dialog with the words in their context (read-only), an editable copy, a note and one screenshot.
- A picture, code box or table is targeted by a click, or by its own keyboard button.
- Open suggestions of the page are highlighted with a numbered marker that shows the request. Suggestions whose words are gone are listed as not placed.

A plugin that shows a page as content only (for example a presenter window) turns suggest mode off with the hook `\local_coursecode\hook\before_suggest_mode` (`disable()`).

### General suggestions

A suggestion with no place on the page uses a form at `change.php?cmid=<cmid>`. The form is reached from the link "General suggestion" inside suggest mode (in the suggest mode banner and in the dialog), or directly by URL. It asks what is wrong (required), the text now and the proposed text (optional), and one screenshot. A proposed text needs the text now. An empty proposed text removes it.

### Review

`changes.php` lists suggestions with a filter (Open, Accepted, Rejected, All). Reviewers see every request of the courses where they review, other users see their own. A suggestion with a place on the page shows the context with only the change highlighted. Reject needs a comment. Accept may correct both texts first.

### Accept with a text

Accepting a suggestion with a text:

1. Finds the activity's file in the clone of the content repository: a step file or a page's `content:` file, in the source course's unit first, then the other units (for example a module).
2. Replaces the text now exactly once, as written or HTML-escaped. A step file's header line is never touched.
3. Commits on a new branch `<changebranchprefix><id>-<activity>` from `changebase`, in the name of who suggested it, and pushes it. The push is forced, because the branch belongs to the request.
4. Opens a pull request through the GitHub REST API. Its body names course, activity, file, note, both texts, who suggested and who accepted, and the `changepreview` line. An open pull request of the branch is reused.

### Accept without a text, and failures

- Accept without a text keeps the request as an accepted note.
- Without `changerepo`, Accept records the decision and names the file (from `coursesdir`) to change by hand.
- On a failure (text not found or ambiguous, git, API) the request stays open with the error. Accept it again.

### Suggestions with a place on the page

If the reviewer leaves the text now unchanged, the suggestion is applied at its place. The quote must be in the file exactly once with its context, and only the characters that differ are replaced. Markup around and inside the quote stays.

If the quote changed, moved out of its context, or the change crosses markup, the request is marked `needsedit` ("Needs manual edit") and stays open. "I changed the file by hand" then accepts it without a commit. Suggestions on pictures, code boxes and tables are accepted as notes.

### Git and token handling

- git runs without a shell and never prompts. The clone is `moodledata/local_coursecode/repo`.
- The token for the push (https) and the API comes from the environment variable named in `changetokenenv`, never from the database. It is not in backups and not visible to administrators.
- For an https remote the token is passed as an environment header, never as an argument or into the clone's config.

## Requirements

Moodle 5.2 or later (tested on 5.2 and 5.3), PHP 8.3 or later, [local_blueprint](https://github.com/nicroeschli/moodle-local_blueprint) 1.0.0 or later. `git` on the server only for change requests. symfony/yaml is bundled in `vendor/` (see `thirdpartylibs.xml`), because Moodle has no YAML parser.

## Installation

Install local_blueprint first. Then copy this plugin to `local/coursecode`, or install the ZIP under Site administration > Plugins > Install plugins, and run the upgrade. Set `coursesdir` to the folder of your course repository.

## Settings

Site administration > Plugins > Local plugins > Course as code.

| Setting | Default | Description |
| --- | --- | --- |
| `coursesdir` | empty | Folder of the course repository. Default of `--courses` of the CLI. |
| `coursenav` | on | Show "Content health" and "Change requests" in the course navigation, for users who may use them. |
| `healthstalemonths` | 12 | Months after which unchanged content shows as "Not changed for long". 0 = off. |
| `healthlinkskip` | empty | Host patterns (`*` = any characters), one per line, whose links are listed but never requested. |
| `changerepo` | empty | Git remote (https URL) that accepted change requests are pushed to. Empty: Accept only records the decision and names the file. |
| `changebase` | `main` | Branch that change request branches start from and pull requests go to. |
| `changepath` | `courses` | Folder of the course files inside the repository (relative, like `coursesdir`). |
| `changebranchprefix` | `change-request/` | Branch name = prefix + request id + activity name. |
| `changeapi` | `https://api.github.com` | Base URL of the GitHub REST API. Empty: the branch is pushed, no pull request. |
| `changeghrepo` | empty | `owner/name` of the repository for the pull request. Empty: no pull request. |
| `changetokenenv` | `COURSECODE_GIT_TOKEN` | Name of the environment variable that holds the token. The name must start with `COURSECODE_`. |
| `changepreview` | empty | Text added to the pull request, for example a link to a content preview. `{branch}`, `{branchq}` (URL-encoded branch) and `{repo}` are replaced. |

## Capabilities

| Capability | Context | Default roles | Purpose |
| --- | --- | --- | --- |
| `local/coursecode:viewhealth` | Course | Editing teacher, Manager | See the content health page of the course. |
| `local/coursecode:suggestchange` | Course | Teacher, Editing teacher, Manager | Suggest a change to an activity's content. |
| `local/coursecode:reviewchanges` | Course | Manager | Review change requests and turn them into a branch and pull request. |

## CLI

```
php local/coursecode/cli/content.php --push [--courses=<dir>] [--product=<subfolder>]
php local/coursecode/cli/content.php --pull
php local/coursecode/cli/content.php --record
```

- `--push`: repo to Moodle, referenced units first. Exit 1 on a conflict, with nothing of that unit written. Caches are purged automatically when something changed.
- `--pull`: Moodle to repo. Prints log lines, then one JSON line `{files, delete}` for a writer on the host (the repo may be read-only in the container). Exit 1 on a conflict.
- `--take-moodle`: with `--pull`, takes sections that an interrupted push left marked from Moodle as they are.
- `--record`: reads the writer's JSON `{written, deleted}` from stdin and marks sections that are equal on both sides as synced.
- `--courses=<dir>`: the repo folder (default: setting `coursesdir`).
- `--product=<dir>`: only the units under this folder, relative to the repo folder. Units of providers are always included.

A pull is a pipeline: `--pull`, then a writer on the host that writes the files and prints what it wrote, then `--record`.

## Providers

Other plugins add their per-course data as files by shipping `classes/coursecode/provider.php` (class `<component>\coursecode\provider extends \local_coursecode\provider`). It is loaded only when this plugin is installed. A provider can add:

- extra HTML fields of pages and books (for example `*.notes.html`)
- course and section meta (for example `goals:`)
- the step files of a course format

This plugin's own provider adds the built activity types, the template and module units, and `{module: <name>}` section references. See `classes/provider.php`. The providers' fields and builders reach local_blueprint's course model through its hooks (`db/hooks.php`).

## Health providers

A plugin adds content health signals by shipping `classes/coursecode/health.php` (class `<component>\coursecode\health extends \local_coursecode\health\provider`). The methods are `signals()`, `course_issues($course, $content)`, optionally `site_issues()` (shown at site level to holders of the capability) and `link_skip_hosts()`.

## Architecture notes

### Change request anchors

- A suggestion with a place on the page stores an anchor as JSON in the `anchor` column. It is a text quote in the style of the W3C Web Annotation TextQuoteSelector (exact words plus 32 characters of context each side) with the character offset as a hint. For a picture, code box or table it is a block anchor (kind, position, short hash, label).
- `contenthash` is the sha1 of the activity's content when the suggestion was made.
- The text that both sides compare is the text projection of `change\anchor`: text nodes, entities decoded, runs of white space as one space.

### Suggest mode front end

- The toggle button carries `data-stepbar`, so a course format that hides the page header may repeat the marked actions elsewhere.
- The script is `amd/src/suggest.js`. It talks to the JSON endpoint `suggest.php`. Open suggestions are highlighted with the CSS Custom Highlight API.
- `classes/hook_callbacks.php` adds the toggle from the `before_http_headers` hook. It skips layouts without a page header (embedded, popup, frametop, redirect, maintenance, secure, print, login), guests, and pages where the `before_suggest_mode` hook disables it.

### Tables

- `local_coursecode_change`: change requests.
- `local_coursecode_link`: cache of link check results.
- `local_coursecode_cm`: build state of built activities (fingerprint and source).

## Backup and restore

The build state of activities built from files (fingerprint and source) is backed up with the activity. A copy of the course (template or run) knows which activities were built and rebuilds them from the same files. Change requests and the link check cache are not backed up.

## Privacy

The Privacy API exports and deletes change requests per course: who suggested, note, texts, screenshot, reviewer and comment. What was pushed to Git (commit author, pull request) is outside Moodle.

## Testing

The CI workflow (`.github/workflows/ci.yml`) runs moodle-plugin-ci: phplint, phpcs, phpdoc, validate, savepoints, mustache, grunt, phpunit and behat. phpmd runs but does not fail the build.

```
moodle-plugin-ci phpunit --fail-on-warning
moodle-plugin-ci behat --profile chrome
```

- PHPUnit (`tests/`): engine, builder, units, anchors, content health, change requests, change request security, blueprint hooks, backup.
- Change request tests use a local bare Git repository as the remote and `curl::mock_response()` for the GitHub API. They never open a real pull request.
- The fixture `tests/fixtures/demo` is a minimal unit used by `units_test.php` and the Behat features.
- Behat (`tests/behat/`): `push.feature` (a pushed folder becomes a course) and `suggest.feature` (suggest in place, accept into a commit, and a participant has no suggest mode). On a Behat site the change requests publish to a local repository.

## License

Copyright 2026 Nicolas Roeschli. GNU GPL v3 or later, see https://www.gnu.org/copyleft/gpl.html.

Bundled in `vendor/`: symfony/yaml, symfony/deprecation-contracts and symfony/polyfill-ctype, under the MIT license.
