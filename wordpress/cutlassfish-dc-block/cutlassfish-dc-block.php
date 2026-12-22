<?php
/**
 * Plugin Name: Cutlassfish Dragon Counter Block
 * Description: タチウオの記事の早い段階に、ドラゴンカウンターの紹介ブロックを自動で差し込み、記事の最後に「開く」ボタンが無ければ付ける（記事の本文は書き換えない）。オーナー決定 2026-12-22。
 * Version: 1.0.0
 */
if (!defined('ABSPATH')) { exit; }

final class CF_DC_Block {
    const TOOL  = 'https://dragon-counter.cutlassfish.tokyo/';
    const GUIDE = 'https://cutlassfish.tokyo/article/dragon-counter/';
    const SINCE = '2026-11-14';                       // この日以降の、魚種がタチウオの釣行記（choko-…）に入れる。これからの記事も自動
    const EXTRA = array('xday-nenmatsu-tenya');       // 釣行記ではないが、入れる記事

    public static function init() { add_filter('the_content', array(__CLASS__, 'filter'), 20); }

    public static function wants($p) {
        if (!$p || $p->post_type !== 'tachiuo_post') { return false; }
        if (in_array($p->post_name, self::EXTRA, true)) { return true; }
        // 下書きはスラッグが空のことがあるので、タイトルの【釣行記】でも見る
        $log = strpos((string) $p->post_name, 'choko-') === 0 || strpos((string) $p->post_title, '【釣行記】') === 0;
        return $log && substr((string) $p->post_date, 0, 10) >= self::SINCE && has_term('tachiuo', 'species', $p);
    }

    public static function filter($html) {
        if (is_admin() || is_feed() || !is_singular('tachiuo_post') || !in_the_loop() || !is_main_query()) { return $html; }
        if (strpos($html, 'cf-dcb') !== false || !self::wants(get_post())) { return $html; }
        return self::button(self::insert($html, self::block()));
    }

    /** 記事の最後の赤いボタン。本文にもう書いてある記事には付けない。「書いた人」の欄（別プラグイン）が先に付いていたら、その前に入れる。 */
    public static function button($html) {
        if (strpos($html, 'ドラゴンカウンターを開く') !== false) { return $html; }
        $b = "\n" . '<p style="text-align:center;margin:28px 0 36px"><a href="' . esc_url(self::TOOL) . '" target="_blank" rel="noopener" style="display:inline-block;background:#e53935;color:#ffffff !important;font-size:18px;font-weight:700;padding:14px 26px;border-radius:10px;text-decoration:none">ドラゴンカウンターを開く →</a></p>' . "\n";
        $p = strpos($html, '<aside class="cfsb-byline"');
        return $p === false ? $html . $b : substr_replace($html, $b, $p, 0);
    }

    /** 釣行データの一覧のすぐ後ろ。無ければ2つ目の見出しの前。どちらも無ければ何もしない。 */
    public static function insert($html, $block) {
        $d = strpos($html, '>DATA</span>');
        if ($d !== false) {
            $next = strpos($html, '<h2', $d);
            $end  = strpos($html, '</ul>', $d);
            if ($end !== false && ($next === false || $end < $next)) { return substr_replace($html, "\n" . $block, $end + 5, 0); }
            if ($next !== false) { return substr_replace($html, $block . "\n", $next, 0); }
        }
        $a = strpos($html, '<h2');
        $b = $a === false ? false : strpos($html, '<h2', $a + 3);
        return $b === false ? $html : substr_replace($html, $block . "\n", $b, 0);
    }

    public static function block() {
        $u = plugins_url('', __FILE__); $v = '?v=1.0.0'; $t = esc_url(self::TOOL); $g = esc_url(self::GUIDE);
        $css = '.cf-dcb{margin:26px 0;border-radius:14px;background:#13263a;overflow:hidden;max-width:560px}'
             . '.cf-dcb a{text-decoration:none!important}.cf-dcb img{margin:0!important;border-radius:0;display:block}'
             . '.cf-dcb .c{width:100%;height:auto}.cf-dcb .i{padding:16px 16px 18px}.cf-dcb .h{display:flex;gap:12px;align-items:center}'
             . '.cf-dcb .h img{width:48px;height:48px;border-radius:11px;flex:none}.cf-dcb .h span{display:block}'
             . '.cf-dcb .k{font-size:12px;line-height:1.4;color:#41c9c6}.cf-dcb .n{font-size:20px;line-height:1.35;font-weight:700;color:#fff}'
             . '.cf-dcb p{font-size:14.5px;line-height:1.75;margin:12px 0 14px;color:#cfdbe6}'
             . '.cf-dcb .g{display:block;text-align:center;background:#41c9c6;color:#0b1420!important;font-weight:700;font-size:16px;line-height:1.4;padding:12px;border-radius:10px}'
             . '.cf-dcb .u{display:block;text-align:center;color:#41c9c6!important;font-size:13px;line-height:1.4;padding:12px 0 2px}';
        return '<style>' . $css . '</style><aside class="cf-dcb" aria-label="ドラゴンカウンターの紹介">'
             . '<a href="' . $t . '" tabindex="-1" aria-hidden="true"><img class="c" src="' . esc_url($u . '/bars.jpg' . $v) . '" width="1200" height="256" alt="" loading="lazy"></a>'
             . '<div class="i"><div class="h"><img src="' . esc_url($u . '/icon.png' . $v) . '" width="48" height="48" alt="" loading="lazy">'
             . '<span><span class="k">タチウオ釣りの記録アプリ・無料</span><span class="n">ドラゴンカウンター</span></span></div>'
             . '<p>釣れたら1タップ。時間・テンヤ・誘い方が残り、「何時に、どの誘いで釣れたか」が帰ってから図で見られます。</p>'
             . '<a class="g" href="' . $t . '">ドラゴンカウンターを使ってみる</a><a class="u" href="' . $g . '">使い方を見る →</a></div></aside>';
    }
}
CF_DC_Block::init();
