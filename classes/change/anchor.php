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

namespace local_coursecode\change;

/**
 * Where a suggestion sits in an activity's text (suggestion mode on the page): a text quote in the style of the W3C Web
 * Annotation TextQuoteSelector (exact words + up to CONTEXT characters before and after) plus the character offset as a
 * hint, or a block (picture, code box, table) by kind, position and a short hash of its text.
 *
 * The text both sides agree on is the "text projection" of the HTML: the characters of its text nodes (tags and comments
 * dropped, entities decoded, script/style/template/noscript and buttons such as Copy skipped) with every run of white
 * space as one space. The browser builds
 * it from the DOM (amd/src/suggest.js), this class from the file, with a map back to the file's bytes. Accepting a
 * suggestion replaces only the characters that differ between the quote and the new version, so markup around and inside
 * the quote survives. If the quote is no longer in the file with its context (it changed or moved), or the differing part
 * crosses a tag, nothing is guessed: the request needs a manual edit.
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class anchor {
    /** Characters of context kept before and after the quote. */
    const CONTEXT = 32;
    /** Longest quote (characters). */
    const MAXQUOTE = 2000;
    /** Block kinds that can be targeted. */
    const BLOCKS = ['image', 'code', 'table'];
    /** White space (as in suggest.js). */
    const WS = [" " => 1, "\t" => 1, "\n" => 1, "\r" => 1, "\f" => 1, "\u{00A0}" => 1];

    /**
     * Text projection of HTML: ['text' => string, 'map' => [[from, to], ...] byte range in $html per character].
     *
     * @param string $html HTML
     * @return array projection
     */
    public static function project(string $html): array {
        $chars = [];
        $map = [];
        $emit = function (string $ch, int $from, int $to) use (&$chars, &$map) {
            if (isset(self::WS[$ch])) {
                $n = count($chars);
                if ($n && $chars[$n - 1] === ' ' && $map[$n - 1][2]) {
                    $map[$n - 1][1] = $to;
                    return;
                }
                $chars[] = ' ';
                $map[] = [$from, $to, true];
                return;
            }
            $chars[] = $ch;
            $map[] = [$from, $to, false];
        };
        // Attributes may hold ">" in quotes; elements whose text is not shown as page text are skipped whole.
        $attrs = '(?:[^>"\']|"[^"]*"|\'[^\']*\')*';
        $re = '~<!--.*?(?:-->|$)|<(script|style|template|noscript|button)\b' . $attrs . '>.*?(?:</\1\s*>|$)'
            . '|<[a-zA-Z/!?]' . $attrs . '>?|&(?:#[0-9]+|#[xX][0-9a-fA-F]+|[a-zA-Z][a-zA-Z0-9]*);|[^<&]+|[<&]~s';
        preg_match_all($re, $html, $tokens, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
        foreach ($tokens as $t) {
            [$tok, $at] = $t[0];
            $c = $tok[0];
            if ($c === '<' && strlen($tok) > 1) {
                continue;
            }
            if ($c === '&' && strlen($tok) > 1) {
                $dec = html_entity_decode($tok, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                foreach (mb_str_split($dec, 1, 'UTF-8') as $ch) {
                    $emit($ch, $at, $at + strlen($tok));
                }
                continue;
            }
            foreach (preg_split('//u', $tok, -1, PREG_SPLIT_NO_EMPTY | PREG_SPLIT_OFFSET_CAPTURE) ?: [] as [$ch, $off]) {
                $emit($ch, $at + $off, $at + $off + strlen($ch));
            }
        }
        return ['text' => implode('', $chars), 'chars' => $chars,
            'map' => array_map(fn($m) => [$m[0], $m[1]], $map)];
    }

    /**
     * White space runs as one space (as the projection has them).
     *
     * @param string $s text
     * @return string collapsed
     */
    public static function collapse(string $s): string {
        return (string) preg_replace('/[ \t\n\r\f\x{00A0}]+/u', ' ', $s);
    }

    /**
     * A clean anchor from client input, null when it is not one. Text: exact, prefix, suffix, start. Block: kind,
     * index, hash, label.
     *
     * @param mixed $in decoded JSON
     * @return array|null anchor
     */
    public static function clean($in): ?array {
        if (!is_array($in)) {
            return null;
        }
        $str = fn($k, $max) => \core_text::substr(clean_param((string) ($in[$k] ?? ''), PARAM_RAW), 0, $max);
        if (($in['type'] ?? '') === 'text') {
            // A longer quote is refused, never cut (its context and the new version would no longer fit it).
            $exact = self::collapse((string) ($in['exact'] ?? ''));
            if (trim($exact) === '' || \core_text::strlen($exact) > self::MAXQUOTE) {
                return null;
            }
            return ['type' => 'text', 'exact' => $exact, 'prefix' => self::collapse($str('prefix', self::CONTEXT)),
                'suffix' => self::collapse($str('suffix', self::CONTEXT)), 'start' => max(0, (int) ($in['start'] ?? 0))];
        }
        if (($in['type'] ?? '') === 'block' && in_array($in['kind'] ?? '', self::BLOCKS, true)) {
            return ['type' => 'block', 'kind' => $in['kind'], 'index' => max(0, (int) ($in['index'] ?? 0)),
                'hash' => clean_param((string) ($in['hash'] ?? ''), PARAM_ALPHANUM), 'label' => trim($str('label', 200))];
        }
        return null;
    }

    /**
     * Where the quote is in a projection: its character index, or the reason it is not placed exactly once with its
     * context ('changed': the words are gone; 'context': they are there but not with the words around them; 'ambiguous':
     * more than once with that context). Context at the start or end of the text only has to match as far as it goes.
     *
     * @param array $proj projection (project())
     * @param array $a text anchor
     * @return int|string index or reason
     */
    public static function resolve(array $proj, array $a) {
        $chars = $proj['chars'];
        $exact = mb_str_split((string) $a['exact'], 1, 'UTF-8');
        $prefix = (string) $a['prefix'];
        $suffix = (string) $a['suffix'];
        $n = count($exact);
        if (!$n) {
            return 'changed';
        }
        $found = 0;
        $hits = [];
        $text = $proj['text'];
        $pos = 0;
        while (($b = strpos($text, (string) $a['exact'], $pos)) !== false) {
            $pos = $b + 1;
            $i = mb_strlen(substr($text, 0, $b), 'UTF-8');
            $found++;
            $before = implode('', array_slice($chars, max(0, $i - self::CONTEXT), min($i, self::CONTEXT)));
            $after = implode('', array_slice($chars, $i + $n, self::CONTEXT));
            if (self::ends_with_context($before, $prefix) && self::starts_with_context($after, $suffix)) {
                $hits[] = $i;
            }
        }
        if (!$found) {
            return 'changed';
        }
        if (!$hits) {
            return 'context';
        }
        return count($hits) === 1 ? $hits[0] : 'ambiguous';
    }

    /**
     * Whether the text before the quote ends with the stored prefix (where the text is shorter, it is the prefix's end).
     *
     * @param string $before text before the quote (up to CONTEXT characters)
     * @param string $prefix stored prefix
     * @return bool
     */
    private static function ends_with_context(string $before, string $prefix): bool {
        if (mb_strlen($before, 'UTF-8') < mb_strlen($prefix, 'UTF-8')) {
            // The text starts here: only when the stored context had nothing more either (no match on bare words).
            $b = ltrim($before);
            return $b === '' ? trim($prefix) === '' : str_ends_with($prefix, $b);
        }
        return str_ends_with($before, $prefix);
    }

    /**
     * Whether the text after the quote starts with the stored suffix (where the text is shorter, it is the suffix's start).
     *
     * @param string $after text after the quote (up to CONTEXT characters)
     * @param string $suffix stored suffix
     * @return bool
     */
    private static function starts_with_context(string $after, string $suffix): bool {
        if (mb_strlen($after, 'UTF-8') < mb_strlen($suffix, 'UTF-8')) {
            $a = rtrim($after);
            return $a === '' ? trim($suffix) === '' : str_starts_with($suffix, $a);
        }
        return str_starts_with($after, $suffix);
    }

    /**
     * The part that differs between the quote and the new version: [common start length, common end length] in
     * characters (they never overlap).
     *
     * @param array $old characters of the quote
     * @param array $new characters of the new version
     * @return int[] [prefix length, suffix length]
     */
    public static function diff(array $old, array $new): array {
        $p = 0;
        $max = min(count($old), count($new));
        while ($p < $max && $old[$p] === $new[$p]) {
            $p++;
        }
        $s = 0;
        while ($s < $max - $p && $old[count($old) - 1 - $s] === $new[count($new) - 1 - $s]) {
            $s++;
        }
        return [$p, $s];
    }

    /**
     * Apply a text suggestion to HTML: the quote found exactly once with its context, then only the characters that
     * differ replaced (HTML-escaped). Throws change_needsedit (with the reason) when the quote is not placed or the
     * differing part spans markup.
     *
     * @param string $html HTML (a step file's body or a page file)
     * @param array $a text anchor
     * @param string $new new version of the quote
     * @return string new HTML
     */
    public static function apply(string $html, array $a, string $new): string {
        $proj = self::project($html);
        $at = self::resolve($proj, $a);
        if (!is_int($at)) {
            $why = get_string('change_needsedit_' . $at, 'local_coursecode');
            throw new \moodle_exception('change_needsedit', 'local_coursecode', '', $why);
        }
        $old = mb_str_split((string) $a['exact'], 1, 'UTF-8');
        $newchars = mb_str_split(self::collapse(str_replace("\r\n", "\n", $new)), 1, 'UTF-8');
        [$p, $s] = self::diff($old, $newchars);
        $mid = implode('', array_slice($newchars, $p, count($newchars) - $p - $s));
        $from = $at + $p;
        $to = $at + count($old) - $s;
        $map = $proj['map'];
        if ($from < $to) {
            [$bfrom, $bto] = [$map[$from][0], $map[$to - 1][1]];
        } else {
            $bfrom = $bto = $from > 0 ? $map[$from - 1][1] : ($map[$from][0] ?? strlen($html));
        }
        if ($from === $to && $mid === '') {
            return $html;
        }
        if (preg_match('/<[a-zA-Z\/!]/', substr($html, $bfrom, $bto - $bfrom))) {
            $why = get_string('change_needsedit_markup', 'local_coursecode');
            throw new \moodle_exception('change_needsedit', 'local_coursecode', '', $why);
        }
        $esc = htmlspecialchars($mid, ENT_NOQUOTES | ENT_HTML5, 'UTF-8', false);
        return substr($html, 0, $bfrom) . $esc . substr($html, $bto);
    }

    /**
     * Segments of a text suggestion for display: context before, unchanged start, removed, inserted, unchanged end,
     * context after (the review list and page show only what changes, as whole words, highlighted in its context).
     *
     * @param array $a text anchor
     * @param string $new new version
     * @return array segments (strings)
     */
    public static function segments(array $a, string $new): array {
        $old = mb_str_split((string) $a['exact'], 1, 'UTF-8');
        $newchars = mb_str_split(self::collapse($new), 1, 'UTF-8');
        [$p, $s] = self::diff($old, $newchars);
        // A replacement is shown as whole words ("folder" -> "files", not "older" -> "iles"); a pure insertion or removal
        // as it is. The file change stays minimal (apply()).
        $replaced = count($old) - $p - $s > 0 && count($newchars) - $p - $s > 0;
        while ($replaced && $p > 0 && $old[$p - 1] !== ' ') {
            $p--;
        }
        while ($replaced && $s > 0 && $old[count($old) - $s] !== ' ') {
            $s--;
        }
        return ['before' => ltrim((string) $a['prefix']), 'same1' => implode('', array_slice($old, 0, $p)),
            'del' => implode('', array_slice($old, $p, count($old) - $p - $s)),
            'ins' => implode('', array_slice($newchars, $p, count($newchars) - $p - $s)),
            'same2' => implode('', array_slice($old, count($old) - $s)), 'after' => rtrim((string) $a['suffix'])];
    }
}
