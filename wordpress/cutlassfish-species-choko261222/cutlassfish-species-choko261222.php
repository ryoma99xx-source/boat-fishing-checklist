<?php
/**
 * Plugin Name: タチウオの釣行記（1792）に魚種「太刀魚」を付ける
 * Description: 有効にしたときに一度だけ、記事 1792（【釣行記】26-12-22 冬タチなのに、夏の釣れ方？）に魚種（species）の「太刀魚」（スラッグ tachiuo）を足して、自分を無効にします。ほかの分類は変えません。
 * Version: 1.0.0
 * Author: 3rd-Penguin Fishing Lab.
 */
if (!defined('ABSPATH')) exit;
register_activation_hook(__FILE__, function () {
    $t = get_term_by('slug', 'tachiuo', 'species');
    $p = get_post(1792);
    if ($p && strpos($p->post_title, '26-12-22') === false) { $p = null; }
    if (!$t || is_wp_error($t) || !$p) { update_option('cf_species_choko261222_result', 'term or post not found'); return; }
    $r = wp_set_object_terms(1792, array((int) $t->term_id), 'species', true);   // true＝足すだけ
    clean_post_cache(1792);
    update_option('cf_species_choko261222_result', is_wp_error($r) ? $r->get_error_message() : 'ok');
});
add_action('admin_init', function () {
    deactivate_plugins(plugin_basename(__FILE__));
});
