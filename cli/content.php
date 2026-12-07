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

/**
 * Course as code, two-way (see local_coursecode\engine):
 *   --push             repo -> Moodle (referenced units first); exit 1 on a conflict (nothing of that unit written);
 *                      purge the caches afterwards (admin/cli/purge_caches.php)
 *   --pull             Moodle -> repo: prints log lines, then one JSON line {files: {path: base64}, delete: [paths]} for a
 *                      writer on the host (the repo may be read-only in the container); exit 1 on a conflict
 *   --take-moodle      with --pull: sections an interrupted push left marked are taken from Moodle as they are (the
 *                      way out of a stuck mark; --record then settles the marks)
 *   A pull is a pipeline: --pull | a writer on the host that writes the files and prints what it wrote | --record.
 *   --record           after the files are written (stdin: the writer's JSON {written: {path: sha1}, deleted: [paths]}):
 *                      sections equal on both sides get their base hash
 *   --courses=<dir>    the repo folder (default: setting local_coursecode/coursesdir)
 *   --product=<dir>    only the units under <dir> (relative to the repo folder; providers' units always)
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use local_coursecode\engine as content;

[$opts] = cli_get_params(['push' => false, 'pull' => false, 'record' => false, 'take-moodle' => false,
    'courses' => (string) get_config('local_coursecode', 'coursesdir'), 'product' => '']);
$opts['courses'] = rtrim($opts['courses'], '/');
$opts['courses'] !== '' || cli_error('--courses=<repo folder> (or the setting local_coursecode/coursesdir)');
\core\session\manager::set_user(get_admin());
$units = content::units($opts['courses'], $opts['product'], (bool) $opts['pull']);
$changes = 0;
$say = function (string $what, string $msg) use (&$changes) {
    if ($what !== 'ok' && $what !== 'skip') {
        $changes++;
    }
    cli_writeln(sprintf('%-8s %s', $what, $msg));
};

if ($opts['push']) {
    $conflicts = content::push_all($units, $say, fn($m) => cli_writeln("pending  $m"), fn($m) => cli_writeln("CONFLICT $m"));
    if ($changes) {
        purge_all_caches();
    }
    cli_writeln("done: $changes change(s)" . ($conflicts ? ", $conflicts conflict(s): nothing of those units written" : ''));
    exit($conflicts ? 1 : 0);
}

if ($opts['pull']) {
    $files = [];
    $delete = [];
    $conflicts = [];
    foreach ($units as $u) {
        $r = content::pull($u, $opts['courses'], (bool) $opts['take-moodle']);
        foreach ($r['notes'] as $n) {
            cli_writeln("note     $n");
        }
        $conflicts = array_merge($conflicts, $r['conflicts']);
        $files += $r['files'];
        $delete = array_merge($delete, $r['delete']);
    }
    foreach ($conflicts as $c) {
        cli_writeln("CONFLICT $c");
    }
    if ($conflicts) {
        cli_writeln(count($conflicts) . ' conflict(s): nothing written. Resolve in the repo or in Moodle, then pull again.');
        exit(1);
    }
    foreach (array_keys($files) as $p) {
        cli_writeln("write    $p");
    }
    foreach ($delete as $p) {
        cli_writeln("delete   $p");
    }
    echo json_encode(['files' => array_map('base64_encode', $files), 'delete' => $delete]), "\n";
    exit(0);
}

if ($opts['record']) {
    // Written files (stdin JSON from tools/scripts/content-write.mjs): wait until the bind mount shows them (lag on macOS).
    $in = json_decode((string) stream_get_contents(STDIN), true) ?: ['written' => [], 'deleted' => []];
    for ($try = 0; $try < 50; $try++) {
        $late = array_filter(array_keys($in['written']), fn($p) => @sha1_file("{$opts['courses']}/$p") !== $in['written'][$p]);
        $late = array_merge($late, array_filter($in['deleted'], fn($p) => file_exists("{$opts['courses']}/$p")));
        if (!$late) {
            break;
        }
        clearstatcache();
        usleep(200000);
    }
    if ($late) {
        cli_error('the container does not see the pulled files yet: ' . implode(', ', $late) . '; run the pull (--pull, writer, --record) again');
    }
    $n = 0;
    foreach (content::units($opts['courses'], $opts['product']) as $u) {
        // Again: a new version's folder exists now.
        $n += content::record($u);
    }
    cli_writeln("recorded: $n section(s) in sync");
    exit(0);
}
cli_error('--push, --pull or --record');
