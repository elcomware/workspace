"""Snap literal font sizes and border radii in workspace CSS to design tokens.

usage: python3 tokenize.py [--write] file.css ...
Only plain rem/px values are mapped; var(), calc(), clamp(), em and % are kept.
"""
import re
import sys
from collections import Counter

ROOT = 15  # workspace root font size in px
FS = [('--fs-2xs', 0.6875), ('--fs-xs', 0.75), ('--fs-sm', 0.8125), ('--fs-md', 0.875),
      ('--fs-lg', 1.0), ('--fs-xl', 1.125), ('--fs-2xl', 1.375), ('--fs-3xl', 1.75)]
UNIT = re.compile(r'^(-?\d*\.?\d+)(rem|px)$')


def px(num, unit):
    return float(num) * (ROOT if unit == 'rem' else 1)


def font_token(value):
    m = UNIT.match(value)
    if not m:
        return None
    size = px(*m.groups())
    if size > 28 or size < 8:
        return None
    name = min(FS, key=lambda t: abs(t[1] * ROOT - size))[0]
    return f'var({name})'


def radius_part(part):
    m = UNIT.match(part)
    if not m:
        return part
    size = px(*m.groups())
    if size <= 1:
        return part
    if size < 4.5:
        return 'var(--r-xs)'
    if size < 7.5:
        return 'var(--r-sm)'
    if size < 10.5:
        return 'var(--r-md)'
    if size < 40:
        return 'var(--r-lg)'
    return 'var(--r-pill)'


DECL = re.compile(r'(?P<prop>font-size|border(?:-(?:top|bottom)-(?:left|right))?-radius)\s*:\s*(?P<val>[^;{}]+?)(?P<imp>\s*!important)?\s*;')


def convert(text, stats):
    def sub(m):
        prop, val, imp = m.group('prop'), m.group('val').strip(), m.group('imp') or ''
        if prop == 'font-size':
            new = font_token(val)
        else:
            parts = val.split()
            mapped = [radius_part(p) for p in parts]
            new = ' '.join(mapped) if mapped != parts else None
        if not new or new == val:
            return m.group(0)
        stats[prop.split('-')[0] if prop == 'font-size' else 'radius'] += 1
        return f'{prop}: {new}{imp};'
    return DECL.sub(sub, text)


write = '--write' in sys.argv
files = [a for a in sys.argv[1:] if a != '--write']
total = Counter()
for path in files:
    src = open(path).read()
    stats = Counter()
    out = convert(src, stats)
    if stats:
        print(f'{path}: font {stats["font"]}, radius {stats["radius"]}')
        total += stats
        if write:
            open(path, 'w').write(out)
print('TOTAL', dict(total), 'written' if write else 'dry run')
