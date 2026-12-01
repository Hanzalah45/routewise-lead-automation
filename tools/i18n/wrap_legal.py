"""Wraps the text runs of the legal pages (and the draft banner), which mix words with {{ $product }} and {!! $L('x') !!}.

Each run of text between two tags becomes {!! __('text with :product', ['product' => $product]) !!}. The echoes become named placeholders, so a
translator can move them. Text that is already wrapped, @php blocks and Blade directives are left alone.

    python tools/i18n/wrap_legal.py dry
    python tools/i18n/wrap_legal.py apply
"""
import json, re, sys

APPLY = len(sys.argv) > 1 and sys.argv[1] == 'apply'
FILES = ['site/pages/privacy', 'site/pages/terms', 'site/pages/dpa', 'site/pages/cookies', 'site/partials/draft-banner']
ECHO = re.compile(r"\{\{\s*(\$product)\s*\}\}|\{!!\s*\$L\('([a-z_]+)'\)\s*!!\}|\{\{\s*(\\Illuminate\\Support\\Carbon::parse\(config\('site\.legal_updated'\)\)->format\('j F Y'\))\s*\}\}|\{\{\s*(implode\('; ', \$missing\))\s*\}\}")


def esc(s):
    return s.replace('\\', '\\\\').replace("'", "\\'")


def wrap_run(text):
    """returns the replacement for one text run, or None to leave it"""
    if '__(' in text or '@' in text and re.search(r'@\w', text):
        return None
    params, plain = [], text

    def sub(m):
        if m.group(1):
            params.append(('product', '$product')); return ':product'
        if m.group(2):
            params.append((m.group(2), "$L('%s')" % m.group(2))); return ':' + m.group(2)
        if m.group(3):
            params.append(('date', "\\Illuminate\\Support\\Carbon::parse(config('site.legal_updated'))->translatedFormat('j F Y')")); return ':date'
        params.append(('missing', "implode('; ', $missing)")); return ':missing'
    plain = ECHO.sub(sub, plain)
    if '{' in plain or '}' in plain:
        return None
    core = plain.strip()
    if len(re.sub(r'[^A-Za-z]', '', re.sub(r':[a-z_]+', '', core))) < 3:
        return None
    lead = plain[:len(plain) - len(plain.lstrip())]
    trail = plain[len(plain.rstrip()):]
    arr = ', '.join(f"'{k}' => {v}" for k, v in params)
    call = f"__('{esc(core)}'" + (f", [{arr}]" if params else '') + ')'
    out = '{!! ' + call + ' !!}' if params else '{{ ' + call + ' }}'
    return lead + out + trail, core


keys = {}
for f in FILES:
    p = f'resources/views/{f}.blade.php'
    s = open(p, encoding='utf-8', newline='').read()
    # mask @php ... @endphp and directive lines so they are not read as text
    mask = []

    def keep(m):
        mask.append(m.group(0)); return f'\x00{len(mask) - 1}\x00'
    s2 = re.sub(r'@php.*?@endphp|@(?:extends|section|include|if|elseif|unless|endunless|endif|endsection|foreach|endforeach)\b[^\n]*', keep, s, flags=re.S)
    s2 = re.sub(r'<(?:script|style)\b.*?</(?:script|style)>', keep, s2, flags=re.S)
    s2 = re.sub(r'<[^<>]*>', keep, s2)   # every tag, with its attributes, is kept as it is

    def run(m):
        r = wrap_run(m.group(0))
        if r is None:
            return m.group(0)
        keys[r[1]] = r[1]
        return r[0]
    s3 = re.sub(r'(?:(?!\x00)[^\x00])+', run, s2)
    out = re.sub(r'\x00(\d+)\x00', lambda m: mask[int(m.group(1))], s3)
    if out != s and APPLY:
        open(p, 'w', encoding='utf-8', newline='').write(out)
print(len(keys), 'strings', '(written)' if APPLY else '(dry run)')
if not APPLY:
    for k in list(keys)[:40]:
        print('  +', k[:140])
else:
    src = json.load(open('lang/_source.json', encoding='utf-8'))
    new = {k: k for k in keys if k not in src}
    src.update(new)
    json.dump(dict(sorted(src.items())), open('lang/_source.json', 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
    json.dump(new, open('lang/_legal_todo.json', 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
    print(len(new), 'new')
