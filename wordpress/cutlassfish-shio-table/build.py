"""shio-table.js を作る。 python3 build.py <pts.json> <hidx.json>（どちらも潮と流れマップの /api/harmonic/ から取り出したもの）"""
import json, os, re, sys
H = os.path.dirname(os.path.abspath(__file__)); d = lambda x: json.dumps(x, ensure_ascii=False, separators=(',', ':'))
use = ['kannonzaki', 'daisen', 'sarushima', 'nakanose', 'kisarazu']   # 第二海堡は公式推算と向きが約63°ずれるので入れない
p = {x['id']: x for x in json.load(open(sys.argv[1]))}; m = json.load(open(sys.argv[2]))['grids'][0]['metaData']
h = open(H + '/../../sites/dragon-counter/public/index.html', encoding='utf-8').read(); t = h[h.find('TIDE={'):]
sp = re.search(r'sp:(\[[^\]]*\])', t).group(1); nk = re.search(r'nk:(\[[^\]]*\])', t).group(1); x = re.search(r"QN:\{n:'横須賀',x:'([^']*)'", t).group(1)
s = open(H + '/shio-table.src.js', encoding='utf-8').read()
for k, v in {'PTS': d([{'n': p[i]['n'], 'c': p[i]['c']} for i in use]), 'DOOD': d(m['doodson']), 'PHASE': d(m['phaseOffsetDeg']), 'NODAL': d(m['nodal']), 'TSP': sp, 'TNK': nk, 'TX': '[' + x + ']'}.items():
    s = s.replace('/*' + k + '*/', v)
open(H + '/shio-table.js', 'w', encoding='utf-8').write(s); print(len(s))
