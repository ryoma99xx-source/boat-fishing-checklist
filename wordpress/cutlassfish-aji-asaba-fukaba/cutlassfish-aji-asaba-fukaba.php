<?php
/**
 * Plugin Name: アジ釣り入門の記事に、浅場と深場の比較図・表と関連記事を足す（一度きり）
 * Description: 有効にしたときに一度だけ、記事 201 のリード文の後に「浅場と深場の違い」のイラスト・表・なぜ？の説明を、最後に FROM 3RD PENGUIN と関連記事バナーを足して、自分を無効にします。既存の本文は変えません。2026-12-05。
 * Version: 1.0.0
 * Author: 3rd-Penguin Fishing Lab.
 */
if (!defined('ABSPATH')) exit;
register_activation_hook(__FILE__, function () {
    $res = function ($m) { update_option('cf_aji_asaba_fukaba_result', $m, false); };
    $p = get_post(201);
    if (!$p) { $res('post not found'); return; }
    $c = $p->post_content;
    if (strpos($c, 'ひと目でわかる、浅場と深場の違い') !== false) { $res('already done'); return; }
    if (substr_count($c, 'class="lead"') !== 1) { $res('lead count ' . substr_count($c, 'class="lead"')); return; }
    $pos = strpos($c, '</p>', strpos($c, 'class="lead"'));
    if ($pos === false) { $res('lead end not found'); return; }
    $pos += 4;
    if (preg_match('/^\s*<!-- \/wp:[a-z\/-]+ -->/', substr($c, $pos), $m)) { $pos += strlen($m[0]); }

    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $tmp = wp_tempnam('aji-asaba-fukaba.jpg');
    copy(__DIR__ . '/aji-asaba-fukaba.jpg', $tmp);
    $aid = media_handle_sideload(['name' => 'aji-asaba-fukaba.jpg', 'tmp_name' => $tmp], 201, '東京湾のアジ釣り 浅場のライトアジと深場のアジの違い');
    if (is_wp_error($aid)) { $res('media: ' . $aid->get_error_message()); return; }
    update_post_meta($aid, '_wp_attachment_image_alt', '東京湾のアジ釣り 浅場のライトアジと深場のアジの違い');
    $url = wp_get_attachment_url($aid);
    $u888 = wp_get_attachment_image_url(888, 'medium_large') ?: wp_get_attachment_url(888);
    $u462 = wp_get_attachment_image_url(462, 'medium_large') ?: wp_get_attachment_url(462);
    if (!$u888 || !$u462) { $res('banner media missing'); return; }

    $block = <<<'HTML'
<h2><span class="en">CHECK</span>ひと目でわかる、浅場と深場の違い</h2>
<img src="AJIILLURL" alt="東京湾のアジ釣り 浅場のライトアジと深場のアジの違いを表したイラスト" loading="lazy" style="display:block;width:100%;border-radius:8px;margin:0 0 14px">
<div style="overflow-x:auto;margin:0 0 14px"><table style="width:100%;border-collapse:collapse;font-size:14px;line-height:1.6">
<tr><th style="border:1px solid #2a3a52;padding:6px 8px;background:#16263a;text-align:left;white-space:nowrap"></th><th style="border:1px solid #2a3a52;padding:6px 8px;background:#16263a;text-align:left;white-space:nowrap">浅場のライトアジ</th><th style="border:1px solid #2a3a52;padding:6px 8px;background:#16263a;text-align:left;white-space:nowrap">深場のアジ</th></tr>
<tr><th style="border:1px solid #2a3a52;padding:6px 8px;background:#16263a;text-align:left;white-space:nowrap">水深</th><td style="border:1px solid #2a3a52;padding:6px 8px;vertical-align:top">10〜30m前後</td><td style="border:1px solid #2a3a52;padding:6px 8px;vertical-align:top">50〜80m程度</td></tr>
<tr><th style="border:1px solid #2a3a52;padding:6px 8px;background:#16263a;text-align:left;white-space:nowrap">場所</th><td style="border:1px solid #2a3a52;padding:6px 8px;vertical-align:top">岸寄りの浅場</td><td style="border:1px solid #2a3a52;padding:6px 8px;vertical-align:top">沖の、潮の速いポイント</td></tr>
<tr><th style="border:1px solid #2a3a52;padding:6px 8px;background:#16263a;text-align:left;white-space:nowrap">ビシ（オモリ）</th><td style="border:1px solid #2a3a52;padding:6px 8px;vertical-align:top">40号ほど</td><td style="border:1px solid #2a3a52;padding:6px 8px;vertical-align:top">100〜130号</td></tr>
<tr><th style="border:1px solid #2a3a52;padding:6px 8px;background:#16263a;text-align:left;white-space:nowrap">道具</th><td style="border:1px solid #2a3a52;padding:6px 8px;vertical-align:top">竿もリールも軽い。レンタルが充実</td><td style="border:1px solid #2a3a52;padding:6px 8px;vertical-align:top">オモリ負けしない竿。比較的重い道具</td></tr>
<tr><th style="border:1px solid #2a3a52;padding:6px 8px;background:#16263a;text-align:left;white-space:nowrap">釣れるアジ</th><td style="border:1px solid #2a3a52;padding:6px 8px;vertical-align:top">20cm前後が中心。数が伸びやすい</td><td style="border:1px solid #2a3a52;padding:6px 8px;vertical-align:top">25〜30cmの良型が中心。<b>40cm以上の大型</b>も</td></tr>
<tr><th style="border:1px solid #2a3a52;padding:6px 8px;background:#16263a;text-align:left;white-space:nowrap">揺れ</th><td style="border:1px solid #2a3a52;padding:6px 8px;vertical-align:top">波が立ちにくく、船酔いしにくい</td><td style="border:1px solid #2a3a52;padding:6px 8px;vertical-align:top">沖に出るぶん、揺れる日もある</td></tr>
<tr><th style="border:1px solid #2a3a52;padding:6px 8px;background:#16263a;text-align:left;white-space:nowrap">釣り方</th><td style="border:1px solid #2a3a52;padding:6px 8px;vertical-align:top">コマセの煙幕に仕掛けを置いて待つ。置き竿でもアタる</td><td style="border:1px solid #2a3a52;padding:6px 8px;vertical-align:top">こまめなタナ取りと、底の取り直し</td></tr>
<tr><th style="border:1px solid #2a3a52;padding:6px 8px;background:#16263a;text-align:left;white-space:nowrap">誰向け</th><td style="border:1px solid #2a3a52;padding:6px 8px;vertical-align:top">初めての船釣り、子ども連れ、船酔いが心配な人</td><td style="border:1px solid #2a3a52;padding:6px 8px;vertical-align:top">比較的重い道具を扱えて、潮の速い釣りに対応できる人。良型・大型を狙いたい人</td></tr>
</table></div>
<div class="pull"><span class="k en">WHY?</span><b>なぜ浅場は船酔いしにくいの？</b>　ライトアジの釣り場は、岸に近い浅場です。波は風が長い距離を吹き渡るほど大きく育つので、陸に近い場所ほど波が立ちにくく、船の揺れも小さくなります。<br><b>なぜ深場は重い道具が要るの？</b>　水深があって潮も速いので、軽いビシでは流されて、タナまで届きません。100〜130号の重いビシを、オモリ負けしない竿で扱う必要があります。</div>
HTML;
    $essay = <<<'HTML'
<div class="essay">
  <span class="k">FROM 3RD PENGUIN</span>
  <p>子どもを連れて行くなら、まずは浅場のライトアジから。私がワンオペで子ども2人を連れて行ったときの様子は、釣行記に書いています。釣ったアジは、ぜひアジフライで。</p>
  <div class="cf-related" style="margin:18px 0 14px">
<a href="https://cutlassfish.tokyo/article/choko-260927/" style="display:flex;gap:14px;align-items:center;margin:14px 0;padding:12px;border:2px solid #41c9c6;border-radius:14px;background:#0f1a28;color:#ffffff !important;text-decoration:none">
  <img src="MEDIA888" alt="" loading="lazy" style="flex:none;width:84px;height:105px;object-fit:cover;border-radius:8px;margin:0">
  <span style="display:block;min-width:0"><span style="display:block;font-size:12px;letter-spacing:.12em;color:#41c9c6;font-weight:700">関連記事</span><span style="display:block;font-size:16px;font-weight:700;line-height:1.5;color:#ffffff">【釣行記】26-09-27 思い立って午後アジ便へ｜ワンオペで子ども２人、結果は67匹！</span><span style="display:block;font-size:13px;color:#9fb4c6;margin-top:4px">記事を読む →</span></span>
</a>
<a href="https://cutlassfish.tokyo/article/recipe-aji-fry/" style="display:flex;gap:14px;align-items:center;margin:14px 0;padding:12px;border:2px solid #41c9c6;border-radius:14px;background:#0f1a28;color:#ffffff !important;text-decoration:none">
  <img src="MEDIA462" alt="" loading="lazy" style="flex:none;width:84px;height:105px;object-fit:cover;border-radius:8px;margin:0">
  <span style="display:block;min-width:0"><span style="display:block;font-size:12px;letter-spacing:.12em;color:#41c9c6;font-weight:700">関連記事</span><span style="display:block;font-size:16px;font-weight:700;line-height:1.5;color:#ffffff">【レシピ】無重力食感！ 半生プラチナアジフライ</span><span style="display:block;font-size:13px;color:#9fb4c6;margin-top:4px">記事を読む →</span></span>
</a>
</div>
  <p class="sign">ペンギン1号@3rd Penguin Fishing Lab</p>
</div>
HTML;
    $block = str_replace('AJIILLURL', esc_url($url), $block);
    $essay = str_replace(['MEDIA888', 'MEDIA462'], [esc_url($u888), esc_url($u462)], $essay);
    $new = substr($c, 0, $pos) . "\n\n<!-- wp:html -->\n" . $block . "\n<!-- /wp:html -->\n\n" . substr($c, $pos);
    $new = rtrim($new) . "\n\n<!-- wp:html -->\n" . $essay . "\n<!-- /wp:html -->\n";
    kses_remove_filters();
    $r = wp_update_post(['ID' => 201, 'post_content' => $new], true);
    kses_init_filters();
    clean_post_cache(201);
    $res(is_wp_error($r) ? $r->get_error_message() : 'ok media ' . $aid);
});
add_action('admin_init', function () { deactivate_plugins(plugin_basename(__FILE__)); });
