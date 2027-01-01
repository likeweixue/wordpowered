<?php
/**
 * 商店优惠券模型
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class StoreCoupon
{
    /** 懒升级：补充定时启用 / 停用时间字段 */
    public static function ensureSchema(): void
    {
        static $ready = null;
        if ($ready !== null) {
            return;
        }
        $ready = false;
        try {
            $columns = Database::fetchAll(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'store_coupons'"
            );
            $names = array_map(static fn (array $row): string => (string)$row['COLUMN_NAME'], $columns);
            if (!$names) {
                $ready = true;
                return;
            }
            if (!in_array('start_at', $names, true)) {
                Database::execute('ALTER TABLE `store_coupons` ADD COLUMN `start_at` DATETIME NULL AFTER `expires_at`');
            }
            if (!in_array('end_at', $names, true)) {
                Database::execute('ALTER TABLE `store_coupons` ADD COLUMN `end_at` DATETIME NULL AFTER `start_at`');
            }
            $ready = true;
        } catch (\Throwable $e) {
            $ready = false;
        }
    }

    public static function all(): array
    {
        self::ensureSchema();
        return Database::fetchAll('SELECT * FROM store_coupons ORDER BY created_at DESC');
    }

    public static function find(int $id): ?array
    {
        self::ensureSchema();
        return Database::fetch('SELECT * FROM store_coupons WHERE id = ? LIMIT 1', [$id]);
    }

    /** 优惠券当前是否可用（启用状态 + 定时窗口 + 到期时间 + 总量） */
    public static function isActive(array $coupon): bool
    {
        if ((int)$coupon['status'] !== 1) {
            return false;
        }
        $now = time();
        $start = (string)($coupon['start_at'] ?? '');
        if ($start !== '' && strtotime($start) !== false && strtotime($start) > $now) {
            return false;
        }
        $end = (string)($coupon['end_at'] ?? '');
        if ($end !== '' && strtotime($end) !== false && strtotime($end) < $now) {
            return false;
        }
        if (!empty($coupon['expires_at']) && strtotime((string)$coupon['expires_at']) < $now) {
            return false;
        }
        if ((int)$coupon['total'] > 0 && (int)$coupon['used'] >= (int)$coupon['total']) {
            return false;
        }
        return true;
    }

    /** 按券码查找可用优惠券 */
    public static function findUsable(string $code): ?array
    {
        self::ensureSchema();
        $code = strtoupper(trim($code));
        if ($code === '') {
            return null;
        }
        $coupon = Database::fetch('SELECT * FROM store_coupons WHERE code = ? LIMIT 1', [$code]);
        if ($coupon === null || !self::isActive($coupon)) {
            return null;
        }
        return $coupon;
    }

    /** 计算优惠金额 */
    public static function discountFor(array $coupon, float $amount): float
    {
        if ($amount < (float)$coupon['min_amount']) {
            return 0.0;
        }
        if ($coupon['type'] === 'percent') {
            // value 存百分比，如 10 表示 9 折（减 10%）
            $discount = $amount * ((float)$coupon['value'] / 100);
        } else {
            $discount = (float)$coupon['value'];
        }
        return round(min($discount, $amount), 2);
    }

    public static function create(array $data): int
    {
        self::ensureSchema();
        return Database::insert(
            'INSERT INTO store_coupons (code, type, value, min_amount, total, used, status, expires_at, start_at, end_at, created_at)
             VALUES (?, ?, ?, ?, ?, 0, ?, ?, ?, ?, NOW())',
            [
                strtoupper($data['code']),
                $data['type'] ?? 'fixed',
                $data['value'] ?? 0,
                $data['min_amount'] ?? 0,
                $data['total'] ?? 0,
                $data['status'] ?? 1,
                ($data['expires_at'] ?? '') ?: null,
                ($data['start_at'] ?? '') ?: null,
                ($data['end_at'] ?? '') ?: null,
            ]
        );
    }

    public static function update(int $id, array $data): int
    {
        $sets = [];
        $params = [];
        foreach ($data as $key => $value) {
            $sets[] = "`$key` = ?";
            $params[] = $value;
        }
        $params[] = $id;
        return Database::execute('UPDATE store_coupons SET ' . implode(', ', $sets) . ' WHERE id = ?', $params);
    }

    public static function delete(int $id): int
    {
        return Database::execute('DELETE FROM store_coupons WHERE id = ?', [$id]);
    }

    public static function markUsed(int $id): void
    {
        Database::execute('UPDATE store_coupons SET used = used + 1 WHERE id = ?', [$id]);
    }

    /** 订单取消时回退已占用的使用次数 */
    public static function restore(int $id): void
    {
        Database::execute('UPDATE store_coupons SET used = GREATEST(used - 1, 0) WHERE id = ?', [$id]);
    }
}
