<?php
/**
 * Plugin Name: 12/19の釣行記の写真（1781）のキャプションを直す
 * Description: 有効にしたときに一度だけ、メディア 1781（tachi-tenya-green.jpg、記事 1779 の写真）のキャプションを「アタリのあったテンヤ。イワシに残った歯形からも、小型だったことが分かります。」にして、自分を無効にします。alt やほかの項目は変えません。
 * Version: 1.0.0
 * Author: 3rd-Penguin Fishing Lab.
 */
if (!defined('ABSPATH')) exit;
register_activation_hook(__FILE__, function () {
    $id = 1781;
    $a = get_post($id);
    $file = $a ? basename((string) get_attached_file($id)) : '';
    if (!$a || $a->post_type !== 'attachment' || (int) $a->post_parent !== 1779 || strpos($file, 'tachi-tenya-green') !== 0) {
        update_option('cf_caption_1781_result', 'attachment not found or not the expected one'); return;
    }
    $r = wp_update_post(array('ID' => $id, 'post_excerpt' => 'アタリのあったテンヤ。イワシに残った歯形からも、小型だったことが分かります。'), true);
    clean_post_cache($id);
    update_option('cf_caption_1781_result', is_wp_error($r) ? $r->get_error_message() : 'ok');
});
add_action('admin_init', function () {
    deactivate_plugins(plugin_basename(__FILE__));
});
