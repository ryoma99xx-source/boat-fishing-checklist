<?php
/**
 * Plugin Name: サイトのバックアップ（cutlassfish）
 * Description: 毎日（日本時間3時ごろ）と手動で、データベース丸ごと（SQL・gzip・6MB以下ごとに分割）、カウンター3つの釣果（.data/trips）、写真の一覧を、サーバー内の外から読めない場所に日付ごとにまとめます。7日分だけ残します。管理者だけが REST（cfbackup/v1）と「ツール → サイトのバックアップ」から受け取れます。外部へは送りません。
 * Version: 1.1.0
 * Author: 3rd-Penguin Fishing Lab.
 */
if (!defined('ABSPATH')) exit;

final class CF_Backup {
    const NS = 'cfbackup/v1';
    const OPT_DIR = 'cfbk_dir_name';     // 置き場所のフォルダ名（推測されにくい名前。サーバー内でだけ使う）
    const OPT_JOB = 'cfbk_job';          // 作っている途中の状態
    const OPT_LAST = 'cfbk_last';        // 最後の結果
    const OPT_LOCK = 'cfbk_lock';
    const HOOK = 'cfbk_daily';
    const TICK = 'cfbk_tick';
    const KEEP = 7;
    const PART = 6000000;                // 1ファイル 6MB 以下（受け取り側のドライブ連携の上限に合わせる）
    const ROWS = 500;
    const SET_RE = '/\A\d{8}-\d{6}\z/';
    const NAME_RE = '/\A[a-z0-9][a-z0-9._-]{0,80}\z/';
    const APPS = ['dragon' => '', 'tairaba' => '/tairaba', 'tipran' => '/tipran'];

    public static function init() {
        add_action(self::HOOK, [__CLASS__, 'start_cron']);
        add_action(self::TICK, [__CLASS__, 'tick']);
        add_action('rest_api_init', [__CLASS__, 'routes']);
        add_action('admin_menu', function () {
            add_management_page('サイトのバックアップ', 'サイトのバックアップ', 'manage_options', 'cfbackup', [__CLASS__, 'page']);
        });
        add_action('admin_post_cfbk_run', [__CLASS__, 'admin_run']);
        add_action('admin_post_cfbk_dl', [__CLASS__, 'admin_dl']);
    }

    public static function activate() {
        self::base();
        if (!wp_next_scheduled(self::HOOK)) {
            $tz = new DateTimeZone('Asia/Tokyo');
            $t = new DateTime('today 03:07', $tz);
            if ($t->getTimestamp() <= time()) $t->modify('+1 day');
            wp_schedule_event($t->getTimestamp(), 'daily', self::HOOK);
        }
    }
    public static function deactivate() {
        wp_clear_scheduled_hook(self::HOOK);
        wp_clear_scheduled_hook(self::TICK);
        delete_option(self::OPT_LOCK);
    }

    /* ---------- 置き場所 ---------- */

    /** バックアップの親フォルダ。公開フォルダの外（ABSPATH の1つ上）に書ければそこ、だめなら wp-content の下。どちらも .htaccess と index.php で守る。 */
    public static function base() {
        $name = get_option(self::OPT_DIR);
        if (!$name || !preg_match('/\Acfbk-[a-z0-9]{24}\z/', $name)) {
            $name = 'cfbk-' . strtolower(wp_generate_password(24, false, false));
            update_option(self::OPT_DIR, $name, false);
        }
        foreach ([dirname(ABSPATH), WP_CONTENT_DIR] as $parent) {
            $d = rtrim($parent, '/') . '/' . $name;
            if (!is_dir($d) && is_writable($parent)) @mkdir($d, 0700);
            if (is_dir($d) && is_writable($d)) { self::guard($d); return $d; }
        }
        return '';
    }
    private static function guard($d) {
        if (!is_file("$d/.htaccess")) @file_put_contents("$d/.htaccess", "Require all denied\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n");
        if (!is_file("$d/index.php")) @file_put_contents("$d/index.php", "<?php\n// Silence is golden.\n");
    }
    /** 置き場所が Web から見える場所か（見える場所なら、守りが効いているかを実際に確かめる） */
    public static function exposure() {
        $d = self::base();
        if (!$d) return ['kind' => 'none'];
        $doc = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
        $rd = realpath($d);
        $abs = realpath(ABSPATH);
        $in_web = ($doc && strpos($rd, rtrim($doc, '/') . '/') === 0) || strpos($rd, rtrim($abs, '/') . '/') === 0;
        if (!$in_web) return ['kind' => 'outside_webroot'];
        @file_put_contents("$d/probe.txt", 'x');
        $rel = $doc && strpos($rd, rtrim($doc, '/') . '/') === 0 ? substr($rd, strlen(rtrim($doc, '/'))) : '/' . ltrim(substr($rd, strlen(rtrim($abs, '/'))), '/');
        $host = (string)($_SERVER['HTTP_HOST'] ?? '');
        $url = ($doc && $host && strpos($rd, rtrim($doc, '/') . '/') === 0) ? (is_ssl() ? 'https://' : 'http://') . $host . $rel : home_url($rel);
        $r = wp_remote_get($url . '/probe.txt', ['timeout' => 10, 'redirection' => 0, 'sslverify' => false]);
        @unlink("$d/probe.txt");
        $code = is_wp_error($r) ? 0 : (int)wp_remote_retrieve_response_code($r);
        return ['kind' => 'protected_in_webroot', 'probe_status' => $code, 'ok' => $code !== 200];
    }

    /* ---------- カウンター3つの釣果 ---------- */

    public static function trip_dirs() {
        $dc = '';
        $saved = (string)get_option('dcd_data_dir', '');
        if ($saved && is_dir($saved)) $dc = $saved;
        elseif (class_exists('DCD_Admin') && is_callable(['DCD_Admin', 'dir'])) $dc = (string)DCD_Admin::dir();
        $out = [];
        foreach (self::APPS as $app => $sub) {
            if (!$dc) { $out[$app] = ''; continue; }
            $d = $sub === '' ? $dc : dirname(dirname($dc)) . $sub . '/.data/trips';
            $out[$app] = is_dir($d) && is_readable($d) ? $d : '';
        }
        return $out;
    }
    /** アプリごとの件数と、終了日時（end）の新しい順の上位10件（日本時間） */
    public static function counters() {
        $tz = new DateTimeZone('Asia/Tokyo');
        $res = [];
        foreach (self::trip_dirs() as $app => $d) {
            if (!$d) { $res[$app] = ['found' => false]; continue; }
            $ends = []; $n = 0; $newest_file = 0;
            foreach ((array)glob($d . '/*.json') as $f) {
                $n++;
                $newest_file = max($newest_file, (int)@filemtime($f));
                $j = json_decode((string)@file_get_contents($f), true);
                if (is_array($j) && !empty($j['end'])) $ends[] = (int)$j['end'];
            }
            rsort($ends);
            $fmt = function ($ms) use ($tz) { $x = new DateTime('@' . intdiv($ms, 1000)); $x->setTimezone($tz); return $x->format('Y-m-d H:i'); };
            $nf = null;
            if ($newest_file) { $x = new DateTime('@' . $newest_file); $x->setTimezone($tz); $nf = $x->format('Y-m-d H:i'); }
            $res[$app] = ['found' => true, 'count' => $n, 'top_end' => array_map($fmt, array_slice($ends, 0, 10)), 'newest_file' => $nf];
        }
        return $res;
    }

    /* ---------- 作る ---------- */

    private static function lock() {
        if (add_option(self::OPT_LOCK, time(), '', 'no')) return true;
        $t = (int)get_option(self::OPT_LOCK);
        if ($t && time() - $t > 300) { delete_option(self::OPT_LOCK); return add_option(self::OPT_LOCK, time(), '', 'no'); }
        return false;
    }
    private static function unlock() { delete_option(self::OPT_LOCK); }

    public static function start_cron() { self::start('cron'); }

    /** 新しく作り始める（作っている途中なら続きを進める）。戻り値は今の状態。 */
    public static function start($by = 'manual') {
        $job = get_option(self::OPT_JOB);
        if (is_array($job) && empty($job['finished'])) {
            if (time() - (int)$job['started_ts'] < 3 * 3600) { self::tick(); return get_option(self::OPT_JOB) ?: get_option(self::OPT_LAST); }
            self::fail($job, '前回の作成が3時間以上終わらなかったので打ち切りました');
        }
        $base = self::base();
        if (!$base) { $r = ['ok' => false, 'error' => '書き込める置き場所がありません', 'finished' => current_time('mysql')]; update_option(self::OPT_LAST, $r, false); return $r; }
        $free = @disk_free_space($base);
        $last = get_option(self::OPT_LAST);
        $need = max(200 * 1048576, 3 * (int)($last['bytes'] ?? 0));
        if ($free !== false && $free < $need) { $r = ['ok' => false, 'error' => '空き容量が足りません（' . round($free / 1048576) . 'MB）', 'finished' => current_time('mysql')]; update_option(self::OPT_LAST, $r, false); return $r; }
        $set = wp_date('Ymd-His', null, new DateTimeZone('Asia/Tokyo'));
        @mkdir("$base/$set", 0700);
        global $wpdb;
        $tables = [];
        foreach ((array)$wpdb->get_results('SHOW TABLE STATUS', ARRAY_A) as $t) {
            if (strtoupper((string)($t['Comment'] ?? '')) === 'VIEW' || $t['Engine'] === null) continue;
            $qt = '`' . str_replace('`', '``', $t['Name']) . '`';
            $pk = array_map(function ($k) { return $k['Column_name']; }, (array)$wpdb->get_results("SHOW KEYS FROM $qt WHERE Key_name = 'PRIMARY'", ARRAY_A));
            $tables[] = ['name' => $t['Name'], 'rows' => (int)$t['Rows'], 'bytes' => (int)$t['Data_length'] + (int)$t['Index_length'], 'pk' => $pk];
        }
        $job = ['set' => $set, 'by' => $by, 'started' => current_time('mysql'), 'started_ts' => time(), 'step' => 'db',
                'tables' => $tables, 'ti' => 0, 'off' => 0, 'part' => 1, 'finished' => null, 'error' => null];
        update_option(self::OPT_JOB, $job, false);
        self::tick();
        return get_option(self::OPT_JOB) ?: get_option(self::OPT_LAST);
    }

    /** 少しずつ進める（1回 20 秒まで）。終わっていなければ次を予約する。 */
    public static function tick() {
        $job = get_option(self::OPT_JOB);
        if (!is_array($job) || !empty($job['finished'])) return;
        if (!self::lock()) return;
        @set_time_limit(120);
        $max = (int)ini_get('max_execution_time');
        $budget = $max > 0 ? max(5, min(20, $max - 10)) : 20;
        $until = microtime(true) + $budget;
        $dir = self::base() . '/' . $job['set'];
        try {
            if (!is_dir($dir)) throw new Exception('置き場所のフォルダが見つかりません');
            while (microtime(true) < $until && empty($job['finished'])) {
                if ($job['step'] === 'db') $job = self::db_step($job, $dir, $until);
                elseif ($job['step'] === 'trips') { self::trips_zip($dir); $job['step'] = 'manifest'; }
                elseif ($job['step'] === 'manifest') { self::manifest($dir); $job['step'] = 'done'; }
                elseif ($job['step'] === 'done') { $job = self::finish($job, $dir); }
                if (empty($job['finished'])) update_option(self::OPT_JOB, $job, false);
            }
        } catch (Throwable $e) {
            self::unlock();
            self::fail($job, mb_substr($e->getMessage(), 0, 200));
            return;
        }
        self::unlock();
        if (empty($job['finished'])) {
            if (!wp_next_scheduled(self::TICK)) wp_schedule_single_event(time() + 5, self::TICK);
            if (function_exists('spawn_cron')) spawn_cron();
        }
    }

    /** 次の文（圧縮後 $add バイト）を書くと 6MB を超えるなら、文の切れ目で次のファイルに移る */
    private static function room($gz, &$path, &$job, $dir, $add) {
        gzclose($gz); clearstatcache(true, $path);
        $cur = is_file($path) ? filesize($path) : 0;
        if ($cur > 0 && $cur + $add + 64 > self::PART) { $job['part']++; $path = self::gzpath($dir, $job['part']); }
        $gz = gzopen($path, 'ab6');
        if (!$gz) throw new Exception('SQL のファイルを開けません');
        return $gz;
    }
    private static function gzpath($dir, $part) { return sprintf('%s/db-part%d.sql.gz', $dir, $part); }

    private static function db_step($job, $dir, $until) {
        global $wpdb;
        $dbh = $wpdb->dbh;
        $esc = function ($v) use ($dbh, $wpdb) {
            if ($v === null) return 'NULL';
            if ($dbh instanceof mysqli) return "'" . mysqli_real_escape_string($dbh, $v) . "'";
            return "'" . $wpdb->remove_placeholder_escape(esc_sql($v)) . "'";
        };
        $path = self::gzpath($dir, $job['part']);
        $gz = gzopen($path, 'ab6');
        if (!$gz) throw new Exception('SQL のファイルを開けません');
        if ($job['ti'] === 0 && $job['off'] === 0 && $job['part'] === 1) {
            gzwrite($gz, "-- cutlassfish backup " . $job['set'] . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");
        }
        while (microtime(true) < $until) {
            if ($job['ti'] >= count($job['tables'])) { gzwrite($gz, "\nSET FOREIGN_KEY_CHECKS=1;\n"); gzclose($gz); $job['step'] = 'trips'; return $job; }
            $t = $job['tables'][$job['ti']]['name'];
            $qt = '`' . str_replace('`', '``', $t) . '`';
            if ($job['off'] === 0) {
                $c = $wpdb->get_row("SHOW CREATE TABLE $qt", ARRAY_N);
                if (!$c) throw new Exception('テーブルの構造を読めません');
                $stmt = "\nDROP TABLE IF EXISTS $qt;\n" . $c[1] . ";\n";
                $gz = self::room($gz, $path, $job, $dir, strlen(gzencode($stmt, 6)));
                gzwrite($gz, $stmt);
            }
            $pk = (array)($job['tables'][$job['ti']]['pk'] ?? []);
            $order = $pk ? ' ORDER BY ' . implode(',', array_map(function ($k) { return '`' . str_replace('`', '``', $k) . '`'; }, $pk)) : '';
            $rows = $wpdb->get_results("SELECT * FROM $qt$order LIMIT " . (int)$job['off'] . ', ' . self::ROWS, ARRAY_A);
            if ($wpdb->last_error) throw new Exception('テーブルを読めません');
            if ($rows) {
                $cols = '(' . implode(',', array_map(function ($k) { return '`' . str_replace('`', '``', $k) . '`'; }, array_keys($rows[0]))) . ')';
                $vals = [];
                foreach ($rows as $r) $vals[] = '(' . implode(',', array_map($esc, array_values($r))) . ')';
                foreach (array_chunk($vals, 50) as $ch) {
                    $stmt = "INSERT INTO $qt $cols VALUES\n" . implode(",\n", $ch) . ";\n";
                    $gz = self::room($gz, $path, $job, $dir, strlen(gzencode($stmt, 6)));
                    gzwrite($gz, $stmt);
                }
            }
            if (count($rows) < self::ROWS) { $job['ti']++; $job['off'] = 0; } else { $job['off'] += self::ROWS; }

        }
        gzclose($gz);
        return $job;
    }

    private static function trips_zip($dir) {
        if (!class_exists('ZipArchive')) throw new Exception('ZipArchive が使えません');
        $z = new ZipArchive();
        if ($z->open("$dir/counter-trips.zip", ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new Exception('zip を作れません');
        $z->addFromString('README.txt', "dragon/ tairaba/ tipran/ = .data/trips/*.json\n");
        foreach (self::trip_dirs() as $app => $d) {
            $z->addEmptyDir($app);
            if (!$d) continue;
            foreach ((array)glob($d . '/*.json') as $f) $z->addFile($f, $app . '/' . basename($f));
        }
        $z->close();
        file_put_contents("$dir/counters.json", wp_json_encode(self::counters(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    private static function manifest($dir) {
        $up = wp_get_upload_dir();
        $root = rtrim($up['basedir'], '/');
        $fh = fopen("$dir/manifest.json", 'wb');
        if (!$fh) throw new Exception('写真の一覧を書けません');
        fwrite($fh, '{"files":[');
        $first = true; $n = 0; $bytes = 0;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::LEAVES_ONLY);
        foreach ($it as $f) {
            if (!$f->isFile()) continue;
            $rel = substr($f->getPathname(), strlen($root) + 1);
            if (strpos($rel, 'cfbk-') === 0) continue;
            $row = ['path' => $rel, 'size' => $f->getSize(), 'mtime' => gmdate('c', $f->getMTime())];
            fwrite($fh, ($first ? '' : ',') . "\n" . wp_json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $first = false; $n++; $bytes += $f->getSize();
        }
        fwrite($fh, "\n]," . '"count":' . $n . ',"bytes":' . $bytes . '}');
        fclose($fh);
    }

    private static function finish($job, $dir) {
        $tables = $job['tables'];
        usort($tables, function ($a, $b) { return $b['bytes'] <=> $a['bytes']; });
        $tables = array_map(function ($t) { unset($t['pk']); return $t; }, $tables);
        file_put_contents("$dir/tables.json", wp_json_encode($tables, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        // DB 以外で 6MB を超えるファイルは、そのまま 6MB ごとに切る（name.part001…。つなげると元に戻る）
        $split = [];
        foreach ((array)glob("$dir/*") as $f) {
            $b = basename($f);
            if (!is_file($f) || strpos($b, 'db-part') === 0 || filesize($f) <= self::PART) continue;
            $in = fopen($f, 'rb'); $i = 0;
            while (!feof($in)) {
                $chunk = fread($in, self::PART);
                if ($chunk === '' || $chunk === false) break;
                $i++; file_put_contents(sprintf('%s/%s.part%03d', $dir, $b, $i), $chunk);
            }
            fclose($in); @unlink($f); $split[$b] = $i;
        }
        $files = []; $total = 0;
        foreach ((array)glob("$dir/*") as $f) {
            $b = basename($f);
            if (!is_file($f) || $b === 'done.json' || !preg_match(self::NAME_RE, $b)) continue;
            $files[$b] = ['size' => filesize($f), 'sha256' => hash_file('sha256', $f)];
            $total += $files[$b]['size'];
        }
        ksort($files);
        $done = ['set' => $job['set'], 'started' => $job['started'], 'finished' => current_time('mysql'), 'db_parts' => $job['part'], 'bytes' => $total, 'split' => (object)$split, 'files' => $files];
        file_put_contents("$dir/done.json", wp_json_encode($done, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        $job['finished'] = $done['finished'];
        update_option(self::OPT_LAST, ['ok' => true, 'set' => $job['set'], 'by' => $job['by'], 'started' => $job['started'], 'finished' => $done['finished'], 'bytes' => $total, 'db_parts' => $job['part']], false);
        delete_option(self::OPT_JOB);
        self::prune();
        return $job;
    }

    private static function fail($job, $msg) {
        update_option(self::OPT_LAST, ['ok' => false, 'set' => $job['set'] ?? '', 'by' => $job['by'] ?? '', 'started' => $job['started'] ?? '', 'finished' => current_time('mysql'), 'error' => $msg], false);
        delete_option(self::OPT_JOB);
        self::prune();
    }

    /** 完了したものを7つだけ残す。終わらなかったものは2日たったら消す。 */
    private static function prune() {
        $base = self::base();
        if (!$base) return;
        $sets = self::sets();
        $done = array_values(array_filter($sets, function ($s) { return $s['complete']; }));
        $keep = array_slice(array_map(function ($s) { return $s['set']; }, $done), 0, self::KEEP);
        $job = get_option(self::OPT_JOB);
        foreach ($sets as $s) {
            if (in_array($s['set'], $keep, true) || (is_array($job) && ($job['set'] ?? '') === $s['set'])) continue;
            if (!$s['complete'] && time() - (int)@filemtime("$base/{$s['set']}") < 2 * 86400) continue;
            self::rmdir("$base/{$s['set']}");
        }
    }
    private static function rmdir($d) {
        if (!preg_match(self::SET_RE, basename($d))) return;
        foreach ((array)glob("$d/*") as $f) if (is_file($f)) @unlink($f);
        @rmdir($d);
    }

    /** 残っているセット（新しい順） */
    public static function sets() {
        $base = self::base();
        $out = [];
        if (!$base) return $out;
        foreach ((array)glob("$base/*", GLOB_ONLYDIR) as $d) {
            $s = basename($d);
            if (!preg_match(self::SET_RE, $s)) continue;
            $done = is_file("$d/done.json") ? json_decode((string)file_get_contents("$d/done.json"), true) : null;
            $row = ['set' => $s, 'complete' => is_array($done)];
            if (is_array($done)) {
                $row += ['finished' => $done['finished'], 'bytes' => $done['bytes'], 'db_parts' => $done['db_parts'], 'split' => $done['split'] ?? new stdClass()];
                $row['files'] = [];
                foreach ($done['files'] as $n => $f) $row['files'][] = ['name' => $n, 'size' => $f['size'], 'sha256' => $f['sha256']];
            }
            $out[] = $row;
        }
        usort($out, function ($a, $b) { return strcmp($b['set'], $a['set']); });
        return $out;
    }
    /** 完了したセットの、一覧にあるファイルのパス（それ以外は空） */
    private static function file_path($set, $name) {
        if (!is_string($set) || !is_string($name) || !preg_match(self::SET_RE, $set) || !preg_match(self::NAME_RE, $name)) return '';
        $base = self::base();
        $done = $base && is_file("$base/$set/done.json") ? json_decode((string)file_get_contents("$base/$set/done.json"), true) : null;
        if (!is_array($done) || !isset($done['files'][$name])) return '';
        $p = "$base/$set/$name";
        return is_file($p) ? $p : '';
    }
    private static function send_file($p, $name, $type = 'application/octet-stream') {
        while (ob_get_level()) ob_end_clean();
        nocache_headers();
        header('Content-Type: ' . $type);
        header('Content-Length: ' . filesize($p));
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('X-Content-Type-Options: nosniff');
        readfile($p);
        exit;
    }

    /* ---------- REST（管理者だけ） ---------- */

    public static function routes() {
        $perm = function () { return current_user_can('manage_options'); };
        register_rest_route(self::NS, '/list', ['methods' => 'GET', 'permission_callback' => $perm, 'callback' => function () {
            return ['sets' => self::sets(), 'job' => self::job_public(), 'last' => get_option(self::OPT_LAST) ?: null,
                    'next_daily' => wp_next_scheduled(self::HOOK) ? wp_date('Y-m-d H:i', wp_next_scheduled(self::HOOK), new DateTimeZone('Asia/Tokyo')) : null,
                    'location' => self::exposure(), 'counters' => self::counters()];
        }]);
        register_rest_route(self::NS, '/file', ['methods' => 'GET', 'permission_callback' => $perm, 'callback' => function ($req) {
            $set = $req->get_param('set'); $name = $req->get_param('name');
            $p = self::file_path($set, $name);
            if (!$p) return new WP_Error('cfbk_not_found', '一覧にないファイルです', ['status' => 404]);
            self::send_file($p, $name);
        }]);
        register_rest_route(self::NS, '/manifest', ['methods' => 'GET', 'permission_callback' => $perm, 'callback' => function ($req) {
            $set = $req->get_param('set');
            $p = self::file_path($set, 'manifest.json');
            if ($p) self::send_file($p, 'manifest.json', 'application/json');
            if (!self::file_path($set, 'manifest.json.part001')) return new WP_Error('cfbk_not_found', '一覧にないセットです', ['status' => 404]);
            while (ob_get_level()) ob_end_clean();
            nocache_headers(); header('Content-Type: application/json');
            for ($i = 1; ($q = self::file_path($set, sprintf('manifest.json.part%03d', $i))); $i++) readfile($q);
            exit;
        }]);
        register_rest_route(self::NS, '/upload', ['methods' => 'GET', 'permission_callback' => $perm, 'callback' => function ($req) {
            $rel = (string)$req->get_param('path');
            if ($rel === '' || strpos($rel, "\0") !== false || strpos($rel, '..') !== false || $rel[0] === '/' || strpos($rel, '\\') !== false) {
                return new WP_Error('cfbk_bad_path', 'パスが不正です', ['status' => 400]);
            }
            $root = realpath(wp_get_upload_dir()['basedir']);
            $p = realpath($root . '/' . $rel);
            if (!$root || !$p || strpos($p, $root . '/') !== 0 || !is_file($p)) return new WP_Error('cfbk_not_found', 'ファイルがありません', ['status' => 404]);
            self::send_file($p, basename($p));
        }]);
        register_rest_route(self::NS, '/run', ['methods' => 'POST', 'permission_callback' => $perm, 'callback' => function () {
            $r = self::start('rest');
            return ['job' => self::job_public(), 'last' => get_option(self::OPT_LAST) ?: null, 'result' => is_array($r) && isset($r['ok']) ? $r : null];
        }]);
    }
    private static function job_public() {
        $j = get_option(self::OPT_JOB);
        if (!is_array($j)) return null;
        return ['set' => $j['set'], 'by' => $j['by'], 'started' => $j['started'], 'step' => $j['step'],
                'table' => ($j['ti'] ?? 0) . '/' . count($j['tables'] ?? []), 'db_part' => $j['part'] ?? 1];
    }

    /* ---------- 管理画面 ---------- */

    public static function admin_run() {
        if (!current_user_can('manage_options')) wp_die('権限がありません。');
        check_admin_referer('cfbk_run');
        self::start('manual');
        wp_safe_redirect(admin_url('tools.php?page=cfbackup&ran=1'));
        exit;
    }
    public static function admin_dl() {
        if (!current_user_can('manage_options')) wp_die('権限がありません。');
        check_admin_referer('cfbk_dl');
        $set = sanitize_text_field(wp_unslash($_GET['set'] ?? '')); $name = sanitize_text_field(wp_unslash($_GET['name'] ?? ''));
        $p = self::file_path($set, $name);
        if (!$p) wp_die('一覧にないファイルです。');
        self::send_file($p, $name);
    }
    private static function mb($b) { return $b >= 1048576 ? round($b / 1048576, 1) . 'MB' : round($b / 1024) . 'KB'; }

    public static function page() {
        if (!current_user_can('manage_options')) return;
        $last = get_option(self::OPT_LAST); $job = self::job_public(); $loc = self::exposure();
        echo '<div class="wrap"><h1>サイトのバックアップ</h1>';
        if (!empty($_GET['ran'])) echo '<div class="notice notice-info"><p>作り始めました。大きいときは数分かかります。少ししてからこのページを開き直してください。</p></div>';
        echo '<p>毎日（日本時間3時ごろ）、データベース丸ごと・カウンター3つの釣果・写真の一覧を、サーバーの外から読めない場所にまとめます。7日分だけ残します。</p>';
        echo '<table class="widefat striped" style="max-width:760px"><tbody>';
        echo '<tr><th>最後の結果</th><td>' . ($last ? esc_html(($last['ok'] ? '成功' : '失敗') . '　' . ($last['finished'] ?? '') . ($last['ok'] ? '　' . self::mb((int)$last['bytes']) . '（DB ' . (int)$last['db_parts'] . 'ファイル）' : '　' . ($last['error'] ?? ''))) : 'まだありません') . '</td></tr>';
        echo '<tr><th>作っている途中</th><td>' . ($job ? esc_html($job['set'] . '　' . $job['step'] . '　テーブル ' . $job['table']) : 'なし') . '</td></tr>';
        $n = wp_next_scheduled(self::HOOK);
        echo '<tr><th>次の自動バックアップ</th><td>' . ($n ? esc_html(wp_date('Y-m-d H:i', $n, new DateTimeZone('Asia/Tokyo'))) : '予約なし') . '</td></tr>';
        echo '<tr><th>置き場所</th><td>' . esc_html($loc['kind'] === 'outside_webroot' ? '公開フォルダの外' : ($loc['kind'] === 'none' ? '書ける場所がありません' : '公開フォルダの中（守りの確認：' . (!empty($loc['ok']) ? 'OK' : '要確認') . '・' . $loc['probe_status'] . '）')) . '</td></tr>';
        echo '</tbody></table>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin:16px 0"><input type="hidden" name="action" value="cfbk_run">';
        wp_nonce_field('cfbk_run');
        echo '<button class="button button-primary">今すぐバックアップ</button></form>';

        echo '<h2>カウンター3つの釣果</h2><table class="widefat striped" style="max-width:760px"><thead><tr><th>アプリ</th><th>件数</th><th>終了日時の新しい順（上位10件）</th></tr></thead><tbody>';
        $label = ['dragon' => 'ドラゴン', 'tairaba' => 'タイラバ', 'tipran' => 'ティップラン'];
        foreach (self::counters() as $app => $c) {
            echo '<tr><td>' . esc_html($label[$app]) . '</td><td>' . (empty($c['found']) ? '置き場所なし' : (int)$c['count']) . '</td><td>' . (empty($c['found']) ? '' : esc_html(implode('、', $c['top_end']))) . '</td></tr>';
        }
        echo '</tbody></table>';

        echo '<h2>残っているバックアップ</h2>';
        foreach (self::sets() as $s) {
            echo '<h3>' . esc_html($s['set']) . ($s['complete'] ? '　' . esc_html(self::mb((int)$s['bytes'])) : '　（未完了）') . '</h3>';
            if (!$s['complete']) continue;
            echo '<ul>';
            foreach ($s['files'] as $f) {
                $u = wp_nonce_url(admin_url('admin-post.php?action=cfbk_dl&set=' . rawurlencode($s['set']) . '&name=' . rawurlencode($f['name'])), 'cfbk_dl');
                echo '<li><a href="' . esc_url($u) . '">' . esc_html($f['name']) . '</a>　' . esc_html(self::mb((int)$f['size'])) . '</li>';
            }
            echo '</ul>';
        }
        echo '</div>';
    }
}
CF_Backup::init();
register_activation_hook(__FILE__, ['CF_Backup', 'activate']);
register_deactivation_hook(__FILE__, ['CF_Backup', 'deactivate']);
