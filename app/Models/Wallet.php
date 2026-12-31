<?php
/**
 * 虚拟货币（站内余额）
 * 余额存在 users.balance，流水存在 store_wallet_logs
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class Wallet
{
    public const TYPE_LABELS = [
        'recharge' => '充值',
        'consume'  => '消费',
        'refund'   => '退款',
        'adjust'   => '调整',
    ];

    /** 懒建表：users.balance 字段 + 流水表 */
    public static function ensureSchema(): void
    {
        static $ready = null;
        if ($ready !== null) {
            return;
        }
        $ready = false;
        try {
            $hasBalance = Database::fetch(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'balance' LIMIT 1"
            );
            if (!$hasBalance) {
                Database::execute('ALTER TABLE `users` ADD COLUMN `balance` DECIMAL(10,2) NOT NULL DEFAULT 0.00');
            }
            Database::execute("CREATE TABLE IF NOT EXISTS `store_wallet_logs` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `type` VARCHAR(20) NOT NULL DEFAULT 'adjust',
                `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `balance_after` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `ref_type` VARCHAR(20) NOT NULL DEFAULT '',
                `ref_id` INT UNSIGNED NOT NULL DEFAULT 0,
                `remark` VARCHAR(255) NOT NULL DEFAULT '',
                `created_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_user` (`user_id`),
                KEY `idx_type` (`type`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $ready = true;
        } catch (\Throwable $e) {
            $ready = false;
        }
    }

    public static function label(string $type): string
    {
        return self::TYPE_LABELS[$type] ?? $type;
    }

    /** 当前余额 */
    public static function balance(int $userId): float
    {
        self::ensureSchema();
        try {
            $row = Database::fetch('SELECT balance FROM users WHERE id = ? LIMIT 1', [$userId]);
            return round((float)($row['balance'] ?? 0), 2);
        } catch (\Throwable $e) {
            return 0.0;
        }
    }

    /**
     * 余额变动（正数增加、负数扣减），同时写入流水
     * @return array{ok:bool,balance:float,error?:string}
     */
    public static function change(
        int $userId,
        float $amount,
        string $type,
        string $refType = '',
        int $refId = 0,
        string $remark = ''
    ): array {
        self::ensureSchema();
        $amount = round($amount, 2);
        if ($userId <= 0 || $amount == 0.0) {
            return ['ok' => false, 'balance' => self::balance($userId), 'error' => '金额无效。'];
        }
        if (!isset(self::TYPE_LABELS[$type])) {
            $type = 'adjust';
        }
        $pdo = Database::getInstance();
        $before = 0.0;
        try {
            $pdo->beginTransaction();
            $row = Database::fetch('SELECT balance FROM users WHERE id = ? FOR UPDATE', [$userId]);
            if ($row === null) {
                $pdo->rollBack();
                return ['ok' => false, 'balance' => 0.0, 'error' => '用户不存在。'];
            }
            $before = round((float)$row['balance'], 2);
            $after = round($before + $amount, 2);
            if ($after < 0) {
                $pdo->rollBack();
                return ['ok' => false, 'balance' => $before, 'error' => '余额不足。'];
            }
            Database::execute('UPDATE users SET balance = ? WHERE id = ?', [$after, $userId]);
            Database::insert(
                'INSERT INTO store_wallet_logs (user_id, type, amount, balance_after, ref_type, ref_id, remark, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, NOW())',
                [$userId, $type, $amount, $after, $refType, $refId, mb_substr($remark, 0, 200)]
            );
            $pdo->commit();
            return ['ok' => true, 'balance' => $after];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['ok' => false, 'balance' => $before, 'error' => '余额操作失败，请稍后重试。'];
        }
    }

    /** 某用户的流水 */
    public static function logs(int $userId, int $limit = 100): array
    {
        self::ensureSchema();
        try {
            return Database::fetchAll(
                'SELECT * FROM store_wallet_logs WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT ' . max(1, $limit),
                [$userId]
            );
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** 后台流水列表（可按用户 / 类型 / 关键词筛选） */
    public static function paginateLogs(int $page = 1, int $perPage = 20, array $filters = []): array
    {
        self::ensureSchema();
        $where = [];
        $params = [];
        if (!empty($filters['user_id'])) {
            $where[] = 'l.user_id = ?';
            $params[] = (int)$filters['user_id'];
        }
        if (!empty($filters['type']) && isset(self::TYPE_LABELS[$filters['type']])) {
            $where[] = 'l.type = ?';
            $params[] = $filters['type'];
        }
        if (!empty($filters['search'])) {
            $where[] = '(u.nickname LIKE ? OR u.username LIKE ? OR l.remark LIKE ?)';
            $like = '%' . $filters['search'] . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        try {
            $total = (int)Database::fetch(
                'SELECT COUNT(*) AS c FROM store_wallet_logs l LEFT JOIN users u ON l.user_id = u.id ' . $whereSql,
                $params
            )['c'];
            $offset = ($page - 1) * $perPage;
            $items = Database::fetchAll(
                'SELECT l.*, u.nickname AS user_name, u.username AS user_username
                 FROM store_wallet_logs l LEFT JOIN users u ON l.user_id = u.id
                 ' . $whereSql . '
                 ORDER BY l.created_at DESC, l.id DESC
                 LIMIT ' . $perPage . ' OFFSET ' . $offset,
                $params
            );
            return ['total' => $total, 'items' => $items];
        } catch (\Throwable $e) {
            return ['total' => 0, 'items' => []];
        }
    }

    /** 全站概览 */
    public static function stats(): array
    {
        self::ensureSchema();
        try {
            $total = (float)(Database::fetch('SELECT COALESCE(SUM(balance),0) AS s FROM users')['s'] ?? 0);
            $recharged = (float)(Database::fetch(
                "SELECT COALESCE(SUM(amount),0) AS s FROM store_wallet_logs WHERE type = 'recharge'"
            )['s'] ?? 0);
            $consumed = (float)(Database::fetch(
                "SELECT COALESCE(SUM(-amount),0) AS s FROM store_wallet_logs WHERE type = 'consume'"
            )['s'] ?? 0);
            return compact('total', 'recharged', 'consumed');
        } catch (\Throwable $e) {
            return ['total' => 0.0, 'recharged' => 0.0, 'consumed' => 0.0];
        }
    }
}
