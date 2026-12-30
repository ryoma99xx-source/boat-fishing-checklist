<?php
/**
 * Plugin Name: 潮流マップの記事の題名を変える
 * Description: 有効にしたときに一度だけ、記事 1162 の題名だけを変えて、自分を無効にします（本文・抜粋・スラッグは変えない。今の題名が想定と違うときは何もしない）。オーナー承認 2026-12-31。
 * Version: 1.0.0
 */
if (!defined('ABSPATH')) exit;
register_activation_hook(__FILE__, function () {
    global $wpdb;
    $old = '【便利ツール】東京湾の潮と流れマップを作りました';
    $new = '東京湾の潮流マップと潮流表｜今日の潮の向きと強さ（無料）';
    $r = $wpdb->update($wpdb->posts, array('post_title' => $new, 'post_modified' => current_time('mysql'), 'post_modified_gmt' => current_time('mysql', 1)), array('ID' => 1162, 'post_title' => $old));
    clean_post_cache(1162);
    update_option('cf_title_1162_result', $r === 1 ? 'ok' : 'not changed');
});
add_action('admin_init', function () { deactivate_plugins(plugin_basename(__FILE__)); });
