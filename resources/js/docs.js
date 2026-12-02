// The API documentation pages: theme, menu, copy buttons, language tabs, "on this page" and search. No framework.
const $ = (selector, root = document) => root.querySelector(selector);
const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];

function remember(key, value) {
    try { localStorage.setItem(key, value); } catch (e) { /* private window: the choice lasts for this page only */ }
}

function recall(key) {
    try { return localStorage.getItem(key); } catch (e) { return null; }
}

async function copy(text, button) {
    const label = button.textContent;
    try {
        await navigator.clipboard.writeText(text);
        button.textContent = 'Copied';
    } catch (e) {
        button.textContent = 'Could not copy';
    }
    setTimeout(() => { button.textContent = label; }, 1600);
}

$('[data-theme-toggle]')?.addEventListener('click', () => {
    const root = document.documentElement;
    const dark = root.dataset.theme ? root.dataset.theme === 'dark' : matchMedia('(prefers-color-scheme: dark)').matches;
    root.dataset.theme = dark ? 'light' : 'dark';
    remember('hz-theme', root.dataset.theme);
});

const menu = $('[data-menu]');
menu?.addEventListener('click', () => {
    const open = $('#d-side').classList.toggle('open');
    menu.setAttribute('aria-expanded', String(open));
});

$('[data-copy-page]')?.addEventListener('click', (event) => copy($('[data-page-source]').value, event.currentTarget));

// A copy button on every block of code; with language tabs it copies the one on screen.
$$('.d-code, .d-prose > pre').forEach((block) => {
    let box = block;
    if (block.tagName === 'PRE') {
        box = document.createElement('div');
        box.className = 'd-code';
        block.replaceWith(box);
        box.append(block);
    }
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'd-copy';
    button.textContent = 'Copy';
    button.addEventListener('click', () => copy($$('pre', box).find((pre) => !pre.hidden).textContent.trimEnd(), button));
    box.append(button);
});

// Choosing a language chooses it for every example, and it is remembered.
function showLanguage(language) {
    $$('[data-tabs]').forEach((box) => {
        if (!$(`[data-panel="${language}"]`, box)) return;
        $$('[data-lang]', box).forEach((tab) => tab.setAttribute('aria-selected', String(tab.dataset.lang === language)));
        $$('[data-panel]', box).forEach((panel) => { panel.hidden = panel.dataset.panel !== language; });
    });
}
$$('[data-lang]').forEach((tab) => tab.addEventListener('click', () => {
    const before = tab.getBoundingClientRect().top;
    showLanguage(tab.dataset.lang);
    window.scrollBy(0, tab.getBoundingClientRect().top - before);
    remember('hz-docs-lang', tab.dataset.lang);
}));
const chosen = recall('hz-docs-lang');
if (chosen && /^[A-Za-z]+$/.test(chosen)) showLanguage(chosen);

// "On this page": mark the section being read.
const links = $$('.d-toc a');
const targets = links.map((link) => document.getElementById(decodeURIComponent(link.hash.slice(1))));
function mark() {
    let current = 0;
    targets.forEach((target, i) => { if (target && target.getBoundingClientRect().top < 160) current = i; });
    links.forEach((link, i) => link.classList.toggle('on', i === current));
}
if (links.length) {
    addEventListener('scroll', mark, { passive: true });
    mark();
}

// Search, opened with the button or Ctrl K.
const dialog = $('[data-search-dialog]');
const input = $('[data-search-input]');
const results = $('[data-search-results]');
let index = null;
let at = 0;

function highlight() {
    $$('a', results).forEach((link, i) => link.classList.toggle('on', i === at));
    $$('a', results)[at]?.scrollIntoView({ block: 'nearest' });
}

function search() {
    const words = input.value.toLowerCase().split(/\s+/).filter(Boolean);
    const found = (index || []).filter((item) => {
        const hay = `${item.title} ${item.where} ${item.text}`.toLowerCase();
        return words.every((word) => hay.includes(word));
    });
    found.sort((a, b) => Number(words.every((w) => b.title.toLowerCase().includes(w))) - Number(words.every((w) => a.title.toLowerCase().includes(w))));
    results.replaceChildren(...found.slice(0, 30).map((item) => {
        const li = document.createElement('li');
        const link = document.createElement('a');
        link.href = item.url;
        link.textContent = item.title;
        const small = document.createElement('small');
        small.textContent = item.text ? `${item.where} · ${item.text}` : item.where;
        link.append(small);
        link.addEventListener('click', () => dialog.close());
        li.append(link);
        return li;
    }));
    $('[data-search-empty]').hidden = found.length > 0 || index === null;
    at = 0;
    highlight();
}

async function openSearch() {
    if (!dialog.open) dialog.showModal();
    input.focus();
    input.select();
    if (index === null) {
        try {
            const response = await fetch(document.body.dataset.search, { headers: { Accept: 'application/json' } });
            if (response.ok) index = await response.json();
        } catch (e) { /* offline: the box stays empty and tries again next time */ }
    }
    search();
}

$('[data-search-open]')?.addEventListener('click', openSearch);
input?.addEventListener('input', search);
input?.addEventListener('keydown', (event) => {
    const count = $$('a', results).length;
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        if (count) at = (at + (event.key === 'ArrowDown' ? 1 : count - 1)) % count;
        highlight();
    } else if (event.key === 'Enter') {
        event.preventDefault();
        $$('a', results)[at]?.click();
    }
});
dialog?.addEventListener('click', (event) => { if (event.target === dialog) dialog.close(); });
addEventListener('keydown', (event) => {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        openSearch();
    }
});
