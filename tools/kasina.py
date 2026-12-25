import random, math, sys
out=sys.argv[1]
def f(x):
    s=f'{x:.1f}'; return s[:-2] if s.endswith('.0') else s
def rect(x,y,w,h,fill,extra=''): return f'<rect x="{f(x)}" y="{f(y)}" width="{f(w)}" height="{f(h)}" fill="{fill}" {extra}/>'
def circ(x,y,r,fill,extra=''): return f'<circle cx="{f(x)}" cy="{f(y)}" r="{f(r)}" fill="{fill}" {extra}/>'
def poly(p,fill,extra=''): return '<path d="M'+'L'.join(f'{f(x)} {f(y)}' for x,y in p)+f'Z" fill="{fill}" {extra}/>'
def path(d,fill,extra=''): return f'<path d="{d}" fill="{fill}" {extra}/>'
def lin(i,stops,v=True,extra=''):
    return f'<linearGradient id="{i}" x1="0" y1="0" x2="{0 if v else 1}" y2="{1 if v else 0}" {extra}>'+''.join(f'<stop offset="{o}" stop-color="{c}" stop-opacity="{a}"/>' for o,c,a in stops)+'</linearGradient>'
def rad(i,stops,extra=''):
    return f'<radialGradient id="{i}" {extra}>'+''.join(f'<stop offset="{o}" stop-color="{c}" stop-opacity="{a}"/>' for o,c,a in stops)+'</radialGradient>'
def glow(i,c,a=1): return rad(i,[(0,c,a),(.25,c,a*.45),(1,c,0)])
def save(name,defs,body):
    s=f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1200 1200" width="1200" height="1200"><defs>{"".join(defs)}</defs>{"".join(body)}</svg>'
    open(f'{out}/{name}.svg','w').write(s); print(name,len(s)//1024,'KB')
def planks(y0,cols,seed,cx=600,n=26,line='#000'):
    """Podlaha z dosiek v perspektíve, zbiehajú sa za stolom."""
    r=random.Random(seed); b=[]
    for i in range(n):
        a=(i-n/2)/n; c=(i+1-n/2)/n
        b.append(poly([(cx+a*1300,y0),(cx+c*1300,y0),(cx+c*3600,1200),(cx+a*3600,1200)],r.choice(cols),f'stroke="{line}" stroke-opacity=".45" stroke-width="2"'))
        for _ in range(3):
            t=r.random()**1.4; y=y0+(1200-y0)*t; k=1300+2300*t
            b.append(f'<path d="M{f(cx+a*k)} {f(y)}L{f(cx+c*k)} {f(y)}" stroke="{line}" stroke-opacity=".5" stroke-width="{f(1.5+t*2)}"/>')
    return b
def shade(top=0,a=.75): return rect(0,top,1200,1200-top,'url(#sh)')
SH=lin('sh',[(0,'#000',.05),(.35,'#000',.25),(1,'#000',.75)])

# ---------------------------------------------------------------- Pivnica
r=random.Random(3); b=[rect(0,0,1200,1200,'#1b0f0b')]
cols=['#7a4531','#6b3a29','#84503a','#5d3125','#744033','#8a5a43','#653527']
y=0;row=0
while y<330:
    x=-60+(row%2)*30
    while x<1200:
        w=58; c=r.choice(cols)
        b.append(rect(x+1.5,y+1.5,w-3,22,c,'rx="2"')); b.append(rect(x+1.5,y+1.5,w-3,4,'#fff','opacity=".09"')); b.append(rect(x+1.5,y+18.5,w-3,5,'#000','opacity=".25"')); x+=w+2
    y+=26;row+=1
# klenby
for cx in (170,1030):
    b.append(path(f'M{cx-120} 330V130a120 120 0 0 1 240 0V330Z','#140a07'))
    b.append(path(f'M{cx-104} 330V132a104 104 0 0 1 208 0V330Z','url(#arch)'))
    for k in range(13):
        a=math.pi*(k/12); 
        b.append(f'<path d="M{f(cx-104*math.cos(a))} {f(130-104*math.sin(a))}L{f(cx-128*math.cos(a))} {f(130-128*math.sin(a))}" stroke="#2a150e" stroke-width="3"/>')
    b.append(f'<path d="M{cx-116} 330V130a116 116 0 0 1 232 0V330" fill="none" stroke="#94634a" stroke-width="20" stroke-opacity=".75"/>')
    # sudy
    for dx,dy in ((-52,236),(52,236),(0,146)):
        X,Y=cx+dx,dy+16
        b.append(circ(X,Y,46,'#2b170c'));b.append(circ(X,Y,43,'url(#sud)'))
        for q in range(-3,4): b.append(f'<path d="M{X+q*12} {f(Y-math.sqrt(max(0,41**2-(q*12)**2)))}V{f(Y+math.sqrt(max(0,41**2-(q*12)**2)))}" stroke="#1d0f07" stroke-width="1.6" stroke-opacity=".7"/>')
        b.append(circ(X,Y,43,'none','stroke="#8f8a83" stroke-width="5"'));b.append(circ(X,Y+16,5,'#d9b26a'))
# lampy
for x in (345,455,745,855):
    b.append(circ(x,96,190,'url(#gl)'));b.append(f'<path d="M{x} 0V62" stroke="#120805" stroke-width="4"/>')
    b.append(path(f'M{x-26} 78q26-32 52 0Z','#1b100b'));b.append(circ(x,86,12,'#ffe3a0'))
b+= [rect(0,318,1200,20,'#120905')]+planks(334,['#4a2b1b','#54321f','#402416','#5b3823'],1)
b.append(shade())
save('pivnica',[SH,glow('gl','#ffb04a',.75),lin('arch',[(0,'#1a0d08',1),(1,'#31190f',1)]),rad('sud',[(0,'#a8693a',1),(.7,'#7c4825',1),(1,'#4d2a14',1)])],b)

# ---------------------------------------------------------------- Loď
r=random.Random(5); b=[rect(0,0,1200,1200,'url(#sky)')]
for _ in range(190): b.append(circ(r.random()*1200,r.random()**1.3*170,r.choice([.8,1,1.3,1.9]),'#fff',f'opacity="{f(r.uniform(.3,1))}"'))
b.append(circ(330,74,190,'url(#ml)'));b.append(circ(330,74,38,'#fdf4d6'));b.append(circ(318,64,8,'#e4d8b4','opacity=".6"'));b.append(circ(342,84,11,'#e4d8b4','opacity=".5"'));b.append(circ(338,58,5,'#e4d8b4','opacity=".6"'))
for cx,cy,w in ((820,70,170),(980,104,140),(140,120,150)):
    for k in range(7): b.append(f'<ellipse cx="{f(cx+r.uniform(-.5,.5)*w)}" cy="{f(cy+r.uniform(-7,7))}" rx="{f(r.uniform(35,75))}" ry="{f(r.uniform(5,11))}" fill="#8ea6c9" opacity=".16"/>')
b.append(rect(0,168,1200,170,'url(#sea)'))
for _ in range(110):
    t=r.random();y=172+t*150;w=20+t*60;b.append(rect(r.random()*1200-30,y,w,1+t*2,'#7fb1d6',f'opacity="{f(r.uniform(.1,.35))}" rx="1"'))
for i in range(34):
    t=i/34;y=171+t*150;w=(12+t*90)*r.uniform(.4,1);b.append(rect(330-w/2+r.uniform(-9,9)*t*3,y,w,1.6+t*2.6,'#fff1c0',f'opacity="{f(.85-t*.45)}" rx="1.5"'))
# ostrov so svetlami
b.append(path('M760 168q60-26 120-16t90-14q60 6 110 18t120 12Z','#0a1626'))
for _ in range(46): x=r.uniform(790,1170);b.append(circ(x,r.uniform(158,167),r.choice([1.2,1.7,2.2]),r.choice(['#ffd27a','#ffb84d','#fff0c4'])))
# zábradlie
for x in range(-20,1240,70): b.append(rect(x,214,7,130,'url(#br)'))
for y,h in ((206,12),(250,4),(284,4),(318,4)): b.append(rect(0,y,1200,h,'#d9c08a' if h>5 else '#b8c4cf'));b.append(rect(0,y,1200,h/3,'#fff','opacity=".45"'))
# záchranné koleso
for cx in (225,985):
    b.append(circ(cx,272,40,'none','stroke="#f3efe6" stroke-width="17"'));b.append(circ(cx,272,40,'none','stroke="#c9312c" stroke-width="17" stroke-dasharray="31.400 31.400"'));b.append(circ(cx,272,48,'none','stroke="#000" stroke-opacity=".25" stroke-width="2"'))
# svetielka
for a0,a1 in ((-20,410),(410,790),(790,1220)):
    b.append(f'<path d="M{a0} 6Q{(a0+a1)//2} 74 {a1} 6" fill="none" stroke="#0a0f18" stroke-width="2.500"/>')
    for k in range(1,10):
        t=k/10;x=a0+(a1-a0)*t;y=6*(1-t)**2+2*t*(1-t)*74+6*t*t;b.append(circ(x,y+7,26,'url(#gl)'));b.append(circ(x,y+7,4.6,'#ffe9ae'))
b+=planks(340,['#6b4a30','#76543a','#5f4029','#7d5a3d'],2,line='#1a0f08');b.append(rect(0,336,1200,10,'#0b0a0c','opacity=".7"'));b.append(shade())
save('lod',[SH,lin('sky',[(0,'#050b1e',1),(.1,'#0f2145',1),(.14,'#2c4672',1),(1,'#0b1424',1)]),lin('sea',[(0,'#20406a',1),(1,'#071425',1)]),glow('ml','#f6e7b8',.55),glow('gl','#ffc45c',.8),lin('br',[(0,'#e8d3a0',1),(1,'#7d6638',1)],False)],b)

# ---------------------------------------------------------------- Tatry
r=random.Random(8); b=[rect(0,0,1200,1200,'url(#sky)')]
for _ in range(120): b.append(circ(r.random()*1200,r.random()**1.5*110,r.choice([.8,1,1.4]),'#fff',f'opacity="{f(r.uniform(.3,.9))}"'))
def ridge(peaks,base,dark,light,snow,seed):
    q=random.Random(seed);o=[]
    pts=[(-20,base)]
    for i,(x,y) in enumerate(peaks):
        pts.append((x,y))
        if i<len(peaks)-1:
            nx,ny=peaks[i+1];pts.append(((x+nx)/2+q.uniform(-15,15),max(y,ny)+(base-max(y,ny))*q.uniform(.35,.6)))
    pts.append((1220,base));o.append(poly(pts,dark))
    for i,(x,y) in enumerate(peaks):
        h=base-y;w=h*.9
        # osvetlená strana a sneh
        o.append(poly([(x,y),(x-w*.28,y+h*.45),(x-w*.5,base),(x-w*.12,base),(x+w*.03,y+h*.55),(x-w*.05,y+h*.3)],light,'opacity=".55"'))
        z=[(x,y),(x-w*.2,y+h*.32)]
        k=7
        for j in range(k): z.append((x-w*.2+w*.42*(j+.5)/k,y+h*(.32+(.16 if j%2 else -.02)+q.uniform(-.04,.05))))
        z+=[(x+w*.22,y+h*.34)]
        o.append(poly(z,snow));o.append(poly([(x,y),(x+w*.04,y+h*.2),(x+w*.01,y+h*.36),(x+w*.12,y+h*.38),(x+w*.22,y+h*.34)],'#5d76a6','opacity=".5"'))
    return o
b+=ridge([(60,96),(210,58),(390,84),(520,40),(700,74),(840,36),(1010,72),(1150,50)],240,'#4a5f8d','#8fa3cc','#e6ecfa',1)
b+=ridge([(130,132),(300,104),(470,140),(760,120),(930,98),(1090,130)],260,'#33466e','#667cab','#f7f9ff',2)
b.append(rect(0,235,1200,120,'#dfe8f7'));b.append(path('M0 250q200-34 420-8t420-12t360 6V360H0Z','#eef4ff'));b.append(path('M0 290q260-28 560 0t640-8V380H0Z','#c9d7ee'))
def tree(x,y,h,c):
    o=[rect(x-h*.03,y-h*.08,h*.06,h*.1,'#2a1a14')]
    for k in range(5):
        w=h*(.12+.075*k);yy=y-h+h*.17*k;o.append(poly([(x,yy),(x+w,yy+h*.27),(x+w*.45,yy+h*.24),(x,yy+h*.29),(x-w*.45,yy+h*.24),(x-w,yy+h*.27)],c));o.append(poly([(x,yy),(x-w,yy+h*.27),(x-w*.55,yy+h*.2),(x-w*.2,yy+h*.12)],'#fff','opacity=".8"'))
    return o
for i in range(26):
    x=r.uniform(-10,1210);
    if abs(x-600)>90: b+=tree(x,r.uniform(236,262),r.uniform(46,80),r.choice(['#1d3a3c','#24464a','#183033']))
for x,h in ((60,250),(200,200),(290,150),(910,150),(1010,210),(1145,260)): b+=tree(x,335,h,'#102629')
# chata so svetlom
X=375;b+=[circ(X+45,232,95,'url(#gl)'),rect(X,212,92,50,'#5a3420')]+[rect(X,212+k*10,92,2,'#2c170c') for k in range(5)]+[poly([(X-14,216),(X+46,172),(X+106,216)],'#f4f8ff'),poly([(X-14,216),(X+46,180),(X+106,216),(X+100,219),(X+46,187),(X-8,219)],'#3a2014'),rect(X+14,226,20,18,'#ffd98a'),rect(X+56,226,20,18,'#ffd98a'),rect(X+72,176,10,22,'#4a4a52')]
for k in range(5): b.append(circ(X+78+k*7,166-k*15,7+k*3,'#dfe6f5',f'opacity="{f(.4-k*.07)}"'))
b+=planks(345,['#5b3b27','#684530','#4f3220','#73503a'],4,line='#170d07');b.append(path('M0 338q300 22 600 8t600 2v16q-300 14-600 4t-600 6Z','#f3f7ff'))
for _ in range(120): b.append(circ(r.random()*1200,r.random()*1150,r.uniform(1.2,3.4),'#fff',f'opacity="{f(r.uniform(.25,.75))}"'))
b.append(shade(340))
save('tatry',[SH,lin('sky',[(0,'#141c45',1),(.08,'#4a3f7d',1),(.15,'#c9788c',1),(.2,'#f2b48b',1),(1,'#26324d',1)]),glow('gl','#ffbf5e',.8)],b)

# ---------------------------------------------------------------- Las Vegas
r=random.Random(12); b=[rect(0,0,1200,1200,'url(#sky)')]
x=-10
while x<1210:
    w=r.uniform(34,80);h=r.uniform(70,190);c=r.choice(['#1a1233','#22153f','#150f2b']);y=300-h
    b.append(rect(x,y,w,h+40,c))
    wc=r.choice(['#ffd27a','#8fe0ff','#ff9ee0'])
    for yy in range(int(y)+8,292,11):
        for xx in range(int(x)+6,int(x+w)-6,9):
            if r.random()<.42: b.append(rect(xx,yy,4,5,wc,f'opacity="{f(r.uniform(.25,.85))}"'))
    if r.random()<.6: col=r.choice(['#ff3ea5','#29d9ff','#ffd23e','#9b5cff']);b.append(rect(x,y,w,4,col));b.append(rect(x-6,y-8,w+12,20,col,'opacity=".22"'))
    x+=w+r.uniform(0,8)
# ruské koleso
cx,cy=255,128
b.append(circ(cx,cy,170,'url(#pk)'))
for k in range(20):
    a=k/20*2*math.pi;b.append(f'<path d="M{cx} {cy}L{f(cx+96*math.cos(a))} {f(cy+96*math.sin(a))}" stroke="#c95cff" stroke-opacity=".6" stroke-width="1.500"/>');b.append(circ(cx+100*math.cos(a),cy+100*math.sin(a),5.5,r.choice(['#fff','#ffb1ec','#8ff0ff'])))
b+= [circ(cx,cy,97,'none','stroke="#ff4fc0" stroke-width="5"'),circ(cx,cy,90,'none','stroke="#7de9ff" stroke-width="2"'),circ(cx,cy,9,'#fff')]
# neóny
def neon(d,c,w=5): return [f'<path d="{d}" fill="none" stroke="{c}" stroke-width="{w*3.6}" stroke-opacity=".22" stroke-linecap="round" stroke-linejoin="round"/>',f'<path d="{d}" fill="none" stroke="{c}" stroke-width="{w}" stroke-linecap="round" stroke-linejoin="round"/>',f'<path d="{d}" fill="none" stroke="#fff" stroke-opacity=".85" stroke-width="{w*.35}" stroke-linecap="round" stroke-linejoin="round"/>']
b.append(rect(838,30,210,150,'#120a24','rx="16" stroke="#3a2a66" stroke-width="3"'))
for k in range(17):
    b.append(circ(850+k*11.6,40,3.4,'#ffe28a'));b.append(circ(850+k*11.6,170,3.4,'#ffe28a'))
b+=neon('M880 138V82q0-18 18-18t18 18v56M880 112h36','#ff3ea5')
b+=neon('M955 66q-34 36-34 52q0 14 16 14q12 0 18-12q6 12 18 12q16 0 16-14q0-16-34-52M955 118v26','#29d9ff',4.4)
b+=neon('M1000 74v64M1030 74l-28 34l30 30','#ffd23e')
for cx,c in ((455,'#ff3ea5'),(748,'#29d9ff')):
    b+=neon(f'M{cx} 60l26 34l-26 34l-26-34Z',c,4)
b.append(rect(0,300,1200,40,'url(#st)'))
b.append(rect(0,335,1200,865,'#3a0f3c'))
for j in range(12):
    for i in range(18):
        t=j/12;y=350+850*t;s=26+26*t;xx=600+(i-8.5+(j%2)*.5)*(72+60*t)
        b.append(poly([(xx,y-s*.6),(xx+s,y),(xx,y+s*.6),(xx-s,y)],'none',f'stroke="{"#e0a63a" if (i+j)%3 else "#29b8d9"}" stroke-width="2.500" stroke-opacity=".5"'));b.append(circ(xx,y,4+3*t,'#ff4fa0','opacity=".5"'))
b.append(shade(335))
save('vegas',[SH,lin('sky',[(0,'#0a0620',1),(.14,'#3b1360',1),(.25,'#c23a86',1),(1,'#1a0a28',1)]),lin('st',[(0,'#ff7ac0',.7),(1,'#1a0a28',1)]),glow('pk','#ff4fc0',.45)],b)

# ---------------------------------------------------------------- Monako
r=random.Random(21); b=[rect(0,0,1200,1200,'url(#wall)')]
for cx in (150,380,820,1050):
    b.append(path(f'M{cx-82} 330V96a82 82 0 0 1 164 0V330Z','#7d5a24'));b.append(path(f'M{cx-72} 330V98a72 72 0 0 1 144 0V330Z','url(#see)'))
    b.append(rect(cx-72,214,144,116,'url(#sea)'))
    b.append(circ(cx+20,204,70,'url(#sun)'))
    for _ in range(16): X=r.uniform(-66,60);b.append(rect(cx+X,r.uniform(220,322),r.uniform(6,22),2,'#ffe2b0','opacity=".5"'))
    if cx in(380,1050): b.append(path(f'M{cx-46} 232h74l-12 13h-48Z','#fff'));b.append(path(f'M{cx-14} 228V160l34 66Z','#fff8ea'));b.append(path(f'M{cx-19} 228V172l-22 54Z','#f0dfc6'))
    else: b.append(path(f'M{cx-72} 214q24-34 50-28t44 10t50 18Z','#5e4668'))
    b.append(f'<path d="M{cx} 26V330M{cx-72} 150H{cx+72}M{cx-72} 240H{cx+72}" stroke="#e7cd91" stroke-width="5"/>')
    b.append(f'<path d="M{cx-77} 330V97a77 77 0 0 1 154 0V330" fill="none" stroke="url(#au)" stroke-width="11"/>')
    for s in(-1,1): b.append(path(f'M{cx+s*84} 14q{-s*8} 120 {-s*34} 176q{s*4} 70 {s*10} 140h{s*34}V14Z','url(#cur)'));b.append(rect(cx+s*62-14,184,28,8,'#e7bf62','rx="4"'))
for x in (32,265,500,700,935,1168):
    b.append(rect(x-24,22,48,312,'url(#col)'))
    for k in(-14,-5,4,13): b.append(rect(x+k,42,2.5,270,'#000','opacity=".1"'))
    b.append(rect(x-34,12,68,22,'url(#au)','rx="5"'));b.append(rect(x-34,314,68,24,'url(#au)','rx="4"'))
b.append(rect(0,0,1200,14,'url(#au)'))
for cx in (460,740):
    b.append(circ(cx,82,190,'url(#gl)'));b.append(rect(cx-2,0,4,40,'#c89a3c'))
    b.append(path(f'M{cx-62} 64q62 56 124 0','none','stroke="url(#au)" stroke-width="7"'));b.append(path(f'M{cx-38} 52q38 44 76 0','none','stroke="url(#au)" stroke-width="5"'));b.append(circ(cx,48,10,'url(#au)'))
    for k in range(-3,4): X=cx+k*20;Y=64+(3-abs(k))*8.5;b.append(circ(X,Y-13,17,'url(#gl)'));b.append(rect(X-3,Y-12,6,14,'#fff4d8'));b.append(circ(X,Y-16,4,'#fff'))
    for k in range(-5,6): X=cx+k*11;L=16+(5-abs(k))*5;b.append(poly([(X,84),(X+4,84+L*.6),(X,84+L),(X-4,84+L*.6)],'#eaf6ff','opacity=".85"'))
# mramor
b.append(rect(0,338,1200,862,'#d9cdbb'))
for j in range(11):
    y0=338+862*(j/11)**1.25;y1=338+862*((j+1)/11)**1.25
    for i in range(-9,9):
        k0=70+70*(j/11)**1.25*2;k1=70+70*((j+1)/11)**1.25*2
        if (i+j)%2: b.append(poly([(600+i*k0,y0),(600+(i+1)*k0,y0),(600+(i+1)*k1,y1),(600+i*k1,y1)],'#3a2430'))
b.append(shade(338))
save('monako',[SH,lin('wall',[(0,'#7a4a2c',1),(.12,'#a8713f',1),(.28,'#6b3c25',1),(1,'#2a1710',1)]),lin('see',[(0,'#3f4f9a',1),(.35,'#d9789a',1),(.62,'#ffc27a',1),(1,'#ffd9a0',1)]),lin('sea',[(0,'#e58f77',1),(.4,'#80567f',1),(1,'#2c3b68',1)]),glow('sun','#fff0b8',.9),lin('au',[(0,'#fff0b4',1),(.45,'#d9a440',1),(1,'#7d5413',1)]),lin('col',[(0,'#a8937a',1),(.3,'#fff8ea',1),(.6,'#e6d8c2',1),(1,'#84705a',1)],False),lin('cur',[(0,'#5e0f22',1),(.5,'#a8233c',1),(1,'#4a0b1a',1)],False),glow('gl','#ffdc8c',.6)],b)

# ---------------------------------------------------------------- Vesmír
r=random.Random(33); b=[rect(0,0,1200,1200,'#04060f')]
b.append('<ellipse cx="850" cy="70" rx="420" ry="170" fill="url(#n1)"/><ellipse cx="260" cy="120" rx="380" ry="150" fill="url(#n2)"/>')
for _ in range(330): b.append(circ(r.random()*1200,r.random()*330,r.choice([.7,.9,1.2,1.7,2.3]),r.choice(['#fff','#cfe2ff','#ffe9c9']),f'opacity="{f(r.uniform(.35,1))}"'))
b.append('<ellipse cx="600" cy="870" rx="1130" ry="690" fill="url(#atm)"/><ellipse cx="600" cy="880" rx="1090" ry="668" fill="url(#ear)"/>')
for _ in range(36):
    a=r.uniform(-1.05,1.05);d=r.uniform(.86,.985);X=600+1090*d*math.sin(a);Y=880-668*d*math.cos(a);b.append(f'<ellipse cx="{f(X)}" cy="{f(Y)}" rx="{f(r.uniform(30,90))}" ry="{f(r.uniform(3,9))}" fill="#fff" opacity="{f(r.uniform(.2,.6))}" transform="rotate({f(math.degrees(a)*.55)} {f(X)} {f(Y)})"/>')
b+= [circ(255,72,60,'url(#pl)'),'<ellipse cx="255" cy="72" rx="104" ry="21" fill="none" stroke="#e8c998" stroke-width="7" stroke-opacity=".85" transform="rotate(-16 255 72)"/>',path('M196 82a60 60 0 0 1 118-22q-54 24-118 22Z','url(#pl)')]
b.append(circ(960,64,24,'#b9bfca'));b.append(circ(952,57,6,'#8e95a3'));b.append(circ(968,72,8,'#8e95a3'));b.append(circ(972,54,3.5,'#8e95a3'))
# rám okna
for x in (-30,400,770,1200): b.append(poly([(x,0),(x+30,0),(x+30+(x-585)*.05,330),(x+(x-585)*.05,330)],'url(#mt)'))
b.append(rect(0,0,1200,16,'url(#mt2)'));b.append(rect(0,300,1200,50,'url(#mt2)'));b.append(rect(0,322,1200,5,'#4be3ff'));b.append(rect(0,312,1200,25,'#4be3ff','opacity=".18"'))
for x in range(20,1200,60): b.append(circ(x,342,2.6,'#1a2230'))
b.append(rect(0,350,1200,850,'#1b2433'))
for i in range(-10,11): b.append(f'<path d="M{600+i*90} 350L{600+i*250} 1200" stroke="#4be3ff" stroke-opacity=".22" stroke-width="2"/>')
for j in range(12): y=350+850*(j/11)**1.5;b.append(f'<path d="M0 {f(y)}H1200" stroke="#4be3ff" stroke-opacity=".22" stroke-width="2"/>')
b.append(shade(350))
save('vesmir',[SH,rad('n1',[(0,'#a13dd6',.6),(1,'#a13dd6',0)]),rad('n2',[(0,'#1f7bd9',.5),(1,'#1f7bd9',0)]),rad('atm',[(.93,'#4cb4ff',.95),(.965,'#4cb4ff',.45),(1,'#4cb4ff',0)]),rad('ear',[(.6,'#0d2f66',1),(.93,'#1e6db8',1),(1,'#63c3f5',1)]),rad('pl',[(0,'#ffe0ac',1),(.6,'#d98f4e',1),(1,'#6b3517',1)],'cx=".35" cy=".3" r=".8"'),lin('mt',[(0,'#1d2737',1),(.4,'#8896ab',1),(1,'#131a27',1)],False),lin('mt2',[(0,'#8896ab',1),(1,'#1d2737',1)])],b)
