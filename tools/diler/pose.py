exec(open('scene.py').read())
# --- rukávy a ruky ako samostatné objekty
import bmesh
def split(o,test,name):
    n=o.copy(); n.data=o.data.copy(); n.name=name; sc.collection.objects.link(n)
    for ob,keep in((o,False),(n,True)):
        b=bmesh.new(); b.from_mesh(ob.data); uv=b.loops.layers.uv.active
        d=[f for f in b.faces if test(f,uv)!=keep]; bmesh.ops.delete(b,geom=d,context='FACES'); b.to_mesh(ob.data); b.free()
    return n
def sleeve(f,uv):
    u=sum((l[uv].uv for l in f.loops),Vector((0,0)))/len(f.loops); x,y=u.x*500,(1-u.y)*500
    return (157<x<267 and 80<y<235) or (249<x<364 and 290<y<442)
sl=split(suit,sleeve,'rukavy')
rest={b.name:rig.data.bones[b.name].matrix_local.copy() for b in rig.pose.bones}
RH={b.name:rig.data.bones[b.name].head_local.copy() for b in rig.pose.bones}; RT={b.name:rig.data.bones[b.name].tail_local.copy() for b in rig.pose.bones}
hands=split(body,lambda f,uv: abs(f.calc_center_median().x)>abs(RH['lowerarm02.R'].x)-.3 and f.calc_center_median().z>1,'dlane')
exec(open('fuz.py').read())
ARMS=[sl,hands]; BODY=[body,suit,hair,eyes,brow,lash,fuzy()]
def frame(d,n):
    d=d.normalized(); n=(n-d*n.dot(d)).normalized(); return Matrix((d,n,d.cross(n))).transposed()
def setm(name,Q,head):
    pb=rig.pose.bones[name]; pb.matrix=Matrix.Translation(head)@(Q@rest[name].to_3x3()).to_4x4(); bpy.context.view_layer.update()
def reset():
    for pb in rig.pose.bones: pb.matrix_basis=Matrix()
    bpy.context.view_layer.update()
def hand_rest(s):
    w=RH['wrist.'+s]; i=RH['finger2-1.'+s]; p=RH['finger5-1.'+s]; d=RH['finger3-1.'+s]-w
    n=(i-w).cross(p-w); n=n if s=='R' else -n
    return d,n,(p-i)
def arm(s,wrist,d,palm,curl=(.3,.35,.4,.45),thumb=.2,elbow=None,spread=0):
    """wrist poloha zápästia, d smer prstov, palm smer dlane"""
    sg=-1 if s=='R' else 1
    S=rig.pose.bones['upperarm01.'+s].head.copy(); E0,W0,S0=RH['lowerarm01.'+s],RH['wrist.'+s],RH['upperarm01.'+s]
    a=(E0-S0).length; b=(W0-E0).length; W=Vector(wrist); v=W-S; L=min(v.length,(a+b)*.995); v=v.normalized(); W=S+v*L
    c=(a*a+L*L-b*b)/(2*L); h=math.sqrt(max(a*a-c*c,0)); pole=Vector(elbow or (sg*1.,.5,-.9)); pole=(pole-v*pole.dot(v)).normalized(); El=S+v*c+pole*h
    n0=(E0-S0).cross(W0-E0); n1=(El-S).cross(W-El)
    Qu=frame(El-S,n1)@frame(E0-S0,n0).inverted(); Qf=frame(W-El,n1)@frame(W0-E0,n0).inverted()
    d0,p0,lat=hand_rest(s); Qh=frame(Vector(d),Vector(palm))@frame(d0,p0).inverted()
    setm('upperarm01.'+s,Qu,S); setm('upperarm02.'+s,Qu,S+Qu@(RH['upperarm02.'+s]-S0))
    # skrut predlaktia sa rozdelí medzi obe kosti
    rel=(Qf.inverted()@Qh).to_quaternion(); ax=(W0-E0).normalized(); pr=Vector(rel[1:]).dot(ax); tw=Quaternion((rel.w,*(ax*pr))); tw.normalize()
    if tw.w<0: tw.negate()
    t1=Quaternion().slerp(tw,.35).to_matrix(); t2=Quaternion().slerp(tw,.8).to_matrix()
    setm('lowerarm01.'+s,Qf@t1,El); setm('lowerarm02.'+s,Qf@t2,El+Qf@(RH['lowerarm02.'+s]-E0)); setm('wrist.'+s,Qh,W)
    axis=(d0.cross(p0)).normalized()
    for k in range(4):
        for j in range(1,4):
            nm=f'finger{k+2}-{j}.{s}'; m=rest[nm].to_3x3().inverted(); q=Quaternion(m@axis,curl[k]*(1.15 if j==2 else .8))
            if j==1 and spread: q=q@Quaternion(m@p0.normalized(),spread*(k-1.5)*(-sg))
            rig.pose.bones[nm].rotation_mode='QUATERNION'; rig.pose.bones[nm].rotation_quaternion=q
    for j in range(1,4):
        nm=f'finger1-{j}.{s}'; m=rest[nm].to_3x3().inverted(); rig.pose.bones[nm].rotation_mode='QUATERNION'; rig.pose.bones[nm].rotation_quaternion=Quaternion(m@axis,thumb*.6)@Quaternion(m@p0.normalized(),-sg*thumb*.5)
    bpy.context.view_layer.update()
def turn(name,yaw=0,pitch=0,roll=0):
    pb=rig.pose.bones[name]; m=rest[name].to_3x3(); q=Quaternion((0,0,1),yaw)@Quaternion((1,0,0),pitch)@Quaternion((0,1,0),roll)
    pb.rotation_mode='QUATERNION'; pb.rotation_quaternion=(m.inverted()@q.to_matrix()@m).to_quaternion(); bpy.context.view_layer.update()
def look(yaw,pitch,roll=0,eyes=1.):
    rig.pose.bones['neck02'].scale=(1.24,)*3
    for q in 'LR': rig.pose.bones['clavicle.'+q].scale=(.96,.86,.96)
    for n,k in (('neck01',.2),('neck02',.25),('head',.55)): turn(n,yaw*k,pitch*k,roll*k)
    for s in 'LR': turn('eye.'+s,yaw*.45*eyes,pitch*.3*eyes)
def lean(p,y=0): 
    for n in ('spine03','spine02'): turn(n,y/2,p/2)
W,H=448,384
def view(scale=1.):
    cam.sensor_fit='HORIZONTAL'; cam.lens=112; co.location=(0,-34,hz+7.5); at=Vector((0,-1.2,CY)); co.rotation_euler=(at-co.location).to_track_quat('-Z','Y').to_euler()
    sc.render.resolution_x=int(W*scale); sc.render.resolution_y=int(H*scale)
CY=hz-1.55
def shot(path,only=None):
    """only: None celok, 'telo' bez rúk (ich tieň ostane), 'ruky' iba ruky"""
    for o in ARMS: o.visible_camera=only!='telo'; o.is_holdout=False
    for o in BODY: o.is_holdout=only=='ruky'
    sc.render.filepath=os.path.abspath(path); bpy.ops.render.render(write_still=True)
