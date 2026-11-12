// Temporary QA helper (delete before deploy together with public/_design).
// Usage on a signed-in page: (await (await import('/_design/rtl.js?v=2')).check())
// Measures every control left-to-right, flips the page to right-to-left, measures again,
// and reports what did not mirror, what runs off the screen, physical text alignment, and keyboard problems.

const wait = (ms) => new Promise((r) => setTimeout(r, ms));
const INTERACTIVE = 'a[href],button,input:not([type=hidden]),select,textarea,summary,[tabindex]:not([tabindex="-1"])';

function visible(el, win) {
    const r = el.getBoundingClientRect();
    if (r.width < 2 || r.height < 2) return false;
    const s = win.getComputedStyle(el);
    return s.visibility !== 'hidden' && s.display !== 'none' && parseFloat(s.opacity) > 0.05;
}

function label(el) {
    const t = (el.getAttribute('aria-label') || el.innerText || el.getAttribute('name') || el.getAttribute('placeholder') || el.id || '').trim().replace(/\s+/g, ' ');
    return el.tagName.toLowerCase() + (t ? ' "' + t.slice(0, 28) + '"' : '');
}

function inScroller(el, win) {
    for (let p = el.parentElement; p; p = p.parentElement) {
        const s = win.getComputedStyle(p);
        if (/(auto|scroll|hidden)/.test(s.overflowX) && p.scrollWidth > p.clientWidth + 1) return true;
    }
    return false;
}

function measure(doc, win) {
    const out = [];
    doc.querySelectorAll(INTERACTIVE).forEach((el, i) => {
        if (!visible(el, win)) return;
        const r = el.getBoundingClientRect();
        out.push({ i, el, cx: r.left + r.width / 2, left: r.left, right: r.right });
    });
    return out;
}

export async function check() {
    const win = window;
    const doc = document;
    const res = { url: location.pathname + location.search, title: doc.title.replace(' · Routewise', ''), status: 'ok', problems: [] };
    if (!doc.querySelector('main')) { res.status = 'no-main'; return res; }
    const startDir = doc.documentElement.dir;

    doc.documentElement.dir = 'ltr';
    await wait(250);
    const ltr = measure(doc, win);
    const W = doc.documentElement.clientWidth;
    doc.documentElement.dir = 'rtl';
    await wait(350);
    const rtl = new Map(measure(doc, win).map((m) => [m.i, m]));

    // 1. page wider than the screen in RTL
    if (doc.documentElement.scrollWidth > W + 1) res.problems.push(`page is ${doc.documentElement.scrollWidth - W}px wider than the screen in RTL`);

    // 2. controls that did not mirror (they stayed where they were, away from the middle)
    const stuck = [];
    for (const m of ltr) {
        const n = rtl.get(m.i);
        if (!n || Math.abs(m.cx - W / 2) < 90) continue;
        if (Math.abs(W - m.cx - n.cx) > 40 && Math.abs(m.cx - n.cx) < 25) stuck.push(label(m.el));
    }
    if (stuck.length) res.problems.push(`${stuck.length} control(s) did not mirror: ${stuck.slice(0, 4).join('; ')}`);

    // 3. things cut off at the screen edge in RTL
    const clipped = [];
    for (const n of rtl.values()) if ((n.left < -1 || n.right > W + 1) && !inScroller(n.el, win)) clipped.push(label(n.el));
    if (clipped.length) res.problems.push(`${clipped.length} control(s) cut off at the edge: ${clipped.slice(0, 4).join('; ')}`);

    // 4. physical text alignment
    const aligned = [];
    doc.querySelectorAll('main *').forEach((el) => {
        if (!el.childNodes.length || !visible(el, win)) return;
        const a = win.getComputedStyle(el).textAlign;
        if ((a === 'left' || a === 'right') && [...el.childNodes].some((c) => c.nodeType === 3 && c.textContent.trim())) aligned.push(label(el) + '=' + a);
    });
    if (aligned.length) res.problems.push(`${aligned.length} text block(s) with fixed left/right alignment: ${aligned.slice(0, 3).join('; ')}`);

    // 5. keyboard: positive tabindex, click handlers on things a keyboard cannot reach, controls with no visible focus style
    const pos = doc.querySelectorAll('[tabindex]:not([tabindex="0"]):not([tabindex="-1"])').length;
    if (pos) res.problems.push(`${pos} element(s) with a positive tabindex`);
    const reach = [];
    doc.querySelectorAll('main div,main li,main span,main td,main tr').forEach((el) => {
        if (!visible(el, win) || win.getComputedStyle(el).cursor !== 'pointer') return;
        if (el.closest('a,button,label,summary,[role=button],[tabindex],select')) return;
        reach.push(label(el));
    });
    if (reach.length) res.problems.push(`${reach.length} pointer-only element(s): ${reach.slice(0, 3).join('; ')}`);
    const noRing = [];
    for (const m of ltr.slice(0, 60)) {
        const el = m.el;
        if (!el.isConnected) continue;
        el.focus({ focusVisible: true });
        const s = win.getComputedStyle(el);
        const ring = (s.outlineStyle !== 'none' && parseFloat(s.outlineWidth) > 0) || (s.boxShadow && s.boxShadow !== 'none') || el.matches(':focus-visible') === false;
        const wrapper = el.closest('[class*="focus-within"]');
        if (!ring && !wrapper && el.tagName !== 'INPUT' && el.tagName !== 'TEXTAREA' && el.tagName !== 'SELECT') noRing.push(label(el));
        el.blur();
    }
    if (noRing.length) res.problems.push(`${noRing.length} control(s) with no focus ring: ${noRing.slice(0, 3).join('; ')}`);

    // 6. landmarks
    if (!doc.querySelector('a[href="#main"],a[href="#content"]')) res.problems.push('no skip-to-content link');
    doc.documentElement.dir = startDir;
    return res;
}
