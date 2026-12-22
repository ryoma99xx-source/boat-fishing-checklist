<?php
/**
 * Plugin Name: 長谷川丸の受け口の上書き防止
 * Description: 釣果速報（TBT Catch Collector AI）の受け口（/wp-json/tbtcc/v1/inbox）で、数字の読めない投稿（挨拶・翌日の案内など）が、同じ日の数字の読めた投稿を上書きしないようにします。保存の直前（option tbtcc_inbox）に、日付ごとに比べて、前の方を残します。釣果速報のプラグイン本体は変えません。2026-12-22。
 * Version: 1.0.0
 * Author: 3rd-Penguin Fishing Lab.
 */
if (!defined('ABSPATH')) exit;

final class CF_Inbox_Guard {
    /** 1件に数字（釣果）が入っているか */
    public static function has_numbers($e) {
        if (!is_array($e)) return false;
        // 釣果速報プラグインの raw_from_entry() と同じ判定：本文から読めた数字（parsed.result.reports）か、届いた数字（reports）
        if (is_array($e['parsed'] ?? null) && !empty($e['parsed']['result']['reports']) && is_array($e['parsed']['result']['reports'])) return true;
        if (!empty($e['reports']) && is_array($e['reports'])) return true;
        return false;
    }

    /** 新しい値と前の値を比べ、数字のある日を数字のない投稿で上書きしない。戻り値は [保存する値, 残した日の一覧] */
    public static function merge($new, $old) {
        $kept = [];
        if (!is_array($new) || !is_array($old)) return [$new, $kept];
        foreach ($old as $boat => $days) {
            if (!is_array($days) || !isset($new[$boat]) || !is_array($new[$boat])) continue;
            foreach ($days as $date => $prev) {
                if (!array_key_exists($date, $new[$boat])) continue;
                $cur = $new[$boat][$date];
                if (self::has_numbers($prev) && !self::has_numbers($cur)) {
                    $new[$boat][$date] = $prev;
                    $kept[] = $boat . ' ' . $date;
                }
            }
        }
        return [$new, $kept];
    }

    public static function filter($new, $old) {
        list($value, $kept) = self::merge($new, $old);
        if ($kept) {
            if (class_exists('TBTCC_Runner') && method_exists('TBTCC_Runner', 'log')) {
                TBTCC_Runner::log('inbox guard kept earlier entry', ['kept' => $kept]);
            }
            update_option('cf_inbox_guard_last', ['at' => current_time('mysql'), 'kept' => $kept], false);
        }
        return $value;
    }
}
add_filter('pre_update_option_tbtcc_inbox', ['CF_Inbox_Guard', 'filter'], 10, 2);
