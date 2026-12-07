# Lane MCC v3: compose the banner spreads from the re-cut products in mcb-cut2/,
# WITHOUT touching their edges: no refine, no erosion, no matte, no sharpening.
# Resampling is done on premultiplied alpha (RGBa) with a bicubic filter, so no
# colour from the transparent area bleeds into the edge and no ringing halo forms.
# Usage: python3 -I mcc_spread3.py layouts.json outdir
import sys,json,os,numpy as np,cv2
from PIL import Image
S='/tmp/claude-0/-home-user/36695f03-0ebc-583a-85f7-eb44784e3e38/scratchpad'
CUT=S+'/mcb-cut2/'
_cache={}
def decontaminate(im):
    # COLOUR ONLY, alpha untouched: a pixel within 2px of the outline that is much
    # lighter than the product just inside it (studio white caught in the edge) takes
    # the colour of the nearest pixel 3+px inside. A white cap stays white (its inside
    # is white too); the outline, the alpha and every interior pixel are unchanged.
    a=np.array(im).astype(np.float32);rgb=a[...,:3];al=a[...,3]
    m=(al>8).astype(np.uint8);d=cv2.distanceTransform(m,cv2.DIST_L2,5)
    inner=(d>=3).astype(np.uint8)
    if inner.sum()==0: return im
    _,lb=cv2.distanceTransformWithLabels(1-inner,cv2.DIST_L2,5,labelType=cv2.DIST_LABEL_PIXEL)
    iy,ix=np.nonzero(inner);idx=np.zeros(lb.max()+1,np.int64);idx[lb[iy,ix]]=iy*al.shape[1]+ix
    near=cv2.blur(rgb,(3,3)).reshape(-1,3)[idx[lb]].reshape(rgb.shape)
    lum=lambda c:c[...,0]*.299+c[...,1]*.587+c[...,2]*.114
    edge=(m>0)&(d<2.5)&(lum(rgb)-lum(near)>22)&(rgb.min(2)>200)
    rgb[edge]=near[edge]
    return Image.fromarray(np.clip(np.dstack([rgb,al])+.5,0,255).astype(np.uint8),'RGBA')

def cut(p):
    if p not in _cache:
        for n in (p+'.png','medicube-'+p+'.png'):
            if os.path.exists(CUT+n):
                im=Image.open(CUT+n).convert('RGBA');bb=im.getchannel('A').getbbox();_cache[p]=decontaminate(im.crop(bb));break
        else: raise SystemExit('missing cutout '+p)
    return _cache[p]

def over(dst,src):  # straight-alpha over, float
    sa=src[...,3:]/255;da=dst[...,3:]/255;oa=sa+da*(1-sa)
    oc=(src[...,:3]*sa+dst[...,:3]*da*(1-sa))/np.maximum(oa,1e-6)
    return np.dstack([oc,oa*255])

def layer(im,cx,base,h,W,H,shade=1.0,rot=0.0):
    w=max(1,round(im.width*h/im.height))
    pm=im.convert('RGBa').resize((w,h),Image.BICUBIC,reducing_gap=3.0)
    if rot: pm=pm.rotate(rot,resample=Image.BICUBIC,expand=True)
    a=np.array(pm.convert('RGBA')).astype(np.float32);hh0,ww0=a.shape[:2]
    if shade!=1.0: a[...,:3]*=shade
    x0=round(cx-ww0/2);y0=base-hh0
    L=np.zeros((H,W,4),np.float32)
    sx0,sy0=max(0,-x0),max(0,-y0);dx0,dy0=max(0,x0),max(0,y0)
    ww=min(ww0-sx0,W-dx0);hh=min(hh0-sy0,H-dy0)
    if ww>0 and hh>0: L[dy0:dy0+hh,dx0:dx0+ww]=a[sy0:sy0+hh,sx0:sx0+ww]
    return L

def compose(spec,out,mirror=False):
    W,H=spec['size'];items=spec['items']
    comp=np.zeros((H,W,4),np.float32);shadow=np.zeros((H,W),np.float32)
    for it in sorted(items,key=lambda t:t['base']):
        cx=W-it['cx'] if mirror else it['cx'];rot=-it.get('rot',0) if mirror else it.get('rot',0)
        lift=it.get('lift',0)
        L=layer(cut(it['p']),cx,it['base']-lift,it['h'],W,H,it.get('shade',1.0),rot)
        A=L[...,3]/255
        b=it['base']-lift;rows=A[max(0,b-max(6,it['h']//16)):b].max(0);xs=np.nonzero(rows>.5)[0]
        fx0,fx1=(xs.min(),xs.max()) if len(xs) else (cx-20,cx+20);fw=max(10,fx1-fx0);fc=(fx0+fx1)/2
        k=1.0/(1+lift/25)
        s=np.zeros((H,W),np.float32)
        cv2.ellipse(s,(int(fc),int(it['base']-2)),(int(fw*.52*(1+lift/120)),max(4,int(fw*.07))),0,0,360,1,-1)
        con=cv2.GaussianBlur(s,(0,0),max(2.5,fw*.025)*(1+lift/20))*.55*k
        s2=np.zeros((H,W),np.float32)
        cv2.ellipse(s2,(int(fc+fw*.08),int(it['base']+2)),(int(fw*.75),max(8,int(fw*.13))),0,0,360,1,-1)
        amb=cv2.GaussianBlur(s2,(0,0),max(8,fw*.09))*.30*k
        sh=np.clip(con+amb,0,1)
        occ=cv2.GaussianBlur(np.roll(np.roll(A,8,1),3,0),(0,0),10)*.18
        comp[...,:3]*=(1-occ*(comp[...,3:]>0)[...,0])[...,None]
        shadow=np.maximum(shadow,sh)
        comp[...,:3]*=(1-sh*.6*(comp[...,3]>0))[...,None]
        comp=over(comp,L)
    # The shadow goes UNDER the products only; a product's own edge pixels keep their colour.
    sl=np.zeros((H,W,4),np.float32);sl[...,:3]=np.array([70,20,40],np.float32);sl[...,3]=np.clip(shadow,0,1)*255*.8
    final=over(sl,comp);final[...,3]=np.where(final[...,3]<1,0,final[...,3])
    img=Image.fromarray(np.clip(final+.5,0,255).astype(np.uint8),'RGBA')
    img.save(out,'WEBP',lossless=True,method=6,exact=False)
    print(out,img.size,os.path.getsize(out))

spec=json.load(open(sys.argv[1]));o=sys.argv[2]
for name,sp in spec.items():
    compose(sp,o+'/'+name+'.webp')
    compose(sp,o+'/'+name+'-ar.webp',mirror=True)
