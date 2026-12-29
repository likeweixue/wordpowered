<?php
/**
 * 通行密钥（Passkey / WebAuthn 凭据）
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class Passkey
{
    private static bool $ready = false;

    private static function ensure(): void
    {
        if (self::$ready) {
            return;
        }
        self::$ready = true;
        Database::execute('CREATE TABLE IF NOT EXISTS `user_passkeys` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `user_id` INT UNSIGNED NOT NULL,
            `credential_id` VARCHAR(255) NOT NULL,
            `public_key` TEXT NOT NULL,
            `sign_count` INT UNSIGNED NOT NULL DEFAULT 0,
            `label` VARCHAR(120) NOT NULL DEFAULT \'\',
            `created_at` DATETIME NOT NULL,
            `last_used_at` DATETIME NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_credential` (`credential_id`),
            KEY `idx_user` (`user_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    public static function forUser(int $userId): array
    {
        self::ensure();
        return Database::fetchAll(
            'SELECT * FROM user_passkeys WHERE user_id = ? ORDER BY id DESC',
            [$userId]
        );
    }

    public static function find(string $credentialId): ?array
    {
        if ($credentialId === '') {
            return null;
        }
        self::ensure();
        return Database::fetch('SELECT * FROM user_passkeys WHERE credential_id = ? LIMIT 1', [$credentialId]);
    }

    public static function create(int $userId, string $credentialId, string $publicKey, int $signCount, string $label): int
    {
        self::ensure();
        return Database::insert(
            'INSERT INTO user_passkeys (user_id, credential_id, public_key, sign_count, label, created_at) VALUES (?, ?, ?, ?, ?, NOW())',
            [$userId, $credentialId, $publicKey, $signCount, $label]
        );
    }

    public static function delete(int $id, int $userId): void
    {
        self::ensure();
        Database::execute('DELETE FROM user_passkeys WHERE id = ? AND user_id = ?', [$id, $userId]);
    }

    public static function count(int $userId): int
    {
        self::ensure();
        $row = Database::fetch('SELECT COUNT(*) AS c FROM user_passkeys WHERE user_id = ?', [$userId]);
        return (int)($row['c'] ?? 0);
    }

    public static function touch(int $id, int $signCount): void
    {
        self::ensure();
        Database::execute(
            'UPDATE user_passkeys SET sign_count = ?, last_used_at = NOW() WHERE id = ?',
            [$signCount, $id]
        );
    }
}
