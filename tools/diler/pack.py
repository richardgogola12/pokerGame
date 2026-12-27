from PIL import Image
import subprocess
hs=['0','B','D','L1','L2','R1','R2'];rs=['0','G','L1','L2','L3','C1','C2','C3','R1','R2','R3','S1','S2','S3']
def sheet(pre,names,box,cols,out):
    w,h=box[2]-box[0],box[3]-box[1];o=Image.new('RGBA',(w*cols,h*-(-len(names)//cols)))
    for i,n in enumerate(names): o.paste(Image.open(f'f/{pre}-{n}.png').crop(box),(i%cols*w,i//cols*h))
    p=f'{out}.png';o.save(p);print(o.size,w,h)
    subprocess.run(['pngquant','--force','--speed','1','--quality','60-92','256','-o',f'{out}-q.png',p],check=True)
sheet('h',hs,(90,51,402,385),4,'diler')
sheet('r',rs,(21,97,471,385),4,'diler-ruky')
