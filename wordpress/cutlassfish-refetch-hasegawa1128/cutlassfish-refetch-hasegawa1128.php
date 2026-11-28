<?php
/**
 * Plugin Name: 11/28 の釣果速報で長谷川丸だけ取り直す（一度きり）
 * Description: 有効にしたときに一度だけ、2026-11-28 の釣果速報を「長谷川丸だけ」取り直して保存し、自分を無効にします。管理画面の「過去データ取得（船宿を選んで取り直す）」と同じ処理です。ほかの船宿は保存済みの値をそのまま引き継ぎます。保存の前に控え（スナップショット）が取られるので、管理画面から元に戻せます。オーナー指示 2026-11-29。
 * Version: 1.0.0
 * Author: 3rd-Penguin Fishing Lab.
 */
if (!defined('ABSPATH')) exit;
register_activation_hook(__FILE__, function () {
    if (!class_exists('TBTCC_Runner')) { update_option('cf_refetch_hasegawa1128_result', 'TBTCC_Runner not found', false); return; }
    $r = TBTCC_Runner::run(false, '2026-11-28', 'draft', ['長谷川丸']);   // 公開中の記事は公開のまま保存される（プラグイン側の決まり）
    update_option('cf_refetch_hasegawa1128_result', is_wp_error($r) ? 'error: ' . $r->get_error_message() : 'ok ' . current_time('mysql'), false);
});
add_action('admin_init', function () { deactivate_plugins(plugin_basename(__FILE__)); });
