<?php
/**
 * Plugin Name: アジ釣り入門の比較表を直す（一度きり）
 * Description: 有効にしたときに一度だけ、記事 201 に足した比較表・図を直して、自分を無効にします（レンタルは両方あり、深場のビシは130号、PE1.5号・60号ビシの船の注記、図の差し替え）。ほかの部分は変えません。2026-12-05。
 * Version: 1.0.0
 * Author: 3rd-Penguin Fishing Lab.
 */
if (!defined('ABSPATH')) exit;
register_activation_hook(__FILE__, function () {
    $res = function ($m) { update_option('cf_aji_fix1205_result', $m, false); };
    $p = get_post(201);
    if (!$p) { $res('post not found'); return; }
    $c = $p->post_content;
    $pairs = [
        ['<td style="border:1px solid #2a3a52;padding:6px 8px;vertical-align:top">竿もリールも軽い。レンタルが充実</td>', '<td style="border:1px solid #2a3a52;padding:6px 8px;vertical-align:top">竿もリールも軽い</td>'],
        ['<td style="border:1px solid #2a3a52;padding:6px 8px;vertical-align:top">40号ほど</td><td style="border:1px solid #2a3a52;padding:6px 8px;vertical-align:top">100〜130号</td></tr>', '<td style="border:1px solid #2a3a52;padding:6px 8px;vertical-align:top">40号ほど</td><td style="border:1px solid #2a3a52;padding:6px 8px;vertical-align:top">130号<br><small>※一部、PE1.5号・60号ビシでやる船もあります（のりゆき丸）</small></td></tr>'],
        ['<td style="border:1px solid #2a3a52;padding:6px 8px;vertical-align:top">オモリ負けしない竿。比較的重い道具</td></tr>', '<td style="border:1px solid #2a3a52;padding:6px 8px;vertical-align:top">オモリ負けしない竿。比較的重い道具</td></tr>
<tr><th style="border:1px solid #2a3a52;padding:6px 8px;background:#16263a;text-align:left;white-space:nowrap">レンタル</th><td style="border:1px solid #2a3a52;padding:6px 8px;vertical-align:top">あり</td><td style="border:1px solid #2a3a52;padding:6px 8px;vertical-align:top">あり</td></tr>'],
        ['100〜130号の重いビシ', '130号の重いビシ'],
    ];
    foreach ($pairs as $i => $pr) {
        if (substr_count($c, $pr[0]) !== 1) { $res('pair ' . $i . ' count ' . substr_count($c, $pr[0])); return; }
    }
    if (!preg_match('#https://cutlassfish\.tokyo/wp-content/uploads/[0-9/]+aji-asaba-fukaba[^"]*\.jpg#', $c, $m)) { $res('old image not found'); return; }
    $old_url = $m[0];
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $tmp = wp_tempnam('aji-asaba-fukaba-2.jpg');
    copy(__DIR__ . '/aji-asaba-fukaba-2.jpg', $tmp);
    $aid = media_handle_sideload(['name' => 'aji-asaba-fukaba-2.jpg', 'tmp_name' => $tmp], 201, '東京湾のアジ釣り 浅場のライトアジと深場のアジの違い');
    if (is_wp_error($aid)) { $res('media: ' . $aid->get_error_message()); return; }
    update_post_meta($aid, '_wp_attachment_image_alt', '東京湾のアジ釣り 浅場のライトアジと深場のアジの違い');
    foreach ($pairs as $pr) { $c = str_replace($pr[0], $pr[1], $c); }
    $c = str_replace($old_url, wp_get_attachment_url($aid), $c);
    kses_remove_filters();
    $r = wp_update_post(['ID' => 201, 'post_content' => $c], true);
    kses_init_filters();
    clean_post_cache(201);
    $res(is_wp_error($r) ? $r->get_error_message() : 'ok media ' . $aid);
});
add_action('admin_init', function () { deactivate_plugins(plugin_basename(__FILE__)); });
