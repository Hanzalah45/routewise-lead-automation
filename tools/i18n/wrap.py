"""Wraps whole-text strings of Blade views in __() and collects them for translation.

Only text that is a complete element on its own (a button, a label, a heading, a list item with no markup inside) and the placeholder, aria-label,
title and alt attributes are wrapped. Text mixed with markup, Blade echoes or PHP strings is left alone, so a sentence is never cut into pieces that
cannot be translated well. Run with 'apply' to rewrite the files; without it, it only reports.
"""
import glob, html, json, re, sys
from audit import regions   # code regions of a view: @php blocks, directive arguments, bound and Alpine attributes

APPLY = len(sys.argv) > 1 and sys.argv[1] == 'apply'
RUNS = '--runs' in sys.argv
SKIP = [a.split('=',1)[1] for a in sys.argv if a.startswith('--skip=')]   # parts of a path to leave out, e.g. --skip=site/pages/terms
sys.argv = [a for a in sys.argv if a != '--runs' and not a.startswith('--skip=')]
BS = chr(92)

# Which views to process: pass them after "apply" (or after "dry"), relative to resources/views, without .blade.php. "dir/**" means the whole folder.
#   python tools/i18n/wrap.py dry   site/pages/platform "settings/**"
#   python tools/i18n/wrap.py apply site/pages/platform "settings/**"
# Phase 1 (1 Dec 2026) was: layouts/shell layouts/guest layouts/site auth/** errors/** components/** today leads-list lead-focus leads/partials/**
#   pipeline-focus inbox-focus partials/** onboarding/** site/home site/pricing site/partials/** dashboard
TIER = [a for a in sys.argv[2:]]

EL = re.compile(r'<(?P<tag>[a-zA-Z][a-zA-Z0-9]*)(?P<attrs>[^<>]*)>(?P<text>[^<>{}@]*[A-Za-zÀ-ɏ][^<>{}@]*)</(?P=tag)>', re.S)
ATTR_TAG = re.compile(r'<(?P<tag>[a-zA-Z][a-zA-Z0-9.:-]*)(?P<body>[^<>]*)>', re.S)
HTML_ATTR = re.compile(r'(?P<name>(?<![:\w@-])(?:placeholder|aria-label|title|alt)=)"(?P<val>[^"{}@<>]*[A-Za-z][^"{}@<>]*)"')
X_ATTR = re.compile(r'(?P<name>(?<![:\w@-])(?:label|hint|placeholder|message|confirm|sub|submit|empty)=)"(?P<val>[^"{}@<>]*[A-Za-z][^"{}@<>]*)"')
SKIP_TAGS = {'script', 'style', 'code', 'pre', 'kbd', 'textarea', 'title', 'svg', 'path'}
BB = BS + BS
SECTION = re.compile(r"@section\('(title|description)',\s*'((?:[^'" + BB + r"]|" + BB + r".)*)'\)")


def key_of(text):
    return ' '.join(html.unescape(text).split())


def php(key):
    return key.replace(BS, BS + BS).replace("'", BS + "'")


def worth(key):
    letters = re.sub(r'[^A-Za-zÀ-ɏ]', '', key)
    return len(letters) >= 2 and not key.startswith(('http', '->', '$')) and ' => ' not in key


def files():
    out = []
    for pat in TIER:
        out += glob.glob(f'resources/views/{pat}.blade.php', recursive=True) if not pat.endswith('**') else glob.glob(f'resources/views/{pat[:-2]}/**/*.blade.php', recursive=True)
    return sorted(p for p in set(out) if not any(x in p.replace(chr(92), '/') for x in SKIP))


keys = {}
changed = 0
for path in files():
    src = open(path, encoding='utf-8', newline='').read()
    seen_here = []

    code = {'r': []}

    def in_code(a, b):
        return any(x <= a < y or x < b <= y for x, y, _ in code['r'])

    def el(m):
        if m.group('tag').lower() in SKIP_TAGS or in_code(m.start(), m.end()):
            return m.group(0)
        raw = m.group('text')
        k = key_of(raw)
        if not worth(k):
            return m.group(0)
        lead = raw[:len(raw) - len(raw.lstrip())]
        trail = raw[len(raw.rstrip()):]
        keys[k] = k
        seen_here.append(k)
        return f"<{m.group('tag')}{m.group('attrs')}>{lead}{{{{ __('{php(k)}') }}}}{trail}</{m.group('tag')}>"

    def attr_sub(pattern):
        def f(m):
            k = key_of(m.group('val'))
            if not worth(k):
                return m.group(0)
            keys[k] = k
            seen_here.append(k)
            return f"{m.group('name')}\"{{{{ __('{php(k)}') }}}}\""
        return pattern.sub(f, '')

    new = src
    for _ in range(3):   # nested simple elements (a <li> holding a <span> holding text) need more than one pass
        code['r'] = regions(new)
        new2 = EL.sub(el, new)
        if new2 == new:
            break
        new = new2

    def tag(m):
        if in_code(m.start(), m.end()):
            return m.group(0)
        body = m.group('body')
        name = m.group('tag')
        for pattern in ([X_ATTR] if name.startswith('x-') else [HTML_ATTR]):
            def f(mm):
                k = key_of(mm.group('val'))
                if not worth(k):
                    return mm.group(0)
                keys[k] = k
                seen_here.append(k)
                return f"{mm.group('name')}\"{{{{ __('{php(k)}') }}}}\""
            body = pattern.sub(f, body)
        return f'<{name}{body}>'

    code['r'] = regions(new)
    new = ATTR_TAG.sub(tag, new)

    # Second pass: any run of plain text that sits between two tags, even when the element also holds other markup (a heading whose second half is in a
    # <span>, a sentence with a <b> in it). Each run is translated on its own, so word order in a long sentence can be a little off in some languages.
    if RUNS:
        # Only text that comes straight after a real HTML tag and runs up to the next one. Code is masked first: Blade comments, @php blocks and
        # one-line @php(...) / @if(...) directives (their "->" and "=>" must never be mistaken for the end of a tag), scripts, styles, svg, textarea, pre, code.
        mask = re.compile(r'\{\{--.*?--\}\}|@php\b.*?@endphp|@(?:php|if|elseif|foreach|forelse|for|while|unless|isset|empty|include|includeIf|includeWhen|extends|section|push|props|aware|class|style|error|can|cannot|auth|guest)\b[^\n]*|<(script|style|textarea|pre|code|svg|title)\b.*?</\1>', re.S | re.I)
        spans = [(m.start(), m.end()) for m in mask.finditer(new)] + [(a, b) for a, b, _ in regions(new)]
        RUN = re.compile(r'(?P<open></?[a-zA-Z][a-zA-Z0-9.:-]*(?:\s[^<>]*)?/?>)(?P<t>[^<>{}@]*[A-Za-zÀ-ɏ][^<>{}@]*)(?=<)')

        def run(m):
            if any(a <= m.start() < b or a < m.end('open') <= b for a, b in spans):
                return m.group(0)
            raw = m.group('t')
            k = key_of(raw)
            if not worth(k) or re.search(r'[$;{}]|->|=>|\(\)|&&|\|\|', k):
                return m.group(0)
            lead = raw[:len(raw) - len(raw.lstrip())]
            trail = raw[len(raw.rstrip()):]
            keys[k] = k
            seen_here.append(k)
            return f"{m.group('open')}{lead}{{{{ __('{php(k)}') }}}}{trail}"

        new = RUN.sub(run, new)

    def section(m):
        k = key_of(m.group(2).replace(BS + "'", "'"))
        if not worth(k):
            return m.group(0)
        keys[k] = k
        seen_here.append(k)
        return f"@section('{m.group(1)}', __('{php(k)}'))"

    new = SECTION.sub(section, new)
    if new != src:
        changed += 1
        if APPLY:
            open(path, 'w', encoding='utf-8', newline='').write(new)
        print(f'{len(seen_here):4} strings  {path.replace(BS, "/").replace("resources/views/", "")}')

print(f'{len(keys)} distinct strings in {changed} files', '(written)' if APPLY else '(dry run)')
if APPLY:
    existing = {}
    try:
        existing = json.load(open('lang/_source.json', encoding='utf-8'))
    except Exception:
        pass
    existing.update(keys)
    import os
    os.makedirs('lang', exist_ok=True)
    json.dump(dict(sorted(existing.items())), open('lang/_source.json', 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
    print('lang/_source.json now has', len(existing), 'strings')
