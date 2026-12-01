"""Wraps the fixed messages that PHP code shows after a save when they are built from pieces ('Closed '.$n.' leads', "Tag \"{$tag->name}\" added.").

The pieces that change become named placeholders, the rest stays as one sentence: __('Tag ":name" added.', ['name' => $tag->name]).
A message with a choice inside it (a ternary, a plural) is left for a human to rewrite; the report lists it.

    python tools/i18n/wrap_php_vars.py dry
    python tools/i18n/wrap_php_vars.py apply
"""
import glob, json, re, sys

APPLY = len(sys.argv) > 1 and sys.argv[1] == 'apply'
SKIP_NAMES = {'status', 'kind', 'ucfirst', 'strtolower', 'plural', 'leads', 'lead_s'}
START = re.compile(r"(->with\('(?:status|error|notice)',\s*|RuleViolation::because\()")


def split_top(arg):
    """split on '.' (the PHP concat operator) outside quotes and brackets; None when something unusual is inside"""
    parts, cur, depth, i, q = [], '', 0, 0, None
    while i < len(arg):
        c = arg[i]
        if q:
            cur += c
            if c == '\\' and i + 1 < len(arg):
                cur += arg[i + 1]; i += 2; continue
            if c == q:
                q = None
        elif c in '\'"':
            q = c; cur += c
        elif c in '([{':
            depth += 1; cur += c
        elif c in ')]}':
            depth -= 1; cur += c
        elif c == '.' and depth == 0 and not (i + 1 < len(arg) and arg[i + 1].isdigit() and cur.strip()[-1:].isdigit()):
            parts.append(cur.strip()); cur = ''
        elif c == '?' and depth == 0:
            return None
        else:
            cur += c
        i += 1
    parts.append(cur.strip())
    return parts


def name_of(expr, used):
    arg = re.search(r"\('([a-z_]+)'\)\s*$", expr)
    words = re.findall(r'[A-Za-z_][A-Za-z_0-9]*', re.sub(r'\(.*?\)', '', expr))
    base = arg.group(1) if arg else (words[-1] if words else 'value')
    base = base.lower() if base.isupper() else re.sub(r'(?<!^)(?=[A-Z])', '_', base).lower()
    base = base.strip('_') or 'value'
    n, k = base, 2
    while n in used and used[n] != expr:
        n = f'{base}{k}'; k += 1
    used[n] = expr
    return n


def convert(arg, plain=False):
    parts = split_top(arg)
    if not parts:
        return None
    text, used = '', {}
    has_text = False
    for p in parts:
        if re.fullmatch(r"'(?:[^'\\]|\\.)*'", p):
            text += p[1:-1].replace("\\'", "'").replace('\\\\', '\\'); has_text = True
        elif p.startswith('"') and p.endswith('"') and len(p) >= 2:
            body = p[1:-1]
            pos = 0
            for m in re.finditer(r'\{(\$[^{}]*)\}', body):
                lit = body[pos:m.start()]
                text += lit.replace('\\"', '"').replace('\\$', '$'); has_text = has_text or bool(lit.strip())
                text += ':' + name_of(m.group(1), used)
                pos = m.end()
            lit = body[pos:]
            if re.search(r'(?<!\\)\$[A-Za-z_]', lit):
                return None
            text += lit.replace('\\"', '"').replace('\\$', '$'); has_text = has_text or bool(lit.strip())
        elif re.match(r'^[\$A-Za-z_\\][\w\\:>\-\$\[\]\'\(\)\s,]*$', p) and '?' not in p:
            text += ':' + name_of(p, used)
        else:
            return None
    if not has_text or len(re.sub(r'[^A-Za-z]', '', re.sub(r':[a-z_0-9]+', '', text))) < 4 or (not used and not plain):
        return None
    if set(used) & SKIP_NAMES:
        return None
    key = text
    if re.search(r':[a-z_0-9]+[a-z]', key.replace('\\', '')) and False:
        return None
    vals = ', '.join(f"'{n}' => {e}" for n, e in used.items())
    if not used:
        return key, f"__('{key.replace(chr(92), chr(92) * 2).replace(chr(39), chr(92) + chr(39))}')"
    return key, f"__('{key.replace(chr(92), chr(92) * 2).replace(chr(39), chr(92) + chr(39))}', [{vals}])"


def split_ternary(arg):
    depth, q, qm, col, i = 0, None, None, None, 0
    while i < len(arg):
        c = arg[i]
        if q:
            if c == chr(92):
                i += 2; continue
            if c == q:
                q = None
        elif c in ("'", '"'):
            q = c
        elif c in '([{':
            depth += 1
        elif c in ')]}':
            depth -= 1
        elif depth == 0 and c == '?':
            if arg[i + 1:i + 2] in ('?', '-', ':') or arg[i - 1:i] == '?':
                return None
            if qm is not None:
                return None
            qm = i
        elif depth == 0 and c == ':' and qm is not None:
            if arg[i + 1:i + 2] == ':' or arg[i - 1:i] == ':':
                i += 1; continue
            if col is not None:
                return None
            col = i
        i += 1
    if qm is None or col is None:
        return None
    return arg[:qm], arg[qm + 1:col], arg[col + 1:]


def find_end(src, i):
    depth, q = 1, None
    while i < len(src):
        c = src[i]
        if q:
            if c == '\\':
                i += 2; continue
            if c == q:
                q = None
        elif c in '\'"':
            q = c
        elif c == '(':
            depth += 1
        elif c == ')':
            depth -= 1
            if depth == 0:
                return i
        i += 1
    return -1


keys, skipped, changed = {}, [], 0
for path in sorted(glob.glob('app/**/*.php', recursive=True)):
    src = open(path, encoding='utf-8', newline='').read()
    out, pos, mod = '', 0, False
    for m in START.finditer(src):
        s = m.end()
        if s < pos:
            continue
        e = find_end(src, s)
        if e < 0:
            continue
        arg = src[s:e]
        if '__(' in arg:
            continue
        res = convert(arg)
        if res is None:
            t = split_ternary(arg)
            if t:
                a, b = convert(t[1].strip(), True), convert(t[2].strip(), True)
                if a and b:
                    keys[a[0]] = a[0]; keys[b[0]] = b[0]
                    out += src[pos:s] + t[0].rstrip() + ' ? ' + a[1] + ' : ' + b[1]; pos = e; mod = True
                    continue
        if res is None:
            if re.search(r"'[A-Za-z][^']*\s[^']*'|\"[^\"]*[A-Za-z]{3}", arg) and not re.fullmatch(r"\s*\$[\w>\-\(\)]+\s*", arg):
                skipped.append(f'{path.replace(chr(92), "/")}: {arg.strip()[:130]}')
            continue
        keys[res[0]] = res[0]
        out += src[pos:s] + res[1]; pos = e; mod = True
    out += src[pos:]
    if mod:
        changed += 1
        if APPLY:
            open(path, 'w', encoding='utf-8', newline='').write(out)
print(f'{len(keys)} messages in {changed} files', '(written)' if APPLY else '(dry run)')
for k in sorted(keys):
    print('  +', k[:150])
print('\nLeft for a human:', len(skipped))
for s in skipped:
    print('  -', s)
if APPLY:
    src = json.load(open('lang/_source.json', encoding='utf-8'))
    new = {k: k for k in keys if k not in src}
    src.update(new)
    json.dump(dict(sorted(src.items())), open('lang/_source.json', 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
    json.dump(new, open('lang/_todo_vars.json', 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
    print('new strings:', len(new))
