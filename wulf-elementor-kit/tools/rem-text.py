#!/usr/bin/env python3
"""
Text that follows the visitor's browser font-size setting.

Pixel sizes ignore the "Font size" a visitor picks in the browser's settings
(zoom still works). This rewrites every font-size, font shorthand and
line-height whose pixel values are all at most LIMIT into rem (px / 16), so
at the default 16px the page renders exactly as before, and a visitor who
asks for larger text gets it. Larger display headings keep their pixels, so
they never outgrow a phone screen.

Usage: python3 tools/rem-text.py <file.css>   (rewrites the file in place)
Also imported by the catalog plugin's build (tools/build-css.py).
"""
import re
import sys

LIMIT = 24.0
PX = re.compile(r'(?<![\w.-])(\d*\.?\d+)px\b')
DECL = re.compile(r'(?<![\w-])(font-size|font|line-height)(\s*:)([^;{}]*)')
BLOCK = re.compile(r'\{([^{}]*)\}')
COMMENT = re.compile(r'/\*.*?\*/', re.S)


def _rem(match):
    value = float(match.group(1)) / 16
    text = ('%.5f' % value).rstrip('0').rstrip('.')
    return (text or '0') + 'rem'


def _decl(match):
    prop, colon, value = match.groups()
    sizes = [float(x) for x in PX.findall(value)]
    if not sizes or max(sizes) > LIMIT:
        return match.group(0)
    return prop + colon + PX.sub(_rem, value)


def rem_text(css):
    # Comments may hold braces; set them aside so blocks are found reliably.
    saved = []

    def keep(match):
        saved.append(match.group(0))
        return '/*@%d@*/' % (len(saved) - 1)

    css = COMMENT.sub(keep, css)
    css = BLOCK.sub(lambda m: '{' + DECL.sub(_decl, m.group(1)) + '}', css)
    return re.sub(r'/\*@(\d+)@\*/', lambda m: saved[int(m.group(1))], css)


def main(path):
    with open(path, encoding='utf-8') as f:
        css = f.read()
    out = rem_text(css)
    with open(path, 'w', encoding='utf-8') as f:
        f.write(out)


if __name__ == '__main__':
    sys.exit(main(sys.argv[1]))
