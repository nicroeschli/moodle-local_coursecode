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
 * Suggestion mode on an activity page: the "Suggest mode" toggle; with it on, selected words get a floating
 * "Suggest a change" button (or Alt+Shift+S) that opens a popover with the words now and an editable copy, a note and a
 * screenshot; a picture, code box or table is targeted by a click (or its own button for the keyboard). Saved
 * suggestions are anchored as a text quote with context (W3C TextQuoteSelector style) plus the offset as a hint, or as a
 * block (kind, position, hash). The open suggestions of the page are highlighted, each with a numbered marker button
 * that shows the request and its status. Off: the page is the normal page.
 *
 * The text projection (text nodes, white space runs as one space) is the same as change\anchor::project() on the server.
 *
 * @module     local_coursecode/suggest
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import {getStrings} from 'core/str';
import Pending from 'core/pending';
import Config from 'core/config';

const CONTEXT = 32;
const MAXQUOTE = 2000;
const WS = /^[ \t\n\r\f\u00a0]$/;
// Not part of the page's text: our own UI, scripts and buttons.
const SKIP = '[data-cc-ui], script, style, template, noscript, button';
const BLOCKS = {image: 'figure, img:not(figure img)', code: 'pre', table: 'table'};
const STORE = 'local_coursecode_suggestmode';
const KEYS = ['suggest_mode', 'suggest_on', 'suggest_off', 'suggest_hint', 'suggest_keys', 'suggest_general', 'change_suggest',
    'change_oldtext', 'suggest_yours', 'suggest_yourshelp', 'suggest_note', 'change_note', 'suggest_shot', 'suggest_save',
    'suggest_cancel', 'suggest_saved', 'suggest_failed', 'change_nothing', 'change_noteneeded', 'suggest_open',
    'suggest_close', 'suggest_unplaced', 'suggest_general_list', 'suggest_count0', 'suggest_count1', 'suggest_countn',
    'suggest_block_image', 'suggest_block_code', 'suggest_block_table', 'suggest_blockbtn_image', 'suggest_blockbtn_code',
    'suggest_blockbtn_table', 'suggest_marker', 'suggest_by', 'suggest_selectfirst', 'change_needsedit_flag', 'suggest_target',
    'suggest_reviewonly', 'suggest_item', 'change_removed', 'suggest_toolong', 'suggest_loadfailed'];

let S = {};
let cmid = 0;
let canSuggest = false;
let formUrl = '';
let on = false;
let root = null;
let pop = null;
let opener = null;
let floatBtn = null;
let pending = null;
let items = [];

const fmt = (s, a) => String(s).replace(/\{\$a->(\w+)\}/g, (m, k) => a[k] ?? '').replace(/\{\$a\}/g, () => a);
const el = (tag, attrs = {}, ...kids) => {
    const e = document.createElement(tag);
    Object.entries(attrs).forEach(([k, v]) => {
        if (v === null || v === undefined || v === false) {
            return;
        }
        if (k === 'class') {
            e.className = v;
        } else {
            e.setAttribute(k, v === true ? '' : v);
        }
    });
    kids.flat().forEach(k => k !== null && k !== undefined && e.append(k));
    return e;
};

// One polite live region; cleared first so the same text is announced again.
const announce = text => {
    let live = document.getElementById('cc-live');
    if (!live) {
        live = el('div', {id: 'cc-live', 'class': 'visually-hidden', role: 'status', 'aria-live': 'polite', 'data-cc-ui': 1});
        document.body.append(live);
    }
    live.textContent = '';
    setTimeout(() => {
        live.textContent = text;
    }, 60);
};

// The toggle a person can reach (step pages hide the page header's copy and show the step bar's).
const visibleToggle = () => Array.from(document.querySelectorAll('[data-cc-suggest-toggle]')).find(t => t.offsetParent !== null)
    || document.querySelector('[data-cc-suggest-toggle]');

const findRoot = () => document.querySelector('#region-main .box.generalbox .no-overflow')
    || document.querySelector('#region-main .box.generalbox')
    || document.querySelector('#region-main [role="main"]');

// Text projection of the root: chars (code points, white space runs as one space) and per char its DOM span.
const project = () => {
    const chars = [];
    const map = [];
    let ws = false;
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, {
        acceptNode: n => (n.parentElement && n.parentElement.closest(SKIP) ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_ACCEPT),
    });
    for (let n = walker.nextNode(); n; n = walker.nextNode()) {
        let off = 0;
        for (const ch of n.data) {
            const end = off + ch.length;
            if (WS.test(ch)) {
                if (ws) {
                    map[map.length - 1].en = n;
                    map[map.length - 1].eo = end;
                } else {
                    chars.push(' ');
                    map.push({sn: n, so: off, en: n, eo: end});
                    ws = true;
                }
            } else {
                chars.push(ch);
                map.push({sn: n, so: off, en: n, eo: end});
                ws = false;
            }
            off = end;
        }
    }
    return {chars, map};
};

// The quote of the current selection inside the root, null when there is none.
const quoteOfSelection = () => {
    const sel = window.getSelection();
    if (!root || !sel || sel.isCollapsed || !sel.rangeCount) {
        return null;
    }
    const range = sel.getRangeAt(0);
    if (!root.contains(range.commonAncestorContainer) && !range.intersectsNode(root)) {
        return null;
    }
    const {chars, map} = project();
    // The characters are in document order: binary search for the first one starting inside the range and the last one
    // ending inside it (comparePoint: -1 before, 0 inside, 1 after).
    const first = test => {
        let lo = 0;
        let hi = map.length;
        while (lo < hi) {
            const mid = Math.floor((lo + hi) / 2);
            if (test(map[mid])) {
                hi = mid;
            } else {
                lo = mid + 1;
            }
        }
        return lo;
    };
    let s = first(m => range.comparePoint(m.sn, m.so) >= 0);
    let e = first(m => range.comparePoint(m.en, m.eo) > 0) - 1;
    if (s >= map.length || e < s) {
        return null;
    }
    while (s <= e && chars[s] === ' ') {
        s++;
    }
    const start = s;
    while (e >= start && chars[e] === ' ') {
        e--;
    }
    if (e < s) {
        return null;
    }
    if (e - s + 1 > MAXQUOTE) {
        return {type: 'toolong'};
    }
    return {type: 'text', exact: chars.slice(s, e + 1).join(''), prefix: chars.slice(Math.max(0, s - CONTEXT), s).join(''),
        suffix: chars.slice(e + 1, e + 1 + CONTEXT).join(''), start: s};
};

// The context around a place matches the stored one (as change\anchor::resolve on the server): where the text ends
// before the stored context does, the shorter part must still match and may not be empty unless the stored one is.
const contextFits = (have, stored, before) => {
    if (Array.from(have).length >= Array.from(stored).length) {
        return before ? have.endsWith(stored) : have.startsWith(stored);
    }
    const h = before ? have.replace(/^[ ]+/, '') : have.replace(/[ ]+$/, '');
    if (h === '') {
        return stored.trim() === '';
    }
    return before ? stored.endsWith(h) : stored.startsWith(h);
};

// Where a text anchor is on the page now (the words with their context; the nearest to the stored offset): a Range,
// or null (not placed).
const rangeOf = (a, proj) => {
    const exact = Array.from(a.exact);
    const text = proj.chars;
    const n = exact.length;
    let best = null;
    for (let i = 0; i + n <= text.length; i++) {
        let k = 0;
        while (k < n && text[i + k] === exact[k]) {
            k++;
        }
        if (k < n) {
            continue;
        }
        const before = text.slice(Math.max(0, i - CONTEXT), i).join('');
        const after = text.slice(i + n, i + n + CONTEXT).join('');
        if (!contextFits(before, a.prefix || '', true) || !contextFits(after, a.suffix || '', false)) {
            continue;
        }
        const score = -Math.abs(i - (a.start || 0));
        if (!best || score > best.score) {
            best = {i, score};
        }
    }
    if (!best) {
        return null;
    }
    const r = document.createRange();
    r.setStart(proj.map[best.i].sn, proj.map[best.i].so);
    r.setEnd(proj.map[best.i + n - 1].en, proj.map[best.i + n - 1].eo);
    return r;
};

// Blocks of a kind in the root (not our UI), and a short hash + label of one.
const blocksOf = kind => Array.from(root.querySelectorAll(BLOCKS[kind])).filter(b => !b.closest(SKIP));
// Short hash of a block's text (finds the block again after small moves; not a security hash).
const hash = s => {
    let h = 7;
    for (let i = 0; i < s.length; i++) {
        h = (h * 31 + s.charCodeAt(i)) % 4294967291;
    }
    return h.toString(16).padStart(8, '0');
};
const blockText = (kind, b) => {
    if (kind === 'image') {
        const img = b.matches('img') ? b : b.querySelector('img');
        const src = img ? (img.getAttribute('src') || '').split('?')[0].split('/').pop() : '';
        let name = src;
        try {
            name = decodeURIComponent(src);
        } catch (e) {
            // A stray percent sign: keep the raw file name.
        }
        return `${name} ${img ? img.alt : ''}`.trim();
    }
    return b.textContent.replace(/[ \t\n\r\f\u00a0]+/g, ' ').trim();
};
const blockLabel = (kind, b) => {
    let t = '';
    if (kind === 'image') {
        const img = b.matches('img') ? b : b.querySelector('img');
        const cap = b.querySelector('figcaption');
        t = (cap && cap.textContent.trim()) || (img && img.alt) || blockText(kind, b);
    } else if (kind === 'table') {
        t = Array.from(b.querySelectorAll('th')).map(th => th.textContent.trim()).filter(Boolean).join(', ') || blockText(kind, b);
    } else {
        t = blockText(kind, b);
    }
    t = t.replace(/\s+/g, ' ').trim();
    return t.length > 80 ? t.slice(0, 79) + '…' : t;
};
const kindOf = b => Object.keys(BLOCKS).find(k => b.matches(BLOCKS[k]));
const anchorOfBlock = b => {
    const kind = kindOf(b);
    return {type: 'block', kind, index: blocksOf(kind).indexOf(b), hash: hash(blockText(kind, b)), label: blockLabel(kind, b)};
};
const blockOf = a => {
    const list = blocksOf(a.kind);
    const at = list[a.index];
    if (at && hash(blockText(a.kind, at)) === a.hash) {
        return at;
    }
    return list.find(b => hash(blockText(a.kind, b)) === a.hash) || null;
};

// Highest fixed/sticky bar on top (Moodle navbar, a course format's bar marked data-fixed-top): popovers and buttons
// stay below it.
const topLimit = () => {
    let top = 0;
    document.querySelectorAll('nav.navbar.fixed-top, [data-fixed-top]').forEach(b => {
        const r = b.getBoundingClientRect();
        if (r.height && r.top < 200) {
            top = Math.max(top, r.bottom);
        }
    });
    return top + 8;
};

const hideFloat = () => {
    if (floatBtn) {
        floatBtn.hidden = true;
    }
    pending = null;
};

const placeFloat = () => {
    const sel = window.getSelection();
    if (!pending || !sel || !sel.rangeCount) {
        hideFloat();
        return;
    }
    const rects = sel.getRangeAt(0).getClientRects();
    const last = rects[rects.length - 1];
    if (!last) {
        hideFloat();
        return;
    }
    floatBtn.hidden = false;
    const w = floatBtn.offsetWidth;
    const h = floatBtn.offsetHeight;
    let top = last.bottom + 6;
    if (top + h > window.innerHeight - 8) {
        top = rects[0].top - h - 6;
    }
    const left = Math.min(Math.max(8, last.right - w), window.innerWidth - w - 8);
    if (top < topLimit() || top + h > window.innerHeight - 8) {
        floatBtn.hidden = true;
        return;
    }
    floatBtn.style.top = `${Math.round(top)}px`;
    floatBtn.style.left = `${Math.round(left)}px`;
};

const onSelection = () => {
    if (!on || !canSuggest || pop) {
        return;
    }
    pending = quoteOfSelection();
    if (pending && pending.type !== 'toolong') {
        placeFloat();
    } else {
        hideFloat();
    }
};

// Keep focus inside the open popover; Escape closes it.
const trapKeys = e => {
    if (!pop) {
        return;
    }
    if (e.key === 'Escape') {
        e.preventDefault();
        closePop();
        return;
    }
    if (e.key !== 'Tab') {
        return;
    }
    const f = Array.from(pop.querySelectorAll('a[href], button:not([disabled]), textarea, input, [tabindex="0"]'))
        .filter(x => !x.hidden && x.offsetParent !== null);
    if (!f.length) {
        return;
    }
    if (e.shiftKey && document.activeElement === f[0]) {
        e.preventDefault();
        f[f.length - 1].focus();
    } else if (!e.shiftKey && document.activeElement === f[f.length - 1]) {
        e.preventDefault();
        f[0].focus();
    }
};

// Fixed popover next to the target, always inside the viewport and below the bars on top.
const placePop = rect => {
    const vw = document.documentElement.clientWidth;
    const vh = window.innerHeight;
    const top0 = topLimit();
    const narrow = vw < 576;
    const w = narrow ? vw - 32 : Math.min(440, vw - 32);
    pop.style.width = `${w}px`;
    pop.style.maxHeight = `${vh - top0 - 16}px`;
    const left = narrow ? 16 : Math.min(Math.max(16, rect.left), vw - w - 16);
    pop.style.left = `${Math.round(left)}px`;
    const h = Math.min(pop.offsetHeight, vh - top0 - 16);
    // Below the target, else above it; where neither fits whole, the side with more room (min. 280 px) scrolls inside, so
    // the selected words stay visible; only a very short window covers them.
    const below = vh - 8 - (rect.bottom + 8);
    const above = rect.top - 8 - top0;
    let top = rect.bottom + 8;
    if (h > below && h <= above) {
        top = rect.top - 8 - h;
    } else if (h > below && Math.max(below, above) >= 280) {
        const room = Math.max(below, above);
        pop.style.maxHeight = `${room}px`;
        top = below >= above ? rect.bottom + 8 : rect.top - 8 - room;
    } else if (h > below) {
        top = Math.max(top0, vh - 8 - h);
    }
    pop.style.top = `${Math.round(top)}px`;
};

const closePop = () => {
    if (!pop) {
        return;
    }
    pop.remove();
    pop = null;
    document.removeEventListener('keydown', trapKeys, true);
    document.querySelectorAll('.cc-block-target').forEach(b => b.classList.remove('cc-block-target'));
    const back = opener && opener.isConnected ? opener : visibleToggle();
    opener = null;
    back?.focus();
};

const openPop = (node, rect) => {
    closePop();
    hideFloat();
    opener = document.activeElement && document.activeElement !== document.body ? document.activeElement : opener;
    pop = node;
    document.body.append(pop);
    placePop(rect);
    document.addEventListener('keydown', trapKeys, true);
    (pop.querySelector('[data-cc-first]') || pop.querySelector('button')).focus();
};

// Words now with their context: before … [words] … after.
const inContext = a => el('p', {'class': 'cc-context'},
    a.prefix ? '… ' + a.prefix.replace(/^ /, '') : '', el('mark', {}, a.exact),
    a.suffix ? a.suffix.replace(/ $/, '') + ' …' : '');

const field = (id, label, control, help = null) => el('div', {'class': 'cc-field'},
    el('label', {'for': id}, label), control, help ? el('p', {'class': 'cc-help', id: `${id}-help`}, help) : null);

// The suggest popover for a text quote or a block.
const suggestPop = (a, rect, block = null) => {
    const text = a.type === 'text';
    const title = el('h2', {id: 'cc-pop-title', 'class': 'cc-pop-title'}, S.change_suggest);
    const err = el('p', {'class': 'cc-pop-err', role: 'alert', hidden: true});
    const yours = text ? el('textarea', {id: 'cc-new', name: 'newtext', rows: 3, 'aria-describedby': 'cc-new-help',
        'data-cc-first': 1}) : null;
    if (yours) {
        yours.value = a.exact;
    }
    const note = el('textarea', {id: 'cc-note', name: 'note', rows: 2, 'data-cc-first': text ? null : 1,
        required: text ? null : true});
    const shot = el('input', {id: 'cc-shot', name: 'screenshot', type: 'file',
        accept: 'image/png,image/jpeg,image/gif,image/webp'});
    const save = el('button', {type: 'submit', 'class': 'btn btn-primary'}, S.suggest_save);
    const cancel = el('button', {type: 'button', 'class': 'btn btn-outline-secondary'}, S.suggest_cancel);
    const kids = [title];
    if (text) {
        kids.push(el('div', {'class': 'cc-field'}, el('p', {'class': 'cc-label', id: 'cc-now'}, S.change_oldtext),
            el('div', {'class': 'cc-now', role: 'group', 'aria-labelledby': 'cc-now'}, inContext(a))));
        kids.push(field('cc-new', S.suggest_yours, yours, S.suggest_yourshelp));
    } else {
        kids.push(el('div', {'class': 'cc-field'}, el('p', {'class': 'cc-label'}, S.suggest_target),
            el('p', {'class': 'cc-now'}, `${S['suggest_block_' + a.kind]}: ${a.label}`)));
    }
    kids.push(field('cc-note', text ? S.suggest_note : S.change_note, note));
    kids.push(field('cc-shot', S.suggest_shot, shot));
    kids.push(err);
    kids.push(el('div', {'class': 'cc-pop-actions'}, save, cancel));
    if (formUrl) {
        kids.push(el('p', {'class': 'cc-pop-more'}, el('a', {href: formUrl}, S.suggest_general)));
    }
    const form = el('form', {'class': 'cc-pop', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'cc-pop-title',
        'data-cc-ui': 1, 'data-cc-pop': 'suggest', novalidate: true}, kids);
    cancel.addEventListener('click', closePop);
    form.addEventListener('submit', async e => {
        e.preventDefault();
        const changed = text && yours.value.replace(/[ \t\n\r\f\u00a0]+/g, ' ').trim() !== a.exact.trim();
        if (!changed && !note.value.trim()) {
            err.textContent = text ? S.change_nothing : S.change_noteneeded;
            err.hidden = false;
            (text ? yours : note).focus();
            return;
        }
        save.disabled = true;
        const pend = new Pending('local_coursecode/suggest:save');
        const fd = new FormData();
        fd.append('action', 'create');
        fd.append('anchor', JSON.stringify(a));
        fd.append('newtext', text ? yours.value : '');
        fd.append('note', note.value);
        if (shot.files.length) {
            fd.append('screenshot', shot.files[0]);
        }
        let out = null;
        try {
            out = await call(fd);
        } catch (ex) {
            save.disabled = false;
            err.textContent = fmt(S.suggest_failed, ex.message);
            err.hidden = false;
            pend.resolve();
            return;
        }
        try {
            // Saved: a failing reload of the marks is shown in the banner, not as "Not saved".
            opener = null;
            closePop();
            window.getSelection()?.removeAllRanges();
            await loadMarks().catch(failBanner);
            const mark = document.querySelector(`[data-cc-marker="${out.id}"]`);
            (mark || visibleToggle())?.focus();
            announce(S.suggest_saved);
        } finally {
            pend.resolve();
        }
    });
    if (block) {
        block.classList.add('cc-block-target');
    }
    openPop(form, rect);
};

// The popover of a marker: the request, its status and where to open it.
const viewPop = (it, n, rect) => {
    const a = it.anchor;
    const kids = [el('h2', {id: 'cc-pop-title', 'class': 'cc-pop-title'}, fmt(S.suggest_item, n)),
        el('p', {'class': 'cc-meta'}, el('span', {'class': 'cc-status'}, it.status),
            it.needsedit ? el('span', {'class': 'cc-status cc-status-edit'}, S.change_needsedit_flag) : null,
            ' ', fmt(S.suggest_by, {by: it.by, when: it.when}))];
    if (it.segments) {
        const g = it.segments;
        kids.push(el('p', {'class': 'cc-context'}, g.before ? '… ' + g.before : '', g.same1,
            g.del ? el('del', {}, g.del) : null, g.ins ? el('ins', {}, g.ins) : null, g.same2, g.after ? g.after + ' …' : ''));
    } else if (a && a.type === 'block') {
        kids.push(el('p', {'class': 'cc-now'}, `${S['suggest_block_' + a.kind]}: ${a.label}`));
    }
    if (it.note) {
        kids.push(el('p', {'class': 'cc-note'}, it.note));
    }
    const close = el('button', {type: 'button', 'class': 'btn btn-outline-secondary', 'data-cc-first': it.url ? null : 1},
        S.suggest_close);
    close.addEventListener('click', closePop);
    kids.push(el('div', {'class': 'cc-pop-actions'},
        it.url ? el('a', {'class': 'btn btn-primary', href: it.url, 'data-cc-first': 1}, S.suggest_open) : null, close));
    openPop(el('div', {'class': 'cc-pop', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'cc-pop-title',
        'data-cc-ui': 1, 'data-cc-pop': 'view'}, kids), rect);
};

const clearMarks = () => {
    if (window.CSS && CSS.highlights) {
        CSS.highlights.delete('cc-suggestion');
    }
    document.querySelectorAll('[data-cc-marker]').forEach(m => m.remove());
    document.querySelectorAll('.cc-block-marked').forEach(b => b.classList.remove('cc-block-marked'));
    // Text nodes split by markers are joined again.
    root?.normalize();
};

const markerLabel = (it, n) => {
    const a = it.anchor;
    let what = it.note;
    if (it.segments) {
        const g = it.segments;
        if (g.del && g.ins) {
            what = `${g.del} → ${g.ins}`;
        } else if (g.del) {
            what = `${g.del} → ${S.change_removed}`;
        } else {
            what = `+ ${g.ins}`;
        }
    } else if (a && a.type === 'block') {
        what = `${S['suggest_block_' + a.kind]}: ${a.label}`;
    }
    return fmt(S.suggest_marker, {n, status: it.status, what});
};

const markerButton = (it, n) => {
    const b = el('button', {type: 'button', 'class': 'cc-marker', 'data-cc-ui': 1, 'data-cc-marker': it.id,
        'aria-haspopup': 'dialog', 'aria-label': markerLabel(it, n), title: markerLabel(it, n)}, String(n));
    b.addEventListener('click', e => {
        e.preventDefault();
        e.stopPropagation();
        viewPop(it, n, b.getBoundingClientRect());
    });
    return b;
};

// Every call to suggest.php is a POST (the sesskey never sits in a URL, so not in access logs) and an answer
// that is not OK JSON throws with the server's message: an expired session shows an error, never "0 suggestions".
const call = async fields => {
    const fd = fields instanceof FormData ? fields : new FormData();
    if (!(fields instanceof FormData)) {
        Object.entries(fields).forEach(([k, v]) => fd.append(k, v));
    }
    fd.append('sesskey', Config.sesskey);
    fd.append('cmid', cmid);
    const res = await fetch(`${Config.wwwroot}/local/coursecode/suggest.php`,
        {method: 'POST', body: fd, credentials: 'same-origin'});
    let out = null;
    try {
        out = await res.json();
    } catch (ex) {
        // A login page or a PHP error instead of JSON.
        out = null;
    }
    if (!res.ok || !out || out.error) {
        throw new Error(out?.error || `${res.status} ${res.statusText}`.trim());
    }
    return out;
};

// A load that failed: the banner says so (with the reason) instead of counting 0 suggestions.
const failBanner = ex => {
    if (!on) {
        return;
    }
    root.querySelector('[data-cc-banner]')?.remove();
    const b = el('div', {'class': 'cc-banner cc-banner--error', 'data-cc-banner': 1, 'data-cc-ui': 1, role: 'alert'},
        el('p', {'class': 'cc-banner-lead'}, el('strong', {}, S.suggest_mode), ' ', fmt(S.suggest_loadfailed, ex.message)));
    root.prepend(b);
};

// The banner on top of the content while the mode is on: what to do, how many are open, the ones not placed.
const banner = (placed, unplaced) => {
    root.querySelector('[data-cc-banner]')?.remove();
    let count = fmt(S.suggest_countn, items.length);
    if (items.length < 2) {
        count = items.length ? S.suggest_count1 : S.suggest_count0;
    }
    const keys = canSuggest ? el('span', {'class': 'cc-keys'}, ' ' + S.suggest_keys) : null;
    const kids = [el('p', {'class': 'cc-banner-lead'}, el('strong', {}, S.suggest_mode), ' ',
        canSuggest ? S.suggest_hint : S.suggest_reviewonly, keys),
    el('p', {'class': 'cc-banner-count', 'data-cc-count': items.length}, count)];
    const general = unplaced.filter(x => !x.it.anchor);
    const lost = unplaced.filter(x => x.it.anchor);
    [[lost, S.suggest_unplaced], [general, S.suggest_general_list]].forEach(([list, label]) => {
        if (!list.length) {
            return;
        }
        kids.push(el('p', {'class': 'cc-banner-sub'}, label,
            ' ', list.map(({it, n}) => markerButton(it, n))));
    });
    if (formUrl) {
        kids.push(el('p', {'class': 'cc-banner-more'}, el('a', {'class': 'btn btn-outline-secondary btn-sm', href: formUrl,
            'data-cc-general': 1}, S.suggest_general)));
    }
    root.prepend(el('div', {'class': 'cc-banner', role: 'region', 'aria-label': S.suggest_mode, 'data-cc-ui': 1,
        'data-cc-banner': 1, 'data-cc-placed': placed}, kids));
};

const loadMarks = async() => {
    const pend = new Pending('local_coursecode/suggest:marks');
    try {
        await placeMarks();
    } finally {
        pend.resolve();
    }
};

const placeMarks = async() => {
    const out = await call({action: 'list'});
    if (!on) {
        return;
    }
    clearMarks();
    items = out.items || [];
    const proj = project();
    const ranges = [];
    const unplaced = [];
    const blocks = [];
    items.forEach((it, i) => {
        const n = i + 1;
        const a = it.anchor;
        if (a && a.type === 'text') {
            const r = rangeOf(a, proj);
            if (r) {
                ranges.push({r, it, n});
                return;
            }
        } else if (a && a.type === 'block') {
            const b = blockOf(a);
            if (b) {
                blocks.push({b, it, n});
                return;
            }
        }
        unplaced.push({it, n});
    });
    if (window.CSS && CSS.highlights && window.Highlight && ranges.length) {
        CSS.highlights.set('cc-suggestion', new window.Highlight(...ranges.map(x => x.r)));
    }
    // Markers after the words (last in the document first, so earlier positions stay valid), before the blocks.
    ranges.slice().sort((a, b) => b.r.compareBoundaryPoints(Range.START_TO_START, a.r)).forEach(({r, it, n}) => {
        const end = r.cloneRange();
        end.collapse(false);
        end.insertNode(markerButton(it, n));
    });
    blocks.forEach(({b, it, n}) => {
        b.classList.add('cc-block-marked');
        b.before(markerButton(it, n));
    });
    banner(ranges.length + blocks.length, unplaced);
};

// Keyboard access to blocks: a button before each picture, code box and table (shown when focused).
const blockButtons = () => {
    Object.keys(BLOCKS).forEach(kind => blocksOf(kind).forEach(b => {
        const btn = el('button', {type: 'button', 'class': 'cc-blockbtn', 'data-cc-ui': 1, 'data-cc-blockbtn': kind},
            S['suggest_blockbtn_' + kind]);
        btn.addEventListener('click', e => {
            e.preventDefault();
            suggestPop(anchorOfBlock(b), b.getBoundingClientRect(), b);
        });
        b.before(btn);
    }));
};

const blockAt = t => {
    if (!(t instanceof Element) || t.closest(SKIP) || !root.contains(t)) {
        return null;
    }
    const sel = Object.values(BLOCKS).join(', ');
    const b = t.closest(sel);
    return b && root.contains(b) ? b : null;
};

const onClick = e => {
    if (!on || !canSuggest || pop) {
        return;
    }
    const sel = window.getSelection();
    if (sel && !sel.isCollapsed) {
        return;
    }
    const b = blockAt(e.target);
    if (!b) {
        return;
    }
    e.preventDefault();
    e.stopPropagation();
    suggestPop(anchorOfBlock(b), b.getBoundingClientRect(), b);
};

const onHover = e => {
    root.querySelectorAll('.cc-block-hover').forEach(b => b.classList.remove('cc-block-hover'));
    const b = on && canSuggest ? blockAt(e.target) : null;
    b?.classList.add('cc-block-hover');
};

const openFromSelection = () => {
    const a = pending || quoteOfSelection();
    if (!a) {
        announce(S.suggest_selectfirst);
        return;
    }
    if (a.type === 'toolong') {
        announce(S.suggest_toolong);
        return;
    }
    const r = window.getSelection().getRangeAt(0).getBoundingClientRect();
    opener = visibleToggle();
    suggestPop(a, r);
};

const onKey = e => {
    if (on && canSuggest && !pop && e.altKey && e.shiftKey && e.code === 'KeyS') {
        e.preventDefault();
        openFromSelection();
    }
};

const setMode = (want, say = true) => {
    on = want;
    try {
        if (on) {
            window.sessionStorage.setItem(STORE, '1');
        } else {
            window.sessionStorage.removeItem(STORE);
        }
    } catch (ex) {
        // Storage blocked: the mode is just not remembered.
    }
    document.querySelectorAll('[data-cc-suggest-toggle]').forEach(t => t.setAttribute('aria-pressed', on ? 'true' : 'false'));
    document.body.classList.toggle('cc-suggesting', on);
    closePop();
    hideFloat();
    if (on) {
        if (canSuggest) {
            blockButtons();
        }
        loadMarks().catch(failBanner);
    } else {
        clearMarks();
        root.querySelectorAll('[data-cc-banner], [data-cc-blockbtn]').forEach(x => x.remove());
        root.querySelectorAll('.cc-block-hover').forEach(b => b.classList.remove('cc-block-hover'));
        root.normalize();
    }
    if (say) {
        const onText = canSuggest ? S.suggest_on : S.suggest_reviewonly;
        announce(on ? onText : S.suggest_off);
    }
};

/**
 * Start suggestion mode on this page.
 *
 * @param {Number} id course module id
 * @param {Boolean} suggest the user may suggest (else markers only: a reviewer)
 * @param {String} form URL of the general suggestion form ('' = none)
 */
export const init = async(id, suggest, form) => {
    cmid = id;
    canSuggest = Boolean(suggest);
    formUrl = form || '';
    root = findRoot();
    const toggles = document.querySelectorAll('[data-cc-suggest-toggle]');
    if (!root || !toggles.length) {
        return;
    }
    const pend = new Pending('local_coursecode/suggest:init');
    const vals = await getStrings(KEYS.map(key => ({key, component: 'local_coursecode'})));
    S = Object.fromEntries(KEYS.map((k, i) => [k, vals[i]]));
    floatBtn = el('button', {type: 'button', 'class': 'cc-float btn btn-primary btn-sm', 'data-cc-ui': 1, 'data-cc-float': 1,
        'aria-keyshortcuts': 'Alt+Shift+S', hidden: true}, S.change_suggest);
    floatBtn.addEventListener('mousedown', e => e.preventDefault());
    floatBtn.addEventListener('click', openFromSelection);
    document.body.append(floatBtn);
    toggles.forEach(t => t.addEventListener('click', () => setMode(!on)));
    let frame = 0;
    const later = () => {
        if (!frame) {
            frame = window.requestAnimationFrame(() => {
                frame = 0;
                onSelection();
            });
        }
    };
    document.addEventListener('selectionchange', later);
    document.addEventListener('scroll', () => pending && placeFloat(), true);
    window.addEventListener('resize', () => pending && placeFloat());
    document.addEventListener('keydown', onKey);
    root.addEventListener('click', onClick, true);
    root.addEventListener('mouseover', onHover);
    let remembered = false;
    try {
        remembered = window.sessionStorage.getItem(STORE) === '1';
    } catch (ex) {
        remembered = false;
    }
    if (remembered) {
        setMode(true, false);
    }
    pend.resolve();
};
