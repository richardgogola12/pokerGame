T=4.5
D=Vector((0,-1,0))
HOLD=dict(wrist=(1.35,-3.0,T),d=(-.62,-.78,-.10),palm=(-.15,-.1,-1),curl=(.35,.4,.45,.5),thumb=.3)
REST=dict(wrist=(-1.35,-3.0,T),d=(.62,-.78,-.10),palm=(.15,-.1,-1),curl=(.35,.4,.45,.5),thumb=.3)
GRAB=dict(wrist=(-.95,-3.35,T+.12),d=(.62,-.76,-.22),palm=(.1,-.1,-1),curl=(.12,.18,.3,.4),thumb=.55)
def mix(a,b,t,lift=0):
    m=lambda x,y:tuple(p+(q-p)*t for p,q in zip(x,y)); r={k:(m(a[k],b[k]) if isinstance(a[k],tuple) else a[k]+(b[k]-a[k])*t) for k in a}
    w=r['wrist']; r['wrist']=(w[0],w[1],w[2]+lift); return r
OUT={'L':dict(wrist=(-3.15,-4.0,T+.15),d=(-.62,-.78,.0),palm=(-.1,-.25,-1),curl=(.0,.05,.12,.2),thumb=.0),
     'C':dict(wrist=(-.75,-4.9,T+.2),d=(.05,-1,.02),palm=(-.1,-.25,-1),curl=(.0,.05,.12,.2),thumb=.0),
     'R':dict(wrist=(.9,-4.6,T+.35),d=(.8,-.62,.0),palm=(-.1,-.3,-1),curl=(.0,.05,.12,.2),thumb=.0)}
FR={'0':REST,'G':GRAB}
for k in 'LCR': 
    FR[k+'1']=mix(GRAB,OUT[k],.34,.35); FR[k+'2']=mix(GRAB,OUT[k],.72,.38); FR[k+'3']=OUT[k]
def both(s,w): 
    a=dict(s); a.update(w); return a

SH={'S1':(dict(wrist=(-1.0,-3.25,T+.35),d=(.72,-.66,-.2),palm=(.55,-.1,-.8),curl=(.4,.45,.5,.55),thumb=.5),dict(wrist=(1.0,-3.25,T+.1),d=(-.72,-.66,-.2),palm=(-.55,-.1,-.8),curl=(.4,.45,.5,.55),thumb=.5)),
    'S2':(dict(wrist=(-1.12,-3.3,T+.12),d=(.72,-.66,-.2),palm=(.45,-.1,-.85),curl=(.3,.35,.4,.45),thumb=.7),dict(wrist=(1.12,-3.3,T+.35),d=(-.72,-.66,-.2),palm=(-.45,-.1,-.85),curl=(.3,.35,.4,.45),thumb=.7))}
SH['S3']=(both(SH['S1'][0],dict(wrist=(-1.3,-3.2,T+.2))),both(SH['S1'][1],dict(wrist=(1.3,-3.2,T+.2))))
HEADS=[('0',0,0),('B',0,0),('D',0,.17),('L1',-.28,.06),('L2',-.56,.05),('R1',.28,.06),('R2',.56,.05)]
ARM=['0','G','L1','L2','L3','C1','C2','C3','R1','R2','R3','S1','S2','S3']
