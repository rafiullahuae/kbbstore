# Lane MCC: encode the composites for the shop and build 400% edge sheets of the
# ENCODED files over the banner's real ground (#fff6f9 at the words, #fde6ee at the end).
# Usage: python3 -I mcc_check.py comp3 out
import sys,os,numpy as np
from PIL import Image,ImageDraw
src,out=sys.argv[1],sys.argv[2]
os.makedirs(out,exist_ok=True)
CROPS={
 'kbb-medicube-banner-wide':[('UV No-cast tube',1590,115,1690,215),('UV tube base',1600,320,1690,400),('Jelly Mist cap',595,40,690,140),('Kojic dropper',895,125,975,205),
   ('Vita A cap',80,80,180,180),('Exosome cap',285,90,375,170),('Toner cap',455,140,515,200),('X2 head',745,0,835,80),('Eye gel cap',1300,165,1375,240),('Deodorants',1140,60,1260,140)],
 'kbb-medicube-banner-phone':[('X2 head',260,15,430,150),('Mist cap',410,230,560,350),('Kojic dropper',430,500,530,610),('Toner cap',160,470,260,560),('Vita A cap',570,340,700,460),('Exosome cap',80,350,220,460)],
}
for name in ['kbb-medicube-banner-wide','kbb-medicube-banner-phone']:
    for suf in ['','-ar']:
        im=Image.open(f'{src}/{name}{suf}.webp').convert('RGBA')
        dst=f'{out}/{name}{suf}.webp'
        im.save(dst,'WEBP',quality=92,alpha_quality=100,method=6,use_sharp_yuv=True)
        print(dst,os.path.getsize(dst))
    enc=Image.open(f'{out}/{name}.webp').convert('RGBA')
    tiles=[]
    for bgc in [(255,246,249),(253,230,238)]:
        for lab,x0,y0,x1,y1 in CROPS[name]:
            c=enc.crop((x0,y0,x1,y1));bg=Image.new('RGBA',c.size,bgc+(255,));bg.alpha_composite(c)
            t=bg.convert('RGB').resize((c.width*4,c.height*4),Image.NEAREST);tiles.append((lab+' on #%02x%02x%02x'%bgc,t))
    W=sum(t.width for _,t in tiles[:len(tiles)//2])+10*len(tiles);H=max(t.height for _,t in tiles)*2+60
    sheet=Image.new('RGB',(min(W,6000),H),(130,130,130));d=ImageDraw.Draw(sheet);x=5;y=20;row=0
    for i,(lab,t) in enumerate(tiles):
        if i==len(tiles)//2: x=5;y+=max(tt.height for _,tt in tiles)+30
        sheet.paste(t,(x,y));d.text((x,y-14),lab,fill=(255,255,255));x+=t.width+10
    sheet.save(f'{out}/{name}-400pct.png');print(sheet.size)
