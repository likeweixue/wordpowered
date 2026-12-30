<?php
/**
 * 角色（用户组）
 * 系统内置：admin / editor / author / subscriber；其余为自定义角色
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class Role
{
    /** 系统内置角色及其层级（层级仅用于展示排序） */
    public const SYSTEM = [
        'admin'      => ['name' => '管理员', 'level' => 100],
        'editor'     => ['name' => '编辑', 'level' => 80],
        'author'     => ['name' => '作者', 'level' => 60],
        'subscriber' => ['name' => '普通用户', 'level' => 40],
    ];

    /** 懒建表并写入内置角色 */
    public static function ensureSchema(): void
    {
        static $ready = null;
        if ($ready !== null) {
            return;
        }
        $ready = false;
        try {
            Database::execute('CREATE TABLE IF NOT EXISTS `roles` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `slug` VARCHAR(60) NOT NULL,
                `name` VARCHAR(60) NOT NULL,
                `level` INT NOT NULL DEFAULT 0,
                `is_system` TINYINT NOT NULL DEFAULT 0,
                `created_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_slug` (`slug`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $count = (int)(Database::fetch('SELECT COUNT(*) AS c FROM roles')['c'] ?? 0);
            if ($count === 0) {
                foreach (self::SYSTEM as $slug => $meta) {
                    Database::execute(
                        'INSERT INTO roles (slug, name, level, is_system, created_at) VALUES (?, ?, ?, 1, NOW())',
                        [$slug, $meta['name'], $meta['level']]
                    );
                }
            }
            // 老库 users.role 是 ENUM，无法保存自定义角色，改为字符串
            $roleCol = Database::fetch(
                "SELECT COLUMN_TYPE FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'role' LIMIT 1"
            );
            if ($roleCol && stripos((string)$roleCol['COLUMN_TYPE'], 'enum') !== false) {
                Database::execute("ALTER TABLE `users` MODIFY `role` VARCHAR(60) NOT NULL DEFAULT 'subscriber'");
            }
            $ready = true;
        } catch (\Throwable $e) {
            $ready = false;
        }
    }

    public static function all(): array
    {
        self::ensureSchema();
        $rows = Database::fetchAll('SELECT * FROM roles ORDER BY is_system DESC, level DESC, id ASC');
        return $rows ?: [];
    }

    /** slug => 名称 */
    public static function labels(): array
    {
        $out = [];
        foreach (self::all() as $role) {
            $out[(string)$role['slug']] = (string)$role['name'];
        }
        if (!$out) {
            foreach (self::SYSTEM as $slug => $meta) {
                $out[$slug] = $meta['name'];
            }
        }
        return $out;
    }

    public static function find(int $id): ?array
    {
        self::ensureSchema();
        return Database::fetch('SELECT * FROM roles WHERE id = ? LIMIT 1', [$id]);
    }

    public static function findBySlug(string $slug): ?array
    {
        self::ensureSchema();
        return Database::fetch('SELECT * FROM roles WHERE slug = ? LIMIT 1', [$slug]);
    }

    /** 生成唯一 slug */
    public static function uniqueSlug(string $name): string
    {
        $base = strtolower(trim((string)preg_replace('/[^a-zA-Z0-9]+/', '-', $name)));
        $base = trim($base, '-');
        if ($base === '') {
            $base = 'role';
        }
        $slug = $base;
        $suffix = 2;
        while (self::findBySlug($slug) !== null) {
            $slug = $base . '-' . $suffix++;
        }
        return $slug;
    }

    public static function create(string $name): int
    {
        self::ensureSchema();
        return Database::insert(
            'INSERT INTO roles (slug, name, level, is_system, created_at) VALUES (?, ?, 0, 0, NOW())',
            [self::uniqueSlug($name), $name]
        );
    }

    public static function rename(int $id, string $name): void
    {
        self::ensureSchema();
        $role = self::find($id);
        if ($role === null || (int)$role['is_system'] === 1) {
            return;
        }
        Database::execute('UPDATE roles SET name = ? WHERE id = ?', [$name, $id]);
    }

    /** 删除角色：内置角色与仍被用户使用的角色不可删除 */
    public static function delete(int $id): array
    {
        self::ensureSchema();
        $role = self::find($id);
        if ($role === null) {
            return ['ok' => false, 'error' => '角色不存在'];
        }
        if ((int)$role['is_system'] === 1) {
            return ['ok' => false, 'error' => '系统内置角色不能删除'];
        }
        $used = (int)(Database::fetch('SELECT COUNT(*) AS c FROM users WHERE role = ?', [(string)$role['slug']])['c'] ?? 0);
        if ($used > 0) {
            return ['ok' => false, 'error' => '还有 ' . $used . ' 个用户属于该角色，请先调整这些用户的角色'];
        }
        Database::execute('DELETE FROM roles WHERE id = ?', [$id]);
        return ['ok' => true];
    }

    /** 该角色下的用户 */
    public static function users(string $slug): array
    {
        return Database::fetchAll(
            'SELECT id, username, nickname, role FROM users WHERE role = ? ORDER BY id ASC',
            [$slug]
        );
    }
}
