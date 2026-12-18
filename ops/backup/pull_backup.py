#!/usr/bin/env python3
"""cutlassfish.tokyo のバックアップ（プラグイン cutlassfish-backup）を受け取る。

  python3 ops/backup/pull_backup.py <保存先フォルダ> [--sent <送った写真の一覧.json>] [--run] [--no-photos]

- /list を読み、いちばん新しい「完了済み」のセットのファイルを <保存先>/<セット名>/ にダウンロードして、
  sha256 を done.json の値と比べる（合わなければ失敗）。
- 写真：そのセットの manifest.json と、--sent で渡した「前回までに送った一覧」（JSON。{"<uploadsからのパス>": "<size>:<mtime>", ...}）
  を比べ、増えた・変わった分だけを <保存先>/uploads/ にダウンロードする。--sent が無ければ全部。
  終わったら、新しい「送った一覧」を <保存先>/sent-uploads.json に書く（次回の --sent に渡す）。
- --run：先に POST /run で作らせ、完了するまで待つ（大きいときは数分）。
- 結果は JSON で標準出力に出す（ダウンロードしたファイルのパス一覧など）。

認証は環境変数 WP_USER・WP_APP_PASSWORD（アプリケーションパスワード。値は表示しない）。WP_URL は既定で https://cutlassfish.tokyo。
"""
import argparse, base64, hashlib, json, os, sys, time, urllib.error, urllib.parse, urllib.request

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


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('dest')
    ap.add_argument('--sent', help='前回までに送った写真の一覧（JSON）')
    ap.add_argument('--run', action='store_true', help='先に今すぐ作らせて、完了を待つ')
    ap.add_argument('--no-photos', action='store_true')
    a = ap.parse_args()
    res = {'ok': False, 'set': None, 'files': [], 'photos': [], 'photos_failed': [], 'errors': []}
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
        if not a.no_photos:
            man = json.load(open(os.path.join(d, 'manifest.json'), encoding='utf-8'))
            sent = json.load(open(a.sent, encoding='utf-8')) if a.sent and os.path.isfile(a.sent) else {}
            now = {}
            for m in man['files']:
                key = f"{m['size']}:{m['mtime']}"
                if sent.get(m['path']) == key:
                    now[m['path']] = key; continue
                out = os.path.join(a.dest, 'uploads', *m['path'].split('/'))
                os.makedirs(os.path.dirname(out), exist_ok=True)
                try:
                    req('/upload?' + urllib.parse.urlencode({'path': m['path']}), out=out)
                    if os.path.getsize(out) != m['size']:
                        raise RuntimeError('大きさが合いません')
                    res['photos'].append(out); now[m['path']] = key
                except Exception as e:  # 1枚の失敗で止めない。次回また試す
                    res['photos_failed'].append({'path': m['path'], 'error': str(e)[:120]})
            sp = os.path.join(a.dest, 'sent-uploads.json')
            with open(sp, 'w', encoding='utf-8') as fh:
                json.dump(now, fh, ensure_ascii=False)
            res['sent_list'] = sp
        res['ok'] = True
    except Exception as e:
        res['errors'].append(str(e))
    print(json.dumps(res, ensure_ascii=False, indent=1))
    sys.exit(0 if res['ok'] else 1)


if __name__ == '__main__':
    main()
