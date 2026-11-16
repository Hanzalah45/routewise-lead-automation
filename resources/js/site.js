// Marketing site behaviour. Every page still works without this file; it only adds the menu, dropdown, tabs and form feedback.

const $$ = (selector, root = document) => Array.from(root.querySelectorAll(selector));

// Mobile menu
const toggle = document.querySelector('[data-nav-toggle]');
const nav = document.getElementById('site-nav');
if (toggle && nav) {
    toggle.addEventListener('click', () => {
        const open = nav.classList.toggle('is-open');
        toggle.setAttribute('aria-expanded', String(open));
    });
}

// Product dropdown: a button that discloses a list of links
const dropdowns = $$('[data-dropdown]');
const closeDropdowns = (except = null) => dropdowns.forEach((btn) => {
    if (btn === except) return;
    btn.setAttribute('aria-expanded', 'false');
    document.getElementById(btn.getAttribute('aria-controls'))?.classList.remove('is-open');
});
dropdowns.forEach((btn) => btn.addEventListener('click', (e) => {
    e.stopPropagation();
    const open = btn.getAttribute('aria-expanded') !== 'true';
    closeDropdowns(btn);
    btn.setAttribute('aria-expanded', String(open));
    document.getElementById(btn.getAttribute('aria-controls'))?.classList.toggle('is-open', open);
}));
document.addEventListener('click', () => closeDropdowns());
// Keyboard: tabbing out of the open menu closes it, so it never hangs over the page while focus is elsewhere.
dropdowns.forEach((btn) => btn.closest('li')?.addEventListener('focusout', (e) => {
    if (e.relatedTarget && !btn.closest('li').contains(e.relatedTarget)) closeDropdowns();
}));
document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    const openBtn = dropdowns.find((b) => b.getAttribute('aria-expanded') === 'true');
    closeDropdowns();
    if (openBtn) openBtn.focus();
    else if (nav?.classList.contains('is-open')) {
        nav.classList.remove('is-open');
        toggle?.setAttribute('aria-expanded', 'false');
        toggle?.focus();
    }
});

// Tabs (home page "How it works"). Without this script every panel is simply shown, one after the other.
$$('[data-tabs]').forEach((box) => {
    const tabs = $$('[role=tab]', box);
    const panels = $$('[role=tabpanel]', box);
    const select = (tab, focus = false) => {
        tabs.forEach((t) => {
            const on = t === tab;
            t.setAttribute('aria-selected', String(on));
            t.tabIndex = on ? 0 : -1;
        });
        panels.forEach((p) => { p.hidden = p.id !== tab.getAttribute('aria-controls'); });
        if (focus) tab.focus();
    };
    box.classList.add('is-tabs');
    tabs.forEach((tab, i) => {
        tab.addEventListener('click', () => select(tab));
        tab.addEventListener('keydown', (e) => {
            const move = { ArrowRight: 1, ArrowLeft: -1 }[e.key];
            if (move) { e.preventDefault(); select(tabs[(i + move + tabs.length) % tabs.length], true); }
            if (e.key === 'Home') { e.preventDefault(); select(tabs[0], true); }
            if (e.key === 'End') { e.preventDefault(); select(tabs[tabs.length - 1], true); }
        });
    });
    select(tabs[0]);
});

// Forms: show that something is happening, and stop double submits
$$('form[data-loading]').forEach((form) => form.addEventListener('submit', () => {
    const button = form.querySelector('button[type=submit]');
    if (!button || button.disabled) return;
    button.classList.add('is-loading');
    button.setAttribute('aria-busy', 'true');
    const label = button.querySelector('.label-text');
    if (label && button.dataset.loadingText) label.textContent = button.dataset.loadingText;
    // Disable after the browser has collected the form values.
    setTimeout(() => { button.disabled = true; }, 0);
}));

// Errors: move focus to the summary so keyboard and screen-reader users land on them
document.querySelector('[data-error-summary]')?.focus();
