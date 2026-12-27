# farby obleku: tmavovínové sako, zlatý motýlik, biela košeľa
from PIL import Image
import numpy as np
A='data/textures/'
im=np.asarray(Image.open(A+'outfit_toigo_suit_with_jacket_and_bowtie.png').convert('RGBA')).astype(np.float32).copy()
g=im[...,:3].mean(-1,keepdims=True)/255
c=im.copy(); H=c.shape[0]; s=H/500
r=g/ max(g[300,150,0],.01)
c[...,:3]=np.clip(r*np.array([92,20,34]),0,255)
y0,x0=0,int(735)
def box(x1,y1,x2,y2): return (slice(int(y1*s),int(y2*s)),slice(int(x1*s),int(x2*s)))
b=box(370,0,500,110); c[b][...,:3]=np.clip(225+(g[b]-.7)*25,205,244)
b=box(405,115,480,215); c[b][...,:3]=np.clip((.55+g[b]*1.0)*np.array([214,160,48]),0,255)
b=box(420,290,455,320); c[b][...,:3]=np.array([214,172,80])*(.5+g[b])
b=box(425,325,455,370); c[b][...,:3]=np.array([60,56,58])*(.4+g[b])
# telo je tmavá vesta, chlopne vínové, rukávy biela košeľa
def tone(b,rgb,k=1.): c[b][...,:3]=np.clip((1+(r[b]-1)*k)*np.array(rgb),0,250)
for q in [(0,75,155,260),(0,258,155,455)]: tone(box(*q),(40,25,31),.7)
tone(box(0,0,258,70),(118,20,40),.6)
for q in [(157,83,267,232),(250,293,362,440)]: tone(box(*q),(226,222,216),.22)
Image.fromarray(np.clip(c,0,255).astype(np.uint8)).save('suit.png')
