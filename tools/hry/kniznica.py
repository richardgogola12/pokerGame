"""Spoločné kocky stavebnice pre obrázky hier: materiály, tvary, svetlo a kamera. Používa sa z hry.py."""
import math, os
import bpy
from mathutils import Euler, Matrix, Vector

TEX = FONT = None
D = math.radians


def reset():
    bpy.ops.wm.read_factory_settings(use_empty=True)
    s = bpy.context.scene
    s.render.engine = 'CYCLES'
    s.cycles.samples = 72
    s.cycles.use_denoising = True
    s.cycles.max_bounces = 5
    s.render.film_transparent = True
    s.render.resolution_x, s.render.resolution_y = 480, 360
    s.view_settings.view_transform = 'Standard'
    w = bpy.data.worlds.new('w')
    s.world = w
    w.use_nodes = True
    w.node_tree.nodes['Background'].inputs[0].default_value = (.86, .9, 1, 1)
    w.node_tree.nodes['Background'].inputs[1].default_value = .42
    light('key', (-3.6, -2.6, 6.2), 400, 1.5, (1, .95, .86))
    light('rim', (4.2, 3.2, 3.6), 210, 1.6, (.8, .88, 1))


def light(name, loc, power, size, color):
    d = bpy.data.lights.new(name, 'AREA')
    d.energy, d.size, d.color = power, size, color
    o = bpy.data.objects.new(name, d)
    o.location = loc
    o.rotation_euler = (Vector((0, 0, .7)) - Vector(loc)).to_track_quat('-Z', 'Y').to_euler()
    bpy.context.collection.objects.link(o)


def lin(hexa):
    v = [int(hexa[i:i + 2], 16) / 255 for i in (1, 3, 5)]
    return tuple(c / 12.92 if c <= .04045 else ((c + .055) / 1.055) ** 2.4 for c in v) + (1,)





def mat(color, rough=.38, metal=0, coat=.25, glow=0):
    key = (color, rough, metal, coat, glow)
    m = bpy.data.materials.get(str(key))
    if m:
        return m
    m = bpy.data.materials.new(str(key))
    m.use_nodes = True
    p = m.node_tree.nodes['Principled BSDF'].inputs
    p['Base Color'].default_value = lin(color)
    p['Roughness'].default_value = rough
    p['Metallic'].default_value = metal
    p['Coat Weight'].default_value = coat
    if glow:
        p['Emission Color'].default_value = lin(color)
        p['Emission Strength'].default_value = glow
    return m


def gold():
    return mat('#f0b53a', .24, 1, 0)


def paper(c='#fffaf0'):
    return mat(c, .8, 0, 0)


def wood(a='#c98d4e', b='#a5682f', scale=3.0):
    name = f'wood{a}{b}{scale}'
    m = bpy.data.materials.get(name)
    if m:
        return m
    m = bpy.data.materials.new(name)
    m.use_nodes = True
    t = m.node_tree
    p = t.nodes['Principled BSDF']
    p.inputs['Roughness'].default_value = .5
    p.inputs['Coat Weight'].default_value = .15
    co, mp = t.nodes.new('ShaderNodeTexCoord'), t.nodes.new('ShaderNodeMapping')
    mp.inputs['Scale'].default_value = (scale * .35, scale * 2.2, scale * 2.2)
    no, ra = t.nodes.new('ShaderNodeTexNoise'), t.nodes.new('ShaderNodeValToRGB')
    no.inputs['Scale'].default_value = 2.4
    no.inputs['Detail'].default_value = 5
    ra.color_ramp.elements[0].position, ra.color_ramp.elements[1].position = .36, .66
    ra.color_ramp.elements[0].color, ra.color_ramp.elements[1].color = lin(b), lin(a)
    t.links.new(co.outputs['Object'], mp.inputs[0])
    t.links.new(mp.outputs[0], no.inputs['Vector'])
    t.links.new(no.outputs['Fac'], ra.inputs[0])
    t.links.new(ra.outputs[0], p.inputs['Base Color'])
    return m


def put(o, m, loc=(0, 0, 0), rot=(0, 0, 0), parent=None, smooth=True):
    if o.name not in bpy.context.collection.objects:
        bpy.context.collection.objects.link(o)
    o.location = loc
    o.rotation_euler = [D(a) for a in rot]
    if m and hasattr(o.data, 'materials'):
        o.data.materials.clear()
        o.data.materials.append(m)
    if parent:
        o.parent = parent
    if smooth and o.type == 'MESH':
        o.data.shade_smooth()
    return o


def group(loc=(0, 0, 0), rot=(0, 0, 0), parent=None):
    return put(bpy.data.objects.new('g', None), None, loc, rot, parent)


def bevel(o, width, seg=4):
    b = o.modifiers.new('b', 'BEVEL')
    b.width, b.segments, b.limit_method, b.angle_limit = width, seg, 'ANGLE', D(40)
    n = o.modifiers.new('n', 'WEIGHTED_NORMAL')
    n.keep_sharp = True
    return o


def _op(fn, **k):
    fn(**k)
    return bpy.context.object


def box(size, m, loc=(0, 0, 0), rot=(0, 0, 0), r=.05, parent=None):
    """Kváder; loc je stred spodnej steny."""
    v = [(x * size[0] / 2, y * size[1] / 2, z * size[2]) for x in (-1, 1) for y in (-1, 1) for z in (0, 1)]
    f = [(0, 1, 3, 2), (4, 6, 7, 5), (0, 4, 5, 1), (2, 3, 7, 6), (0, 2, 6, 4), (1, 5, 7, 3)]
    d = bpy.data.meshes.new('box')
    d.from_pydata(v, [], f)
    return bevel(put(bpy.data.objects.new('box', d), m, loc, rot, parent), min(r, min(size) * .49))


def lathe(profile, m, loc=(0, 0, 0), rot=(0, 0, 0), parent=None, n=72, r=0):
    """Rotačné teleso z profilu [(polomer, výška), …]."""
    v, f, k = [], [], len(profile)
    for i in range(n):
        a = i / n * math.tau
        v += [(p[0] * math.cos(a), p[0] * math.sin(a), p[1]) for p in profile]
    for i in range(n):
        j = (i + 1) % n
        f += [(i * k + q, j * k + q, j * k + q + 1, i * k + q + 1) for q in range(k - 1)]
    d = bpy.data.meshes.new('lathe')
    d.from_pydata(v, [], f)
    d.validate()
    o = put(bpy.data.objects.new('lathe', d), m, loc, rot, parent)
    w = o.modifiers.new('w', 'WELD')
    w.merge_threshold = .0005
    return bevel(o, r or .001, 3)


def cyl(rad, h, m, loc=(0, 0, 0), rot=(0, 0, 0), parent=None, r=.04):
    return lathe([(0, 0), (rad, 0), (rad, h), (0, h)], m, loc, rot, parent, r=r)


def ball(rad, m, loc=(0, 0, 0), parent=None, scale=(1, 1, 1), rot=(0, 0, 0)):
    o = put(_op(bpy.ops.mesh.primitive_uv_sphere_add, segments=48, ring_count=32, radius=rad), m, loc, rot, parent)
    o.scale = scale
    return o


def ring(rad, thick, m, loc=(0, 0, 0), rot=(0, 0, 0), parent=None):
    return put(_op(bpy.ops.mesh.primitive_torus_add, major_radius=rad, minor_radius=thick, major_segments=72, minor_segments=20), m, loc, rot, parent)


def _curve(o, m, loc, rot, parent, depth, r):
    o.data.extrude, o.data.bevel_depth, o.data.bevel_resolution = depth / 2, r, 3
    return put(o, m, loc, rot, parent)


def shape(points, depth, m, loc=(0, 0, 0), rot=(90, 0, 0), parent=None, r=.03, holes=()):
    """Vytiahnutý rovinný obrys; bez otočenia leží v rovine xy."""
    d = bpy.data.curves.new('s', 'CURVE')
    d.dimensions, d.fill_mode = '2D', 'BOTH'
    for ring_ in (points, *holes):
        s = d.splines.new('POLY')
        s.points.add(len(ring_) - 1)
        for p, q in zip(s.points, ring_):
            p.co = (q[0], q[1], 0, 1)
        s.use_cyclic_u = True
    return _curve(bpy.data.objects.new('s', d), m, loc, rot, parent, depth, r)


def tube(points, rad, m, loc=(0, 0, 0), rot=(0, 0, 0), parent=None, smooth=True, cyclic=False):
    d = bpy.data.curves.new('t', 'CURVE')
    d.dimensions, d.bevel_depth, d.bevel_resolution, d.use_fill_caps = '3D', rad, 6, True
    s = d.splines.new('BEZIER' if smooth else 'POLY')
    if smooth:
        s.bezier_points.add(len(points) - 1)
        for p, q in zip(s.bezier_points, points):
            p.co, p.handle_left_type, p.handle_right_type = q, 'AUTO', 'AUTO'
    else:
        s.points.add(len(points) - 1)
        for p, q in zip(s.points, points):
            p.co = (*q, 1)
    s.use_cyclic_u = cyclic
    return put(bpy.data.objects.new('t', d), m, loc, rot, parent)


def text(t, size, depth, m, loc=(0, 0, 0), rot=(90, 0, 0), parent=None, r=.02, font=None):
    """Text na stred; bez otočenia leží v rovine xy."""
    d = bpy.data.curves.new('x', 'FONT')
    d.body, d.size, d.align_x, d.align_y = t, size, 'CENTER', 'CENTER'
    d.font = bpy.data.fonts.load(font or FONT, check_existing=True)
    return _curve(bpy.data.objects.new('x', d), m, loc, rot, parent, depth, r)


def arc(cx, cy, rad, a, b, n=16):
    return [(cx + rad * math.cos(D(a + (b - a) * i / n)), cy + rad * math.sin(D(a + (b - a) * i / n))) for i in range(n + 1)]


def rrect(w, h, r, cx=0, cy=0):
    x, y = w / 2 - r, h / 2 - r
    return arc(cx + x, cy + y, r, 0, 90, 8) + arc(cx - x, cy + y, r, 90, 180, 8) + arc(cx - x, cy - y, r, 180, 270, 8) + arc(cx + x, cy - y, r, 270, 360, 8)


def card(tex, loc=(0, 0, 0), rot=(0, 0, 0), parent=None, w=1.0, face=None):
    """Karta s obrázkom z hry; leží lícom hore, loc je jej stred."""
    h = w * 1.425
    g = group(loc, rot, parent)
    shape(rrect(w, h, w * .07), .014, paper('#f4efe4') if not face else mat(face, .45), (0, 0, 0), (0, 0, 0), g, .004)
    if tex:
        pts = rrect(w * .985, h * .985, w * .065)
        d = bpy.data.meshes.new('face')
        d.from_pydata([(x, y, 0) for x, y in pts], [], [tuple(range(len(pts)))])
        uv = d.uv_layers.new()
        for i, l in enumerate(d.loops):
            x, y = pts[l.vertex_index]
            uv.data[i].uv = (x / w + .5, y / h + .5)
        name = 'tex' + tex
        m = bpy.data.materials.get(name)
        if not m:
            m = bpy.data.materials.new(name)
            m.use_nodes = True
            t = m.node_tree
            im = t.nodes.new('ShaderNodeTexImage')
            im.image = bpy.data.images.load(os.path.join(TEX, tex + '.png'))
            t.links.new(im.outputs[0], t.nodes['Principled BSDF'].inputs['Base Color'])
            t.nodes['Principled BSDF'].inputs['Roughness'].default_value = .45
        put(bpy.data.objects.new('face', d), m, (0, 0, .0125), (0, 0, 0), g, False)
    return g


def fan(cards, spread=17, lean=58, loc=(0, .2, 0), w=1.1, radius=1.9, rot=0):
    """Vejár kariet opretý dozadu."""
    g = group(loc, (lean, 0, rot))
    out, n = [], len(cards)
    for i, c in enumerate(cards):
        a = (i - (n - 1) / 2) * spread
        x, y = math.sin(D(a)) * radius, math.cos(D(a)) * radius - radius
        k = dict(parent=g, w=w, loc=(x, y + w * .74, i * .045), rot=(0, 0, -a))
        out.append(c(**k) if callable(c) else card(c, **k))
    return out


def die(n, loc, size=.62, rot=(0, 0, 0), m=None, dot=None, faces=None):
    """Hracia kocka; n je číslo hore, vpredu a vpravo sú jeho susedia."""
    s = size / 2
    g = group((loc[0], loc[1], loc[2] + s), rot)
    box((size,) * 3, m or mat('#fbf7ec', .25), (0, 0, -s), r=size * .16, parent=g)
    front, right = faces or {1: (2, 3), 2: (6, 3), 3: (1, 2), 4: (1, 2), 5: (1, 3), 6: (2, 4)}[n]
    q = s * .5
    spots = {1: [(0, 0)], 2: [(-q, -q), (q, q)], 3: [(-q, -q), (0, 0), (q, q)], 4: [(-q, -q), (q, q), (-q, q), (q, -q)],
             5: [(-q, -q), (q, q), (-q, q), (q, -q), (0, 0)], 6: [(-q, -q), (q, q), (-q, q), (q, -q), (-q, 0), (q, 0)]}
    for num, place in ((n, lambda a, b: (a, b, s)), (front, lambda a, b: (a, -s, b)), (right, lambda a, b: (s, a, b))):
        for a, b in spots[num]:
            p = place(a, b)
            ball(size * .085, dot or mat('#22253a', .4), p, g, tuple(.3 if abs(abs(v) - s) < 1e-6 else 1 for v in p))
    return g


def peg(color, loc, h=1.0, head=None, parent=None):
    """Drevený panáčik."""
    g = group(loc, parent=parent)
    k = h
    lathe([(0, 0), (.27 * k, 0), (.28 * k, .05 * k), (.21 * k, .32 * k), (.12 * k, .56 * k), (.1 * k, .62 * k), (0, .64 * k)], mat(color, .35), parent=g)
    ball(.21 * k, head or mat(color, .35), (0, 0, .78 * k), g)
    return g


def shot(path, pitch=33, yaw=0, margin=1.12, size=(480, 360)):
    s = bpy.context.scene
    s.render.resolution_x, s.render.resolution_y = size
    plane = _op(bpy.ops.mesh.primitive_plane_add, size=40)
    plane.is_shadow_catcher = True
    bpy.context.view_layer.update()
    rot = Euler((D(90 - pitch), 0, D(yaw)))
    inv = rot.to_matrix().inverted()
    lo, hi = Vector((9, 9, 9)), Vector((-9, -9, -9))
    dg = bpy.context.evaluated_depsgraph_get()
    for o in s.objects:
        if o.type in ('MESH', 'CURVE', 'FONT') and o is not plane:
            ev = o.evaluated_get(dg)
            me = ev.to_mesh()
            for v in me.vertices:
                p = inv @ (ev.matrix_world @ v.co)
                for i in range(3):
                    lo[i], hi[i] = min(lo[i], p[i]), max(hi[i], p[i])
            ev.to_mesh_clear()
    c = bpy.data.cameras.new('c')
    c.type = 'ORTHO'
    asp = size[0] / size[1]
    c.ortho_scale = max(hi.x - lo.x, (hi.y - lo.y) * asp) * margin
    cam = bpy.data.objects.new('c', c)
    s.collection.objects.link(cam)
    cam.rotation_euler = rot
    mid = (lo + hi) / 2
    cam.location = rot.to_matrix() @ Vector((mid.x, mid.y - .02 * c.ortho_scale, hi.z + 8))
    s.camera = cam
    s.render.filepath = path
    bpy.ops.render.render(write_still=True)
