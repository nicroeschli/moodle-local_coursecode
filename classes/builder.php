<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_coursecode;

use local_blueprint\model;
use Symfony\Component\Yaml\Yaml;

/**
 * Activities built from repo files and never read back: quiz (Moodle XML questions), feedback (items in YAML), H5P (a
 * package folder), plus lesson, glossary, resource, book and label for callers that build a whole course from files.
 *
 * Update rule: a fingerprint of the YAML entry and every file it references is kept per course module (local\state
 * cm/fp, table local_coursecode_cm); unchanged = nothing happens, changed = the activity is deleted and recreated
 * (attempts are lost). The source (cm/src: YAML entry + unit folder) lets copies of the course (templates, runs)
 * rebuild it from the same files.
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class builder {
    /** Types build() makes. */
    const TYPES = ['book', 'lesson', 'h5pactivity', 'quiz', 'resource', 'glossary', 'label', 'feedback'];
    /** Types the engine treats as built (the content types page, label, book and lti are read back instead). */
    const BUILT = ['quiz', 'feedback', 'h5pactivity'];

    /**
     * <unit>/<rel> for a path the YAML names, refused when it leaves the unit folder: absolute, a `..` segment, or
     * (existing paths) a symlink that resolves outside it.
     *
     * @param string $dir unit folder
     * @param string $rel path relative to it (may be a glob)
     * @return string path
     */
    public static function path(string $dir, string $rel): string {
        $bad = $rel === '' || $rel[0] === '/' || $rel[0] === '\\' || strpbrk($rel, "\0\n") !== false
            || in_array('..', preg_split('~[/\\\\]~', $rel), true);
        if (!$bad) {
            foreach (glob("$dir/$rel") ?: [] as $p) {
                $bad = $bad || !self::within($p, $dir);
            }
        }
        if ($bad) {
            throw new \moodle_exception('error', 'error', '', null, "local_coursecode: path '$rel' leaves the unit folder");
        }
        return "$dir/$rel";
    }

    /**
     * Does an existing path resolve inside a folder (symlinks followed)?
     *
     * @param string $path path
     * @param string $folder folder
     * @return bool
     */
    public static function within(string $path, string $folder): bool {
        $p = realpath($path);
        $f = realpath($folder);
        $f = $f === false ? false : rtrim($f, DIRECTORY_SEPARATOR);
        return $p !== false && $f !== false && ($p === $f || str_starts_with($p, $f . DIRECTORY_SEPARATOR));
    }

    /**
     * May a stored build source (cm/src) be built on this site: a built type, and a unit folder inside the course
     * repository (coursesdir)? Checked before a source from a backup is restored or built.
     *
     * @param mixed $src decoded source ['adef' => [...], 'dir' => folder]
     * @return bool
     */
    public static function source_ok($src): bool {
        $courses = (string) get_config('local_coursecode', 'coursesdir');
        return is_array($src) && is_array($src['adef'] ?? null) && is_string($src['dir'] ?? null)
            && in_array($src['adef']['type'] ?? '', self::BUILT, true) && $courses !== ''
            && is_dir($src['dir']) && self::within($src['dir'], $courses);
    }

    /**
     * All files of a file, a directory or a glob, keyed by path relative to $base.
     *
     * @param string $pattern file, directory or glob
     * @param string $base base folder
     * @return array relative path => path
     */
    public static function files(string $pattern, string $base): array {
        $out = [];
        foreach (glob($pattern) ?: [] as $p) {
            if (is_dir($p)) {
                $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($p, \FilesystemIterator::SKIP_DOTS));
                foreach ($it as $f) {
                    if (self::within($f->getPathname(), $base)) {
                        $out[substr($f->getPathname(), strlen($base) + 1)] = $f->getPathname();
                    }
                }
            } else if (self::within($p, $base)) {
                $out[substr($p, strlen($base) + 1)] = $p;
            }
        }
        ksort($out);
        return $out;
    }

    /**
     * Images a text references as @@PLUGINFILE@@/name, resolved from <unit>/media.
     *
     * @param string $text text
     * @param string $dir unit folder
     * @return array name => path
     */
    public static function media(string $text, string $dir): array {
        preg_match_all('~@@PLUGINFILE@@/(\w[\w.-]*)~', $text, $m);
        $out = [];
        foreach (array_unique($m[1]) as $name) {
            $out[$name] = "$dir/media/$name";
        }
        return array_filter($out, 'is_file'); // Other names (e.g. index.html of an uploaded directory) come from elsewhere.
    }

    /**
     * A user draft area holding $files, for module APIs that expect form uploads.
     *
     * @param array $files name => path
     * @return int draft item id
     */
    public static function draft(array $files): int {
        global $USER;
        $draft = file_get_unused_draft_itemid();
        model::put_files(\context_user::instance($USER->id)->id, 'user', 'draft', $draft, $files);
        return $draft;
    }

    /**
     * Fingerprint: the YAML entry plus the content of every file or folder a string value points to.
     *
     * @param array $adef YAML entry
     * @param string $dir unit folder
     * @return string sha1
     */
    public static function fingerprint(array $adef, string $dir): string {
        $parts = [json_encode($adef)];
        array_walk_recursive($adef, function ($v) use (&$parts, $dir) {
            if (is_string($v) && $v !== '' && strpbrk($v, "\n") === false && glob("$dir/$v")) {
                foreach (self::files(self::path($dir, $v), $dir) as $rel => $p) {
                    $parts[] = $rel . sha1_file($p);
                    foreach (self::media(file_get_contents($p), $dir) as $m) {
                        $parts[] = sha1_file($m);
                    }
                    // H5P content.json takes its `images/<name>` from <unit>/media (see h5p()).
                    preg_match_all('~"images/(\w[\w.-]*)"~', str_ends_with($p, '.json') ? file_get_contents($p) : '', $im);
                    foreach (array_unique($im[1]) as $img) {
                        $parts[] = is_file("$dir/media/$img") ? sha1_file("$dir/media/$img") : "missing:$img";
                    }
                }
            }
        });
        return sha1(implode('|', $parts));
    }

    /**
     * H5P package (.h5p zip) built from a folder; fixed mtimes and sorted entries, so the bytes are reproducible.
     * `images/<name>` paths in content.json are taken from <unit>/media.
     *
     * @param string $src package folder
     * @param string $dir unit folder
     * @param string $out zip path
     * @return string zip path
     */
    public static function h5p(string $src, string $dir, string $out): string {
        $files = self::files($src, $src);
        preg_match_all('~"images/(\w[\w.-]*)"~', file_get_contents("$src/content/content.json"), $m);
        foreach (array_unique($m[1]) as $img) {
            $files["content/images/$img"] = "$dir/media/$img";
        }
        ksort($files);
        $zip = new \ZipArchive();
        $zip->open($out, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        foreach ($files as $rel => $p) {
            $zip->addFile($p, $rel);
            $zip->setMtimeName($rel, 315532800);
        }
        $zip->close();
        return $out;
    }

    /**
     * Build state of a course module: ['build' => fingerprint, 'src' => ['adef', 'dir']|null].
     *
     * @param int $cmid course module id
     * @return array state
     */
    public static function state(int $cmid): array {
        return ['build' => (string) local\state::get('cm', $cmid, 'fp'),
            'src' => json_decode((string) local\state::get('cm', $cmid, 'src'), true)];
    }

    /**
     * Forget the build state of a course module (deleted by the caller).
     *
     * @param int $cmid course module id
     */
    public static function forget(int $cmid): void {
        local\state::delete_entity('cm', $cmid);
    }

    /**
     * Create, or recreate when its fingerprint changed, one activity of TYPES in a course section.
     * `completion:` view|grade|pass|manual, plus end (lesson), attempt (quiz: one attempt made), submit (feedback).
     * `gradepass:` grade to pass (any graded type).
     *
     * @param \stdClass $course course
     * @param int $sectionnum section number
     * @param array $adef YAML entry (type, idnumber, name and the type's fields)
     * @param string $dir unit folder (file paths of the entry are relative to it)
     * @param callable $say log callback ($what, $msg)
     * @return int course module id
     */
    public static function build(\stdClass $course, int $sectionnum, array $adef, string $dir, callable $say): int {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->dirroot . '/mod/lesson/locallib.php');
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        require_once($CFG->libdir . '/resourcelib.php');
        require_once($CFG->libdir . '/completionlib.php');
        $type = (string) ($adef['type'] ?? '');
        if (!in_array($type, self::TYPES, true)) {
            throw new \moodle_exception('error', 'error', '', null, "local_coursecode: cannot build type '$type'");
        }
        $fp = self::fingerprint($adef, $dir);
        $cm = $DB->get_record('course_modules', ['course' => $course->id, 'idnumber' => $adef['idnumber']]);
        if ($cm && local\state::get('cm', (int) $cm->id, 'fp') === $fp) {
            $say('ok', "$type {$adef['name']}");
            return $cm->id;
        }
        if ($cm) {
            \core_courseformat\formatactions::cm($course)->delete($cm->id);
            self::forget((int) $cm->id);
        }
        $intro = $adef['intro'] ?? '';
        $info = (object) ([
            'modulename' => $type, 'module' => $DB->get_field('modules', 'id', ['name' => $type]),
            'course' => $course->id, 'section' => $sectionnum, 'visible' => 1, 'cmidnumber' => $adef['idnumber'],
            'name' => $adef['name'], 'introeditor' => ['text' => $intro, 'format' => FORMAT_MARKDOWN, 'itemid' => 0],
            'showdescription' => (int) !empty($adef['showdescription']),
        ] + model::completion($adef));
        if (isset($adef['gradepass'])) {
            $info->gradepass = $adef['gradepass'];
        }
        self::settings($info, $type, $adef, $dir);

        $mod = add_moduleinfo($info, $course);
        $ctx = \context_module::instance($mod->coursemodule);
        $instance = $DB->get_record($type, ['id' => $mod->instance]);
        $md = fn(string $rel) => trim(file_get_contents(self::path($dir, $rel)));
        $list = function ($v) use ($dir) {
            if (!is_string($v)) {
                return $v;
            }
            helper::yaml();
            return Yaml::parseFile(self::path($dir, $v));
        };

        if ($type === 'book') {
            foreach ($adef['chapters'] as $i => $ch) {
                $text = $md($ch['content']);
                $id = $DB->insert_record('book_chapters', ['bookid' => $instance->id, 'pagenum' => $i + 1, 'subchapter' => 0,
                    'title' => $ch['title'], 'content' => $text, 'contentformat' => FORMAT_MARKDOWN, 'hidden' => 0,
                    'timecreated' => time(), 'timemodified' => time(), 'importsrc' => '']);
                model::put_files($ctx->id, 'mod_book', 'chapter', $id, self::media($text, $dir));
            }
        } else if ($type === 'lesson') {
            self::lesson_pages($instance, $mod->coursemodule, $list($adef['pages']), $dir, $md);
        } else if ($type === 'quiz') {
            self::quiz_questions($course, $instance, $mod->coursemodule, self::path($dir, $adef['questions']), $adef['idnumber']);
        } else if ($type === 'feedback') {
            self::feedback_items($instance, $list($adef['items']));
        } else if ($type === 'glossary') {
            foreach ($list($adef['entries']) as $e) {
                $DB->insert_record('glossary_entries', ['glossaryid' => $instance->id, 'userid' => get_admin()->id,
                    'concept' => $e['concept'], 'definition' => $e['definition'], 'definitionformat' => FORMAT_MARKDOWN,
                    'definitiontrust' => 0, 'attachment' => '', 'timecreated' => time(), 'timemodified' => time(),
                    'teacherentry' => 1, 'sourceglossaryid' => 0, 'usedynalink' => 0, 'casesensitive' => 0,
                    'fullmatch' => 0, 'approved' => 1]);
            }
        }
        local\state::set('cm', (int) $mod->coursemodule, 'fp', $fp, 0, (int) $course->id);
        local\state::set('cm', (int) $mod->coursemodule, 'src', json_encode(
            ['adef' => $adef, 'dir' => $dir],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        ), 0, (int) $course->id);
        $say($cm ? 'recreate' : 'create', "$type {$adef['name']}");
        return $mod->coursemodule;
    }

    /**
     * The add_moduleinfo settings of a type (fixed defaults; the YAML entry adds what it may set).
     *
     * @param \stdClass $info module info (changed)
     * @param string $type module name
     * @param array $adef YAML entry
     * @param string $dir unit folder
     */
    private static function settings(\stdClass $info, string $type, array $adef, string $dir): void {
        global $USER;
        $set = function (array $values) use ($info) {
            foreach ($values as $k => $v) {
                $info->$k = $v;
            }
        };
        switch ($type) {
            case 'book':
                $set(['numbering' => 1, 'navstyle' => 2, 'customtitles' => 0]); // Numbers; text links with chapter titles.
                break;
            case 'lesson':
                $set(['progressbar' => 1, 'ongoing' => 0, 'displayleft' => 1, 'displayleftif' => 0, 'slideshow' => 0,
                    'maxanswers' => 5, 'feedback' => 1, 'activitylink' => 0, 'available' => 0, 'deadline' => 0,
                    'usepassword' => 0, 'password' => '', 'dependency' => 0, 'timespent' => 0, 'completed' => 0,
                    'gradebetterthan' => 0, 'modattempts' => 0, 'review' => 0, 'maxattempts' => 1,
                    'nextpagedefault' => 0, 'maxpages' => 0, 'practice' => 1, 'custom' => 1, 'retake' => 1,
                    'usemaxgrade' => 0, 'minquestions' => 0, 'grade' => 0]);
                $info->completionendreached = (int) (($adef['completion'] ?? '') === 'end');
                $info->mediafile = file_get_unused_draft_itemid();
                break;
            case 'h5pactivity':
                $core = (new \core_h5p\factory())->get_core();
                $display = \core_h5p\helper::decode_display_options($core);
                $info->displayoptions = \core_h5p\helper::get_display_options($core, $display);
                $set(['enabletracking' => 1, 'grademethod' => 1 /* Highest attempt. */, 'reviewmode' => 1, 'grade' => 100]);
                $name = basename($adef['package']) . '.h5p';
                $info->packagefile = self::draft([$name =>
                    self::h5p(self::path($dir, $adef['package']), $dir, make_request_directory() . "/$name")]);
                break;
            case 'quiz':
                // Review: everything at once (default), or `review: marks` = only the attempt, the marks and the overall
                // feedback after it is finished (an exam: no right answers shown).
                $whats = ['attempt', 'correctness', 'maxmarks', 'marks', 'specificfeedback', 'generalfeedback', 'rightanswer',
                    'overallfeedback'];
                $marksonly = ($adef['review'] ?? '') === 'marks';
                foreach ($whats as $what) {
                    foreach (['during', 'immediately', 'open', 'closed'] as $when) {
                        $info->{$what . $when} = (int) (!$marksonly
                            || ($when !== 'during' && in_array($what, ['attempt', 'maxmarks', 'marks', 'overallfeedback'], true)));
                    }
                }
                // Optional: attempts (0 = unlimited), timelimit (minutes), grade (maximum grade).
                $set(['timeopen' => 0, 'timeclose' => 0, 'preferredbehaviour' => $adef['behaviour'] ?? 'immediatefeedback',
                    'attempts' => (int) ($adef['attempts'] ?? 0), 'attemptonlast' => 0, 'grademethod' => QUIZ_GRADEHIGHEST,
                    'decimalpoints' => 1, 'questiondecimalpoints' => -1, 'questionsperpage' => 1, 'shuffleanswers' => 1,
                    'sumgrades' => 0, 'grade' => (float) ($adef['grade'] ?? 10), 'timelimit' => (int) ($adef['timelimit'] ?? 0) * MINSECS,
                    'overduehandling' => 'autosubmit', 'graceperiod' => 0,
                    'quizpassword' => '', 'subnet' => '', 'browsersecurity' => '-', 'delay1' => 0, 'delay2' => 0,
                    'showuserpicture' => 0, 'showblocks' => 0, 'navmethod' => QUIZ_NAVMETHOD_FREE]);
                $info->completionminattempts = (int) (($adef['completion'] ?? '') === 'attempt');
                $info->completionattemptsexhausted = 0;
                break;
            case 'feedback':
                // Anonymous, one submission per user and course, no mails; items from `items:` (YAML).
                $set(['anonymous' => 1 /* FEEDBACK_ANONYMOUS_YES */, 'email_notification' => 0, 'multiple_submit' => 0,
                    'autonumbering' => 0, 'site_after_submit' => '', 'publish_stats' => 0, 'timeopen' => 0, 'timeclose' => 0,
                    'page_after_submitformat' => FORMAT_HTML]);
                $info->page_after_submit = trim((string) ($adef['after_submit'] ?? ''));
                $info->page_after_submit_editor = ['text' => $info->page_after_submit, 'format' => FORMAT_HTML, 'itemid' => 0];
                $info->completionsubmit = (int) (($adef['completion'] ?? '') === 'submit');
                break;
            case 'resource':
                $from = self::path($dir, $adef['files']);
                $files = self::files($from, is_dir($from) ? $from : dirname($from));
                $info->files = self::draft($files);
                if (!empty($adef['main'])) {
                    $main = dirname("/{$adef['main']}");
                    file_set_sortorder(
                        \context_user::instance($USER->id)->id,
                        'user',
                        'draft',
                        $info->files,
                        $main === '/' ? '/' : "$main/",
                        basename($adef['main']),
                        1
                    );
                }
                $info->display = ['embed' => RESOURCELIB_DISPLAY_EMBED, 'open' => RESOURCELIB_DISPLAY_OPEN,
                    'new' => RESOURCELIB_DISPLAY_NEW, 'download' => RESOURCELIB_DISPLAY_DOWNLOAD][$adef['display'] ?? 'embed'];
                $set(['printintro' => 1, 'showsize' => 1, 'showtype' => 1, 'filterfiles' => 0]);
                break;
            case 'glossary':
                $set(['globalglossary' => 0, 'mainglossary' => 0, 'defaultapproval' => 1, 'allowduplicatedentries' => 0,
                    'allowcomments' => 0, 'usedynalink' => 0, 'displayformat' => 'dictionary', 'approvaldisplayformat' => 'default',
                    'entbypage' => 20, 'showalphabet' => 1, 'showall' => 1, 'showspecial' => 1, 'allowprintview' => 1,
                    'rsstype' => 0, 'rssarticles' => 0, 'assessed' => 0]);
                break;
        }
    }

    /**
     * Lesson pages in YAML order. type content = page with buttons, multichoice/truefalse = question page.
     * Jumps: next, end, back (previous page), or the title of another page (branching).
     *
     * @param \stdClass $lesson lesson record
     * @param int $cmid course module id
     * @param array $pages page entries
     * @param string $dir unit folder
     * @param callable $md reads a file of the unit
     */
    private static function lesson_pages(\stdClass $lesson, int $cmid, array $pages, string $dir, callable $md): void {
        global $DB, $CFG;
        $lesson->cmid = $cmid;
        $lessonobj = new \lesson($lesson);
        $ctx = \context_module::instance($cmid);
        \lesson_page_type_manager::get($lessonobj); // Loads the page types (and their LESSON_PAGE_* constants).
        $types = ['content' => LESSON_PAGE_BRANCHTABLE, 'multichoice' => LESSON_PAGE_MULTICHOICE,
            'truefalse' => LESSON_PAGE_TRUEFALSE];
        $ids = [];
        $prev = 0;
        foreach ($pages as $p) {
            $text = isset($p['content']) ? $md($p['content']) : $p['text'];
            $rec = ['lessonid' => $lesson->id, 'title' => $p['title'], 'qtype' => $types[$p['type']], 'pageid' => $prev,
                'layout' => 1, 'display' => 1, // No 'qoption' key: create() treats any value as "multiple answers".
                'contents_editor' => ['text' => $text, 'format' => FORMAT_MARKDOWN, 'itemid' => 0]];
            foreach ($p['answers'] ?? [] as $i => $a) {
                $rec['answer_editor'][$i] = ['text' => $a['text'], 'format' => FORMAT_PLAIN];
                $rec['response_editor'][$i] = ['text' => $a['response'] ?? '', 'format' => FORMAT_MARKDOWN];
                $rec['jumpto'][$i] = LESSON_NEXTPAGE;
                $rec['score'][$i] = (int) !empty($a['correct']);
            }
            $page = \lesson_page::create((object) $rec, $lessonobj, $ctx, $CFG->maxbytes);
            model::put_files($ctx->id, 'mod_lesson', 'page_contents', $page->id, self::media($text, $dir));
            $ids[$p['title']] = $prev = $page->id;
        }
        // Second pass: resolve jumps now that every page has an id.
        $order = array_values($ids);
        foreach ($pages as $n => $p) {
            $answers = array_values($DB->get_records('lesson_answers', ['pageid' => $ids[$p['title']]], 'id'));
            foreach ($p['answers'] ?? [] as $i => $a) {
                $jump = $a['jump'] ?? 'next';
                $to = ['next' => LESSON_NEXTPAGE, 'end' => LESSON_EOL, 'back' => $order[max(0, $n - 1)]][$jump] ?? $ids[$jump];
                $DB->set_field('lesson_answers', 'jumpto', $to, ['id' => $answers[$i]->id]);
            }
        }
    }

    /**
     * Feedback questions in YAML order. Item types: rating (scale of `options`, one radio row), choice (radio,
     * `options`), text (multi-line answer), label (text between questions, `text`). `required: true` = mandatory.
     *
     * @param \stdClass $feedback feedback record
     * @param array $items item entries
     */
    public static function feedback_items(\stdClass $feedback, array $items): void {
        global $DB;
        foreach (array_values($items) as $i => $it) {
            $opts = array_map('strval', $it['options'] ?? []);
            [$typ, $pres, $hasvalue] = match ($it['type']) {
                'rating' => ['multichoicerated', 'r>>>>>' . implode('|', array_map(
                    fn($o, $n) => ($n + 1) . "####$o",
                    $opts,
                    array_keys($opts)
                )) . '<<<<<1', 1],
                'choice' => ['multichoice', 'r>>>>>' . implode('|', $opts) . '<<<<<1', 1],
                'text' => ['textarea', '60|4', 1],
                'label' => ['label', (string) $it['text'], 0],
            };
            $DB->insert_record('feedback_item', ['feedback' => $feedback->id, 'template' => 0,
                'name' => (string) ($it['name'] ?? ''), 'label' => (string) ($it['key'] ?? ''), 'presentation' => $pres,
                'typ' => $typ, 'hasvalue' => $hasvalue, 'position' => $i + 1, 'required' => (int) !empty($it['required']),
                'dependitem' => 0, 'dependvalue' => '',
                'options' => $typ === 'multichoicerated' || $typ === 'multichoice' ? 'h' : '']);
        }
    }

    /**
     * Import a Moodle XML file into a question category (course question bank) and add every question to the quiz.
     *
     * @param \stdClass $course course
     * @param \stdClass $quiz quiz record
     * @param int $cmid course module id
     * @param string $xml Moodle XML file
     * @param string $idnumber category idnumber (the quiz's)
     */
    private static function quiz_questions(\stdClass $course, \stdClass $quiz, int $cmid, string $xml, string $idnumber): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/question/format.php');
        require_once($CFG->dirroot . '/question/format/xml/format.php');
        $bank = \core_question\local\bank\question_bank_helper::get_default_open_instance_system_type($course, true);
        $bankctx = \context_module::instance($bank->id);
        $cat = $DB->get_record('question_categories', ['contextid' => $bankctx->id, 'idnumber' => $idnumber]);
        if ($cat) {
            // Questions of the deleted previous quiz are unused now.
            $old = $DB->get_fieldset_sql('SELECT qv.questionid FROM {question_versions} qv
                JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid WHERE qbe.questioncategoryid = ?', [$cat->id]);
            array_map('question_delete_question', $old);
        } else {
            $top = question_get_top_category($bankctx->id, true);
            $cat = (object) ['name' => $quiz->name, 'contextid' => $bankctx->id, 'info' => '', 'infoformat' => FORMAT_HTML,
                'stamp' => make_unique_id_code(), 'parent' => $top->id, 'sortorder' => 999, 'idnumber' => $idnumber];
            $cat->id = $DB->insert_record('question_categories', $cat);
        }
        $qf = new \qformat_xml();
        $qf->setCategory($cat);
        $qf->setContexts([$bankctx]);
        $qf->setCourse($course);
        $qf->setFilename($xml);
        $qf->setRealfilename(basename($xml));
        $qf->setMatchgrades('error');
        $qf->setCatfromfile(false);
        $qf->setContextfromfile(false);
        $qf->setStoponerror(true);
        ob_start();
        $ok = $qf->importpreprocess() && $qf->importprocess() && $qf->importpostprocess();
        $log = ob_get_clean();
        if (!$ok) {
            throw new \moodle_exception('generalexceptionmessage', 'error', '', 'question import failed: ' . strip_tags($log));
        }
        $quiz->cmid = $cmid;
        foreach ($qf->questionids as $qid) {
            quiz_add_quiz_question($qid, $quiz, 0);
        }
        \mod_quiz\quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
    }
}
