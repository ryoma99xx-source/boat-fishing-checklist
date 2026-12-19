<?php
/**
 * Plugin Name: 12/19の釣行記の図（1783）のキャプションを直す
 * Description: 有効にしたときに一度だけ、メディア 1783（dc-timeline-scaled.jpg、記事 1779 の写真）のキャプションを「ドラゴンカウンターの記録。12時台に10本、最後の15分だけで7本。」にして、自分を無効にします。alt やほかの項目は変えません。
 * Version: 1.0.0
 * Author: 3rd-Penguin Fishing Lab.
 */
if (!defined('ABSPATH')) exit;
register_activation_hook(__FILE__, function () {
    $id = 1783;
    $a = get_post($id);
    $file = $a ? basename((string) get_attached_file($id)) : '';
    if (!$a || $a->post_type !== 'attachment' || (int) $a->post_parent !== 1779 || strpos($file, 'dc-timeline') !== 0) {
        update_option('cf_caption_1783_result', 'attachment not found or not the expected one'); return;
    }
    $r = wp_update_post(array('ID' => $id, 'post_excerpt' => 'ドラゴンカウンターの記録。12時台に10本、最後の15分だけで7本。'), true);
    clean_post_cache($id);
    update_option('cf_caption_1783_result', is_wp_error($r) ? $r->get_error_message() : 'ok');
});
add_action('admin_init', function () {
    deactivate_plugins(plugin_basename(__FILE__));
});
