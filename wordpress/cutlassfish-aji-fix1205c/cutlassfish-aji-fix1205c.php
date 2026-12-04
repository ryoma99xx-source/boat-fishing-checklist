<?php
/**
 * Plugin Name: アジ釣り入門の深場のビシの号数を直す（一度きり）
 * Description: 有効にしたときに一度だけ、記事 201 の本文「100〜130号級の重いビシ」を「130号の重いビシ」に直して、自分を無効にします。ほかの部分は変えません。2026-12-05。
 * Version: 1.0.0
 * Author: 3rd-Penguin Fishing Lab.
 */
if (!defined('ABSPATH')) exit;
register_activation_hook(__FILE__, function () {
    $p = get_post(201);
    if (!$p) { update_option('cf_aji_fix1205c_result', 'post not found', false); return; }
    $old = '100〜130号級の重いビシ';
    $n = substr_count($p->post_content, $old);
    if ($n !== 1) { update_option('cf_aji_fix1205c_result', 'unexpected count ' . $n, false); return; }
    kses_remove_filters();
    $r = wp_update_post(['ID' => 201, 'post_content' => str_replace($old, '130号の重いビシ', $p->post_content)], true);
    kses_init_filters();
    clean_post_cache(201);
    update_option('cf_aji_fix1205c_result', is_wp_error($r) ? $r->get_error_message() : 'ok', false);
});
add_action('admin_init', function () { deactivate_plugins(plugin_basename(__FILE__)); });
