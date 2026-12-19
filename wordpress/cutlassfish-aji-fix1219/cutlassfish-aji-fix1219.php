<?php
/**
 * Plugin Name: アジ釣り入門の表の「釣り方」の行を消し、「東京湾の最初の一杯」を直す（一度きり）
 * Description: 有効にしたときに一度だけ、記事 201 の本文から、浅場と深場の比較表の「釣り方」の行を1行消し、「東京湾の最初の一杯」を「東京湾で初めての船釣り」に直して、自分を無効にします。どちらも出現がちょうど1つのときだけ書き換えます。ほかの部分は変えません。2026-12-19。
 * Version: 1.0.0
 * Author: 3rd-Penguin Fishing Lab.
 */
if (!defined('ABSPATH')) exit;
register_activation_hook(__FILE__, function () {
    $p = get_post(201);
    if (!$p) { update_option('cf_aji_fix1219_result', 'post not found', false); return; }
    $row = '<tr><th style="border:1px solid #2a3a52;padding:6px 8px;background:#16263a;text-align:left;white-space:nowrap">釣り方</th><td style="border:1px solid #2a3a52;padding:6px 8px;vertical-align:top">コマセの煙幕に仕掛けを置いて待つ。置き竿でもアタる</td><td style="border:1px solid #2a3a52;padding:6px 8px;vertical-align:top">こまめなタナ取りと、底の取り直し</td></tr>
';
    $old = '東京湾の最初の一杯';
    $n1 = substr_count($p->post_content, $row);
    $n2 = substr_count($p->post_content, $old);
    if ($n1 !== 1 || $n2 !== 1) { update_option('cf_aji_fix1219_result', 'unexpected count row=' . $n1 . ' phrase=' . $n2, false); return; }
    $new = str_replace($old, '東京湾で初めての船釣り', str_replace($row, '', $p->post_content));
    kses_remove_filters();
    $r = wp_update_post(['ID' => 201, 'post_content' => $new], true);
    kses_init_filters();
    clean_post_cache(201);
    update_option('cf_aji_fix1219_result', is_wp_error($r) ? $r->get_error_message() : 'ok', false);
});
add_action('admin_init', function () { deactivate_plugins(plugin_basename(__FILE__)); });
