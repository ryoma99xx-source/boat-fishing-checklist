<?php
/**
 * Plugin Name: シマアジの釣行記（1765）に魚種「その他」を付ける
 * Description: 有効にしたときに一度だけ、記事 1765（【釣行記】26-12-13 白間津シマアジ）に魚種（species）の「その他」（スラッグ other。これまでのシマアジ記事と同じ）を足して、自分を無効にします。ほかの分類は変えません。
 * Version: 1.0.0
 * Author: 3rd-Penguin Fishing Lab.
 */
if (!defined('ABSPATH')) exit;
register_activation_hook(__FILE__, function () {
    $t = get_term_by('slug', 'other', 'species');
    $p = get_post(1765);
    if (!$t || is_wp_error($t) || !$p) { update_option('cf_species_shimaaji1213_result', 'term or post not found'); return; }
    $r = wp_set_object_terms(1765, array((int) $t->term_id), 'species', true);   // true＝足すだけ
    clean_post_cache(1765);
    update_option('cf_species_shimaaji1213_result', is_wp_error($r) ? $r->get_error_message() : 'ok');
});
add_action('admin_init', function () {
    deactivate_plugins(plugin_basename(__FILE__));
});
