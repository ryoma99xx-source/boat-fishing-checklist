<?php
/**
 * Plugin Name: イカ早見表の記事に魚種「イカ」を付ける
 * Description: 有効にしたときに一度だけ、記事 1844（イカの種類別「食感と味」早見表）に魚種（species）の「イカ」（スラッグ ika）を足して、自分を無効にします。ほかの分類は変えません。2026-12-31。
 * Version: 1.0.0
 * Author: 3rd-Penguin Fishing Lab.
 */
if (!defined('ABSPATH')) exit;
register_activation_hook(__FILE__, function () {
    $t = get_term_by('slug', 'ika', 'species');
    $p = get_post(1844);
    if (!$t || is_wp_error($t) || !$p) { update_option('cf_species_ika1844_result', 'term or post not found'); return; }
    $r = wp_set_object_terms(1844, array((int) $t->term_id), 'species', true);   // true＝足すだけ
    clean_post_cache(1844);
    update_option('cf_species_ika1844_result', is_wp_error($r) ? $r->get_error_message() : 'ok');
});
add_action('admin_init', function () {
    deactivate_plugins(plugin_basename(__FILE__));
});
