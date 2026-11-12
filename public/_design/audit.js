// Temporary QA helper (delete before deploy together with public/_design). Run on any page: (await import('/_design/audit.js')).run()
const vis = (el) => { const r = el.getBoundingClientRect(); const s = getComputedStyle(el); return r.width > 0 && r.height > 0 && s.visibility !== 'hidden' && s.display !== 'none' && s.opacity !== '0'; };

const parse = (c) => { const m = c.match(/rgba?\(([^)]+)\)/); if (!m) return null; const p = m[1].split(/[ ,\/]+/).filter(Boolean).map(Number); return { r: p[0], g: p[1], b: p[2], a: p[3] === undefined ? 1 : p[3] }; };
const lum = ({ r, g, b }) => { const f = (v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); }; return 0.2126 * f(r) + 0.7152 * f(g) + 0.0722 * f(b); };
const blend = (top, bot) => ({ r: top.r * top.a + bot.r * (1 - top.a), g: top.g * top.a + bot.g * (1 - top.a), b: top.b * top.a + bot.b * (1 - top.a), a: 1 });

function bgOf(el) {
    // Walk up, blending translucent backgrounds, until an opaque one. Returns null when a gradient or image is in the way (unknown).
    const layers = [];
    for (let e = el; e; e = e.parentElement) {
        const s = getComputedStyle(e);
        const c = parse(s.backgroundColor);   // a soft page gradient is ignored: its colours stay close to the plain background
        if (c && c.a > 0) { layers.push(c); if (c.a >= 1) break; }
    }
    let base = { r: 255, g: 255, b: 255, a: 1 };
    const root = parse(getComputedStyle(document.body).backgroundColor);
    if (root && root.a >= 1) base = root;
    for (let i = layers.length - 1; i >= 0; i--) base = blend(layers[i], base);
    return base;
}

function accName(el) {
    const t = el.tagName;
    if (el.getAttribute('aria-label')) return el.getAttribute('aria-label');
    const lb = el.getAttribute('aria-labelledby');
    if (lb) { const n = lb.split(' ').map((id) => document.getElementById(id)?.innerText || '').join(' ').trim(); if (n) return n; }
    if (el.labels && el.labels.length) return [...el.labels].map((l) => l.innerText).join(' ').trim() || 'label';
    if (t === 'INPUT' && ['submit', 'button', 'reset'].includes(el.type)) return el.value;
    if (el.getAttribute('title')) return el.getAttribute('title');
    const txt = (el.innerText || el.textContent || '').trim();
    if (txt) return txt;
    const img = el.querySelector('img[alt]'); if (img && img.alt) return img.alt;
    return '';
}

export async function run() {
    await new Promise((r) => setTimeout(r, 700));
    const out = { url: location.pathname, w: innerWidth, title: document.title.slice(0, 40), issues: [] };
    const add = (kind, detail) => out.issues.push(kind + ': ' + detail);

    // 1. horizontal overflow
    if (document.documentElement.scrollWidth > innerWidth + 1) {
        const wide = [...document.querySelectorAll('body *')].filter((e) => vis(e) && e.getBoundingClientRect().right > innerWidth + 1 && !e.closest('.overflow-x-auto, [class*=overflow-x]')).slice(0, 3);
        add('OVERFLOW', `page ${document.documentElement.scrollWidth}px wide in ${innerWidth}px; ` + wide.map((e) => e.tagName.toLowerCase() + '.' + String(e.className).slice(0, 40)).join(' | '));
    }

    // 2. headings
    const h1 = [...document.querySelectorAll('h1')].filter(vis);
    if (h1.length !== 1) add('H1', `${h1.length} visible h1`);

    // 3. controls with no name
    const ctrls = [...document.querySelectorAll('a[href], button, input:not([type=hidden]), select, textarea, [role=button], [role=tab]')].filter(vis);
    const unnamed = ctrls.filter((e) => !accName(e) && !(e.tagName === 'INPUT' && e.type === 'checkbox' && e.closest('label')));
    if (unnamed.length) add('NO_NAME', `${unnamed.length} controls: ` + unnamed.slice(0, 4).map((e) => e.tagName.toLowerCase() + (e.name ? '[' + e.name + ']' : '') + '.' + String(e.className).slice(0, 30)).join(' | '));

    // 4. images
    const noAlt = [...document.querySelectorAll('img')].filter((i) => vis(i) && !i.hasAttribute('alt'));
    if (noAlt.length) add('IMG_ALT', `${noAlt.length} images without alt`);

    // 5. duplicate ids
    const seen = {}; const dup = [];
    document.querySelectorAll('[id]').forEach((e) => { if (seen[e.id]) dup.push(e.id); seen[e.id] = 1; });
    if (dup.length) add('DUP_ID', [...new Set(dup)].slice(0, 5).join(', '));

    // 6. tap targets (phones only): interactive things under 36px in their smaller side, ignoring links inside running text
    if (innerWidth <= 480) {
        const small = ctrls.filter((e) => {
            const r = e.getBoundingClientRect();
            if (e.tagName === 'A' && e.closest('p, li, dd, span.block') && getComputedStyle(e).display === 'inline') return false;
            if (e.tagName === 'INPUT' && (e.type === 'checkbox' || e.type === 'radio')) { const l = e.closest('label'); if (l) { const lr = l.getBoundingClientRect(); return Math.min(lr.width, lr.height) < 36; } }
            return Math.min(r.width, r.height) < 36;
        });
        if (small.length) add('TAP_SMALL', `${small.length}: ` + small.slice(0, 4).map((e) => { const r = e.getBoundingClientRect(); return (accName(e) || e.name || e.tagName).slice(0, 18) + ' ' + Math.round(r.width) + 'x' + Math.round(r.height); }).join(' | '));
    }

    // 7. text size and contrast
    const bad = []; let tiny = 0; let unknown = 0; let checked = 0;
    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    const seenEl = new Set();
    while (walker.nextNode() && checked < 1500) {
        const n = walker.currentNode; const t = n.nodeValue.trim(); if (t.length < 2) continue;
        const el = n.parentElement; if (!el || seenEl.has(el) || !vis(el) || el.closest('script, style, noscript, [aria-hidden=true], .sr-only')) continue;
        seenEl.add(el); checked++;
        const s = getComputedStyle(el); const size = parseFloat(s.fontSize);
        if (size < 11) tiny++;
        const fg = parse(s.color); const bg = bgOf(el); if (!fg) continue; if (!bg) { unknown++; continue; }
        const f = fg.a < 1 ? blend(fg, bg) : fg;
        const L1 = lum(f), L2 = lum(bg); const ratio = (Math.max(L1, L2) + 0.05) / (Math.min(L1, L2) + 0.05);
        const large = size >= 24 || (size >= 18.66 && parseInt(s.fontWeight, 10) >= 700);
        if (ratio < (large ? 3 : 4.5) && getComputedStyle(el).opacity !== '0.6' && !el.closest('[disabled], fieldset:disabled, .opacity-60, .opacity-50')) bad.push(ratio.toFixed(2) + ' "' + t.slice(0, 26) + '"');
    }
    if (bad.length) add('CONTRAST', `${bad.length} under the limit, e.g. ` + bad.slice(0, 4).join(' | '));
    if (tiny) add('TINY_TEXT', `${tiny} elements under 11px`);
    out.checked = checked; out.unknownBg = unknown;
    return JSON.stringify(out);
}
