<?php
/**
 * Plugin Name: 釣果速報の20時の更新をもう一度動かす（12/22・一度きり）
 * Description: 有効にしたときに一度だけ、釣果速報（TBT Catch Collector AI）の20時の更新（tbtcc_cron_run_20）を、すぐに1回だけ動くよう予約して、自分を無効にします。12/22、長谷川丸の釣果が受け口に届き直したのを速報に反映するため。ほかの予約（毎日の16・18・20時）は変えません。2026-12-22。
 * Version: 1.0.0
 * Author: 3rd-Penguin Fishing Lab.
 */
if (!defined('ABSPATH')) exit;
register_activation_hook(__FILE__, function () {
    $today = wp_date('Y-m-d', null, new DateTimeZone('Asia/Tokyo'));
    if ($today !== '2026-12-22') { update_option('cf_catch_rerun1222_result', 'skipped: today is ' . $today, false); return; }
    if (!has_action('tbtcc_cron_run_20')) { update_option('cf_catch_rerun1222_result', 'hook not found', false); return; }
    $ok = wp_schedule_single_event(time(), 'tbtcc_cron_run_20');
    update_option('cf_catch_rerun1222_result', ($ok === false ? 'schedule failed' : 'scheduled') . ' at ' . current_time('mysql'), false);
    if (function_exists('spawn_cron')) spawn_cron();
});
add_action('admin_init', function () { deactivate_plugins(plugin_basename(__FILE__)); });
