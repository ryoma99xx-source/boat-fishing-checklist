<?php
/**
 * Plugin Name: リール糸管理ツールの記事のボタンの影を戻す（一度きり）
 * Description: 有効にしたときに一度だけ、記事 528 の「ツールを使う」ボタン2つに、写真を足したときに消えた影（box-shadow）を戻して、自分を無効にします。ほかの部分は変えません。2026-11-29。
 * Version: 1.0.0
 * Author: 3rd-Penguin Fishing Lab.
 */
if (!defined('ABSPATH')) exit;
register_activation_hook(__FILE__, function () {
    $p = get_post(528);
    if (!$p) { update_option('cf_restore_rlm_shadow_result', 'post not found', false); return; }
    $old = 'href="https://reel-line-manager.cutlassfish.tokyo" target="_blank" rel="noopener" style="display:inline-block;background:#e53935;color:#ffffff !important;font-size:18px;font-weight:700;padding:16px 32px;border-radius:8px;text-decoration:none"';
    $new = 'href="https://reel-line-manager.cutlassfish.tokyo" target="_blank" rel="noopener" style="display:inline-block;background:#e53935;color:#ffffff !important;font-size:18px;font-weight:700;padding:16px 32px;border-radius:8px;text-decoration:none;box-shadow:0 4px 10px rgba(0,0,0,0.18)"';
    $n = substr_count($p->post_content, $old);
    if ($n !== 2) { update_option('cf_restore_rlm_shadow_result', 'unexpected count ' . $n, false); return; }
    kses_remove_filters();
    $r = wp_update_post(['ID' => 528, 'post_content' => str_replace($old, $new, $p->post_content)], true);
    kses_init_filters();
    clean_post_cache(528);
    update_option('cf_restore_rlm_shadow_result', is_wp_error($r) ? $r->get_error_message() : 'ok', false);
});
add_action('admin_init', function () { deactivate_plugins(plugin_basename(__FILE__)); });
