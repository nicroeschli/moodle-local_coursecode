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

namespace local_coursecode\health;

/**
 * The stored HTML of one course as the health providers read it: section summaries, pages, labels and book chapters,
 * each with its name, last change and where to edit it, plus static checks on that HTML (links, images, headings).
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class content {
    /** @var \stdClass The course. */
    public \stdClass $course;

    /** @var array[]|null Items, see items(). */
    private ?array $items = null;

    /**
     * Content of a course.
     *
     * @param \stdClass $course course record
     */
    public function __construct(\stdClass $course) {
        $this->course = $course;
    }

    /**
     * The content items in course order: kind (section|page|label|chapter), cmid (0 for a section), id (section,
     * page, label or chapter id), name, html, timemodified, fixurl, viewurl.
     *
     * @return array[] items
     */
    public function items(): array {
        global $DB;
        if ($this->items !== null) {
            return $this->items;
        }
        $cid = (int) $this->course->id;
        $out = [];
        $fields = 'id, section, name, summary, sequence, timemodified';
        $sections = $DB->get_records('course_sections', ['course' => $cid], 'section', $fields);
        foreach ($sections as $s) {
            if (trim((string) $s->summary) === '') {
                continue;
            }
            $name = trim((string) $s->name) !== '' ? (string) $s->name : get_string('sectionname', 'moodle') . ' ' . $s->section;
            $out[] = ['kind' => 'section', 'cmid' => 0, 'id' => (int) $s->id, 'section' => (int) $s->section,
                'name' => format_string($name), 'html' => (string) $s->summary, 'timemodified' => (int) $s->timemodified,
                'fixurl' => new \moodle_url('/course/editsection.php', ['id' => $s->id]),
                'viewurl' => new \moodle_url('/course/section.php', ['id' => $s->id])];
        }
        $order = [];
        foreach ($sections as $s) {
            foreach (array_filter(explode(',', (string) $s->sequence)) as $i => $cm) {
                $order[(int) $cm] = [(int) $s->section, $i];
            }
        }
        $cms = [];
        foreach (['page' => 'p.content AS html, p.timemodified', 'label' => 'p.intro AS html, p.timemodified'] as $mod => $fields) {
            $rows = $DB->get_records_sql("SELECT cm.id AS cmid, p.id, p.name, $fields
                FROM {course_modules} cm
                JOIN {modules} m ON m.id = cm.module AND m.name = :mod
                JOIN {{$mod}} p ON p.id = cm.instance
               WHERE cm.course = :course AND cm.deletioninprogress = 0", ['mod' => $mod, 'course' => $cid]);
            foreach ($rows as $r) {
                $cms[] = ['kind' => $mod, 'cmid' => (int) $r->cmid, 'id' => (int) $r->id,
                    'name' => $mod === 'label' ? shorten_text(format_string(strip_tags((string) $r->html)), 60)
                        : format_string($r->name),
                    'html' => (string) $r->html, 'timemodified' => (int) $r->timemodified,
                    'fixurl' => new \moodle_url('/course/modedit.php', ['update' => $r->cmid]),
                    'viewurl' => $mod === 'page' ? new \moodle_url('/mod/page/view.php', ['id' => $r->cmid])
                        : new \moodle_url('/course/view.php', ['id' => $cid], 'module-' . $r->cmid)];
            }
        }
        $rows = $DB->get_records_sql("SELECT ch.id, cm.id AS cmid, b.name AS book, ch.title, ch.content, ch.timemodified, ch.pagenum
            FROM {course_modules} cm
            JOIN {modules} m ON m.id = cm.module AND m.name = 'book'
            JOIN {book} b ON b.id = cm.instance
            JOIN {book_chapters} ch ON ch.bookid = b.id
           WHERE cm.course = :course AND cm.deletioninprogress = 0
        ORDER BY cm.id, ch.pagenum", ['course' => $cid]);
        foreach ($rows as $r) {
            $cms[] = ['kind' => 'chapter', 'cmid' => (int) $r->cmid, 'id' => (int) $r->id,
                'name' => format_string($r->book) . ': ' . format_string($r->title), 'html' => (string) $r->content,
                'timemodified' => (int) $r->timemodified, 'pagenum' => (int) $r->pagenum,
                'fixurl' => new \moodle_url('/mod/book/edit.php', ['cmid' => $r->cmid, 'id' => $r->id]),
                'viewurl' => new \moodle_url('/mod/book/view.php', ['id' => $r->cmid, 'chapterid' => $r->id])];
        }
        usort($cms, fn($a, $b) => [$order[$a['cmid']] ?? [PHP_INT_MAX, 0], $a['pagenum'] ?? 0]
            <=> [$order[$b['cmid']] ?? [PHP_INT_MAX, 0], $b['pagenum'] ?? 0]);
        return $this->items = array_merge($out, $cms);
    }

    /**
     * External links (http/https hrefs) of the course: url => [item index].
     *
     * @return array url => int[]
     */
    public function links(): array {
        $out = [];
        foreach ($this->items() as $i => $item) {
            foreach (self::extract_links($item['html']) as $url) {
                $out[$url][] = $i;
            }
        }
        return $out;
    }

    /**
     * Parse an HTML fragment (UTF-8) into a DOM document.
     *
     * @param string $html fragment
     * @return \DOMDocument document
     */
    private static function dom(string $html): \DOMDocument {
        $doc = new \DOMDocument();
        $old = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div>' . $html . '</div>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($old);
        return $doc;
    }

    /**
     * External link targets of an HTML fragment (href of a elements, http or https), unique, in order.
     *
     * @param string $html fragment
     * @return string[] urls
     */
    public static function extract_links(string $html): array {
        if (stripos($html, 'href') === false) {
            return [];
        }
        $out = [];
        foreach (self::dom($html)->getElementsByTagName('a') as $a) {
            $href = trim($a->getAttribute('href'));
            if (preg_match('~^https?://~i', $href)) {
                $out[$href] = true;
            }
        }
        return array_keys($out);
    }

    /**
     * Images without an alt attribute (alt="" marks a decorative image and counts as set): their src.
     *
     * @param string $html fragment
     * @return string[] image sources
     */
    public static function images_without_alt(string $html): array {
        if (stripos($html, '<img') === false) {
            return [];
        }
        $out = [];
        foreach (self::dom($html)->getElementsByTagName('img') as $img) {
            if (!$img->hasAttribute('alt')) {
                $out[] = basename((string) parse_url($img->getAttribute('src'), PHP_URL_PATH)) ?: '?';
            }
        }
        return $out;
    }

    /**
     * Skipped heading levels: consecutive headings where the level goes down by more than one (h2 then h4).
     *
     * @param string $html fragment
     * @return string[] e.g. "h2 → h4 (Title)"
     */
    public static function heading_skips(string $html): array {
        if (!preg_match('~<h[1-6]~i', $html)) {
            return [];
        }
        $out = [];
        $prev = 0;
        $xpath = new \DOMXPath(self::dom($html));
        foreach ($xpath->query('//h1|//h2|//h3|//h4|//h5|//h6') as $h) {
            $level = (int) substr($h->nodeName, 1);
            if ($prev && $level > $prev + 1) {
                $out[] = "h$prev → h$level (" . shorten_text(trim($h->textContent), 40) . ')';
            }
            $prev = $level;
        }
        return $out;
    }

    /**
     * True when an HTML fragment shows nothing: no text and no image, media, embed or form element.
     *
     * @param string $html fragment
     * @return bool empty
     */
    public static function is_empty(string $html): bool {
        if (preg_match('~<(img|video|audio|iframe|object|embed|svg|canvas|input|table)\b~i', $html)) {
            return false;
        }
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('~[\s\x{00A0}]+~u', '', $text)) === '';
    }
}
