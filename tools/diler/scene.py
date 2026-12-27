import sys, os; sys.path.insert(0, os.getcwd())
from model import *
import model
bpy.ops.wm.read_factory_settings(use_empty=True)
E='expression/units/caucasian/'
build([('macrodetails/caucasian-male-young',.7),('macrodetails/caucasian-male-old',.3),('macrodetails/universal-male-young-averagemuscle-averageweight',1.),('macrodetails/proportions/male-young-averagemuscle-averageweight-idealproportions',.7)],
 [(E+'mouth-corner-puller',.6),(E+'eye-left-opened-up',.25),(E+'eye-right-opened-up',.25),(E+'eyebrows-left-up',.3),(E+'eyebrows-right-up',.3)])
rig=armature(); bs=bodyskin()
om,oa,op,r,w=proxy('proxies/outfit_toigo_suit_with_jacket_and_bowtie.pack')
skip=np.zeros(len(V),bool); skip[oa['deleteVerts']]=True
reg=ba['regions']; print('regions',np.unique(reg,return_counts=True))
used=np.zeros(len(V),bool); used[ba['faceVerts']]=True; skip|=(np.arange(len(V))>=13380)
skin=mat('skin','skin_middleage_caucasian_male.jpg',.5,sss=.12,bump=.15,spec=.45)
body=mesh('body',V,ba,skin,rig and bs,rig,skip)
# zatvorené viečka ako druhý tvar
keep=V.copy(); target(E+'eye-left-closure',1.); target(E+'eye-right-closure',1.); shut=V.copy()
def key(o,p):
    o.shape_key_add(name='Basis',from_mix=False); k=o.shape_key_add(name='shut',from_mix=False); k.data.foreach_set('co',toB(p).astype(np.float32).ravel()); k.value=0
lp=proxy('proxies/eyelashes_eyelashes01.pack')[2]; V[:]=keep
key(body,shut)
suit=mesh('suit',op,oa,mat('suit','suit.png',.8,True,bump=.1,sheen=.15,spec=.3),pskin(r,w,bs),rig)
def add(f,name,m):
    mm,a,p,r,w=proxy(f); return mesh(name,p,a,m,pskin(r,w,bs),rig)
hair=add('proxies/hair_short04.pack','hair',mat('hair','hair_short04_dye.png',.6,True,spec=.2,mul=(.10,.055,.032)))
eyes=add('proxies/eyes_high-poly.pack','eyes',mat('eyes','eyes_darkbrown.png',.06,True,spec=.7))
brow=add('proxies/eyebrows_eyebrow001.pack','brow',mat('brow','eyebrows_eyebrow001.png',.8,True))
lash=add('proxies/eyelashes_eyelashes01.pack','lash',mat('lash','eyelashes_eyelashes01.png',.8,True))
key(lash,lp)
sc=bpy.context.scene; sc.render.engine='CYCLES'; sc.cycles.samples=48; sc.cycles.use_denoising=True; sc.render.film_transparent=True; sc.view_settings.view_transform='AgX'; sc.view_settings.look='AgX - Medium High Contrast'
sc.view_settings.exposure=.38; sc.cycles.transparent_max_bounces=24; sc.render.threads_mode='AUTO'
def light(loc,e,size,col,at):
    d=bpy.data.lights.new('l','AREA'); d.energy=e; d.size=size; d.color=col; o=bpy.data.objects.new('l',d); o.location=loc; o.rotation_euler=(Vector(at)-Vector(loc)).to_track_quat('-Z','Y').to_euler(); sc.collection.objects.link(o)
wo=bpy.data.worlds.new('w'); sc.world=wo; wo.use_nodes=True; wo.node_tree.nodes['Background'].inputs[0].default_value=(.35,.4,.5,1); wo.node_tree.nodes['Background'].inputs[1].default_value=.35
head=rig.pose.bones['head'].head; print('head',head, 'wrist',rig.pose.bones['wrist.R'].head,rig.pose.bones['wrist.L'].head,'shoulder',rig.pose.bones['upperarm01.R'].head)
hz=head.z
light((-7,-12,hz+9),2300,5,(1,.86,.68),(0,0,hz-1)); light((9,-8,hz+3),700,6,(.75,.84,1),(0,0,hz-1)); light((5,9,hz+6),500,4,(1,.8,.55),(0,0,hz)); light((-7,8,hz+3),260,4,(.8,.85,1),(0,0,hz-1))
cam=bpy.data.cameras.new('c'); co=bpy.data.objects.new('c',cam); cam.clip_end=500; sc.collection.objects.link(co); sc.camera=co
