<?php
/**
 * Plugin Name: アジ釣り入門の船宿の選び方の2つ目の段落を直す（一度きり）
 * Description: 有効にしたときに一度だけ、記事 201 の CHOOSE の段の2つ目の段落を「前に書いたとおり、予約のときは…」に直して、自分を無効にします。ほかの部分は変えません。2026-12-22。
 * Version: 1.0.0
 * Author: 3rd-Penguin Fishing Lab.
 */
if (!defined('ABSPATH')) exit;
register_activation_hook(__FILE__, function () {
    $p = get_post(201);
    if (!$p) { update_option('cf_aji_fix1222_result', 'post not found', false); return; }
    $old = '<p>ネットで船宿の情報を見るときは、<b>「ライトアジ」かどうか</b>を確かめましょう。分からなければ、<b>電話でちゃんと聞く</b>のがいちばん確実です。</p>';
    $n = substr_count($p->post_content, $old);
    if ($n !== 1) { update_option('cf_aji_fix1222_result', 'unexpected count ' . $n, false); return; }
    kses_remove_filters();
    $r = wp_update_post(['ID' => 201, 'post_content' => str_replace($old, '<p>前に書いたとおり、予約のときは<b>「ライトアジ」かどうか</b>を必ず確かめましょう。ネットで分からなければ、<b>電話でちゃんと聞く</b>のがいちばん確実です。</p>', $p->post_content)], true);
    kses_init_filters();
    clean_post_cache(201);
    update_option('cf_aji_fix1222_result', is_wp_error($r) ? $r->get_error_message() : 'ok', false);
});
add_action('admin_init', function () { deactivate_plugins(plugin_basename(__FILE__)); });
