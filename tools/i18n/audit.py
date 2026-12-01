"""Finds wrapped text ({{ __('...') }}) that landed inside code, where it would print literally instead of being translated, and can put it back.

Code regions: @php blocks, the argument of a directive (@if (...), @foreach (...), @php(...), @checked(...)), bound component attributes (:attr="..."),
Alpine/JS attributes (x-*, @click, on*), and an echo written inside another echo.
    python tools/i18n/audit.py            report; exit status 1 when something is found
    python tools/i18n/audit.py repair     put the original text back in those places
"""
import glob, re, sys

BS = chr(92)
REPAIR = len(sys.argv) > 1 and sys.argv[1] == 'repair'
WRAP = re.compile(r"\{\{ __\('((?:[^'" + BS + BS + r"]|" + BS + BS + r".)*)'\) \}\}")
DIRECTIVE = re.compile(r'@(?:if|elseif|foreach|forelse|for|while|unless|isset|empty|include|includeIf|includeWhen|extends|props|aware|class|style|error|can|cannot|auth|guest|push|stack|checked|selected|disabled|readonly|required|php|section)\b\s*(?=\()')
ATTRS = [
    re.compile(r'\s:[A-Za-z][\w.:-]*="[^"]*"'),
    re.compile(r'\s(?:x-[\w:.-]+|@[\w:.-]+|on[a-z]+)="[^"]*"'),
]
PHPBLOCK = re.compile(r'@php\b(?!\s*\().*?@endphp', re.S)


def balanced(src, start):
    """The end of the parenthesis that opens at src[start], skipping quoted text. Returns None if it never closes on the same statement."""
    depth, i, quote = 0, start, None
    while i < len(src):
        c = src[i]
        if quote:
            if c == BS:
                i += 1
            elif c == quote:
                quote = None
        elif c in '\'"':
            quote = c
        elif c == '(':
            depth += 1
        elif c == ')':
            depth -= 1
            if depth == 0:
                return i + 1
        i += 1
    return None


def unwrap(chunk):
    return WRAP.sub(lambda m: m.group(1).replace(BS + "'", "'").replace(BS + BS, BS), chunk)


def regions(src):
    out = []
    for m in PHPBLOCK.finditer(src):
        out.append((m.start(), m.end(), '@php block'))
    for m in DIRECTIVE.finditer(src):
        end = balanced(src, m.end())
        if end:
            out.append((m.end(), end, 'directive ' + m.group(0).strip()))
    for rx in ATTRS:
        for m in rx.finditer(src):
            out.append((m.start(), m.end(), 'attribute'))
    # an echo inside an echo
    for m in re.finditer(r'\{\{(?!--)', src):
        end = src.find('}}', m.end())
        if end != -1 and '{{' in src[m.end():end]:
            out.append((m.start() + 2, end, 'nested echo'))
    return out


def main():
    bad = 0
    fixed = 0
    for path in sorted(glob.glob('resources/views/**/*.blade.php', recursive=True)):
        src = open(path, encoding='utf-8', newline='').read()
        spots = [(a, b, label) for a, b, label in regions(src) if 'section' not in label and WRAP.search(src[a:b])]
        if not spots:
            continue
        for a, b, label in spots:
            bad += 1
            print(f"{path.replace(BS, '/').replace('resources/views/', '')}:{src.count(chr(10), 0, a) + 1}  [{label}]  {src[a:b].strip()[:110]!r}")
        if REPAIR:
            new = src
            for a, b, label in sorted(spots, reverse=True):
                new = new[:a] + unwrap(new[a:b]) + new[b:]
            if new != src:
                open(path, 'w', encoding='utf-8', newline='').write(new)
                fixed += 1
    print(f'{bad} place(s) with wrapped text inside code' + (f'; {fixed} file(s) repaired' if REPAIR else ''))
    return 1 if bad and not REPAIR else 0


if __name__ == '__main__':
    sys.exit(main())
