"""Nakreslí vzor modrotlače a ikonu aplikácie: python3 tools/modrotlac.py
Vzniknú assets/img/modrotlac.svg (látka), assets/img/bordura.svg (pás pod hlavičkou)
assets/img/znak.svg (kocka v hlavičke) a tools/ikona.svg, ikona-maska.svg, badge.svg, z ktorých sú PNG ikony v assets/img."""
from math import cos, sin, pi, radians
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
PRINT = '#e6ebfb'
n = lambda v: f'{v:.1f}'.rstrip('0').rstrip('.')


def dot(x, y, r):
    return f'<circle cx="{n(x)}" cy="{n(y)}" r="{n(r)}"/>'


def ring(x, y, dist, count, r, turn=0.0):
    return ''.join(dot(x + dist * cos(turn + i * 2 * pi / count), y + dist * sin(turn + i * 2 * pi / count), r) for i in range(count))


def petals(x, y, count, start, end, width, turn=0):
    """Lupene v tvare kvapky, užšie pri strede kvetu."""
    mid = start + (end - start) * .66
    one = f'M0 {n(-start)}C{n(width)} {n(-mid)} {n(width * .8)} {n(-end)} 0 {n(-end)}C{n(-width * .8)} {n(-end)} {n(-width)} {n(-mid)} 0 {n(-start)}Z'
    return ''.join(f'<path transform="translate({n(x)} {n(y)}) rotate({n(turn + i * 360 / count)})" d="{one}"/>' for i in range(count))


def svg(w, h, body, box=None):
    return f'<svg xmlns="http://www.w3.org/2000/svg" width="{w}" height="{h}" viewBox="{box or f"0 0 {w} {h}"}">{body}</svg>\n'


# Látka: veľký kvet v strede, malý v rohoch, medzi nimi bodkované kosoštvorce.
S = 112
cloth = petals(56, 56, 8, 6, 21, 5.6) + dot(56, 56, 3.6) + ring(56, 56, 26, 16, 1.2, pi / 16)
for cx, cy in ((0, 0), (S, 0), (0, S), (S, S)):
    cloth += petals(cx, cy, 6, 3.5, 11.5, 3.7) + dot(cx, cy, 2.2)
for i in range(3, 10):
    t = i * S / 2 / 12
    for a, b in ((56 - t, t), (56 + t, t), (56 - t, S - t), (56 + t, S - t)):
        cloth += dot(a, b, 1.1)
(ROOT / 'assets/img/modrotlac.svg').write_text(svg(S, S, f'<g fill="{PRINT}">{cloth}</g>'))

# Bordúra: oblúčiky s lupeňmi, opakuje sa vodorovne.
b = ''.join(dot(20 + 17 * cos(radians(a)), 2 + 17 * sin(radians(a)), 1.2) for a in range(8, 173, 13))
b += petals(20, 2, 1, 3, 13, 3.6, 180) + petals(20, 2, 1, 3, 11, 2.8, 128) + petals(20, 2, 1, 3, 11, 2.8, 232)
b += dot(0, 14, 1.8) + dot(40, 14, 1.8) + f'<path d="M0 0H40V1.600H0Z"/>'
(ROOT / 'assets/img/bordura.svg').write_text(svg(40, 22, f'<g fill="{PRINT}">{b}</g>'))

# Kocka, ktorá má namiesto bodiek znaky oboch druhov kariet.
HEART = 'M16 29C11 23.500 3 18 3 10.800 3 6.500 6 3.500 9.700 3.500c2.700 0 5 1.500 6.300 4 1.300-2.500 3.600-4 6.300-4C26 3.500 29 6.500 29 10.800 29 18 21 23.500 16 29Z'
SPADE = 'M16 2C12 8 3 12.500 3 19.500 3 23.600 6 26 9.300 26c2.200 0 4.200-1 5.400-2.700-.3 3-1.200 5-2.900 6.700h8.400c-1.700-1.700-2.600-3.700-2.900-6.700C18.500 25 20.500 26 22.700 26 26 26 29 23.600 29 19.500 29 12.500 20 8 16 2Z'
LEAF = 'M16 1C21 7 28 11 28 18c0 5-4.500 7.500-10.300 7.300L17.200 31h-2.400l-.5-5.700C8.500 25.500 4 23 4 18 4 11 11 7 16 1Z'
def sign(d, x, y, size, fill):
    return f'<path transform="translate({x - size / 2} {y - size / 2}) scale({size / 32})" fill="{fill}" d="{d}"/>'
def ball(x, y, r):
    return f'<circle cx="{x}" cy="{y}" r="{r}" fill="#f0a818"/><circle cx="{x}" cy="{y}" r="{r * .6:.1f}" fill="#d2362f"/><circle cx="{x}" cy="{y}" r="{r * .24:.1f}" fill="#fffdf6"/>'
def die(shade='#b9c2e2'):
    return (f'<rect x="102" y="114" width="308" height="308" rx="66" fill="{shade}"/><rect x="102" y="90" width="308" height="308" rx="66" fill="#fffdf6"/>'
            + sign(HEART, 181, 170, 108, '#d2362f') + sign(LEAF, 331, 169, 112, '#2b8a3e') + ball(181, 319, 48) + sign(SPADE, 331, 319, 112, '#1b2459'))
tilt = lambda body, scale=1: f'<g transform="translate(256 256) scale({scale}) rotate(-9) translate(-256 -256)">{body}</g>'
def cloth_bg(rx):
    return (f'<defs><pattern id="p" width="{S}" height="{S}" patternUnits="userSpaceOnUse" patternTransform="translate(-24 -24) scale(1.25)"><g fill="#5c70c4">{cloth}</g></pattern></defs>'
            f'<rect width="512" height="512" rx="{rx}" fill="#24338a"/><rect width="512" height="512" rx="{rx}" fill="url(#p)"/>')
(ROOT / 'tools/ikona.svg').write_text(svg(512, 512, cloth_bg(112) + tilt(die(), 1.12)))
(ROOT / 'tools/ikona-maska.svg').write_text(svg(512, 512, cloth_bg(0) + tilt(die(), .98)))
(ROOT / 'assets/img/znak.svg').write_text(svg(64, 64, tilt(die()), '70 62 372 388'))
# Jednofarebná silueta pre stavový riadok Androidu
holes = sign(HEART, 181, 170, 108, '#000') + sign(LEAF, 331, 169, 112, '#000') + '<circle cx="181" cy="319" r="48"/>' + sign(SPADE, 331, 319, 112, '#000')
(ROOT / 'tools/badge.svg').write_text(svg(96, 96, f'<mask id="m"><rect x="102" y="90" width="308" height="308" rx="66" fill="#fff"/>{holes}</mask><rect x="102" y="90" width="308" height="308" rx="66" fill="#fff" mask="url(#m)"/>', '92 80 328 328'))
