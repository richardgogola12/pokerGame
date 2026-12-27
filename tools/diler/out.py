import sys
exec(open('pose.py').read()); exec(open('frames.py').read())
import os; os.makedirs('f',exist_ok=True)
view(1.1); sc.cycles.samples=96
lean(.1); arm('L',**HOLD); arm('R',**REST)
which=sys.argv[-1]
if which in('hlavy','vsetko'):
    for k,y,p in HEADS:
        look(y,p); arm('L',**HOLD); arm('R',**REST)
        for o in (body,lash,hands): o.data.shape_keys.key_blocks['shut'].value=1. if k=='B' else 0.
        shot(f'f/h-{k}.png','telo')
if which in('ruky','vsetko'):
    look(0,.1)
    for k in ARM:
        if k in SH: arm('R',**SH[k][0]); arm('L',**SH[k][1])
        else: arm('R',**FR[k]); arm('L',**HOLD)
        shot(f'f/r-{k}.png','ruky')
