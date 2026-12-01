"""Wraps the fixed messages that PHP code shows to people in __(): the message after a save (->with('status'|'error'|'notice', '...')),
the reason of a refused action (RuleViolation::because('...')) and the custom messages of form validation ('field.rule' => '...').

Only a message that is one plain quoted sentence is wrapped. Messages built from pieces ('Closed '.$n.' leads') need to be rewritten by hand with
placeholders. Lines written into a lead's history (->record(...)) are left alone on purpose: they are saved text that other people read later, in
their own language, so they cannot be translated when written.

    python tools/i18n/wrap_php.py dry        report
    python tools/i18n/wrap_php.py apply      rewrite app/**/*.php and add the sentences to lang/_source.json
"""
import glob, json, re, sys

APPLY = len(sys.argv) > 1 and sys.argv[1] == 'apply'
BS = chr(92)
LIT = r"'((?:[^'" + BS + BS + r"]|" + BS + BS + r".)*[A-Za-z][^']*?)'"
LIT = r"'((?:[^'" + BS + BS + r"]|" + BS + BS + r".)+)'"

PATTERNS = [
    re.compile(r"(->with\('(?:status|error|notice)',\s*)" + LIT + r"(\))"),
    re.compile(r"(RuleViolation::because\()" + LIT + r"(\))"),
    re.compile(r"('[a-z_]+(?:\.[a-z_*0-9]+)*\.(?:required|min|max|in|unique|email|string|integer|numeric|confirmed|regex|date|date_format|after_or_equal|between|array|boolean|file|mimes|size|exists|not_in|distinct)'\s*=>\s*)" + LIT + r"(?=\s*[,\]])"),
]


def unescape(s):
    return s.replace(BS + "'", "'").replace(BS + BS, BS)


keys = {}
changed = 0
for path in sorted(glob.glob('app/**/*.php', recursive=True)):
    src = open(path, encoding='utf-8', newline='').read()
    new = src
    for rx in PATTERNS:
        def sub(m):
            text = m.group(2)
            plain = unescape(text)
            if len(re.sub(r'[^A-Za-z]', '', plain)) < 4 or '__(' in plain:
                return m.group(0)
            keys[plain] = plain
            tail = m.group(3) if m.lastindex >= 3 else ''
            return f"{m.group(1)}__('{text}'){tail}"
        new = rx.sub(sub, new)
    if new != src:
        changed += 1
        if APPLY:
            open(path, 'w', encoding='utf-8', newline='').write(new)
        else:
            print(path.replace(BS, '/'))
print(f'{len(keys)} distinct messages in {changed} files', '(written)' if APPLY else '(dry run)')
if APPLY:
    src = json.load(open('lang/_source.json', encoding='utf-8'))
    src.update(keys)
    json.dump(dict(sorted(src.items())), open('lang/_source.json', 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
    print('lang/_source.json now has', len(src), 'strings')
