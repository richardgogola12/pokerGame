#!/usr/bin/env python3
"""Nakreslí sedmové karty pre faraóna do assets/img/karty.svg.

Každý symbol je celá kresba karty bez rohového označenia, to dopĺňa stránka písmom.
Názvy: k-<farba> je znak farby, k-<hodnota><farba> kresba karty. Zelený dolník je faraón.
Prehliadače nevedia pri <use> z iného súboru spoľahlivo použiť prechody, preto sú farby plné.
"""
import math
from pathlib import Path

INK = '#2b1a14'
OUT = Path(__file__).resolve().parent.parent / 'assets/img/karty.svg'


def path(d, fill, stroke=INK, w=1.6, extra=''):
    s = f' stroke="{stroke}" stroke-width="{w}" stroke-linejoin="round" stroke-linecap="round"' if stroke else ''
    return f'<path d="{d}" fill="{fill}"{s}{extra}/>'


def dot(x, y, r, fill, stroke=None, w=1.2):
    s = f' stroke="{stroke}" stroke-width="{w}"' if stroke else ''
    return f'<circle cx="{x:g}" cy="{y:g}" r="{r:g}" fill="{fill}"{s}/>'


def oval(x, y, rx, ry, fill, stroke=INK, w=1.6):
    s = f' stroke="{stroke}" stroke-width="{w}"' if stroke else ''
    return f'<ellipse cx="{x:g}" cy="{y:g}" rx="{rx:g}" ry="{ry:g}" fill="{fill}"{s}/>'


# ---------------------------------------------------------------- znaky farieb, plocha 32 x 32
def ball():
    petals = ''
    for i in range(8):
        a = i * math.pi / 4
        x, y, b = 16 + 9.4 * math.sin(a), 16 - 9.4 * math.cos(a), .36
        p = [(16 + 5 * math.sin(a + d), 16 - 5 * math.cos(a + d)) for d in (-b, b)]
        petals += f'<path d="M{p[0][0]:.1f} {p[0][1]:.1f}L{x:.1f} {y:.1f}L{p[1][0]:.1f} {p[1][1]:.1f}z" fill="{"#c5281c" if i % 2 else "#1d6b45"}"/>'
    return dot(16, 16, 13.6, '#eeb023', INK, 1.4) + dot(16, 16, 10.6, '#fff4cf', '#a8700f', .9) + petals + dot(16, 16, 4.4, '#2460a5', INK, .8) + dot(14.8, 14.8, 1.4, '#a9d0f5')


SUIT = {
    'c': path('M16 29C11 23.500 3 18 3 10.800 3 6.500 6 3.500 9.700 3.500c2.700 0 5 1.500 6.300 4 1.300-2.500 3.600-4 6.300-4 3.700 0 6.700 3 6.700 7.300C29 18 21 23.500 16 29z', '#cf2a1e', '#6d110b', 1.3)
         + path('M7 11c0-2.500 1.400-3.900 3.300-3.900', 'none', '#ff9c86', 2),
    'z': path('M16 2.500C22 8 28.500 11 28 17.500c-.4 5-5.500 7-9.800 5.300L17.200 30h-2.600l.3-7.300C10.500 24.500 4.400 22.500 4 17.500 3.500 11 10 8 16 2.500z', '#2f9140', '#10401b', 1.3)
         + path('M16 7v15M16 13l5-3M16 13l-5-3M16 18.500l6-3M16 18.500l-6-3', 'none', '#bfe48b', 1.3),
    'l': path('M15 4.500 17.500 1.500 19 5', '#2f9140', INK, 1.2)
         + path('M6.500 13.500h19c.8 7.500-3.500 13.500-9.500 17-6-3.500-10.300-9.500-9.500-17z', '#e3a02f', '#5c3209', 1.3)
         + path('M10.500 16.500c.2 4 1.600 7 4 9.500', 'none', '#ffdf94', 2)
         + path('M4 13.500C4 7.500 9.500 4 16 4s12 3.500 12 9.500c0 1.600-24 1.600-24 0z', '#7c4419', '#3b1d07', 1.3)
         + path('M9.500 13.500 14 5M16 14.300 21 5.500M22 13.700l3.500-5.500M22.500 13.500 18 5M16 14.300 11 5.500M10 13.700 6.500 8.200', 'none', '#c98a4a', .9),
    'g': ball(),
}


def suit(s, x, y, size):
    k = size / 32
    return f'<g transform="translate({x - size / 2:g} {y - size / 2:g}) scale({k:g})">{SUIT[s]}</g>'


# ---------------------------------------------------------------- číselné karty a esá
def pips(rank, s):
    L, R, M = (42, 78, 60) if rank != 'T' else (47, 81, 64)
    rows3, rows4 = (28, 73, 118), (24, 56, 88, 120)
    at = {
        '7': [(x, y) for x in (L, R) for y in rows3] + [(M, 50.5)],
        '8': [(x, y) for x in (L, R) for y in rows3] + [(M, 50.5), (M, 95.5)],
        '9': [(x, y) for x in (L, R) for y in rows4] + [(M, 72)],
        'T': [(x, y) for x in (L, R) for y in rows4] + [(M, 40), (M, 104)],
    }[rank]
    return ''.join(suit(s, x, y, 28 if rank in '78' else 25) for x, y in at)


LIGHT = {'c': '#f6c9b8', 'z': '#cfe6b4', 'l': '#f1d8a4', 'g': '#c3d9ee'}
DARK = {'c': '#a81f18', 'z': '#1f6b30', 'l': '#8a4d1c', 'g': '#1f4f8c'}


def ace(s):
    rays = ''
    for i in range(16):
        a = i * math.pi / 8
        r = 41 if i % 2 else 34
        x, y = 56 + r * math.sin(a), 68 - r * math.cos(a)
        b = .11
        rays += f'M{56 + 20 * math.sin(a - b):.1f} {68 - 20 * math.cos(a - b):.1f}L{x:.1f} {y:.1f}L{56 + 20 * math.sin(a + b):.1f} {68 - 20 * math.cos(a + b):.1f}z'
    ribbon = (path('M14 122 24 113v18l-10 6 4-8z', DARK[s]) + path('M98 122 88 113v18l10 6-4-8z', DARK[s])
              + path('M22 112c22 8 46 8 68 0v17c-22 8-46 8-68 0z', '#f0c44c') + path('M30 121.500c17 5 35 5 52 0', 'none', '#8c5c12', 1.4))
    return path(rays, LIGHT[s], None) + suit(s, 56, 68, 62) + ribbon


# ---------------------------------------------------------------- postavy
SKIN, BLUSH = '#f4cda6', '#e59a7c'
WEAR = {  # hlavná farba, druhá farba, vlasy, klobúk
    'c': ('#c62c20', '#f0c44c', '#7a3b14', '#8f1a14'),
    'z': ('#2f8a3e', '#f3e2a6', '#c9822b', '#1d5a2a'),
    'l': ('#b9702a', '#3f6b35', '#3a2418', '#6b3a16'),
    'g': ('#2864ad', '#eeb023', '#8d8f96', '#1b3f73'),
}


def face(hair, beard='', mood=0):
    """Hlava so stredom 52,66."""
    return (path('M44 80v14h16V80z', SKIN)
            + oval(37, 68, 3.4, 4.6, SKIN) + oval(67, 68, 3.4, 4.6, SKIN)
            + path('M37 60c0-13 7-19 15-19s15 6 15 19c0 15-6 25-15 25s-15-10-15-25z', SKIN)
            + oval(42.5, 73, 3.4, 2.2, BLUSH, None) + oval(61.500, 73, 3.4, 2.2, BLUSH, None)
            + path(f'M41 {60 - mood}q4-3 8-.6M55 {59.4 - mood}q4-2.400 8 .6', 'none', hair, 2.2)
            + dot(45.6, 65, 1.9, INK) + dot(58.4, 65, 1.9, INK) + dot(46.2, 64.4, .6, '#fff') + dot(59, 64.4, .6, '#fff')
            + path('M52 65c-.6 3.500-2.600 6-1.600 7 1 .8 2.400.6 3.400.1', 'none', '#a8653f', 1.5)
            + beard)


def coat(main, second, collar):
    return (path('M8 143c0-28 10-44 30-49h28c20 5 30 21 30 49z', main)
            + path('M52 96 40 143h24z', second)
            + path('M22 143c-1-12 1-22 5-30M82 143c1-12-1-22-5-30', 'none', INK, 1.4)
            + path('M30 98 24 143M74 98l6 45', 'none', second, 2.6) + collar)


def ruff(color='#fffaf0'):
    return path('M31 95q3-6 7-3 3-6 7-2 3-5 7-1 4-4 7 1 4-4 7 2 4-3 7 3-2 7-7 6-3 5-7 2-3 5-7 2-4 3-7-2-4 3-7-2-5 1-7-6z', color, INK, 1.4)


def king(s):
    main, second, hair, _ = WEAR[s]
    grey = {'c': '#e9e2d6', 'z': '#a65f1e', 'l': '#2f1c12', 'g': '#d3d6dc'}[s]
    beard = {
        'c': path('M37 68c-1 20 6 34 15 36 9-2 16-16 15-36-4 6-8 7-15 7s-11-1-15-7z', grey),
        'z': path('M37 69c0 14 4 26 9 31l6-6 6 6c5-5 9-17 9-31-4 5-8 6-15 6s-11-1-15-6z', grey),
        'l': path('M37 70c1 12 7 19 15 26 8-7 14-14 15-26-4 5-8 5-15 5s-11 0-15-5z', grey),
        'g': path('M37 66c-3 16-1 28 4 32 2 3 5 0 5 4 3 4 9 4 12 0 0-4 3-1 5-4 5-4 7-16 4-32-4 8-8 9-15 9s-11-1-15-9z', grey),
    }[s]
    beard += path('M52 74.500c-5-3.500-10-1-12 3 5 1.500 9 1 12-1 3 2 7 2.500 12 1-2-4-7-6.500-12-3z', grey) + path('M48.500 80q3.500 2.400 7 0', 'none', '#8c2f22', 1.8)
    crown = (path('M34 48 29 21l11 10L52 14l12 17 11-10-5 27c-10 4-26 4-36 0z', '#f4bf35')
             + path('M34 48c10 4 26 4 36 0l-1 6c-10 4-24 4-34 0z', '#d18f18')
             + dot(29, 20, 3, main, INK) + dot(52, 13, 3.4, main, INK) + dot(75, 20, 3, main, INK) + dot(43, 39, 2.4, '#fff4cf', INK, 1) + dot(52, 36, 3, main, INK, 1) + dot(61, 39, 2.4, '#fff4cf', INK, 1))
    ermine = (path('M22 104c8-9 18-12 30-12s22 3 30 12c-4 8-10 10-14 10-5-6-10-8-16-8s-11 2-16 8c-4 0-10-2-14-10z', '#fffaf0')
              + path('M31 103v4M42 98v4M62 98v4M73 103v4M37 108v3M67 108v3', 'none', INK, 2))
    sceptre = path('M88 142 82 84', 'none', INK, 5.4) + path('M88 142 82 84', 'none', '#f4bf35', 2.8) + dot(81.400, 79, 5.4, main, INK)
    return coat(main, second, '') + hairback(hair, long=True) + face(hair, beard) + ermine + crown + sceptre + suit(s, 80, 28, 22)


def hairback(color, long=False):
    d = 'M34 56c-6 14-5 28-2 38 6 2 34 2 40 0 3-10 4-24-2-38z' if long else 'M35 56c-4 8-4 16-2 24h38c2-8 2-16-2-24z'
    return path(d, color)


def hornik(s):
    main, second, hair, hat = WEAR[s]
    lip = {
        'c': path('M52 75c-4-3-11-2-14 2 5 3 11 2 14 0 3 2 9 3 14 0-3-4-10-5-14-2z', hair),
        'z': path('M52 75c-5-2-10 0-15-4 1 7 9 9 15 6 6 3 14 1 15-6-5 4-10 2-15 4z', hair),
        'l': path('M52 75c-4-2.500-8-2-11 1.500 4 2 8 1.500 11-.5 3 2 7 2.500 11 .5-3-3.500-7-4-11-1.500z', hair) + path('M47 84q5 9 10 0-5 3-10 0z', hair),
        'g': path('M52 75c-4-3-12-3-16 0-1 5-1 9 1 12 2-6 9-6 15-9 6 3 13 3 15 9 2-3 2-7 1-12-4-3-12-3-16 0z', hair),
    }[s] + path('M48.500 80.500q3.500 2 7 0', 'none', '#8c2f22', 1.7)
    hats = {
        'c': path('M26 50c6-20 14-27 27-27s20 8 26 27c-14-5-38-5-53 0z', hat) + path('M22 52c16-9 44-9 60 0-6 5-10 4-14 3-10-3-22-3-32 0-4 1-9 2-14-3z', second),
        'z': path('M30 50c0-16 5-30 24-34 6 10 14 18 20 34-12-5-32-5-44 0z', hat) + path('M27 51c14-6 36-6 50 0l-2 6c-14-5-32-5-46 0z', second),
        'l': path('M20 47c4-9 16-9 17-17 10-6 22-6 30 0 1 8 13 8 17 17-18 9-46 9-64 0z', hat) + path('M36 38c10 4 22 4 32 0', 'none', second, 3.4),
        'g': path('M31 52c-3-20 8-30 21-30s24 10 21 30c-12-5-30-5-42 0z', '#c3c8d1') + path('M31 52c12-5 30-5 42 0v5c-12-5-30-5-42 0z', '#8b93a1') + path('M52 22v26', 'none', '#6d7583', 2),
    }[s]
    plume = path('M36 34C24 34 14 26 15 12c5 3 8 1 11 7 4-1 8 6 13 14z', second) + path('M17 15c4 8 10 13 19 18', 'none', INK, 1)
    pike = path('M93 143 89 62', 'none', INK, 5) + path('M93 143 89 62', 'none', '#a9713a', 2.6) + path('M88.500 40 81 62c3 3 5 3 7.500 1.500 3 1.500 5 1.500 8-1z', '#cfd5de')
    return coat(main, second, ruff()) + hairback(hair) + face(hair, lip, 1) + hats + (plume if s != 'g' else path('M52 22c-2-9 6-14 18-10-4 3-3 8-9 9-3 1-6 0-9 1z', main)) + pike + suit(s, 80, 19, 26)


def dolnik(s):
    main, second, hair, hat = WEAR[s]
    curls = path('M35 72c-5-10-3-26 6-31 8-4 17-3 23 2 7 6 9 18 5 29-1-8-3-13-6-17-8 1-16 0-22-3-3 5-5 11-6 20z', hair)
    smile = path('M46.500 77.500q5.500 5 11 0-1 6-5.500 6t-5.500-6z', '#fff', '#8c2f22', 1.4)
    hats = {
        'c': path('M33 46c-2-16 14-24 34-15 8 4 10 9 7 12-4-3-8-2-9 2-9-4-22-4-32 1z', hat) + path('M33 46c10-5 23-5 32-1l-1 5c-9-4-20-4-30 1z', second) + dot(75, 43, 4, second, INK),
        'l': path('M32 46c2-14 10-22 20-22s18 8 20 22c-12-6-28-6-40 0z', hat) + path('M52 24q-2-8 6-10', 'none', INK, 3.4) + path('M30 48c12-7 32-7 44 0-2 5-4 5-6 4-10-4-22-4-32 0-2 1-4 1-6-4z', second),
        'g': path('M30 47c-6-8 0-20 9-15 4-10 22-10 26 0 9-5 15 7 9 15-14-6-30-6-44 0z', hat) + path('M39 32c2 5 3 8 3 12M65 32c-2 5-3 8-3 12', 'none', second, 2.6) + dot(28.500, 36, 3.4, second, INK) + dot(75.500, 36, 3.4, second, INK),
    }[s]
    prop = {
        'c': path('M10 143c2-18 6-30 10-38l6 3c-5 9-8 20-9 35z', '#a9713a') + path('M14 103c0-10 5-16 11-15 5 2 6 10 1 19-4 1-9 0-12-4z', '#cf9a55') + path('M19 98 12 140', 'none', '#fff4cf', 1),
        'l': path('M12 121c-3-13 4-20 12-20s14 6 12 20c-3 8-20 8-24 0z', '#cfd5de') + path('M12 113c6 3 18 3 24 0', 'none', INK, 1.2) + path('M12 104c-7 0-8 14 0 15', 'none', INK, 2),
        'g': path('M8 118c8-12 22-14 34-8l-3 6c-10-4-20-3-26 7z', '#f4bf35') + path('M42 110l7-5 1 16-8-4z', '#d18f18'),
    }[s]
    return coat(main, second, path('M34 96c6-5 12-5 18 3 6-8 12-8 18-3 2 6-2 12-8 14l-10-9-10 9c-6-2-10-8-8-14z', second)) + hairback(hair) + face(hair, smile, 2) + curls + hats + prop + suit(s, 77, 119, 30)


def pharaoh():
    gold, blue, skin = '#f4bf35', '#1f5f8f', '#d99a5b'
    stripes = ''.join(f'M{31 - i * 2.300:.1f} {62 + i * 9} l{9 + i * .4:.1f} 3M{73 + i * 2.300:.1f} {62 + i * 9} l-{9 + i * .4:.1f} 3' for i in range(5))
    top = 'M34 48c8-4 28-4 36 0M37 40c8-4 22-4 30 0M42 33c6-2 14-2 20 0'
    collar = ''.join(oval(52, 92, 40 - i * 8, 30 - i * 6.500, c) for i, c in enumerate(('#c62c20', gold, blue, gold)))
    return (path('M8 143c0-24 12-40 30-45h28c18 5 30 21 30 45z', skin) + f'<g>{collar}</g>'
            + path('M44 82v16h16V82z', skin)
            + path('M52 22c-18 0-23 14-23 28-1 16-6 34-14 52l24 8c4-10 4-22 3-34h20c-1 12-1 24 3 34l24-8c-8-18-13-36-14-52 0-14-5-28-23-28z', gold)
            + path(stripes, 'none', blue, 3.6) + path(top, 'none', blue, 3.6)
            + path('M37 58c0-8 6-10 15-10s15 2 15 10c0 16-6 27-15 27s-15-11-15-27z', skin)
            + path('M34 52c12-6 24-6 36 0v5c-12-5-24-5-36 0z', gold)
            + path('M40.500 60.500q4.500-3.500 9-.5M54.500 60q4.500-3 9 .5', 'none', INK, 2.2)
            + path('M40 66q5-4.500 10 0-5 3.500-10 0zM54 66q5-4.500 10 0-5 3.500-10 0z', '#fff', INK, 1.5) + dot(45.400, 65.800, 1.8, INK) + dot(58.800, 65.800, 1.8, INK)
            + path('M40 66l-4 2.500M64 66l4 2.500', 'none', INK, 1.6)
            + path('M52 66c-.6 3.500-2.400 6-1.600 7 1 .7 2.400.6 3.200.1', 'none', '#8a4f24', 1.5) + path('M47 78.500q5 2.500 10 0', 'none', '#7e2a1c', 2)
            + path('M48.500 85h7l1.500 17c-3 3-7 3-10 0z', blue) + path('M48 91h8M47.500 96.500h9', 'none', gold, 1.8)
            + path('M49 50c-5-10-3-18 3-20 6 2 8 10 3 20z', gold) + dot(50, 36, 1.2, INK) + dot(54, 36, 1.2, INK) + path('M52 38v5', 'none', '#c62c20', 1.6)
            + suit('z', 77, 119, 30))


def main():
    out = ['<svg xmlns="http://www.w3.org/2000/svg">']
    for s, body in SUIT.items():
        out.append(f'<symbol id="k-{s}" viewBox="0 0 32 32">{body}</symbol>')
    for s in SUIT:
        for r in '789TDHKA':
            body = {'A': ace, 'K': king, 'H': hornik}.get(r, lambda s: pharaoh() if s == 'z' else dolnik(s))(s) if r in 'DHKA' else pips(r, s)
            if r in 'DHK':  # vľavo hore ostáva miesto na označenie karty
                body = f'<g transform="translate(11 9) scale(.945)">{body}</g>'
            out.append(f'<symbol id="k-{r}{s}" viewBox="0 0 100 142">{body}</symbol>')
    out.append('</svg>\n')
    OUT.write_text('\n'.join(out), encoding='utf-8')
    print(OUT.stat().st_size, 'bajtov')


if __name__ == '__main__':
    main()
