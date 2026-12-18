#!/usr/bin/env python3
"""cutlassfish.tokyo のバックアップ（プラグイン cutlassfish-backup）を受け取る。

  python3 ops/backup/pull_backup.py <保存先フォルダ> [--sent <送った写真の一覧.json>] [--max-bytes 300MB] [--run] [--no-photos]

- /list を読み、いちばん新しい「完了済み」のセットのファイルを <保存先>/<セット名>/ にダウンロードして、
  sha256 を done.json の値と比べる（合わなければ失敗）。
- 写真：そのセットの manifest.json と、--sent で渡した「前回までに送った一覧」（JSON。{"<uploadsからのパス>": "<size>:<mtime>", ...}）
  を比べ、増えた・変わった分だけを受け取り、6MB 以下の zip に束ねて <保存先>/photos/photos-<セット名>-NNN.zip に置く
  （zip の中は uploads からの相対パス）。1回に束ねる量は --max-bytes まで。残りは次回。
  1ファイルで 6MB を超える写真・動画は束ねず、結果の too_big に出す。
  終わったら、新しい「送った一覧」を <保存先>/sent-uploads.json に書く（実際に束ねた分だけ足す。次回の --sent に渡す）。
- サーバー側で 6MB ごとに切られたファイル（name.part001…）は、そのまま受け取る（ドライブへもそのまま送る）。
  写真の一覧（manifest.json）だけは、この中でつなげて読む。
- --run：先に POST /run で作らせ、完了するまで待つ（大きいときは数分）。
- 結果は JSON で標準出力に出す。drive_files＝ドライブへ送るファイル（フルパス・大きさ・sha256）、
  photos_remaining＝次回に回した件数と大きさ、too_big＝束ねなかった大きいファイル。

認証は環境変数 WP_USER・WP_APP_PASSWORD（アプリケーションパスワード。値は表示しない）。WP_URL は既定で https://cutlassfish.tokyo。
"""
import argparse, base64, hashlib, json, os, re, sys, tempfile, time, urllib.error, urllib.parse, urllib.request, zipfile

LIMIT = 6000000   # 1ファイル 6MB 以下（ドライブ連携の上限 約7MB より少し下）
BASE = os.environ.get('WP_URL', 'https://cutlassfish.tokyo').rstrip('/') + '/wp-json/cfbackup/v1'


def req(path, method='GET', out=None):
    u, p = os.environ.get('WP_USER'), os.environ.get('WP_APP_PASSWORD')
    if not u or not p:
        sys.exit('環境変数 WP_USER と WP_APP_PASSWORD が未設定です')
    r = urllib.request.Request(BASE + path, method=method, data=b'' if method == 'POST' else None)
    r.add_header('Authorization', 'Basic ' + base64.b64encode(f'{u}:{p}'.encode()).decode())
    r.add_header('User-Agent', 'cfbackup-pull/1.0')
    for attempt in range(4):
        try:
            with urllib.request.urlopen(r, timeout=600) as res:
                if out is None:
                    return json.loads(res.read())
                h = hashlib.sha256()
                tmp = out + '.part'
                with open(tmp, 'wb') as f:
                    while True:
                        b = res.read(1 << 20)
                        if not b:
                            break
                        f.write(b); h.update(b)
                os.replace(tmp, out)
                return h.hexdigest()
        except urllib.error.HTTPError as e:
            if e.code in (404, 401, 403) or attempt == 3:
                raise RuntimeError(f'HTTP {e.code}: {path.split("?")[0]}')
        except (urllib.error.URLError, TimeoutError, ConnectionError) as e:
            if attempt == 3:
                raise RuntimeError(f'接続できません: {path.split("?")[0]} ({e})')
        time.sleep(2 ** attempt * 3)


def size_arg(v):
    m = re.fullmatch(r'(\d+(?:\.\d+)?)\s*([KMG]?)B?', v.strip(), re.I)
    if not m:
        raise argparse.ArgumentTypeError('例：300MB')
    return int(float(m.group(1)) * {'': 1, 'K': 1024, 'M': 1024 ** 2, 'G': 1024 ** 3}[m.group(2).upper()])


def sha(path):
    h = hashlib.sha256()
    with open(path, 'rb') as f:
        for b in iter(lambda: f.read(1 << 20), b''):
            h.update(b)
    return h.hexdigest()


def entry_cost(path, size):
    # zip（無圧縮）の1件あたり：ローカルヘッダ＋中央ディレクトリ＋名前2回＋余裕
    return size + 30 + 46 + 2 * len(path.encode('utf-8')) + 64


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('dest')
    ap.add_argument('--sent', help='前回までに送った写真の一覧（JSON）')
    ap.add_argument('--run', action='store_true', help='先に今すぐ作らせて、完了を待つ')
    ap.add_argument('--no-photos', action='store_true')
    ap.add_argument('--max-bytes', type=size_arg, default=size_arg('300MB'), help='1回に束ねる写真の上限（例 300MB）')
    a = ap.parse_args()
    res = {'ok': False, 'set': None, 'files': [], 'drive_files': [], 'photo_zips': [], 'photos_bundled': 0, 'photos_failed': [],
           'photos_remaining': {'count': 0, 'bytes': 0}, 'too_big': [], 'errors': []}
    try:
        if a.run:
            before = (req('/list').get('last') or {}).get('set')
            for _ in range(60):
                r = req('/run', 'POST')
                last = r.get('last') or {}
                if not r.get('job') and last.get('set') and last.get('set') != before:
                    if not last.get('ok'):
                        raise RuntimeError('バックアップの作成に失敗: ' + str(last.get('error')))
                    break
                time.sleep(10)
        lst = req('/list')
        sets = [s for s in lst['sets'] if s.get('complete')]
        if not sets:
            raise RuntimeError('完了したバックアップがありません')
        s = sets[0]
        res['set'] = s['set']; res['counters'] = lst.get('counters'); res['last'] = lst.get('last')
        d = os.path.join(a.dest, s['set'])
        os.makedirs(d, exist_ok=True)
        for f in s['files']:
            out = os.path.join(d, f['name'])
            if os.path.isfile(out) and os.path.getsize(out) == f['size'] and hashlib.sha256(open(out, 'rb').read()).hexdigest() == f['sha256']:
                res['files'].append(out); continue
            got = req('/file?' + urllib.parse.urlencode({'set': s['set'], 'name': f['name']}), out=out)
            if got != f['sha256'] or os.path.getsize(out) != f['size']:
                raise RuntimeError(f'sha256 が合いません: {f["name"]}')
            res['files'].append(out)
        with open(os.path.join(d, 'done.json'), 'w', encoding='utf-8') as fh:
            json.dump({'set': s['set'], 'files': {f['name']: {'size': f['size'], 'sha256': f['sha256']} for f in s['files']}}, fh, ensure_ascii=False, indent=1)
        res['files'].append(os.path.join(d, 'done.json'))
        for out in res['files']:
            if not out.endswith('done.json'):
                res['drive_files'].append({'path': out, 'size': os.path.getsize(out), 'sha256': sha(out)})
        if not a.no_photos:
            mp = os.path.join(d, 'manifest.json')
            if not os.path.isfile(mp):   # 6MB ごとに切られているときはつなげて読む
                parts = sorted(f for f in os.listdir(d) if f.startswith('manifest.json.part'))
                man = json.loads(b''.join(open(os.path.join(d, f), 'rb').read() for f in parts))
            else:
                man = json.load(open(mp, encoding='utf-8'))
            sent = json.load(open(a.sent, encoding='utf-8')) if a.sent and os.path.isfile(a.sent) else {}
            now = dict(sent)
            todo = []
            for m in man['files']:
                key = f"{m['size']}:{m['mtime']}"
                if sent.get(m['path']) == key:
                    continue
                if entry_cost(m['path'], m['size']) + 22 > LIMIT:
                    res['too_big'].append({'path': m['path'], 'size': m['size']}); continue
                todo.append((m, key))
            pdir = os.path.join(a.dest, 'photos')
            os.makedirs(pdir, exist_ok=True)
            pre = f"photos-{s['set']}-"
            nums = [int(f[len(pre):-4]) for f in os.listdir(pdir) if f.startswith(pre) and f.endswith('.zip') and f[len(pre):-4].isdigit()]
            num = max(nums, default=0)
            budget = a.max_bytes
            zf = None; zpath = None; zsize = 22; zkeys = {}

            def close_zip():
                nonlocal zf, zpath, zsize, zkeys
                if zf is None:
                    return
                zf.close()
                if os.path.getsize(zpath) > LIMIT:
                    raise RuntimeError('束ねた zip が 6MB を超えました: ' + zpath)
                res['photo_zips'].append(zpath)
                res['drive_files'].append({'path': zpath, 'size': os.path.getsize(zpath), 'sha256': sha(zpath)})
                now.update(zkeys)
                zf = None; zpath = None; zsize = 22; zkeys = {}

            with tempfile.TemporaryDirectory() as tmpd:
                for i, (m, key) in enumerate(todo):
                    cost = entry_cost(m['path'], m['size'])
                    if budget - cost < 0:
                        rest = todo[i:]
                        res['photos_remaining'] = {'count': len(rest), 'bytes': sum(x[0]['size'] for x in rest)}
                        break
                    tmp = os.path.join(tmpd, 'p')
                    try:
                        req('/upload?' + urllib.parse.urlencode({'path': m['path']}), out=tmp)
                        if os.path.getsize(tmp) != m['size']:
                            raise RuntimeError('大きさが合いません')
                    except Exception as e:  # 1枚の失敗で止めない。次回また試す
                        res['photos_failed'].append({'path': m['path'], 'error': str(e)[:120]})
                        continue
                    if zf is not None and zsize + cost > LIMIT:
                        close_zip()
                    if zf is None:
                        num += 1
                        zpath = os.path.join(pdir, f'{pre}{num:03d}.zip')
                        zf = zipfile.ZipFile(zpath, 'w', zipfile.ZIP_STORED)
                    zf.write(tmp, m['path'])
                    zsize += cost; budget -= cost; zkeys[m['path']] = key
                    res['photos_bundled'] += 1
                close_zip()
            sp = os.path.join(a.dest, 'sent-uploads.json')
            with open(sp, 'w', encoding='utf-8') as fh:
                json.dump(now, fh, ensure_ascii=False)
            res['sent_list'] = sp
            res['too_big_bytes'] = sum(x['size'] for x in res['too_big'])
        res['ok'] = True
    except Exception as e:
        res['errors'].append(str(e))
    print(json.dumps(res, ensure_ascii=False, indent=1))
    sys.exit(0 if res['ok'] else 1)


if __name__ == '__main__':
    main()
