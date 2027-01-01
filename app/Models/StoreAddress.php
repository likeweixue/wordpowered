<?php
/**
 * 商店收货地址模型
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class StoreAddress
{
    /** 懒建字段：邮箱（用于发送自动发货内容） */
    public static function ensureSchema(): void
    {
        static $ready = null;
        if ($ready !== null) {
            return;
        }
        $ready = false;
        try {
            $exists = Database::fetch(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'store_addresses' AND COLUMN_NAME = 'email' LIMIT 1"
            );
            if (!$exists) {
                Database::execute("ALTER TABLE `store_addresses` ADD COLUMN `email` VARCHAR(160) NOT NULL DEFAULT '' AFTER `phone`");
            }
            $ready = true;
        } catch (\Throwable $e) {
            $ready = false;
        }
    }

    public static function byUser(int $userId): array
    {
        self::ensureSchema();
        return Database::fetchAll(
            'SELECT * FROM store_addresses WHERE user_id = ? ORDER BY is_default DESC, id DESC',
            [$userId]
        );
    }

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM store_addresses WHERE id = ? LIMIT 1', [$id]);
    }

    public static function create(int $userId, array $data): int
    {
        self::ensureSchema();
        if (!empty($data['is_default'])) {
            Database::execute('UPDATE store_addresses SET is_default = 0 WHERE user_id = ?', [$userId]);
        }
        return Database::insert(
            'INSERT INTO store_addresses (user_id, name, phone, email, region, detail, is_default, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())',
            [
                $userId,
                $data['name'],
                $data['phone'] ?? '',
                $data['email'] ?? '',
                $data['region'] ?? '',
                $data['detail'] ?? '',
                !empty($data['is_default']) ? 1 : 0,
            ]
        );
    }

    public static function delete(int $id, int $userId): int
    {
        return Database::execute('DELETE FROM store_addresses WHERE id = ? AND user_id = ?', [$id, $userId]);
    }

    public static function snapshot(array $address): string
    {
        return trim(implode(' ', array_filter([
            $address['name'] ?? '',
            $address['phone'] ?? '',
            !empty($address['email']) ? (string)$address['email'] : '',
            $address['region'] ?? '',
            $address['detail'] ?? '',
        ])));
    }
}
