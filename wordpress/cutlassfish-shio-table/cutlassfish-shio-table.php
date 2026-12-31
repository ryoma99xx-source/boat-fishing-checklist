<?php
/**
 * Plugin Name: Cutlassfish Shio Table
 * Description: 潮と流れマップの記事の上の方に「今日の東京湾 潮流表」を差し込む（記事の本文は書き換えない）。[shio_table] でほかの記事にも置ける。計算はブラウザの中だけで行い、外部への通信はしない。
 * Version: 1.1.0
 */
if (!defined('ABSPATH')) { exit; }

final class CF_Shio_Table {
    const VER = '1.0.0';
    const POST = 1162;   // 東京湾の潮と流れマップの記事
    const TOOL = 'https://tide-current-map.cutlassfish.tokyo/';

    public static function init() {
        add_filter('the_content', array(__CLASS__, 'filter'), 20);
        add_shortcode('shio_table', array(__CLASS__, 'block'));
    }

    /** 最初の「潮と流れマップを使う」ボタンのすぐ後ろ。無ければ最初の見出しの前。 */
    public static function filter($html) {
        if (is_admin() || is_feed() || !is_singular('tachiuo_post') || !in_the_loop() || !is_main_query() || get_the_ID() !== self::POST || strpos($html, 'cf-shio') !== false) { return $html; }
        $a = strpos($html, '潮と流れマップを使う');
        $b = $a === false ? false : strpos($html, '</p>', $a);
        if ($b !== false) { return substr_replace($html, "\n" . self::block() . self::why(), $b + 4, 0); }
        $h = strpos($html, '<h2');
        return $h === false ? $html : substr_replace($html, self::block() . self::why() . "\n", $h, 0);
    }

    /** 表の下の、解説記事へのリンク（マップの記事だけ） */
    public static function why() {
        return '<p style="margin:0 0 32px;max-width:720px"><a href="https://cutlassfish.tokyo/article/tokyo-bay-tidal-current-why/" style="display:block;padding:14px 16px;border:2px solid #41c9c6;border-radius:14px;background:#0f1a28;color:#ffffff!important;text-decoration:none;font-size:16px;font-weight:700;line-height:1.5">'
             . '<span style="display:block;font-size:12px;letter-spacing:.12em;color:#41c9c6">解説記事</span>表と実際の流れがズレる理由 →</a></p>';
    }

    public static function block() {
        $js = esc_url(plugins_url('shio-table.js', __FILE__) . '?v=' . self::VER);
        return file_get_contents(__DIR__ . '/block.html') . '<script src="' . $js . '" defer></script>';
    }
}
CF_Shio_Table::init();
