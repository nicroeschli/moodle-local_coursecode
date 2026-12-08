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

use local_coursecode\change\anchor;

/**
 * Suggestion anchors: the text projection of HTML, resolving a quote with its context (moved text found, changed
 * or ambiguous text refused), applying only the changed characters (markup around and inside the quote kept, a change
 * across markup refused) and the display segments.
 *
 * @package    local_coursecode
 * @category   test
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(anchor::class)]
final class anchor_test extends \advanced_testcase {
    /** A step body as the files have it. */
    const HTML = "<h2 id=\"a\">Mappings</h2>\n<p>Open <strong>Application Firewall</strong> &gt; Mappings and click\n"
        . "  <em>New</em>.</p>\n<!-- a comment -->\n<p>Network &amp; Security&nbsp;settings stay as they are.</p>\n"
        . "<script>var x = 'Mappings';</script>\n";

    /**
     * Anchor of the words $exact at their first place in $html, with context, as the browser stores it.
     *
     * @param string $html HTML
     * @param string $exact words (in the projection)
     * @return array anchor
     */
    private function quote(string $html, string $exact): array {
        $chars = anchor::project($html)['chars'];
        $text = implode('', $chars);
        $i = mb_strlen(substr($text, 0, strpos($text, $exact)), 'UTF-8');
        $n = mb_strlen($exact, 'UTF-8');
        return anchor::clean(['type' => 'text', 'exact' => $exact,
            'prefix' => implode('', array_slice($chars, max(0, $i - anchor::CONTEXT), min($i, anchor::CONTEXT))),
            'suffix' => implode('', array_slice($chars, $i + $n, anchor::CONTEXT)), 'start' => $i]);
    }

    public function test_projection_is_the_visible_text(): void {
        $p = anchor::project(self::HTML);
        $this->assertSame('Mappings Open Application Firewall > Mappings and click New. '
            . 'Network & Security settings stay as they are. ', $p['text']);
        $this->assertSame(mb_strlen($p['text'], 'UTF-8'), count($p['map']));
        // Every character maps back to its bytes: "&gt;" is one character.
        $i = mb_strpos($p['text'], '>', 0, 'UTF-8');
        [$from, $to] = $p['map'][$i];
        $this->assertSame('&gt;', substr(self::HTML, $from, $to - $from));
    }

    public function test_quote_resolves_with_context_and_after_a_move(): void {
        $a = $this->quote(self::HTML, 'click New');
        $at = mb_strpos(anchor::project(self::HTML)['text'], 'click New', 0, 'UTF-8');
        $this->assertSame($at, anchor::resolve(anchor::project(self::HTML), $a));
        // The paragraph moved below another one: same words, same context, other offset: still found.
        $moved = "<p>A new first paragraph.</p>\n" . self::HTML;
        $this->assertIsInt(anchor::resolve(anchor::project($moved), $a));
    }

    public function test_changed_text_or_context_is_not_guessed(): void {
        $a = $this->quote(self::HTML, 'click New');
        $changed = str_replace('click', 'select', self::HTML);
        $this->assertSame('changed', anchor::resolve(anchor::project($changed), $a));
        $context = str_replace('&gt; Mappings and', '&gt; Rules and', self::HTML);
        $this->assertSame('context', anchor::resolve(anchor::project($context), $a));
        $twice = self::HTML . self::HTML;
        $this->assertSame('ambiguous', anchor::resolve(anchor::project($twice), $this->quote(self::HTML, 'Security settings')));
        try {
            anchor::apply($changed, $a, 'click Add');
            $this->fail('apply must refuse');
        } catch (\moodle_exception $e) {
            $this->assertSame('change_needsedit', $e->errorcode);
            $this->assertStringContainsString('no longer in the file', $e->getMessage());
        }
    }

    public function test_apply_changes_only_what_differs(): void {
        // Selected across markup (strong, em), one word changed: markup stays.
        $a = $this->quote(self::HTML, 'Application Firewall > Mappings and click New');
        $out = anchor::apply(self::HTML, $a, 'Application Firewall > Mappings and click Add');
        $this->assertSame(str_replace('<em>New</em>', '<em>Add</em>', self::HTML), $out);
        // Entities and no-break spaces in the file, a plain word replaced next to them.
        $b = $this->quote(self::HTML, 'Network & Security settings');
        $want = str_replace('Security&nbsp;settings', 'Security&nbsp;options', self::HTML);
        $this->assertSame($want, anchor::apply(self::HTML, $b, 'Network & Security options'));
        // New text is escaped; an insertion keeps everything else.
        $c = $this->quote(self::HTML, 'stay as they are');
        $this->assertStringContainsString('stay &lt;b&gt; as they are', anchor::apply(self::HTML, $c, 'stay <b> as they are'));
        // Nothing changed: the file is the same.
        $this->assertSame(self::HTML, anchor::apply(self::HTML, $c, 'stay   as they are'));
    }

    public function test_bare_words_at_the_start_or_end_are_not_a_match(): void {
        // The quoted sentence is gone from the middle; the same words open the file: its context does not fit.
        $a = anchor::clean(['type' => 'text', 'exact' => 'Mappings', 'prefix' => 'the Firewall > ', 'suffix' => ' Open',
            'start' => 30]);
        $this->assertSame('context', anchor::resolve(anchor::project(self::HTML), $a));
        // A quote longer than MAXQUOTE is refused, never cut.
        $this->assertNull(anchor::clean(['type' => 'text', 'exact' => str_repeat('a ', anchor::MAXQUOTE)]));
        // Copy buttons and attributes with ">" are not page text.
        $html = '<p>Value <button class="cf-copy">Copy</button></p><img alt="a > b" src="x.png"><p>after</p>';
        $this->assertSame('Value after', anchor::project($html)['text']);
    }

    public function test_change_across_markup_needs_a_manual_edit(): void {
        // An insertion goes right after the unchanged words before it ...
        $a = $this->quote(self::HTML, 'Open Application Firewall');
        $out = anchor::apply(self::HTML, $a, 'Open Web Application Firewall');
        $this->assertStringContainsString('Open Web <strong>Application Firewall</strong>', $out);
        // ... a change from plain text into it is not.
        $b = $this->quote(self::HTML, 'Open Application');
        $this->expectExceptionMessage('crosses formatting');
        anchor::apply(self::HTML, $b, 'Start Program');
    }

    public function test_clean_and_segments(): void {
        $this->assertNull(anchor::clean(['type' => 'text', 'exact' => "  \n "]));
        $this->assertNull(anchor::clean(['type' => 'block', 'kind' => 'video']));
        $b = anchor::clean(['type' => 'block', 'kind' => 'table', 'index' => '2', 'hash' => 'ab12<x>',
            'label' => 'Module, Topics']);
        $this->assertSame(['type' => 'block', 'kind' => 'table', 'index' => 2, 'hash' => 'ab12x', 'label' => 'Module, Topics'], $b);
        $a = anchor::clean(['type' => 'text', 'exact' => "Go to\n Menu A", 'prefix' => 'x', 'suffix' => ' and', 'start' => 4]);
        $this->assertSame('Go to Menu A', $a['exact']);
        $g = anchor::segments($a, 'Go to Menu B');
        $want = ['before' => 'x', 'same1' => 'Go to Menu ', 'del' => 'A', 'ins' => 'B', 'same2' => '', 'after' => ' and'];
        $this->assertSame($want, $g);
        // Whole words for a replacement, a pure insertion as it is.
        $f = anchor::clean(['type' => 'text', 'exact' => 'comes from the course folder', 'prefix' => '', 'suffix' => '']);
        $g = anchor::segments($f, 'comes from the course files');
        $this->assertSame(['folder', 'files'], [$g['del'], $g['ins']]);
        $g = anchor::segments($f, 'comes from the course folder (new)');
        $this->assertSame(['', ' (new)'], [$g['del'], $g['ins']]);
    }
}
