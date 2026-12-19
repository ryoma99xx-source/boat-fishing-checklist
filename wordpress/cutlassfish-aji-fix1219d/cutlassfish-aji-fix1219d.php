<?php
/**
 * Plugin Name: アジ釣り入門に「おいしいのはどっち？」と「船宿の選び方」の段を足す（一度きり）
 * Description: 有効にしたときに一度だけ、記事 201 の本文の FROM 3RD PENGUIN の枠のすぐ前に、TASTE（浅場と深場、おいしいのはどっち？）と CHOOSE（どの船がどっち？ 船宿の選び方）の2段を足して、自分を無効にします。目印がちょうど1か所のときだけ書き換えます。2026-12-19。
 * Version: 1.0.0
 * Author: 3rd-Penguin Fishing Lab.
 */
if (!defined('ABSPATH')) exit;
register_activation_hook(__FILE__, function () {
    $p = get_post(201);
    if (!$p) { update_option('cf_aji_fix1219d_result', 'post not found', false); return; }
    $marker = '<!-- wp:html -->
<div class="essay">';
    $add = '<h2><span class="en">TASTE</span>浅場と深場、おいしいのはどっち？</h2>
<p>ちなみに、どっちのアジがおいしいかといえば、<b>どっちもおいしい</b>です。浅場の小型でも脂のノリがすごくて、メチャクチャおいしい。深場の大型も特有の旨みが出て、それはそれでおいしいです。</p>
<p>一方で、こればかりは運なのですが、群れや個体によっては、浅場でも深場でも<b>「これは食べられない…」という魚に当たる</b>ことがあります。工場排水のような、ケミカル臭がするアジが存在するのです。</p>
<p>私は、育った環境や餌が原因の可能性が高いと考えています。浅場の場合は<b>群れ全体でダメ</b>なケースが多く、深場は<b>個体次第</b>といった感じです。深場の魚は岸から離れたところで育つので、生息環境というよりも、育つまでにどんな餌を食べてきたかに左右されるはず。臭い餌を食べて育った個体は、体内にその臭いが溜まってしまうんだろうな、と考えています。</p>
<h2><span class="en">CHOOSE</span>どの船がどっち？ 船宿の選び方</h2>
<p>最後に、乗る船の選び方です。目安として、<b>金沢八景より北はライトアジ（浅場）</b>、<b>横須賀より南のアジ船は深場</b>です。</p>
<p>ネットで船宿の情報を見るときは、<b>「ライトアジ」かどうか</b>を確かめましょう。分からなければ、<b>電話でちゃんと聞く</b>のがいちばん確実です。</p>

';
    $n = substr_count($p->post_content, $marker);
    if ($n !== 1) { update_option('cf_aji_fix1219d_result', 'unexpected count ' . $n, false); return; }
    if (strpos($p->post_content, 'TASTE</span>') !== false) { update_option('cf_aji_fix1219d_result', 'already added', false); return; }
    kses_remove_filters();
    $r = wp_update_post(['ID' => 201, 'post_content' => str_replace($marker, $add . $marker, $p->post_content)], true);
    kses_init_filters();
    clean_post_cache(201);
    update_option('cf_aji_fix1219d_result', is_wp_error($r) ? $r->get_error_message() : 'ok', false);
});
add_action('admin_init', function () { deactivate_plugins(plugin_basename(__FILE__)); });
