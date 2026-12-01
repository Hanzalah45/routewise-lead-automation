// Home page motion. Everything on the page is readable without this file: the server renders each demo in its finished state, and this
// script only replays it. Text only (no HTML strings), no inline scripts. Reduced motion shows the finished state and nothing moves.

const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));
document.documentElement.classList.add('js');

// 1. Reveal sections as they scroll into view
const revealables = $$('.pv-reveal, .pv-assign, .pv-clock');
if ('IntersectionObserver' in window && !reduce) {
    const io = new IntersectionObserver((entries) => entries.forEach((e) => {
        // Also reveal anything already scrolled past (a jump to an anchor, a restored scroll position), so nothing stays blank.
        if (e.isIntersecting || e.boundingClientRect.top < 0) { e.target.classList.add('in'); io.unobserve(e.target); }
    }), { threshold: 0.18, rootMargin: '0px 0px -8% 0px' });
    revealables.forEach((el) => io.observe(el));
} else {
    revealables.forEach((el) => el.classList.add('in'));
}

// 2. The hero demo: an enquiry arrives, is scored, gets an owner, the clock runs, and the owner replies in time
const demo = document.querySelector('[data-demo]');
if (demo) {
    const C = 2 * Math.PI * 52;
    const arc = demo.querySelector('[data-arc]');
    const time = demo.querySelector('[data-time]');
    const state = demo.querySelector('[data-state]');
    const fmt = (s) => String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(Math.max(0, Math.floor(s % 60))).padStart(2, '0');
    const setRing = (left, colour) => {
        arc.setAttribute('stroke-dasharray', String(C));
        arc.setAttribute('stroke-dashoffset', String(C * (1 - Math.max(0, Math.min(1, left / 300)))));
        if (colour) arc.style.stroke = colour;
    };
    const step = (n) => { demo.dataset.step = String(n); };
    const timers = [];
    const after = (ms, fn) => timers.push(setTimeout(fn, ms));
    let raf = 0;

    const countDown = (ms, stopAt, done) => {
        const t0 = performance.now();
        const tick = (now) => {
            const f = Math.min(1, (now - t0) / ms);
            const left = 300 - (300 - stopAt) * f;
            time.firstChild.textContent = fmt(left);
            setRing(left, '#1f6b50');
            if (f < 1) raf = requestAnimationFrame(tick); else done();
        };
        raf = requestAnimationFrame(tick);
    };

    const finished = () => {
        step(5);
        time.firstChild.textContent = '02:48';
        state.textContent = 'Answered on time';
        setRing(168, '#1f6b50');
    };

    const play = () => {
        cancelAnimationFrame(raf);
        timers.splice(0).forEach(clearTimeout);
        step(0);
        time.firstChild.textContent = '05:00';
        state.textContent = 'Waiting for a reply';
        setRing(300, '#1f6b50');
        after(500, () => step(1));
        after(1500, () => step(2));
        after(2600, () => {
            step(3);
            state.textContent = 'Clock running';
            countDown(3200, 168, () => {
                step(5);
                state.textContent = 'Answered on time';
                after(5200, play);
            });
        });
    };

    if (reduce) finished(); else play();
}

// 3. The trades switcher
$$('[data-trades]').forEach((box) => {
    const tabs = $$('[role=tab]', box);
    const panels = $$('[role=tabpanel]', box);
    const select = (tab, focus = false) => {
        tabs.forEach((t) => { t.setAttribute('aria-selected', String(t === tab)); t.tabIndex = t === tab ? 0 : -1; });
        panels.forEach((p) => { p.hidden = p.id !== tab.getAttribute('aria-controls'); });
        if (focus) tab.focus();
    };
    box.classList.add('is-live');
    tabs.forEach((tab, i) => {
        tab.addEventListener('click', () => select(tab));
        tab.addEventListener('keydown', (e) => {
            const move = { ArrowDown: 1, ArrowRight: 1, ArrowUp: -1, ArrowLeft: -1 }[e.key];
            if (move) { e.preventDefault(); select(tabs[(i + move + tabs.length) % tabs.length], true); }
        });
    });
    select(tabs[0]);
});

// The journey videos: tabs pick a job, the big play button starts it, chapters jump to their scene and show how far they have played,
// and at the end the next video is one click away. #video-<job> in the address opens that job.
$$('[data-cv]').forEach((box) => {
    const tabs = $$('[data-cv-tab]', box);
    const panels = $$('[data-cv-panel]', box);
    const mmss = (n) => Math.floor(n / 60) + ':' + String(Math.floor(n % 60)).padStart(2, '0');
    const show = (id, focus = false) => {
        tabs.forEach((t) => { const on = t.dataset.cvTab === id; t.setAttribute('aria-selected', on ? 'true' : 'false'); t.tabIndex = on ? 0 : -1; if (on && focus) t.focus(); });
        panels.forEach((pn) => { const on = pn.dataset.cvPanel === id; pn.classList.toggle('is-current', on); if (!on) pn.querySelector('video')?.pause(); });
    };
    tabs.forEach((t, i) => {
        t.addEventListener('click', () => show(t.dataset.cvTab));
        t.addEventListener('keydown', (e) => {
            const to = e.key === 'ArrowRight' ? i + 1 : e.key === 'ArrowLeft' ? i - 1 : e.key === 'Home' ? 0 : e.key === 'End' ? tabs.length - 1 : null;
            if (to === null) return;
            e.preventDefault();
            show(tabs[(to + tabs.length) % tabs.length].dataset.cvTab, true);
        });
    });
    panels.forEach((panel) => {
        const video = panel.querySelector('video');
        const play = panel.querySelector('[data-cv-play]');
        const end = panel.querySelector('.cv-end');
        const buttons = $$('[data-cv-seek]', panel);
        if (!video) return;
        const starts = buttons.map((b) => Number(b.dataset.cvSeek));
        const go = (to) => {
            const run = () => { if (to != null) video.currentTime = to; video.play().catch(() => {}); };
            if (video.readyState > 0 || to == null) run(); else { video.addEventListener('loadedmetadata', run, { once: true }); video.load(); }
        };
        play?.addEventListener('click', () => go(null));
        buttons.forEach((b, i) => b.addEventListener('click', () => { panel.classList.add('is-playing'); if (end) end.hidden = true; go(starts[i]); }));
        video.addEventListener('play', () => { panel.classList.add('is-playing'); if (end) end.hidden = true; });
        video.addEventListener('ended', () => { if (end) end.hidden = false; });
        end?.querySelector('[data-cv-again]')?.addEventListener('click', () => { end.hidden = true; go(0); });
        end?.querySelector('[data-cv-next]')?.addEventListener('click', (e) => {
            const id = e.currentTarget.dataset.cvNext;
            show(id);
            const nx = box.querySelector('[data-cv-panel="' + id + '"] [data-cv-play]');
            nx?.click();
        });
        const light = () => {
            const t = video.currentTime;
            let active = -1;
            starts.forEach((s, i) => { if (t >= s - 0.2) active = i; });
            buttons.forEach((b, i) => {
                const stop = i + 1 < starts.length ? starts[i + 1] : (video.duration || starts[i] + 1);
                b.classList.toggle('is-active', i === active);
                b.style.setProperty('--p', i === active ? String(Math.max(0, Math.min(1, (t - starts[i]) / Math.max(1, stop - starts[i])))) : (i < active ? '1' : '0'));
                if (i === active) b.setAttribute('aria-current', 'true'); else b.removeAttribute('aria-current');
            });
        };
        video.addEventListener('timeupdate', light);
        video.addEventListener('seeked', light);
        void mmss;
    });
    const fromHash = (location.hash.match(/^#video-([a-z]+)$/) || [])[1];
    if (fromHash && tabs.some((t) => t.dataset.cvTab === fromHash)) { show(fromHash); box.scrollIntoView(); }
    else show(tabs[0]?.dataset.cvTab);
});

// The portal tour: each job jumps the video to its chapter, and the current chapter lights up while it plays
$$('[data-tour]').forEach((box) => {
    const video = box.querySelector('video');
    const buttons = $$('[data-seek]', box);
    if (!video || !buttons.length) { buttons.forEach((b) => { b.disabled = true; }); return; }
    // chapter start (seconds) and the job it lights; job 4 ("Talk and book") shares the lead-record scene with job 3
    const chapters = [{ t: 4, job: 0 }, { t: 12, job: 1 }, { t: 27, job: 2 }, { t: 43, job: 3 }, { t: 50, job: 4 }, { t: 89, job: 5 }];
    const light = () => {
        const t = video.currentTime;
        let active = -1;
        chapters.forEach((c) => { if (t >= c.t - 0.2) active = c.job; });
        buttons.forEach((b, i) => b.classList.toggle('is-active', i === active));
    };
    const seek = (to) => {
        const go = () => { video.currentTime = to; video.play().catch(() => {}); };
        if (video.readyState > 0) go(); else { video.addEventListener('loadedmetadata', go, { once: true }); video.load(); }
    };
    buttons.forEach((b) => b.addEventListener('click', () => seek(Number(b.dataset.seek))));
    video.addEventListener('timeupdate', light);
});

// 4. Small details: header shadow once scrolled, numbers that count up, windows that tilt a little, the walkthrough video
const header = document.querySelector('.site-header');
if (header) {
    const mark = () => header.classList.toggle('is-scrolled', window.scrollY > 8);
    mark();
    window.addEventListener('scroll', mark, { passive: true });
}

const counters = $$('[data-count]');
if (counters.length && !reduce && 'IntersectionObserver' in window) {
    const co = new IntersectionObserver((entries) => entries.forEach((e) => {
        if (!e.isIntersecting) return;
        const el = e.target;
        const end = Number(el.dataset.count);
        const t0 = performance.now();
        const run = (now) => {
            const f = Math.min(1, (now - t0) / 1300);
            el.textContent = String(Math.round(end * (1 - Math.pow(1 - f, 3))));
            if (f < 1) requestAnimationFrame(run);
        };
        requestAnimationFrame(run);
        co.unobserve(el);
    }), { threshold: 0.6 });
    counters.forEach((el) => { el.textContent = '0'; co.observe(el); });
}

if (!reduce && window.matchMedia('(hover: hover)').matches) {
    $$('.pv-stage, .pv-bigwin').forEach((stage) => {
        const win = stage.querySelector('.pv-win');
        if (!win) return;
        stage.addEventListener('pointermove', (e) => {
            const r = stage.getBoundingClientRect();
            const x = (e.clientX - r.left) / r.width - 0.5;
            const y = (e.clientY - r.top) / r.height - 0.5;
            win.style.setProperty('--ry', (x * 5).toFixed(2) + 'deg');
            win.style.setProperty('--rx', (-y * 4).toFixed(2) + 'deg');
        });
        stage.addEventListener('pointerleave', () => { win.style.setProperty('--rx', '0deg'); win.style.setProperty('--ry', '0deg'); });
    });
}

const dialog = document.querySelector('dialog[data-video]');
if (dialog && typeof dialog.showModal === 'function') {
    const video = dialog.querySelector('video');
    $$('[data-video-open]').forEach((b) => b.addEventListener('click', () => { dialog.showModal(); video.play().catch(() => {}); }));
    dialog.addEventListener('close', () => video.pause());
    dialog.addEventListener('click', (e) => { if (e.target === dialog) dialog.close(); });
}
