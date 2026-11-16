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

// 2. The hero demo: an enquiry arrives, is scored, gets an owner, the clock runs, it is missed, moves on, and is answered
const demo = document.querySelector('[data-demo]');
if (demo) {
    const C = 2 * Math.PI * 52;
    const arc = demo.querySelector('[data-arc]');
    const time = demo.querySelector('[data-time]');
    const state = demo.querySelector('[data-state]');
    const owner = demo.querySelector('[data-owner]');
    const av = demo.querySelector('[data-av]');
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

    const countDown = (ms, done) => {
        const t0 = performance.now();
        const tick = (now) => {
            const f = Math.min(1, (now - t0) / ms);
            const left = 300 * (1 - f);
            time.firstChild.textContent = fmt(left);
            setRing(left, f > 0.6 ? '#b0481f' : '#1f6b50');
            if (f < 1) raf = requestAnimationFrame(tick); else done();
        };
        raf = requestAnimationFrame(tick);
    };

    const finished = () => {
        step(5);
        owner.textContent = 'Imran, practice manager';
        av.textContent = 'I'; av.classList.add('b');
        time.firstChild.textContent = '00:07';
        state.textContent = 'Replied and booked';
        setRing(300, '#1f6b50');
    };

    const play = () => {
        cancelAnimationFrame(raf);
        timers.splice(0).forEach(clearTimeout);
        step(0);
        owner.textContent = 'Nadia, reception';
        av.textContent = 'N'; av.classList.remove('b');
        time.firstChild.textContent = '05:00';
        state.textContent = 'Waiting for a reply';
        setRing(300, '#1f6b50');
        after(500, () => step(1));
        after(1500, () => step(2));
        after(2600, () => {
            step(3);
            state.textContent = 'Clock running';
            countDown(3400, () => {
                step(4);
                time.firstChild.textContent = '00:00';
                state.textContent = 'Missed: moved to Imran';
                owner.textContent = 'Imran, practice manager';
                av.textContent = 'I'; av.classList.add('b');
                after(2200, () => {
                    finished();
                    after(4800, play);
                });
            });
        });
    };

    if (reduce) finished(); else play();
}

// 3. The inbox that ages: the unanswered times keep counting
const ages = $$('[data-age]');
if (ages.length && !reduce) {
    const start = ages.map((el) => Number(el.dataset.age));
    const t0 = Date.now();
    const draw = () => {
        const dt = Math.floor((Date.now() - t0) / 1000);
        ages.forEach((el, i) => {
            const s = start[i] + dt;
            el.textContent = Math.floor(s / 3600) + ':' + String(Math.floor((s % 3600) / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0');
        });
    };
    draw();
    setInterval(draw, 1000);
}

// 4. The trades switcher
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
