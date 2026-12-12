<?php
/**
 * Plugin Name: トラフグの釣行記（1755）に魚種「トラフグ・湾フグ」を付ける
 * Description: 有効にしたときに一度だけ、記事 1755（【釣行記】26-12-12 冬の小虎狩り）に魚種（species）の「トラフグ・湾フグ」（スラッグ torafugu）を足して、自分を無効にします。ほかの分類は変えません。
 * Version: 1.0.0
 * Author: 3rd-Penguin Fishing Lab.
 */
if (!defined('ABSPATH')) exit;
register_activation_hook(__FILE__, function () {
    $t = get_term_by('slug', 'torafugu', 'species');
    $p = get_post(1755);
    if (!$t || is_wp_error($t) || !$p) { update_option('cf_species_fugu1212_result', 'term or post not found'); return; }
    $r = wp_set_object_terms(1755, array((int) $t->term_id), 'species', true);   // true＝足すだけ
    clean_post_cache(1755);
    update_option('cf_species_fugu1212_result', is_wp_error($r) ? $r->get_error_message() : 'ok');
});
add_action('admin_init', function () {
    deactivate_plugins(plugin_basename(__FILE__));
});
