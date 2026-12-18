<?php
/**
 * Plugin Name: トラフグの釣行記（1756）に魚種「トラフグ・湾フグ」を付ける（作り直し版）
 * Description: 有効にしたときに一度だけ、作り直した記事 1756（【釣行記】26-12-12 冬の小虎狩り）に魚種（species）の「トラフグ・湾フグ」（スラッグ torafugu）を足し、スラッグが空なら choko-261212 を入れて、自分を無効にします。ほかの分類・本文は変えません。障害で消えた旧記事 1755 用の古いプラグインとは別物です。
 * Version: 1.0.0
 * Author: 3rd-Penguin Fishing Lab.
 */
if (!defined('ABSPATH')) exit;
register_activation_hook(__FILE__, function () {
    global $wpdb;
    $id = 1756; $slug = 'choko-261212';
    $t = get_term_by('slug', 'torafugu', 'species');
    $p = get_post($id);
    if (!$t || is_wp_error($t) || !$p || $p->post_type !== 'tachiuo_post' || strpos($p->post_title, '26-12-12') === false) {
        update_option('cf_species_fugu1212r_result', 'term or post not found'); return;
    }
    $r = wp_set_object_terms($id, array((int) $t->term_id), 'species', true);   // true＝足すだけ
    $msg = is_wp_error($r) ? $r->get_error_message() : 'species ok';
    if ($p->post_name === '') {
        $used = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_name = %s AND ID <> %d", 'tachiuo_post', $slug, $id));
        if ($used === 0) {
            $wpdb->update($wpdb->posts, array('post_name' => $slug), array('ID' => $id));
            $msg .= ' / slug set';
        } else {
            $msg .= ' / slug in use: ' . $used;
        }
    }
    clean_post_cache($id);
    update_option('cf_species_fugu1212r_result', $msg);
});
add_action('admin_init', function () {
    deactivate_plugins(plugin_basename(__FILE__));
});
