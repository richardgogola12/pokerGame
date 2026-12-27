# fúzy: niekoľko stoviek zúžených vlasov nad hornou perou
import random
random.seed(4)
def fuzy():
    from mathutils.bvhtree import BVHTree
    bv=BVHTree.FromObject(body,bpy.context.evaluated_depsgraph_get())
    J=lambda n:Vector(toB(V[np.array(bm['joints'][n])].mean(0)))
    hit=lambda x,z:bv.ray_cast(Vector((x,-9,z)),Vector((0,1,0)))
    # špička nosa a štrbina úst z profilu v strede tváre
    zs=np.linspace(hz-.6,hz+.9,300); ys=np.array([ (hit(0.0,z)[0] or Vector((0,9,0))).y for z in zs]); nose=int(np.argmin(ys)); print('nos',zs[nose],ys[nose])
    k=nose
    while k>0 and ys[k-1]>=ys[k]: k-=1
    zb=zs[k]; # pod nosom
    j=k
    while j>0 and ys[j-1]<=ys[j]: j-=1
    zl=zs[j]; print('pod nosom',zb,'pera',zl)
    vs=[];fs=[]
    for i in range(2600):
        sx=random.choice((-1,1)); t=random.random()**.8; x0=.012+t*.2; z0=zb+.012-random.random()*.085-t*.035
        p=hit(sx*x0,z0)[0]
        if not p: continue
        ln=.12+random.random()*.10*(1-.3*t); pts=[]
        for q in range(6):
            u=q/5; x=sx*(x0+ln*u*(.75+.35*t)); z=z0-ln*(.62*u-.42*u*u*(.3+t))*(1.1-.5*t); s=hit(x,z)[0]; y=(s.y if s else p.y)-.012-.05*math.sin(math.pi*min(u*.9+.08,1))*(.6+random.random()*.8)
            pts.append(Vector((x,y,z)))
        base=len(vs); th=.006
        for q,P in enumerate(pts):
            r=th*(1-(q/5)**2*.85)
            for a in range(3): vs.append(P+Vector((0,math.cos(a*2.094)*r,math.sin(a*2.094)*r)))
        for q in range(5):
            for a in range(3): b=base+q*3; fs.append((b+a,b+(a+1)%3,b+3+(a+1)%3,b+3+a))
    m=bpy.data.meshes.new('fuzy'); m.from_pydata(vs,[],fs); mt=bpy.data.materials.new('fuzy'); mt.use_nodes=True; p=mt.node_tree.nodes['Principled BSDF']; p.inputs['Base Color'].default_value=(.045,.022,.012,1); p.inputs['Roughness'].default_value=.5; m.materials.append(mt)
    o=bpy.data.objects.new('fuzy',m); sc.collection.objects.link(o); g=o.vertex_groups.new(name='head'); g.add(range(len(vs)),1,'REPLACE'); d=o.modifiers.new('a','ARMATURE'); d.object=rig; return o
