#!/usr/bin/env python3
"""釣行記のアイキャッチ（1080×1350）を作る。オーナー決定 2026-12-22：写真＋濃紺の帯、左ぞろえ、太いゴシック、青緑。

  python3 make.py 設定.json 出力.jpg

設定.json の例：
  {"photo": "写真.jpg", "top": 205, "label": "冬タチ開幕認定",
   "title": "冬タチなのに、夏の釣れ方？",
   "sub": ["あの手この手で18本。だがしかし竿頭は、", "自分の釣りを貫き通した達人"],
   "meta": "2026.12.22　横須賀沖　長谷川丸"}
top：横1080に縮めた写真の、上から何pxを切り落とすか（高さ930を使う）。label は省いてよい。
label_side："right" にするとラベルを右上に置く（左上だと魚などに重なるとき）。
書体：M PLUS 1p（オーナー決定 2026-12-30）。
写真は切り抜きと縮小だけ（色などは変えない）。タイトルが長いときは、幅に収まるまで自動で小さくする。
"""
import html, json, os, subprocess, sys, tempfile
from PIL import Image, ImageOps
HERE = os.path.dirname(os.path.abspath(__file__))
c = json.load(open(sys.argv[1], encoding='utf-8')); out = os.path.abspath(sys.argv[2]); e = html.escape
photo = os.path.join(os.path.dirname(os.path.abspath(sys.argv[1])), c['photo'])
with tempfile.TemporaryDirectory() as t:
    im = ImageOps.exif_transpose(Image.open(photo)).convert('RGB')
    im = im.resize((1080, round(im.height * 1080 / im.width))); y = c.get('top', 0)
    if y < 0 or y + 930 > im.height: sys.exit(f'top は 0〜{im.height - 930} にしてください')
    im.crop((0, y, 1080, y + 930)).save(t + '/p.png')
    face = ''.join(f"@font-face{{font-family:MP;font-weight:{w};src:url(file://{HERE}/fonts/mplus-1p-{w}.woff2)}}" for w in (500, 800))
    label = f'<div class="l">{e(c["label"])}</div>' if c.get('label') else ''
    open(t + '/e.html', 'w', encoding='utf-8').write(f'''<!doctype html><meta charset="utf-8"><style>{face}
*{{margin:0;padding:0;box-sizing:border-box}}body{{width:1080px;height:1350px;overflow:hidden;position:relative;background:#0d1624;color:#fff;font-family:MP;font-feature-settings:"palt"}}
img{{display:block}}div{{position:absolute;white-space:nowrap}}
{'.l{right:60px' if c.get('label_side') == 'right' else '.l{left:60px'};top:56px;background:#41c9c6;color:#0d1624;font-weight:800;font-size:50px;line-height:1;padding:20px 28px 22px;letter-spacing:.03em}}
.t{{left:60px;top:982px;font-weight:800;font-size:73px;letter-spacing:.01em}}
.s{{left:62px;top:1126px;font-weight:500;font-size:37px;line-height:1.6;color:#d5dde6}}
.m{{left:62px;bottom:38px;font-weight:500;font-size:25px;letter-spacing:.06em;color:#41c9c6}}</style>
<img src="p.png">{label}<div class="t">{e(c["title"])}</div><div class="s">{"<br>".join(map(e, c["sub"]))}</div><div class="m">{e(c["meta"])}</div>''')
    js = '''const {chromium}=require('playwright');(async()=>{const [h,o]=process.argv.slice(1);const b=await chromium.launch();
const p=await b.newPage({viewport:{width:1080,height:1350}});await p.goto('file://'+h);await p.evaluate(async()=>{await document.fonts.ready;
for(const q of ['.t','.s','.m']){const x=document.querySelector(q);let z=parseFloat(getComputedStyle(x).fontSize);while(x.getBoundingClientRect().right>1020&&z>20){z--;x.style.fontSize=z+'px'}}});
await p.screenshot({path:o});await b.close()})()'''
    subprocess.run(['node', '-e', js, t + '/e.html', t + '/o.png'], check=True)
    Image.open(t + '/o.png').convert('RGB').save(out, quality=92)
print(out)
