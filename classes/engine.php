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
 * Course as code: a course folder in Git and its course in Moodle, synced both ways.
 *
 * A unit is a folder with one course in Moodle (unit array: dir, file, def = the parsed YAML, idnumber, shortname,
 * fullname, category, prefix for idnumbers made in Moodle, kind = a label for the log; `onekey`: the unit has exactly
 * one section with that fixed key). Units come from providers (e.g. templates and modules of another plugin) or from a
 * course.yaml with `coursecode: true`. Content is HTML: sections/<key>.html (section summary), activities/<idnumber>.html
 * (page content, label text), activities/<idnumber>/ (files of a page); a book lists its chapters in the YAML, chapter N
 * in activities/<idnumber>/NN.html with its files in activities/<idnumber>/NN/. Other plugins add per-activity HTML
 * fields (e.g. notes: NN.notes.html), code-only meta (course/section/activity keys), step headers, built activity types
 * and section references through their coursecode provider (\local_coursecode\provider).
 *
 * Reading a course as a model and writing a model into a course is local_blueprint\model (the course model of
 * course blueprints); this class is the file side. Two-way sync: push (repo -> Moodle) and pull (Moodle -> repo). Per
 * section a hash of its content at the last sync is kept (base in the model state); a side that changed since then wins,
 * both changed = conflict, nothing is overwritten. Lock times (`opens`), completion and the lti tool type are code only
 * (never read back from Moodle).
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class engine {
    /** Code-only activity fields of the YAML (providers add theirs). */
    const ACTIVITYMETA = ['opens', 'completion', 'requires', 'tooltype', 'visible'];

    // Units.

    /**
     * Every unit under $courses: the providers' units first (in provider order), then the generic ones (course.yaml with
     * `coursecode: true`, any depth). $filter: only units whose folder starts with it (relative to $courses).
     * $new: the providers may add units that exist in Moodle only so far (written by the first pull).
     *
     * @param string $courses repo folder
     * @param string $filter relative folder prefix ('' = all)
     * @param bool $new include units without a folder yet
     * @return array units
     */
    public static function units(string $courses, string $filter = '', bool $new = false): array {
        helper::yaml();
        // Relative paths cut strlen($courses) + 1: a trailing slash would eat one character.
        $courses = rtrim($courses, '/');
        $out = [];
        $claimed = [];
        foreach (providers::all() as $p) {
            foreach ($p->units($courses, $filter, $new) as $u) {
                $out[] = $u;
                $claimed[$u['dir']] = true;
            }
        }
        $it = is_dir($courses) ? new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(
            $courses,
            \FilesystemIterator::SKIP_DOTS
        )) : [];
        $generic = [];
        foreach ($it as $f) {
            $dir = $f->getPath();
            if (
                $f->getFilename() !== 'course.yaml' || isset($claimed[$dir])
                    || ($filter !== '' && !str_starts_with(substr($dir, strlen($courses) + 1) . '/', rtrim($filter, '/') . '/'))
            ) {
                continue;
            }
            $def = Yaml::parseFile($f->getPathname());
            if (!empty($def['coursecode'])) {
                $generic[$dir] = self::unit($dir, $def);
            }
        }
        ksort($generic);
        return array_merge($out, array_values($generic));
    }

    /**
     * Generic unit of a folder with a course.yaml (`coursecode: true`, idnumber, shortname, fullname, category).
     *
     * @param string $dir folder
     * @param array|null $def parsed YAML (read when null)
     * @return array unit
     */
    public static function unit(string $dir, ?array $def = null): array {
        helper::yaml();
        $file = "$dir/course.yaml";
        $def ??= Yaml::parseFile($file);
        foreach (['idnumber', 'shortname', 'fullname', 'category'] as $k) {
            ($def[$k] ?? '') !== '' || throw new \moodle_exception('error', 'error', '', null, "$file: $k missing");
        }
        return ['kind' => 'course', 'dir' => $dir, 'file' => $file, 'def' => $def, 'name' => (string) $def['shortname'],
            'idnumber' => (string) $def['idnumber'], 'shortname' => (string) $def['shortname'], 'fullname' => (string) $def['fullname'],
            'category' => (string) $def['category'], 'prefix' => strtolower((string) $def['shortname'])];
    }

    /**
     * Folder of a book chapter's files (relative to the unit), $i from 0. Chapter content: the same path + .html.
     *
     * @param string $idnumber
     * @param int $i
     * @return string
     */
    public static function chapter_dir(string $idnumber, int $i): string {
        return sprintf('activities/%s/%02d', $idnumber, $i + 1);
    }

    // Steps.

    /**
     * Step files of a folder (relative to the unit), in file name order: <NN>-<slug>.html with a first line
     * `<!-- step: {title: ..., <fields of the providers>} -->`, provider fields of the page in <NN>-<slug>.<field>.html,
     * files in <NN>-<slug>/. Each step is a page (idnumber <prefix>-step-<slug>, so the number can change without a new
     * activity); the header fields are code only (meta 'step', completion from the providers, else on view).
     *
     * @param string $dir unit folder
     * @param string $rel step folder relative to the unit
     * @param string $prefix idnumber prefix of the unit
     * @return array list of ['act', 'file', 'head', 'meta']
     */
    public static function steps(string $dir, string $rel, string $prefix): array {
        $out = [];
        $fields = providers::fields();
        $files = array_filter(
            glob("$dir/$rel/*.html") ?: [],
            fn($p) => !array_filter($fields, fn($f) => str_ends_with($p, ".$f.html"))
        );
        sort($files);
        foreach ($files as $p) {
            $name = basename($p, '.html');
            preg_match('/^\d+-([a-z0-9-]+)$/', $name, $mm) || throw new \moodle_exception(
                'error',
                'error',
                '',
                null,
                "$p: step files are named <NN>-<slug>.html (lower case)"
            );
            [$head, $body] = self::step_split(file_get_contents($p), $p);
            $act = ['type' => 'page', 'idnumber' => "$prefix-step-{$mm[1]}", 'name' => $head['title'], 'intro' => '',
                'content' => trim($body)];
            foreach ($fields as $f) {
                if (is_readable("$dir/$rel/$name.$f.html") && ($n = trim(file_get_contents("$dir/$rel/$name.$f.html"))) !== '') {
                    $act[$f] = $n;
                }
            }
            $act['files'] = $act['filesrc'] = [];
            foreach (glob("$dir/$rel/$name/*") ?: [] as $f) {
                $act['files'][basename($f)] = sha1_file($f);
                $act['filesrc'][basename($f)] = $f;
            }
            ksort($act['files']);
            $step = array_diff_key($head, ['title' => 1]);
            $out[] = ['act' => $act, 'file' => "$rel/$name.html", 'head' => $head,
                'meta' => ['step' => $step, 'completion' => providers::step_completion($step)]];
        }
        return $out;
    }

    /**
     * [header fields, body] of a step file.
     *
     * @param string $text file content
     * @param string $where name for errors
     * @return array [head, body]
     */
    public static function step_split(string $text, string $where = 'step'): array {
        helper::yaml();
        preg_match('/^<!--\s*step:\s*(\{.*?\})\s*-->[ \t]*\R?/', $text, $mm) || throw new \moodle_exception(
            'error',
            'error',
            '',
            null,
            "$where: first line must be <!-- step: {title: ..., ...} -->"
        );
        $head = Yaml::parse($mm[1]);
        (is_array($head) && trim((string) ($head['title'] ?? '')) !== '')
            || throw new \moodle_exception('error', 'error', '', null, "$where: step header needs a title");
        $head['title'] = (string) $head['title'];
        return [providers::step_head($head, $where), substr($text, strlen($mm[0]))];
    }

    /**
     * The header line of a step (field order of the providers).
     *
     * @param string $title step title
     * @param array $step code-only step fields
     * @return string the comment line
     */
    public static function step_header(string $title, array $step): string {
        helper::yaml();
        $f = ['title' => $title] + providers::step_fields($step);
        $parts = array_map(fn($k, $v) => "$k: " . (is_int($v) ? $v : Yaml::dump($v)), array_keys($f), $f);
        return '<!-- step: {' . implode(', ', $parts) . '} -->';
    }

    // Repo side.

    /**
     * The repo's model of a unit: sections (key => content), order, meta (code-only fields) and section references
     * (key '<ref key>:<name>' => name, e.g. module:welcome; kept under 'modules' in the model and state).
     *
     * @param array $unit unit
     * @return array model
     */
    public static function repo_model(array $unit): array {
        helper::yaml();
        $dir = $unit['src'] ?? $unit['dir'];  // A unit made in Moodle reads its source's folder until it has its own.
        $read = function (string $rel) use ($dir) {
            is_readable("$dir/$rel") || throw new \moodle_exception('error', 'error', '', null, "$dir/$rel missing");
            return trim(file_get_contents("$dir/$rel"));
        };
        $fields = providers::fields();
        $built = providers::built_types();
        $types = array_merge(model::TYPES, $built);
        $metakeys = array_flip(array_merge(self::ACTIVITYMETA, providers::activity_meta()));
        $refkey = providers::ref_key();
        $m = ['sections' => [], 'order' => [], 'meta' => ['sections' => [], 'activities' => []], 'modules' => []];
        if ($course = providers::course_meta($unit['def'], $unit['file'])) {
            $m['meta']['course'] = $course;
        }
        foreach ($unit['def']['sections'] as $i => $s) {
            if ($refkey !== null && isset($s[$refkey])) {
                $key = "$refkey:{$s[$refkey]}";
                $m['modules'][$key] = $s[$refkey];
                $m['order'][] = $key;
                continue;
            }
            $key = $unit['onekey'] ?? ($s['key'] ?? throw new \moodle_exception(
                'error',
                'error',
                '',
                null,
                "{$unit['file']}: section " . ($i + 1) . ' has no key'
            ));
            $acts = [];
            if (isset($s['steps'])) {
                // A folder of step files = one page per step, before the other activities.
                $m['stepdirs'][$key] = (string) $s['steps'];
                foreach (self::steps($dir, (string) $s['steps'], $unit['prefix']) as $st) {
                    $acts[] = $st['act'];
                    $m['meta']['activities'][$st['act']['idnumber']] = $st['meta'];
                    $m['stepfiles'][$st['act']['idnumber']] = $st['file'];
                }
            }
            foreach ($s['activities'] ?? [] as $a) {
                in_array($a['type'], $types, true) || throw new \moodle_exception(
                    'error',
                    'error',
                    '',
                    null,
                    "{$unit['file']}: type {$a['type']} is not supported (" . implode(', ', $types) . ')'
                );
                if (in_array($a['type'], $built, true)) {
                    $acts[] = ['type' => $a['type'], 'idnumber' => $a['idnumber'],
                        'build' => providers::builder($a['type'])->fingerprint($a, $dir),
                        'src' => ['adef' => $a, 'dir' => $dir]];
                    $m['meta']['activities'][$a['idnumber']] = array_intersect_key($a, array_diff_key(
                        $metakeys,
                        ['tooltype' => 1]
                    ));
                    continue;
                }
                $act = ['type' => $a['type'], 'idnumber' => $a['idnumber']];
                if ($a['type'] !== 'label') {
                    $act['name'] = (string) $a['name'];
                    $act['intro'] = trim((string) ($a['intro'] ?? ''));
                }
                if ($a['type'] === 'lti') {
                    $act['toolurl'] = (string) $a['toolurl'];
                } else if ($a['type'] === 'book') {
                    $act['chapters'] = [];
                    foreach ($a['chapters'] ?? [] as $i => $ch) {
                        $c = ['title' => (string) $ch['title'], 'content' => $read($ch['content']), 'files' => [], 'filesrc' => []];
                        if (!empty($ch['sub'])) {
                            $c['sub'] = true;
                        }
                        foreach ($fields as $f) {
                            // Provider fields (e.g. notes): only when present, like 'sub'.
                            if (isset($ch[$f])) {
                                $c[$f] = $read($ch[$f]);
                            }
                        }
                        foreach (glob($dir . '/' . self::chapter_dir($a['idnumber'], $i) . '/*') ?: [] as $p) {
                            $c['files'][basename($p)] = sha1_file($p);
                            $c['filesrc'][basename($p)] = $p;
                        }
                        ksort($c['files']);
                        $act['chapters'][] = $c;
                    }
                    foreach ($fields as $f) {
                        if (isset($a[$f])) {
                            $act[$f] = $read($a[$f]);
                        }
                    }
                } else {
                    $act['content'] = $read($a['content']);
                    foreach ($a['type'] === 'page' ? $fields : [] as $f) {
                        if (isset($a[$f])) {
                            $act[$f] = $read($a[$f]);
                        }
                    }
                }
                if ($a['type'] === 'page') {
                    $act['files'] = [];
                    $act['filesrc'] = [];
                    foreach (glob("$dir/activities/{$a['idnumber']}/*") ?: [] as $p) {
                        $act['files'][basename($p)] = sha1_file($p);
                        $act['filesrc'][basename($p)] = $p;
                    }
                    ksort($act['files']);
                }
                $acts[] = $act;
                $m['meta']['activities'][$a['idnumber']] = array_intersect_key($a, $metakeys);
            }
            $m['sections'][$key] = ['title' => (string) $s['title'], 'summary' => isset($s['summary']) ? $read($s['summary']) : '',
                'activities' => $acts];
            $m['meta']['sections'][$key] = array_intersect_key($s, ['opens' => 1])
                + providers::section_meta($s, "{$unit['file']} section $key");
            $m['order'][] = $key;
        }
        return $m;
    }

    // Moodle side.

    /**
     * Course of a unit (created in its hidden category when missing; name, category, start kept current).
     *
     * @param array $unit unit
     * @param callable $say log callback ($what, $msg)
     * @return \stdClass course
     */
    public static function ensure_course(array $unit, callable $say): \stdClass {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        if (!units::category($unit['category'])) {
            $say('create', "category {$unit['category']}");
        }
        $catid = units::category($unit['category'], true);
        $want = (object) ['idnumber' => $unit['idnumber'], 'shortname' => $unit['shortname'], 'fullname' => $unit['fullname'],
            'category' => $catid, 'format' => (string) ($unit['def']['format']
                ?? 'topics'), 'summary' => (string) ($unit['def']['summary'] ?? ''),
            'summaryformat' => FORMAT_HTML, 'startdate' => isset($unit['def']['startdate'])
                ? model::time($unit['def']['startdate']) : usergetmidnight(time()),
            'enddate' => 0, 'numsections' => 0];
        $course = $DB->get_record('course', ['idnumber' => $unit['idnumber']]);
        if (!$course) {
            $course = get_course(create_course($want)->id);
            $say('create', "{$unit['kind']} course {$unit['shortname']}");
        } else {
            // Without a startdate in the YAML the course keeps its own (today was only the default at creation).
            if (!isset($unit['def']['startdate'])) {
                $want->startdate = $course->startdate;
            }
            $diff = array_filter(
                ['shortname', 'fullname', 'category', 'format', 'summary', 'summaryformat', 'startdate'],
                fn($f) => (string) $course->$f !== (string) $want->$f
            );
            if ($diff) {
                $want->id = $course->id;
                unset($want->numsections);
                update_course($want);
                $course = get_course($course->id);
                $say('update', "{$unit['kind']} course {$unit['shortname']} (" . implode(',', $diff) . ')');
            }
        }
        // A hidden category hides its courses; the course stays visible so staff can click through it.
        if (!$course->visible) {
            course_change_visibility($course->id, true);
        }
        return $course;
    }

    /**
     * key => title of a repo model (references by the referenced section's title in $modules or Moodle).
     *
     * @param array $repo repo model
     * @param array $modules name => ['section', 'meta'] known so far
     * @return array key => title
     */
    private static function titles(array $repo, array $modules = []): array {
        $out = array_map(fn($s) => $s['title'], $repo['sections']);
        foreach ($repo['modules'] as $key => $name) {
            $out[$key] = ($modules[$name]['section'] ?? providers::ref($name)['section'] ?? null)['title'] ?? $key;
        }
        return $out;
    }

    // Push (repo -> Moodle).

    /**
     * Push one unit. $modules: reference name => ['section' => Moodle model section, 'meta'] of the referenced course
     * (its copy follows it).
     *
     * @param array $unit unit
     * @param array $modules references resolved so far
     * @param callable $say log callback
     * @return array ['course', 'conflicts' => [msg], 'pending' => [msg]]
     */
    public static function push(array $unit, array $modules, callable $say): array {
        $repo = self::repo_model($unit);
        $course = self::ensure_course($unit, $say);
        return model::with_course_lock((int) $course->id, fn() => self::push_course($unit, $modules, $say, $repo, $course));
    }

    /**
     * Push one unit into its course, under the course's sync lock (see push()).
     *
     * @param array $unit unit
     * @param array $modules references resolved so far
     * @param callable $say log callback
     * @param array $repo the unit's repo model
     * @param \stdClass $course its course
     * @return array ['course', 'conflicts' => [msg], 'pending' => [msg]]
     */
    private static function push_course(array $unit, array $modules, callable $say, array $repo, \stdClass $course): array {
        $state = model::state($course->id);
        model::adopt($course, $state, self::titles($repo, $modules));
        $moodle = model::course_model($course, $state['layout']);
        $conflicts = $pending = $write = [];
        $want = $repo['sections'];
        foreach ($repo['modules'] as $key => $name) {
            // Copies of referenced sections follow their course.
            $modules[$name] ??= providers::ref($name) ?? throw new \moodle_exception(
                'error',
                'error',
                '',
                null,
                "{$unit['file']}: $key not found"
            );
            $want[$key] = $modules[$name]['section'];
        }
        // Marks of an interrupted push. Moodle at the mark's target or at what is wanted now = the write landed
        // (new base); at the pre-write hash = it never landed (base kept, written again); anything else = edited since:
        // a conflict, mark kept. A copy of a referenced section is never a conflict: push replaces copies anyway.
        // A legacy mark (no hashes) counts as never landed when Moodle is at the base or has no such section.
        $landed = $stuck = [];
        $hadmarks = !empty($state['writing']);
        foreach ($state['writing'] ?? [] as $key => $w) {
            $key = (string) $key;
            $legacy = !is_array($w);
            $w = $legacy ? ['pre' => $state['base'][$key] ?? null, 'target' => null] : $w;
            $m = model::hash($moodle['sections'][$key] ?? null);
            if (isset($repo['modules'][$key])) {
                continue;
            }
            if ($m === $w['target'] || $m === model::hash($want[$key] ?? null)) {
                $landed[$key] = $state['base'][$key] = $m;
            } else if ($m !== $w['pre'] && !($legacy && $m === model::hash(null))) {
                $stuck[$key] = $w;
                $conflicts[] = "{$unit['shortname']}: section $key was being written by an interrupted push and changed in "
                    . 'Moodle since; make the repo or Moodle match the other side, then push again (or pull with --take-moodle)';
            }
        }
        unset($state['writing']);
        foreach (array_keys($moodle['sections']) as $key) {
            if (str_starts_with($key, 'new:')) {
                $pending[] = "{$unit['shortname']}: section \"{$moodle['sections'][$key]['title']}\" was added in Moodle (needs a pull, see cli/content.php)";
            }
        }
        foreach (array_keys($repo['modules']) as $key) {
            if (model::hash($want[$key]) !== model::hash($moodle['sections'][$key] ?? null)) {
                $write[$key] = true;
            }
        }
        $keys = array_unique(array_merge(array_keys($repo['sections']), array_filter(
            array_keys($moodle['sections']),
            fn($k) => !str_starts_with($k, 'new:') && !isset($repo['modules'][$k])
        )));
        foreach ($keys as $key) {
            if (isset($stuck[$key])) {
                continue;
            }
            $r = model::hash($repo['sections'][$key] ?? null);
            $m = model::hash($moodle['sections'][$key] ?? null);
            $b = $state['base'][$key] ?? null;
            if ($r === $m) {
                $state['base'][$key] = $r;
            } else if ($b === null || $m === $b) {
                $write[$key] = true;
            } else if ($r === $b) {
                $pending[] = "{$unit['shortname']}: section $key changed in Moodle (needs a pull, see cli/content.php)";
            } else {
                $conflicts[] = self::conflict($unit, $key, $repo['sections'][$key] ?? null, $moodle['sections'][$key] ?? null);
            }
        }
        // Order: the repo's, unless only Moodle reordered (pulled later); both reordered = conflict.
        $order = $repo['order'];
        $morder = model::mapped($moodle['order']);
        $orderpending = false;
        if ($state['order'] !== null && $morder !== $state['order'] && $morder !== $repo['order']) {
            if ($repo['order'] !== $state['order']) {
                $conflicts[] = "{$unit['shortname']}: section order changed in the repo AND in Moodle since the last sync";
            } else if (!array_diff($repo['order'], $morder) && !array_diff($morder, $repo['order'])) {
                $pending[] = "{$unit['shortname']}: section order changed in Moodle (needs a pull, see cli/content.php)";
                $order = $morder;
                $orderpending = true;
            }
        }
        if ($conflicts) {
            if ($hadmarks) {
                // Only the reconciled marks are stored: landed bases, and the marks still in conflict.
                $saved = model::state($course->id);
                $saved['base'] = $landed + $saved['base'];
                unset($saved['writing']);
                model::save_state($course->id, $saved + ($stuck ? ['writing' => $stuck] : []));
            }
            return ['course' => $course, 'conflicts' => $conflicts, 'pending' => $pending];
        }
        $deleted = array_filter(array_keys($write), fn($k) => !isset($want[$k]));
        $sections = array_intersect_key($want, array_flip($order));
        // Templates take only `visible` of the code-only fields (lock times and completion are for runs).
        $vis = ['sections' => [], 'activities' => array_map(
            fn($a) => array_intersect_key($a, ['visible' => 1, 'step' => 1, 'lab' => 1]),
            self::merged_meta($repo, $modules)['activities']
        )];
        // A new section is created and mapped first, so an interrupted push finds it by key, not by its title (renamed
        // since = a conflict, not a duplicate); its pre-write hash is the empty section.
        $created = [];
        foreach ($order as $key) {
            if (isset($write[$key], $want[$key]) && !in_array($key, $state['layout'], true)) {
                require_once($GLOBALS['CFG']->dirroot . '/course/lib.php');
                $state['layout'][course_create_section($course, 0)->id] = $key;
                $created[] = $key;
            }
        }
        if ($created) {
            $moodle = model::course_model($course, $state['layout']);
        }
        // Write-ahead mark: the sections being written are recorded before the first write (see above).
        $marks = [];
        foreach (array_keys($write) as $key) {
            $marks[$key] = ['pre' => model::hash($moodle['sections'][$key] ?? null), 'target' => model::hash($want[$key] ?? null)];
        }
        model::save_state($course->id, $state + ['writing' => $marks]);
        foreach ($created as $key) {
            $say('create', "section {$want[$key]['title']} ({$course->shortname})");
        }
        model::apply($course, $sections, $order, $vis, array_keys($write), $state['layout'], $say, 'delete');
        foreach ($deleted as $key) {
            model::delete_section($course, $key, $state['layout'], $say);
        }
        // New base only for what was written (a section changed in Moodle keeps its old base until it is pulled).
        $after = model::course_model($course, $state['layout']);
        foreach (array_keys($write) as $key) {
            if (isset($repo['modules'][$key])) {
                continue;
            }
            if (isset($want[$key])) {
                $state['base'][$key] = model::hash($after['sections'][$key] ?? null);
            } else {
                unset($state['base'][$key]);
            }
        }
        if (!$orderpending) {
            $state['order'] = $order;
        }
        $state['meta'] = self::merged_meta($repo, $modules);
        $state['modules'] = $repo['modules'];
        model::save_state($course->id, $state);
        return ['course' => $course, 'conflicts' => [], 'pending' => $pending];
    }

    /**
     * Push every unit (referenced units first, as the providers order them). $warn gets Moodle edits not pulled yet;
     * $conflict each conflict (that unit is not written).
     *
     * @param array $units units
     * @param callable $say log callback
     * @param callable $warn pending callback
     * @param callable $conflict conflict callback
     * @return int number of conflicts
     */
    public static function push_all(array $units, callable $say, callable $warn, callable $conflict): int {
        $modules = [];
        $n = 0;
        foreach ($units as $u) {
            $r = self::push($u, $modules, $say);
            array_map($warn, $r['pending']);
            array_map($conflict, $r['conflicts']);
            $n += count($r['conflicts']);
            if (isset($u['ref'])) {
                // A unit other units reference by name.
                $modules[$u['ref']] = ['section' => providers::ref($u['ref'])['section'] ?? null,
                    'meta' => model::state($r['course']->id)['meta']];
            }
        }
        return $n;
    }

    /**
     * Code-only fields of a unit including those of its referenced sections.
     *
     * @param array $repo repo model
     * @param array $modules resolved references
     * @return array meta
     */
    private static function merged_meta(array $repo, array $modules): array {
        $meta = $repo['meta'];
        foreach ($repo['modules'] as $key => $name) {
            $meta['sections'][$key] = $modules[$name]['meta']['sections'][$key] ?? [];
            $meta['activities'] += $modules[$name]['meta']['activities'] ?? [];
        }
        return $meta;
    }

    /**
     * Conflict text: the section's lines only in the repo (-) and only in Moodle (+).
     *
     * @param array $unit unit
     * @param string $key section key
     * @param array|null $repo repo section
     * @param array|null $moodle Moodle section
     * @return string message
     */
    private static function conflict(array $unit, string $key, ?array $repo, ?array $moodle): string {
        $lines = function (?array $s): array {
            if ($s === null) {
                return ['(section deleted)'];
            }
            $out = ["title: {$s['title']}", ...explode("\n", $s['summary'])];
            foreach ($s['activities'] as $a) {
                $out[] = "[{$a['type']} {$a['idnumber']}] " . ($a['name'] ?? '');
                foreach (array_merge(['intro', 'content', 'toolurl'], providers::fields()) as $f) {
                    foreach (isset($a[$f]) ? explode("\n", $a[$f]) : [] as $l) {
                        $out[] = "  $l";
                    }
                }
                foreach ($a['files'] ?? [] as $n => $h) {
                    $out[] = "  file $n " . substr($h, 0, 8);
                }
                foreach ($a['chapters'] ?? [] as $i => $c) {
                    $out[] = '  chapter ' . ($i + 1) . ": {$c['title']}";
                    foreach (explode("\n", $c['content']) as $l) {
                        $out[] = "    $l";
                    }
                    foreach ($c['files'] as $n => $h) {
                        $out[] = "    file $n " . substr($h, 0, 8);
                    }
                    foreach (providers::fields() as $f) {
                        foreach (isset($c[$f]) ? explode("\n", $c[$f]) : [] as $l) {
                            $out[] = "    $f: $l";
                        }
                    }
                }
            }
            return $out;
        };
        [$r, $m] = [$lines($repo), $lines($moodle)];
        $diff = array_merge(array_map(fn($l) => "    - $l", array_diff($r, $m)), array_map(
            fn($l) => "    + $l",
            array_diff($m, $r)
        ));
        return "{$unit['shortname']}: section $key changed in the repo AND in Moodle since the last sync (- repo, + Moodle):\n"
            . implode("\n", array_slice($diff, 0, 40));
    }

    // Pull (Moodle -> repo).

    /**
     * Pull one unit: files to write (relative to the repo's courses/ folder => content) and to delete, or conflicts.
     * Activities made in Moodle get an idnumber first (<prefix>-<name>), sections made in Moodle a key.
     *
     * @param array $unit
     * @param string $coursesdir
     * @param bool $takemoodle sections marked by an interrupted push are taken from Moodle as they are
     * @return array
     */
    public static function pull(array $unit, string $coursesdir, bool $takemoodle = false): array {
        global $DB;
        $coursesdir = rtrim($coursesdir, '/');
        $course = $DB->get_record('course', ['idnumber' => $unit['idnumber']]);
        if (!$course) {
            return ['files' => [], 'delete' => [], 'conflicts' => [],
                'notes' => ["{$unit['shortname']}: no course yet (needs a push, see cli/content.php)"]];
        }
        return model::with_course_lock((int) $course->id, fn() => self::pull_course($unit, $coursesdir, $course, $takemoodle));
    }

    /**
     * Pull one unit from its course, under the course's sync lock (see pull()).
     *
     * @param array $unit unit
     * @param string $coursesdir repo courses folder
     * @param \stdClass $course its course
     * @param bool $takemoodle sections marked by an interrupted push are taken from Moodle as they are
     * @return array
     */
    private static function pull_course(array $unit, string $coursesdir, \stdClass $course, bool $takemoodle = false): array {
        global $DB;
        $state = model::state($course->id);
        if (!empty($state['writing']) && !$takemoodle) {
            // An interrupted push left sections half written; a pull would take them into the repo.
            $keys = implode(', ', array_keys($state['writing']));
            return ['files' => [], 'delete' => [], 'notes' => [], 'conflicts' => ["{$unit['shortname']}: sections $keys "
                . 'were being written by an interrupted push; push again, or pull with --take-moodle to take what Moodle '
                . 'has now into the repo (record then settles the marks)']];
        }
        $repo = self::repo_model($unit);
        model::adopt($course, $state, self::titles($repo));
        // Ids for what authors added in Moodle.
        $moodle = model::course_model($course, $state['layout']);
        $taken = array_flip(array_filter($DB->get_fieldset_select(
            'course_modules',
            'idnumber',
            'course = ?',
            [$course->id]
        ), 'is_string'));
        foreach ($moodle['sections'] as $key => $s) {
            foreach ($s['activities'] as $a) {
                if ($a['idnumber'] === '') {
                    $idn = self::unique("{$unit['prefix']}-" . self::slug($a['name'] ?? 'text'), $taken);
                    $taken[$idn] = true;
                    $DB->set_field('course_modules', 'idnumber', $idn, ['id' => $a['cmid']]);
                }
            }
            if (str_starts_with($key, 'new:')) {
                $state['layout'][$moodle['sectionids'][$key]] = $unit['onekey']
                    ?? self::unique(self::slug($s['title'] ?: 'section'), array_flip(array_merge(
                        $state['layout'],
                        $repo['order']
                    )));
            }
        }
        rebuild_course_cache($course->id, true);
        $moodle = model::course_model($course, $state['layout']);
        $final = [];
        $conflicts = $notes = [];
        $keys = array_unique(array_merge(array_keys($repo['sections']), array_keys($moodle['sections'])));
        foreach ($keys as $key) {
            if (isset($repo['modules'][$key])) {
                if (
                    ($m = providers::ref($repo['modules'][$key])['section'] ?? null)
                    && model::hash($m) !== model::hash($moodle['sections'][$key] ?? null)
                ) {
                    $notes[] = "{$unit['shortname']}: the copy of $key differs from its own course: edit it there; the next sync replaces the copy";
                }
                continue;
            }
            if ($takemoodle && isset($state['writing'][$key])) {
                // The operator's way out of a stuck mark: Moodle wins; record drops the mark once the files are written.
                $final[$key] = $moodle['sections'][$key] ?? null;
                $notes[] = "{$unit['shortname']}: section $key taken from Moodle (interrupted push)";
                continue;
            }
            $r = model::hash($repo['sections'][$key] ?? null);
            $m = model::hash($moodle['sections'][$key] ?? null);
            $b = $state['base'][$key] ?? null;
            if ($r === $m || ($b !== null && $r === $b)) {
                $final[$key] = $moodle['sections'][$key] ?? null;
                if ($r !== $m) {
                    $notes[] = "{$unit['shortname']}: section $key " . ($m === 'absent' ? 'deleted' : 'changed') . ' in Moodle';
                }
            } else if ($b !== null && $m === $b) {
                $final[$key] = $repo['sections'][$key] ?? null;
                $notes[] = "{$unit['shortname']}: section $key changed in the repo, not pulled (needs a push, see cli/content.php)";
            } else if ($b === null && $m === 'absent') {
                $final[$key] = $repo['sections'][$key];  // New in the repo, not pushed yet.
                $notes[] = "{$unit['shortname']}: section $key is new in the repo (needs a push, see cli/content.php)";
            } else if ($b === null && $r === 'absent') {
                $final[$key] = $moodle['sections'][$key];  // New in Moodle.
                $notes[] = "{$unit['shortname']}: section $key added in Moodle";
            } else {
                $conflicts[] = self::conflict($unit, $key, $repo['sections'][$key] ?? null, $moodle['sections'][$key] ?? null);
            }
        }
        if ($conflicts) {
            return ['files' => [], 'delete' => [], 'conflicts' => $conflicts, 'notes' => $notes];
        }
        // Order: Moodle's when only Moodle reordered, else the repo's (sections new on one side appended where they are).
        $morder = $moodle['order'];
        $order = ($state['order'] === null || $repo['order'] === $state['order']) ? $morder : $repo['order'];
        foreach (array_merge($repo['order'], $morder) as $k) {
            if (!in_array($k, $order, true)) {
                $order[] = $k;
            }
        }
        $order = array_values(array_filter($order, fn($k) => isset($repo['modules'][$k]) || !empty($final[$k])));
        model::save_state($course->id, $state);  // Keys of sections made in Moodle.
        if (isset($unit['src'])) {
            $notes[] = "{$unit['shortname']}: new version, written from Moodle into " . substr(
                $unit['dir'],
                strlen($coursesdir) + 1
            );
        }
        return self::files($unit, $coursesdir, $order, $final, $repo) + ['conflicts' => [], 'notes' => $notes];
    }

    /**
     * The unit's folder content for a final model: YAML (only when its data changed), HTML and files.
     *
     * @param array $unit
     * @param string $coursesdir
     * @param array $order
     * @param array $final
     * @param array $repo
     * @return array
     */
    private static function files(array $unit, string $coursesdir, array $order, array $final, array $repo): array {
        helper::yaml();
        $rel = substr($unit['dir'], strlen($coursesdir) + 1);
        // Names from Moodle (idnumber, file name) become path parts: no "..", no slashes (could write into another unit).
        $part = fn(string $n) => $n !== '' && !preg_match('~[/\\\\\x00-\x1F]|^\.~', $n) ? $n
            : throw new \moodle_exception(
                'error',
                'error',
                '',
                null,
                "{$unit['shortname']}: '$n' is not usable as a file name; rename it in Moodle"
            );
        $files = [];
        $yaml = [];
        $stepids = [];
        foreach ($order as $key) {
            if (isset($repo['modules'][$key])) {
                $yaml[] = [strstr($key, ':', true) => $repo['modules'][$key]];
                continue;
            }
            $s = $final[$key];
            $fkey = $part(isset($unit['onekey']) ? $unit['onefile'] : $key);
            $entry = isset($unit['onekey']) ? [] : ['key' => $key];
            $entry['title'] = $s['title'];
            if ($s['summary'] !== '') {
                $entry['summary'] = "sections/$fkey.html";
                $files["$rel/sections/$fkey.html"] = $s['summary'] . "\n";
            }
            $entry += $repo['meta']['sections'][$key] ?? [];
            $acts = [];
            // Pages of a steps section go back to their step files (renumbered in Moodle's order, header from the
            // code-only fields).
            $stepdir = $repo['stepdirs'][$key] ?? null;
            if ($stepdir !== null) {
                $entry['steps'] = $stepdir;
                $explicit = [];
                foreach ($unit['def']['sections'] as $ds) {
                    if (($ds['key'] ?? null) === $key) {
                        $explicit = array_column($ds['activities'] ?? [], 'idnumber');
                    }
                }
                $n = 0;
                foreach ($s['activities'] as $a) {
                    if (
                        $a['type'] !== 'page' || (in_array(
                            $a['idnumber'],
                            $explicit,
                            true
                        ) && !isset($repo['stepfiles'][$a['idnumber']]))
                    ) {
                        continue;
                    }
                    $slug = preg_replace('/^' . preg_quote("{$unit['prefix']}-step-", '/') . '/', '', $part($a['idnumber']));
                    $base = sprintf('%s/%02d-%s', $stepdir, ++$n, self::slug($slug));
                    $step = $repo['meta']['activities'][$a['idnumber']]['step'] ?? [];
                    $line = self::step_header($a['name'], $step);
                    // Keep the author's header line when it says the same (spacing, quoting).
                    $old = isset($repo['stepfiles'][$a['idnumber']]) ? "{$unit['dir']}/{$repo['stepfiles'][$a['idnumber']]}" : null;
                    if ($old && is_readable($old)) {
                        $first = strtok(file_get_contents($old), "\n");
                        try {
                            [$h] = self::step_split($first . "\n");
                            if ($h == providers::step_head(['title' => $a['name']] + $step, $old)) {
                                $line = rtrim($first, "\r");
                            }
                        } catch (\moodle_exception $e) {
                            $h = null; // Unreadable header: the generated line replaces it.
                        }
                    }
                    $files["$rel/$base.html"] = $line . "\n" . $a['content'] . "\n";
                    foreach (providers::fields() as $f) {
                        if (isset($a[$f])) {
                            $files["$rel/$base.$f.html"] = $a[$f] . "\n";
                        }
                    }
                    foreach ($a['filesrc'] ?? [] as $name => $src) {
                        $files["$rel/$base/"
                            . $part((string) $name)] = is_string($src) ? file_get_contents($src) : $src->get_content();
                    }
                    $stepids[$a['idnumber']] = true;
                }
            }
            foreach ($s['activities'] as $a) {
                if (isset($stepids[$a['idnumber']])) {
                    continue;
                }
                $part($a['idnumber']);
                if (in_array($a['type'], providers::built_types(), true)) {
                    // Built: code only, the YAML entry as it is.
                    $acts[] = self::def_entry($unit, $a['idnumber']) ?? $a['src']['adef'];
                    continue;
                }
                $e = ['type' => $a['type'], 'idnumber' => $a['idnumber']];
                if ($a['type'] !== 'label') {
                    $e['name'] = $a['name'];
                    if ($a['intro'] !== '') {
                        $e['intro'] = $a['intro'];
                    }
                }
                if ($a['type'] === 'lti') {
                    // The `lab:` field stands for the tool URL: no empty toolurl next to it.
                    if ($a['toolurl'] !== '' || !isset($repo['meta']['activities'][$a['idnumber']]['lab'])) {
                        $e['toolurl'] = $a['toolurl'];
                    }
                } else if ($a['type'] === 'book') {
                    $e['chapters'] = [];
                    foreach ($a['chapters'] as $i => $c) {
                        $cdir = self::chapter_dir($a['idnumber'], $i);
                        $files["$rel/$cdir.html"] = $c['content'] . "\n";
                        $e['chapters'][] = ['title' => $c['title'],
                            'content' => "$cdir.html"] + (!empty($c['sub']) ? ['sub' => true] : [])
                            + array_map(fn($f) => "$cdir.$f.html", array_intersect_key(array_flip(providers::fields()), $c));
                        foreach (providers::fields() as $f) {
                            if (isset($c[$f])) {
                                $files["$rel/$cdir.$f.html"] = $c[$f] . "\n";
                            }
                        }
                        foreach ($c['filesrc'] as $name => $src) {
                            $files["$rel/$cdir/"
                                . $part((string) $name)] = is_string($src) ? file_get_contents($src) : $src->get_content();
                        }
                    }
                    foreach (providers::fields() as $f) {
                        if (isset($a[$f])) {
                            $e[$f] = "activities/{$a['idnumber']}/$f.html";
                            $files["$rel/activities/{$a['idnumber']}/$f.html"] = $a[$f] . "\n";
                        }
                    }
                } else {
                    $e['content'] = "activities/{$a['idnumber']}.html";
                    $files["$rel/activities/{$a['idnumber']}.html"] = $a['content'] . "\n";
                    foreach ($a['type'] === 'page' ? providers::fields() : [] as $f) {
                        if (isset($a[$f])) {
                            $e[$f] = "activities/{$a['idnumber']}.$f.html";
                            $files["$rel/activities/{$a['idnumber']}.$f.html"] = $a[$f] . "\n";
                        }
                    }
                }
                foreach ($a['filesrc'] ?? [] as $name => $src) {
                    $files["$rel/activities/{$a['idnumber']}/"
                        . $part((string) $name)] = is_string($src) ? file_get_contents($src) : $src->get_content();
                }
                $acts[] = $e + ($repo['meta']['activities'][$a['idnumber']] ?? []);
            }
            if ($acts) {
                $entry['activities'] = $acts;
            }
            $yaml[] = $entry;
        }
        $def = $unit['def'];
        $def['sections'] = $yaml;
        $out = ['files' => [], 'delete' => []];
        if ($def != $unit['def'] || isset($unit['src'])) {
            // Rewritten only when the data changed (keeps comments otherwise).
            $out['files']["$rel/" . basename($unit['file'])] = Yaml::dump($def, 8, 2, Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK);
        }
        foreach ($files as $path => $content) {
            if (!is_file("$coursesdir/$path") || file_get_contents("$coursesdir/$path") !== $content) {
                $out['files'][$path] = $content;
            }
        }
        foreach (array_merge(['sections', 'activities'], array_values($repo['stepdirs'] ?? [])) as $sub) {
            $it = is_dir("{$unit['dir']}/$sub") ? new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(
                "{$unit['dir']}/$sub",
                \FilesystemIterator::SKIP_DOTS
            )) : [];
            foreach ($it as $f) {
                $path = substr($f->getPathname(), strlen($coursesdir) + 1);
                if (!isset($files[$path])) {
                    $out['delete'][] = $path;
                }
            }
        }
        sort($out['delete']);
        ksort($out['files']);
        return $out;
    }

    /**
     * The YAML entry of an activity in the unit's definition (null when it is not there).
     *
     * @param array $unit
     * @param string $idnumber
     * @return array|null
     */
    private static function def_entry(array $unit, string $idnumber): ?array {
        foreach ($unit['def']['sections'] as $s) {
            foreach ($s['activities'] ?? [] as $a) {
                if (($a['idnumber'] ?? null) === $idnumber) {
                    return $a;
                }
            }
        }
        return null;
    }

    /**
     * After the files are written: every section equal on both sides gets its base hash (completes a pull).
     *
     * @param array $unit
     * @return int
     */
    public static function record(array $unit): int {
        global $DB;
        $course = $DB->get_record('course', ['idnumber' => $unit['idnumber']]);
        if (!$course) {
            return 0;
        }
        return model::with_course_lock((int) $course->id, function () use ($unit, $course) {
            $state = model::state($course->id);
            $repo = self::repo_model($unit);
            $moodle = model::course_model($course, $state['layout']);
            $n = 0;
            foreach ($repo['sections'] as $key => $s) {
                $h = model::hash($s);
                if ($h === model::hash($moodle['sections'][$key] ?? null)) {
                    // In sync: an interrupted push's mark on it is settled too.
                    unset($state['writing'][$key]);
                    if (($state['base'][$key] ?? null) !== $h) {
                        $state['base'][$key] = $h;
                        $n++;
                    }
                }
            }
            foreach (array_keys($state['base']) as $key) {
                if (!isset($repo['sections'][$key]) && !isset($moodle['sections'][$key])) {
                    unset($state['base'][$key]);
                }
            }
            // Also settled: marks on copies of referenced sections (push replaces them) and on sections gone on both sides.
            foreach (array_keys($state['writing'] ?? []) as $key) {
                $key = (string) $key;
                if (isset($repo['modules'][$key]) || (!isset($repo['sections'][$key]) && !isset($moodle['sections'][$key]))) {
                    unset($state['writing'][$key]);
                }
            }
            if (model::mapped($moodle['order']) === $repo['order']) {
                $state['order'] = $repo['order'];
            }
            if (isset($state['writing']) && !$state['writing']) {
                unset($state['writing']);
            }
            model::save_state($course->id, $state);
            return $n;
        });
    }

    /**
     * Lower-case ASCII slug of a title (fallback 'x').
     *
     * @param string $s
     * @return string
     */
    public static function slug(string $s): string {
        return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(\core_text::specialtoascii($s))), '-') ?: 'x';
    }

    /**
     * First free id of the form base, base-2, base-3, ... not in $taken.
     *
     * @param string $base
     * @param array $taken
     * @return string
     */
    private static function unique(string $base, array $taken): string {
        $id = $base;
        for ($i = 2; isset($taken[$id]); $i++) {
            $id = "$base-$i";
        }
        return $id;
    }
}
