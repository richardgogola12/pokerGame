import bpy, gzip, json, math, os
import numpy as np
from mathutils import Vector, Matrix, Quaternion
A='data/'
def pack(f):
    b=gzip.decompress(open(A+f,'rb').read()); n=int.from_bytes(b[4:8],'little'); m=json.loads(b[8:8+n]); o=b[8+n:]
    T={'Float32Array':'<f4','Uint32Array':'<u4','Uint16Array':'<u2','Int16Array':'<i2','Uint8Array':'u1'}
    return m['meta'],{a['name']:np.frombuffer(o,T[a['type']],a['length'],a['offset']) for a in m['arrays']}
bm,ba=pack('base.pack'); tm,ta=pack('targets.pack')
V=ba['positions'].reshape(-1,3).astype(np.float64).copy()
def target(name,w):
    o,n,s=tm['targets'][name]; idx=np.cumsum(ta['idx'][o:o+n].astype(np.int64))
    d=np.stack([np.cumsum((ta[c+'lo'][o:o+n].astype(np.int64)|(ta[c+'hi'][o:o+n].astype(np.int64)<<8)))&65535 for c in 'xyz'],1).astype(np.uint16).astype(np.int16)
    np.add.at(V,idx,d*s*w)
def build(shape, face):
    for k,w in shape+face: target(k,w)
def toB(p): p=np.asarray(p); return np.stack([p[...,0],-p[...,2],p[...,1]],-1)
def polys(a):
    s=a['faceSizes'] if 'faceSizes' in a else np.full(len(a['faceVerts'])//4,4); out=[];c=0
    for n in s: out.append((c,int(n)));c+=int(n)
    return out
def mesh(name,pos,a,mat,skin,arm,skip=None):
    fv=a['faceVerts'];fu=a['faceUVs'];uv=a['uvs'].reshape(-1,2);faces=[];loops=[]
    for c,n in polys(a):
        f=list(dict.fromkeys(int(x) for x in fv[c:c+n]))
        if skip is not None and any(skip[x] for x in f): continue
        if len(f)<3: continue
        faces.append(f)
        seen=set()
        for j in range(n):
            if int(fv[c+j]) in seen: continue
            seen.add(int(fv[c+j])); loops.append(uv[fu[c+j]])
    m=bpy.data.meshes.new(name); m.from_pydata(toB(pos).tolist(),[],faces); l=m.uv_layers.new(); l.data.foreach_set('uv',np.array(loops,np.float32).ravel())
    m.polygons.foreach_set('use_smooth',[True]*len(faces)); m.materials.append(mat)
    o=bpy.data.objects.new(name,m); bpy.context.scene.collection.objects.link(o)
    names=[b['name'] for b in bm['bones']]; g={}
    for v,ws in enumerate(skin):
        for b,w in ws.items():
            if w<.002: continue
            n=names[b]
            if n not in g: g[n]=o.vertex_groups.new(name=n)
            g[n].add([v],w,'REPLACE')
    mod=o.modifiers.new('arm','ARMATURE'); mod.object=arm; mod.use_deform_preserve_volume=True
    return o
def bodyskin():
    off,b,w=ba['wOff'],ba['wBone'],ba['wVal']
    return [{int(b[i]):float(w[i]) for i in range(off[v],off[v+1])} for v in range(len(off)-1)]
def proxy(f):
    m,a=pack(f); r=a['refs'].reshape(-1,3); w=a['weights'].reshape(-1,3); o=a['offsets'].reshape(-1,3).astype(float).copy()
    for i,s in enumerate(m['scale']):
        if s: o[:,i]*=abs(V[int(s[0]),i]-V[int(s[1]),i])/s[2]
    return m,a,(V[r]*w[...,None]).sum(1)+o,r,w
def pskin(r,w,bs):
    out=[]
    for rr,ww in zip(r,w):
        d={}
        for x,y in zip(rr,ww):
            for b,q in bs[x].items(): d[b]=d.get(b,0)+q*max(float(y),0)
        t=sum(d.values()) or 1; out.append({b:q/t for b,q in d.items()})
    return out
def armature():
    J={k:toB(V[np.array(v)].mean(0)) for k,v in bm['joints'].items()}
    a=bpy.data.armatures.new('rig'); o=bpy.data.objects.new('rig',a); bpy.context.scene.collection.objects.link(o); bpy.context.view_layer.objects.active=o
    bpy.ops.object.mode_set(mode='EDIT')
    for b in bm['bones']:
        e=a.edit_bones.new(b['name']); e.head=J[b['head']]; e.tail=J[b['tail']]
        if (e.tail-e.head).length<1e-3: e.tail=e.head+Vector((0,0,.05))
    for b in bm['bones']:
        if b['parent']: a.edit_bones[b['name']].parent=a.edit_bones[b['parent']]
    bpy.ops.object.mode_set(mode='OBJECT'); return o
def img(p,cs='sRGB'):
    i=bpy.data.images.load(os.path.abspath(p if os.path.exists(p) else A+'textures/'+p)); i.colorspace_settings.name=cs; return i
def mat(name,tex,rough=.6,alpha=False,sss=0,bump=0,spec=.5,coat=0,sheen=0,mul=None):
    m=bpy.data.materials.new(name); m.use_nodes=True; n=m.node_tree.nodes; L=m.node_tree.links; p=n['Principled BSDF']
    t=n.new('ShaderNodeTexImage'); t.image=img(tex); c=t.outputs['Color']
    if mul:
        x=n.new('ShaderNodeMix'); x.data_type='RGBA'; x.blend_type='MULTIPLY'; x.inputs[0].default_value=1; L.new(c,x.inputs[6]); x.inputs[7].default_value=(*mul,1); c=x.outputs[2]
    L.new(c,p.inputs['Base Color']); p.inputs['Roughness'].default_value=rough; p.inputs['Specular IOR Level'].default_value=spec
    p.inputs['Coat Weight'].default_value=coat; p.inputs['Sheen Weight'].default_value=sheen
    if alpha: L.new(t.outputs['Alpha'],p.inputs['Alpha'])
    if sss: p.inputs['Subsurface Weight'].default_value=sss; p.inputs['Subsurface Radius'].default_value=(1,.35,.18); p.inputs['Subsurface Scale'].default_value=.06
    if bump:
        b=n.new('ShaderNodeBump'); b.inputs['Strength'].default_value=bump; b.inputs['Distance'].default_value=.02; L.new(t.outputs['Color'],b.inputs['Height']); L.new(b.outputs[0],p.inputs['Normal'])
    return m
