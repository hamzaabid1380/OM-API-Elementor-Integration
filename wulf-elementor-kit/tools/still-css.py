#!/usr/bin/env python3
"""Print the "Pause animations" copy of every reduced-motion rule in a stylesheet.

The kit's site-wide "Pause animations" switch puts .wk-still on <html>. Whatever a visitor gets from
"Reduce motion" in their device's settings, they then get from the switch too: each rule inside an
@media (... prefers-reduced-motion: reduce ...) block is printed again with "html.wk-still " in front of
its selectors (other conditions of the media query are kept). Usage: python3 tools/still-css.py FILE
"""
import re
import sys


def blocks(css):
    """Yield (media condition, block body) for each reduced-motion @media block."""
    pat = re.compile(r'@media([^{]*prefers-reduced-motion:\s*reduce[^{]*)\{')
    i = 0
    while True:
        m = pat.search(css, i)
        if not m:
            return
        depth, j = 1, m.end()
        while depth:
            depth += {'{': 1, '}': -1}.get(css[j], 0)
            j += 1
        yield m.group(1), css[m.end():j - 1]
        i = j


def split_top(sel):
    """Split a selector list on commas that are not inside brackets."""
    out, depth, cur = [], 0, ''
    for ch in sel:
        if ch in '([':
            depth += 1
        elif ch in ')]':
            depth -= 1
        if ch == ',' and not depth:
            out.append(cur.strip())
            cur = ''
        else:
            cur += ch
    out.append(cur.strip())
    return [s for s in out if s]


def prefix(sel):
    if re.match(r'html(?![\w-])', sel):
        return 'html.wk-still' + sel[4:]
    return 'html.wk-still ' + sel


def main(path):
    css = open(path, encoding='utf-8').read()
    out = ['', '/* "Pause animations": the reduced-motion rules again, for html.wk-still (tools/still-css.py) */']
    for cond, body in blocks(css):
        rules = []
        for m in re.finditer(r'([^{}]+)\{([^{}]*)\}', body):
            sels = ', '.join(prefix(s) for s in split_top(m.group(1)))
            rules.append(sels + ' {' + m.group(2).rstrip() + ' }')
        rest = re.sub(r'(and\s*)?\(\s*prefers-reduced-motion:\s*reduce\s*\)(\s*and)?', '', cond).strip()
        if rest:
            out.append('@media ' + rest + ' { ' + ' '.join(rules) + ' }')
        else:
            out.extend(rules)
    print('\n'.join(out))


if __name__ == '__main__':
    main(sys.argv[1])
