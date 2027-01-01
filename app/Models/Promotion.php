<?php
/**
 * 商店促销：折扣生效状态与定时计划
 *
 * 三类促销都可配置「定时计划」：到开始时间自动开启、到结束时间自动关闭。
 * 状态在读取时按当前时间计算，不需要额外的定时任务。
 */

declare(strict_types=1);

namespace App\Models;

class Promotion
{
    /** 定时计划配置前缀 => 基础开关设置键 */
    public const PLANS = [
        'store_global_discount' => 'store_global_discount_enabled',
        'store_wallet_discount' => 'store_wallet_discount_enabled',
    ];

    /** 计划状态：null 未启用计划；true 计划生效中；false 不在计划时间内 */
    public static function planState(string $prefix): ?bool
    {
        if (setting($prefix . '_plan_enabled', '0') !== '1') {
            return null;
        }
        $now = time();
        $start = trim((string)setting($prefix . '_plan_start', ''));
        $end = trim((string)setting($prefix . '_plan_end', ''));
        if ($start !== '') {
            $startTs = strtotime($start);
            if ($startTs !== false && $now < $startTs) {
                return false;
            }
        }
        if ($end !== '') {
            $endTs = strtotime($end);
            if ($endTs !== false && $now > $endTs) {
                return false;
            }
        }
        return true;
    }

    /** 综合基础开关与定时计划后的实际状态 */
    public static function effective(string $prefix): bool
    {
        $baseKey = self::PLANS[$prefix] ?? ($prefix . '_enabled');
        $base = setting($baseKey, '0') === '1';
        $state = self::planState($prefix);
        return $state === null ? $base : $state;
    }

    /** 计划状态的中文描述（后台展示用） */
    public static function planLabel(string $prefix): string
    {
        $state = self::planState($prefix);
        if ($state === null) {
            return '未启用计划';
        }
        $start = trim((string)setting($prefix . '_plan_start', ''));
        $end = trim((string)setting($prefix . '_plan_end', ''));
        $range = ($start !== '' ? $start : '立即') . ' ~ ' . ($end !== '' ? $end : '长期');
        return ($state ? '计划生效中' : '不在计划时间内') . '（' . $range . '）';
    }

    /** 全场折扣力度（%），未开启返回 0 */
    public static function globalDiscountPercent(): float
    {
        if (!self::effective('store_global_discount')) {
            return 0.0;
        }
        $percent = (float)setting('store_global_discount', '0');
        return ($percent > 0 && $percent < 100) ? $percent : 0.0;
    }

    /** 虚拟货币支付优惠力度（%），未开启返回 0 */
    public static function walletDiscountPercent(): float
    {
        if (!self::effective('store_wallet_discount')) {
            return 0.0;
        }
        $percent = (float)setting('store_wallet_discount', '0');
        return ($percent > 0 && $percent < 100) ? $percent : 0.0;
    }
}
