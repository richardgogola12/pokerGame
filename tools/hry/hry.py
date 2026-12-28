"""Obrázky hier na úvodnú stránku. Použitie: python hry.py <priečinok s textúrami> <priečinok na výstup> [id…]"""
import math, os, random, sys
import kniznica as k
from kniznica import *

SCENES, VIEW = {}, {}
RED, YEL, GRN, BLU, INK, CREAM = '#d8372c', '#f5b72b', '#2f9e55', '#2f6fd0', '#1d2140', '#fff6e2'


def scene(**view):
    def wrap(f):
        SCENES[f.__name__] = f
        VIEW[f.__name__] = view
        return f
    return wrap


def chip(color, loc, rot=(0, 0, 0)):
    g = group(loc, rot)
    cyl(.36, .085, mat(color, .4), parent=g, r=.015)
    for i in range(6):
        box((.13, .09, .088), mat(CREAM, .5), (math.cos(i * math.tau / 6) * .322, math.sin(i * math.tau / 6) * .322, 0), (0, 0, i * 60 + 90), .008, g)
    cyl(.22, .092, mat(CREAM, .5), parent=g, r=.01)
    cyl(.17, .096, mat(color, .4), parent=g, r=.01)


def stack(color, n, loc, seed=1):
    r = random.Random(seed)
    for i in range(n):
        chip(color, (loc[0] + r.uniform(-.02, .02), loc[1] + r.uniform(-.02, .02), loc[2] + i * .092), (0, 0, r.uniform(0, 60)))


def pencil(color, length, loc, rot):
    g = group(loc, rot)
    six = lambda r: [(r * math.cos(i * math.tau / 6), r * math.sin(i * math.tau / 6)) for i in range(6)]
    shape(six(.1), length, mat(color, .35), (0, 0, length / 2 + .3), (0, 0, 0), g, .008)
    lathe([(0, 0), (.035, .09), (.035, .09)], mat(INK, .6), parent=g)
    lathe([(.033, .085), (.108, .3)], wood('#eac08c', '#d9a86c'), parent=g)
    cyl(.11, .13, mat('#c9ced8', .3, 1, 0), (0, 0, length + .3), parent=g, r=.01)
    cyl(.1, .15, mat('#ee8290', .6), (0, 0, length + .43), parent=g, r=.05)


def fedora(loc, color='#2a2d3a', band=RED, s=1.0, rot=(0, 0, 0)):
    g = group(loc, rot)
    g.scale = (s, s, s)
    lathe([(0, .03), (.55, .03), (.74, .02), (.9, .1), (.91, .13), (.74, .06), (.52, .08), (.47, .3), (.42, .56), (.34, .63), (.2, .58), (0, .53)], mat(color, .75, 0, 0), parent=g).scale = (1, 1.12, 1)
    lathe([(.53, .08), (.545, .08), (.5, .25), (.48, .25)], mat(band, .6), parent=g).scale = (1, 1.12, 1)


def house(loc, wall, roof, w=.6, h=.5, lit=None, chimney=True):
    g = group(loc)
    box((w, w * .85, h), mat(wall, .6), parent=g, r=.02)
    t = w * .62
    shape([(-t, 0), (t, 0), (0, w * .52)], w * .85 + .06, mat(roof, .5), (0, 0, h), (90, 0, 0), g, .02)
    if chimney:
        box((w * .15, w * .15, w * .42), mat(roof, .5), (w * .27, .05, h + w * .1), parent=g, r=.01)
    box((w * .24, .04, h * .56), mat('#6b3f22', .6), (-w * .2, -w * .425, 0), parent=g, r=.01)
    box((w * .26, .04, w * .26), mat(lit or '#9fd3f2', .3, glow=2.5 if lit else 0), (w * .2, -w * .425, h * .42), parent=g, r=.01)
    return g


def tile(t, loc, rot=(0, 0, 0), size=.62, face='#fff3d6', ink=INK, parent=None):
    g = group(loc, rot, parent)
    box((size, size * .32, size * 1.08), mat(face, .35), parent=g, r=.05)
    text(t, size * 1.05, .02, mat(ink, .5), (0, -size * .165, size * .54), parent=g, r=.004)
    return g


def bubble(w, h, m, loc, rot=(90, 0, 0), side=-1, depth=.2):
    p = rrect(w, h, min(w, h) * .3)
    n = len(p)
    i = 27  # koniec ľavého spodného rohu
    tail = [(side * w * .24, -h / 2), (side * w * .36, -h / 2 - h * .3), (side * w * .02, -h / 2)]
    if side > 0:
        tail = tail[::-1]
    return shape(p[:i] + tail + p[i:], depth, m, loc, rot, None, .04)


@scene()
def poker():
    fan(['Ks', 'Qh', 'As'], 17, 60, (.32, .35, 0), 1.15)
    stack(RED, 7, (-1.35, -.35, 0))
    stack('#274a9c', 4, (-.72, -.72, 0), 2)
    chip(YEL, (.05, -.95, 0), (0, 0, 20))


@scene()
def faraon():
    r = random.Random(4)
    for i in range(12):
        card(None, (-1.0, -.35, .01 + i * .022), (0, 0, 12 + r.uniform(-2, 2)), w=.95)
    b = card(None, (-1.0, -.35, .285), (0, 0, 13), w=.95)
    shape(rrect(.85, 1.25, .05), .004, mat('#a8322a', .5), (0, 0, .016), (0, 0, 0), b, .001)
    for i in range(3):
        for j in range(5):
            x, y = (i - 1) * .25, (j - 2) * .23
            shape([(x, y + .1), (x + .1, y), (x, y - .1), (x - .1, y)], .004, mat('#f3d9b0', .5), (0, 0, .02), (0, 0, 0), b, .001)
    fan(['s7c', 'sHg', 'sDz'], 16, 56, (.35, .45, 0), 1.25)


@scene(pitch=48)
def sedma():
    for t, x, y, a, z in (('s7l', 0, .72, 6, .01), ('sAc', -.98, 0, 82, .03), ('sTg', .98, .06, -84, .05), ('s7z', 0, -.62, -5, .07)):
        card(t, (x, y, z), (6, 0, a), w=1.02)


@scene()
def blackjack():
    fan(['As', 'Jh'], 22, 62, (-.1, .3, 0), 1.25)
    heart = [(16 * math.sin(t) ** 3 * .031, (13 * math.cos(t) - 5 * math.cos(2 * t) - 2 * math.cos(3 * t) - math.cos(4 * t)) * .031) for t in [(i + .5) / 48 * math.tau for i in range(48)]][::-1]
    shape(heart, .16, mat('#e0263a', .18, coat=1), (1.12, -.62, .5), (72, 0, -8), r=.03)
    stack(GRN, 3, (-1.2, -.6, 0), 3)


@scene()
def zolik():
    def joker(**p):
        g = card('joker', **p)
        return g
    fan(['Qh', 'Kh', 'Ah', joker], 15, 60, (0, .3, 0), 1.12)


@scene()
def uno():
    def sym(t, c):
        def make(**p):
            g = card(None, face=c, **p)
            w = p['w']
            shape(rrect(w * .8, w * 1.2, w * .1), .004, mat(CREAM, .5), (0, 0, .014), (0, 0, 0), g, .001)
            shape(rrect(w * .72, w * 1.12, w * .08), .004, mat(c, .45), (0, 0, .018), (0, 0, 0), g, .001)
            if t == 'turn':
                for s in (0, 180):
                    a = group((0, 0, .026), (0, 0, s + 45), g)
                    shape([(-.3, .05), (.08, .05), (.08, -.06), (.34, .13), (.08, .32), (.08, .21), (-.3, .21)], .004, mat(CREAM, .5), rot=(0, 0, 0), parent=a, r=.001)
            else:
                text(t, w * .95, .006, mat(CREAM, .5), (0, -.02, .026), (0, 0, 0), g, .001)
            return g
        return make
    fan([sym('7', RED), sym('turn', YEL), sym('3', GRN), sym('+2', BLU)], 17, 58, (0, .3, 0), 1.08)


@scene(pitch=30)
def prezident():
    fan(['Qs', 'Kd', 'As'], 20, 64, (0, .75, 0), 1.2)
    n, pts = 5, []
    g = group((0, -.45, 0))
    lathe([(.56, 0), (.6, 0), (.62, .17), (.58, .17), (.56, 0)], gold(), parent=g)
    for i in range(8):
        a = i / 8 * 360
        h = group((0, 0, .15), (0, 0, a), g)
        shape([(-.235, 0), (.235, 0), (0, .5)], .04, gold(), (0, -.585, 0), (80, 0, 0), h, .012)
        ball(.07, gold(), (0, -.67, .5), h)
        ball(.055, mat(RED if i % 2 else BLU, .1, coat=1), (0, -.615, -.06), h)
    lathe([(.0, .02), (.5, .06), (.5, .2), (.3, .42), (0, .48)], mat('#a3203a', .85, 0, 0), parent=g)


@scene(pitch=38)
def clovece():
    box((3, 2.1, .1), mat('#f6e3b4', .5), (0, 0, 0), r=.04)
    fields = [(-1.2 + i * .48, -.2, CREAM) for i in range(6)] + [(-1.2 + i * .48, .74, CREAM) for i in range(6)] + [(1.2, .27, RED), (-1.2, .27, BLU)] + [(-1.2 + i * .48, -.76, GRN if i < 4 else CREAM) for i in range(4)]
    for x, y, c in fields:
        cyl(.19, .02, mat(INK, .6), (x, y, .1), r=.003)
        cyl(.165, .026, mat(c, .5), (x, y, .1), r=.003)
    peg(RED, (-.72, -.2, .12), 1.02)
    peg(YEL, (-1.2, .74, .12), 1.02)
    peg(GRN, (.24, .74, .12), 1.02)
    peg(BLU, (.72, -.2, .12), 1.02)
    die(6, (1.0, -.82, .1), .56, (0, 0, 24))


@scene(pitch=34)
def monopoly():
    cols = [('#8f4ab8', -1.2), ('#29a3c9', -.4), ('#e8762c', .4), (RED, 1.2)]
    for c, x in cols:
        box((.78, 1.25, .08), mat('#f3ecd4', .55), (x, 0, 0), r=.015)
        box((.78, .34, .1), mat(c, .45), (x, .455, 0), r=.015)
    for x, z in ((-1.38, 0), (-1.02, 0), (-.4, 0)):
        g = group((x, .45, .1))
        box((.27, .27, .22), mat('#2c9a4b', .35), parent=g, r=.01)
        shape([(-.17, 0), (.17, 0), (0, .16)], .28, mat('#237f3d', .35), (0, 0, .21), (90, 0, 0), g, .01)
    g = group((.4, .5, .1))
    box((.5, .34, .62), mat('#d3322b', .35), parent=g, r=.015)
    shape([(-.3, 0), (.3, 0), (0, .24)], .36, mat('#ad211b', .35), (0, 0, .61), (90, 0, 0), g, .015)
    for i in range(3):
        for j in range(2):
            box((.1, .02, .12), mat('#ffe9a8', .3), (-.15 + i * .15, -.17, .14 + j * .22), parent=g, r=.003)
    r = random.Random(3)
    for i in range(9):
        cyl(.25, .06, gold(), (1.18 + r.uniform(-.02, .02), -.2 + r.uniform(-.02, .02), .08 + i * .064), r=.015)
    for i in range(4):
        cyl(.25, .06, gold(), (.72 + r.uniform(-.02, .02), -.42, .08 + i * .064), r=.015)
    for i, (c, a) in enumerate((('#8ecf9b', -14), ('#f1a7b0', -4), ('#a9cdf0', 8))):
        b = group((-.85, -.36, .09 + i * .03), (0, 0, a))
        box((1.05, .52, .018), paper(c), parent=b, r=.004)
        cyl(.17, .022, paper(), parent=b, r=.003)


@scene(pitch=36)
def kocky():
    g = group((-1.0, .35, .7), (0, 97, -16))
    lathe([(0, 0), (.52, 0), (.6, .06), (.68, 1.2), (.72, 1.26), (.68, 1.3), (.62, 1.24), (.54, .12), (0, .1)], mat('#9c3b1f', .55), (0, 0, -.45), parent=g)
    for z in (.12, 1.05):
        ring(.565 + z * .065, .025, gold(), (0, 0, z - .45), parent=g)
    die(6, (.35, .35, 0), .56, (0, 0, 15))
    die(6, (1.1, .5, 0), .56, (0, 0, -20))
    die(6, (.75, -.3, 0), .56, (0, 0, 38))
    die(5, (0, -.45, 0), .56, (0, 0, -12), mat(RED, .25), mat(CREAM, .4))
    die(6, (1.55, -.2, 0), .56, (0, 0, 8))


@scene(pitch=50)
def pexeso():
    def cherry(x, y):
        g = group((x, y, .1))
        for dx, dy in ((-.13, -.12), (.15, -.16)):
            ball(.135, mat('#d3202f', .15, coat=1), (dx, dy, .06), g, (1, 1, .7))
            tube([(dx, dy + .1, .08), (dx * .7, .1, .09), (.05, .24, .06)], .015, mat('#4c7a22', .5), parent=g)
        shape([(.05, .24), (.16, .16), (.3, .2), (.22, .3), (.12, .31)], .03, mat('#3f9b36', .5), (0, 0, .06), (0, 0, 0), g, .01)
    for i in range(4):
        for j in range(3):
            x, y = (i - 1.5) * .84, (j - 1) * .84
            if (i, j) in ((1, 1), (3, 0)):
                box((.76, .76, .08), paper('#fff8e6'), (x, y, 0), r=.03)
                cherry(x, y)
            else:
                box((.76, .76, .08), mat('#2b57b5', .4), (x, y, 0), r=.03)
                shape([(0, .24), (.24, 0), (0, -.24), (-.24, 0)], .01, mat('#cfe0ff', .5), (x, y, .083), (0, 0, 0), None, .004)
                shape([(0, .12), (.12, 0), (0, -.12), (-.12, 0)], .012, mat(YEL, .5), (x, y, .09), (0, 0, 0), None, .004)


@scene(pitch=46)
def piskvorky():
    box((3.1, 2.4, .1), mat('#fdf8ea', .55), r=.04)
    for i in range(6):
        box((.02, 2.3, .012), mat('#7fa0d8', .6), (-1.25 + i * .5, 0, .1), r=.002)
    for i in range(5):
        box((3.0, .02, .012), mat('#7fa0d8', .6), (0, -1 + i * .5, .1), r=.002)
    def x(i, j):
        for a in (45, -45):
            box((.5, .12, .13), mat(RED, .3), (-1 + i * .5, -.75 + j * .5, .1), (0, 0, a), .035)
    def o(i, j):
        ring(.155, .058, mat(BLU, .3), (-1 + i * .5, -.75 + j * .5, .16))
    for q in ((0, 0), (1, 1), (2, 2), (3, 3), (3, 1)):
        x(*q)
    for q in ((1, 2), (2, 1), (0, 2), (4, 2), (2, 0)):
        o(*q)
    tube([(-1.28, -1.02, .3), (.78, 1.02, .3)], .035, mat(YEL, .3), smooth=False)


@scene(pitch=34)
def lodicky():
    box((3.2, 2.2, .16), mat('#2a83c4', .18, coat=.8), r=.05)
    for i in range(7):
        box((.018, 2.1, .008), mat('#bfe3fa', .5), (-1.5 + i * .5, 0, .16), r=.002)
    for i in range(5):
        box((3.1, .018, .008), mat('#bfe3fa', .5), (0, -1 + i * .5, .16), r=.002)
    g = group((-.1, .22, .12), (0, 0, 8))
    hull = [(-1.15, .2), (-1.0, .26), (.6, .26), (1.05, .12), (1.3, 0), (1.05, -.12), (.6, -.26), (-1.0, -.26), (-1.15, -.2)][::-1]
    shape(hull, .3, mat('#8b96a5', .45), (0, 0, .18), (0, 0, 0), g, .03)
    shape([(x * .99, y * .99) for x, y in hull], .05, mat('#a9493a', .5), (0, 0, .03), (0, 0, 0), g, .02)
    box((.8, .34, .22), mat('#b9c2cd', .45), (-.1, 0, .34), parent=g)
    box((.42, .26, .22), mat('#d5dbe2', .45), (-.05, 0, .54), parent=g)
    cyl(.1, .36, mat('#7b8594', .45), (-.36, 0, .54), parent=g)
    cyl(.03, .5, mat('#5c6675', .45), (.02, 0, .74), parent=g, r=.005)
    for px, s in ((.62, 1), (-.8, -1)):
        cyl(.15, .12, mat('#6f7a89', .45), (px, 0, .36), parent=g, r=.03)
        for y in (-.06, .06):
            tube([(px, y, .44), (px + s * .36, y, .5)], .024, mat('#5c6675', .45), parent=g, smooth=False)
    def pin(c, x, y):
        cyl(.05, .2, mat(c, .3), (x, y, .16), r=.01)
        ball(.11, mat(c, .3), (x, y, .42))
    pin(RED, -1.25, -.75)
    pin(CREAM, -.25, -.75)
    pin(RED, 1.25, -.75)
    pin(CREAM, .75, -.75)


@scene(pitch=52)
def scrabble():
    box((3.3, 2.75, .1), mat('#e9ddc4', .6), (0, -.32, 0), r=.03)
    for i in range(5):
        for j in range(4):
            box((.6, .6, .01), mat('#d3c3a0', .6), ((i - 2) * .64, .64 - j * .64, .1), r=.004)
    for i, c in enumerate('SLOVO'):
        tile(c, ((i - 2) * .64, -.31, .21), (-90, 0, 0), .58, '#2b6e8f', CREAM)
    for j, c in ((0, 'H'), (2, 'R'), (3, 'A')):
        tile(c, (0, .33 - j * .64, .21), (-90, 0, 0), .58, '#c8781f', CREAM)


@scene(pitch=26)
def kviz():
    text('?', 2.5, .42, mat(YEL, .22, coat=.8), (0, .3, .86), r=.05)
    for t, c, x, y, a in (('A', RED, -1.28, .0, 14), ('B', BLU, -.72, -.62, 6), ('C', GRN, .72, -.62, -6), ('D', '#8a4fc0', 1.28, .0, -14)):
        tile(t, (x, y, 0), (-8, 0, a), .62, c, '#ffffff')


@scene(pitch=30)
def obesenec():
    w = wood('#c18a4d', '#8f5a2a')
    box((2.7, 1.15, .16), w, r=.03)
    box((.2, .2, 2.38), w, (-.85, .15, .14), r=.02)
    box((1.75, .2, .2), w, (-.12, .15, 2.5), r=.02)
    g = group((-.8, .15, 1.95))
    box((.15, .14, .95), w, (0, 0, 0), (0, 42, 0), r=.02, parent=g)
    rope = mat('#e6cd98', .8, 0, 0)
    tube([(.45, .15, 2.5), (.45, .15, 1.95)], .045, rope, smooth=False)
    for i in range(4):
        ring(.075, .038, rope, (.45, .15, 1.95 - i * .065))
    tube([(.45, .15, 1.75), (.22, .15, 1.5), (.24, .15, 1.2), (.45, .15, 1.08), (.66, .15, 1.2), (.68, .15, 1.5)], .045, rope, cyclic=True)
    for i, (c, f) in enumerate((('S', '#fff3d6'), ('L', '#fff3d6'), ('?', YEL), ('V', '#fff3d6'), ('O', '#fff3d6'))[:5]):
        tile(c, (-1.1 + i * .55, -.72, 0), (-12, 0, 0), .5, f)


@scene(pitch=30)
def futbal():
    ball(.92, mat('#262a38', .22, coat=.9), (-.25, .1, .92))
    g = group((-.25, .1, .92), (14, 20, 0))
    cyl(.27, .22, mat('#454b5e', .35), (0, 0, .85), parent=g)
    tube([(0, 0, 1.0), (.08, 0, 1.3), (.35, 0, 1.38), (.52, .02, 1.22)], .045, mat('#dcc48f', .8, 0, 0), parent=g)
    s = group((.55, .02, 1.2), parent=g)
    r = random.Random(5)
    for i in range(11):
        a, b = r.uniform(0, 360), r.uniform(-40, 80)
        h = group(rot=(0, -b, a), parent=s)
        lathe([(0, 0), (.035, .1), (0, .28 + r.uniform(0, .18))], mat('#ffb52e' if i % 3 else '#fff0b0', .5, glow=3), parent=h)
    ball(.11, mat('#fff3c4', .5, glow=4), parent=s)
    text('5', .95, .02, mat('#ff5a3c', .5, glow=1.2), (-.42, -.8, .92), (82, 0, -10), r=.004)
    tile('S', (.62, -.72, 0), (-10, 0, 12), .56)
    tile('A', (1.24, -.55, 0), (-10, 0, -8), .56)


@scene(pitch=34)
def mesto():
    tile('M', (0, .35, 0), (-6, 0, 0), 1.35, YEL, INK)
    peg(RED, (-1.25, .1, 0), 1.15, mat('#f6cfa5', .5))
    house((1.3, .15, 0), '#f3e6c8', '#c0492f', .85, .6)
    g = group((-.62, -.72, 0))
    fur = mat('#e58a2c', .6)
    ball(.25, fur, (0, 0, .24), g, (1.45, .9, .95))
    ball(.2, fur, (-.36, -.06, .5), g)
    for y in (-.1, .1):
        lathe([(0, .16), (.07, 0)], fur, (-.36 + y, -.06, .64), parent=g)
        ball(.028, mat(INK, .2), (-.36 + y * .75, -.25, .53), g)
    ball(.03, mat('#b43a3a', .4), (-.36, -.265, .46), g)
    tube([(.3, .02, .3), (.52, .02, .42), (.52, .02, .72), (.42, .02, .82)], .055, fur, parent=g)
    for x in (-.24, .24):
        for y in (-.1, .1):
            cyl(.065, .16, fur, (x, y, 0), parent=g)
    c = group((.72, -.7, 0))
    lathe([(0, 0), (.24, 0), (.29, .5), (.25, .5), (.21, .06), (0, .05)], mat('#2f6fd0', .25, coat=.8), parent=c)
    ring(.15, .045, mat('#2f6fd0', .25, coat=.8), (.33, 0, .27), (90, 0, 0), c)
    cyl(.24, .01, mat('#3a2113', .2), (0, 0, .4), parent=c, r=.001)


@scene(pitch=26)
def spion():
    skin = mat('#f0c29a', .55)
    lathe([(0, 0), (.78, 0), (.8, .12), (.62, .55), (.36, .78), (.3, .9), (0, .9)], mat('#c9a469', .7, 0, 0), (-.25, .2, 0))
    ball(.52, skin, (-.25, .2, 1.22), None, (1, .95, 1.08))
    for s in (-1, 1):
        shape([(0, 0), (s * .3, .1), (s * .42, .42), (s * .1, .5)][::s], .07, mat('#b38c50', .7, 0, 0), (-.25, -.24, .5), (78, 0, 0), None, .02)
        ball(.17, mat('#14161f', .08, coat=1), (-.25 + s * .2, -.27, 1.27), None, (1.05, .35, .85))
    tube([(-.32, -.33, 1.3), (-.18, -.33, 1.3)], .03, mat('#14161f', .2), smooth=False)
    ball(.08, skin, (-.25, -.33, 1.13))
    fedora((-.25, .2, 1.42), '#4d5468', '#1f2230', .86, (-6, 0, 0))
    g = group((1.05, -.45, .95), (0, 28, -14))
    ring(.48, .07, gold(), rot=(90, 0, 0), parent=g)
    glass = mat('#cfe8ff', .05)
    cyl(.46, .03, glass, (0, .015, 0), (90, 0, 0), g, .01)
    text('?', .75, .03, mat(RED, .4), (0, -.04, 0), parent=g, r=.006)
    cyl(.09, .75, wood('#7c4522', '#5a2f15'), (0, 0, -1.28), parent=g, r=.04)


@scene(pitch=26)
def klamar():
    skin = mat('#f2c79c', .5)
    lathe([(0, 0), (.62, 0), (.64, .1), (.46, .5), (.24, .72), (0, .74)], mat(RED, .5), (-.55, .2, 0))
    box((.5, .16, .2), mat(YEL, .5), (-.5, -.14, .56), r=.06)
    ball(.56, skin, (-.55, .2, 1.2))
    g = group((-.4, -.24, 1.2), (0, 82, -22))
    lathe([(0, 0), (.105, 0), (.1, 1.55), (.12, 1.62), (.1, 1.74), (0, 1.78)], wood('#e8b67e', '#d59b5c'), parent=g)
    shape([(0, 0), (.16, .1), (.34, .06), (.22, -.06)], .02, mat('#4aa53c', .5), (-.06, 0, 1.25), (90, 180, 0), g, .008)
    for x in (-.74, -.22):
        ball(.115, mat('#ffffff', .2), (x, -.29, 1.36), None, (1, .5, 1.15))
        ball(.055, mat(INK, .15), (x + .03, -.355, 1.36), None, (1, .5, 1))
    tube([(x, -.345 + abs(x + .5) * .15, y) for x, y in arc(-.5, 1.05, .2, 205, 335, 10)], .022, mat('#9a3a2c', .5))
    lathe([(0, .62), (.05, .58), (.42, .05), (.52, .03), (.52, 0), (0, 0)], mat('#2f7d4f', .6), (-.6, .25, 1.6), (-8, -10, 0))
    ball(.08, mat(YEL, .4), (-.72, .3, 2.24))


@scene(pitch=30)
def pravdy():
    def plate(c, x, y, a, ok):
        g = group((x, y, .56), (-10, 0, a))
        cyl(.55, .16, mat(c, .3), (0, .08, 0), (90, 0, 0), g, .05)
        w = mat('#ffffff', .4)
        if ok:
            tube([(-.25, -.12, .02), (-.07, -.12, -.17), (.27, -.12, .22)], .06, w, parent=g, smooth=False)
        else:
            for s in (-1, 1):
                tube([(-.2, -.12, -.2 * s), (.2, -.12, .2 * s)], .06, w, parent=g, smooth=False)
    plate(GRN, -1.12, .3, 14, True)
    plate(RED, 0, -.25, 0, False)
    plate(GRN, 1.12, .3, -14, True)


@scene(pitch=26)
def mafia():
    moon = arc(0, 0, .62, 60, 300, 32) + arc(.3, 0, .55, 282, 78, 32)
    shape(moon, .14, mat('#ffe08a', .4, glow=.55), (1.05, .7, 1.75), (90, 0, 0), None, .03)
    house((-1.3, .45, 0), '#4a5684', '#2b3157', .8, .75)
    house((-.45, .75, 0), '#5a6698', '#343b66', .75, 1.1, '#ffd25e')
    house((.45, .6, 0), '#46517d', '#2b3157', .8, .65)
    house((1.25, .5, 0), '#59659a', '#343b66', .75, .85)
    fedora((0, -.55, 0), '#20222e', RED, .82, (0, 0, 0))
    for x in (-1.25, 1.2):
        peg('#7c88b8', (x, -.5, 0), .7)


@scene(pitch=34)
def kreslenie():
    g = group((0, 0, 0), (0, 0, -6))
    box((2.7, 1.95, .05), paper(), parent=g, r=.01)
    tube([(-1.15, -.55, .06), (-.5, -.5, .06), (.2, -.56, .06), (1.1, -.5, .06)], .03, mat('#3a9a48', .6), parent=g)
    ink = mat('#2b59b8', .6)
    tube([(-.75, -.48, .06), (-.76, .1, .06), (-.02, .12, .06), (0, -.5, .06)], .032, ink, parent=g, smooth=False)
    tube([(-.9, .08, .06), (-.38, .55, .06), (.14, .1, .06)], .036, mat(RED, .6), parent=g, smooth=False)
    tube([(-.5, -.48, .06), (-.5, -.15, .06), (-.27, -.15, .06), (-.27, -.48, .06)], .026, ink, parent=g, smooth=False)
    sun = mat('#f0a31a', .6)
    tube([(.75 + .2 * math.cos(i * math.tau / 10), .45 + .2 * math.sin(i * math.tau / 10), .06) for i in range(10)], .036, sun, parent=g, cyclic=True)
    for i in range(8):
        a = i * math.tau / 8
        tube([(.75 + .3 * math.cos(a), .45 + .3 * math.sin(a), .06), (.75 + .44 * math.cos(a), .45 + .44 * math.sin(a), .06)], .03, sun, parent=g, smooth=False)
    pencil(YEL, 1.5, (.62, -.5, .06), (-24, 36, 0))


@scene(pitch=20)
def tabu():
    bubble(2.5, 1.55, mat(CREAM, .4), (0, .3, 1.35))
    for i, w in enumerate((1.2, 1.55, .95)):
        shape(rrect(w, .15, .07), .03, mat('#8d94b4', .5), (0, .17, 1.72 - i * .34), r=.005)
    ring(.72, .13, mat(RED, .25, coat=.8), (.62, -.25, .95), (90, 0, 0))
    tube([(.62 - .5, -.25, .95 + .5), (.62 + .5, -.25, .95 - .5)], .115, mat(RED, .25, coat=.8), smooth=False)


@scene(pitch=24)
def ktosom():
    skin = mat('#f2c79c', .5)
    def head(x, y, c, note, col, look):
        lathe([(0, 0), (.56, 0), (.58, .1), (.42, .45), (.22, .64), (0, .66)], mat(c, .5), (x, y, 0))
        ball(.52, skin, (x, y, 1.08))
        g = group((x, y, 1.08), (0, 0, look))
        for s in (-.17, .17):
            ball(.06, mat(INK, .15), (s, -.5, .02), g, (1, .5, 1.2))
        tube([(x, -.5 + abs(x) * .12, y) for x, y in arc(0, -.12, .17, 205, 335, 10)], .02, mat('#9a3a2c', .5), parent=g)
        n = group((0, -.5, .16), (-14, 0, 4), g)
        box((.66, .03, .56), paper(col), parent=n, r=.008)
        text(note, .56, .012, mat(INK, .6), (0, -.022, .28), parent=n, r=.003)
    head(-.72, .1, '#2f8f86', '?', '#ffe06a', 12)
    head(.72, .1, '#b2457a', '?', '#ffb1c4', -12)


@scene(pitch=28)
def vety():
    g = group((-.1, .35, .1), (74, 0, 0))
    shape(rrect(2.9, 1.5, .14), .05, paper(), (0, .78, 0), (0, 0, 0), g, .01)
    dark = mat('#6a7196', .6)
    def line(x, y, w, m=dark, h=.13):
        shape(rrect(w, h, h * .45), .02, m, (x, y, .045), (0, 0, 0), g, .004)
    line(-.72, 1.2, 1.0)
    line(.55, 1.2, 1.2)
    line(-.95, .82, .55)
    line(.38, .72, 1.75, mat(RED, .4), .07)
    line(-.45, .4, 1.55)
    f = group((1.18, -.45, .56), (0, 0, -10))
    ball(.56, mat('#ffc933', .25, coat=.8), parent=f)
    for s in (-1, 1):
        tube([(s * .2 - .1, -.525, .1), (s * .2, -.53, .2), (s * .2 + .1, -.525, .1)], .032, mat('#4a2608', .4), parent=f)
    m = shape(arc(0, 0, .29, 180, 360, 20), .05, mat('#6d1a12', .5), (0, -.5, -.06), (84, 0, 0), f, .02)
    shape([(-.23, -.01), (-.23, -.08), (.23, -.08), (.23, -.01)], .03, mat('#ffffff', .4), (0, -.545, -.05), (84, 0, 0), f, .01)
    pencil('#2f9e55', 1.0, (-1.3, -.62, .1), (0, 90, 14))


@scene(pitch=32)
def postreh():
    lathe([(0, 0), (1.15, 0), (1.2, .08), (1.12, .34), (0, .36)], mat('#343a52', .45), (-.2, 0, 0))
    ring(.86, .06, mat('#c9ced8', .25, 1, 0), (-.2, 0, .36))
    lathe([(.8, .32), (.8, .5), (.72, .66), (.45, .78), (0, .82)], mat('#36c566', .15, coat=1, glow=.35), (-.2, 0, 0))
    bolt = [(.18, .95), (-.42, .02), (-.08, .02), (-.24, -.8), (.45, .24), (.1, .24), (.48, .95)][::-1]
    shape([(x * 1.0, y * 1.0) for x, y in bolt], .2, mat(YEL, .22, coat=.8), (1.12, -.35, .92), (84, 6, -8), None, .04)


if __name__ == '__main__':
    k.TEX, out = os.path.abspath(sys.argv[1]), os.path.abspath(sys.argv[2])
    k.FONT = os.path.join(k.TEX, 'pismo.ttf')
    small = os.environ.get('NAHLAD')
    for name in sys.argv[3:] or SCENES:
        reset()
        if small:
            bpy.context.scene.cycles.samples = 20
        SCENES[name]()
        shot(os.path.join(out, name + '.png'), size=(320, 240) if small else (480, 360), **VIEW[name])
        print('HOTOVO', name, flush=True)
