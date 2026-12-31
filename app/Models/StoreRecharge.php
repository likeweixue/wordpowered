<?php
/**
 * 虚拟货币充值申请
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Serial;

class StoreRecharge
{
    public const STATUS_LABELS = [
        'pending'  => '待确认',
        'approved' => '已到账',
        'rejected' => '已驳回',
    ];

    public const STATUS_BADGES = [
        'pending'  => 'badge-orange',
        'approved' => 'badge-green',
        'rejected' => 'badge-gray',
    ];

    public const METHOD_LABELS = [
        'alipay' => '支付宝收款码',
        'wechat' => '微信收款码',
    ];

    public static function ensureSchema(): void
    {
        Wallet::ensureSchema();
        static $ready = null;
        if ($ready !== null) {
            return;
        }
        $ready = false;
        try {
            Database::execute('CREATE TABLE IF NOT EXISTS `store_recharges` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `recharge_no` VARCHAR(64) NOT NULL,
                `user_id` INT UNSIGNED NOT NULL,
                `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `method` VARCHAR(20) NOT NULL DEFAULT \'alipay\',
                `payer_order_no` VARCHAR(160) NOT NULL DEFAULT \'\',
                `status` VARCHAR(20) NOT NULL DEFAULT \'pending\',
                `admin_note` VARCHAR(255) NOT NULL DEFAULT \'\',
                `reviewed_by` INT UNSIGNED NULL,
                `reviewed_at` DATETIME NULL,
                `created_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_recharge_no` (`recharge_no`),
                KEY `idx_user` (`user_id`),
                KEY `idx_status` (`status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $ready = true;
        } catch (\Throwable $e) {
            $ready = false;
        }
    }

    public static function label(string $status): string
    {
        return self::STATUS_LABELS[$status] ?? $status;
    }

    public static function methodLabel(string $method): string
    {
        return self::METHOD_LABELS[$method] ?? $method;
    }

    public static function find(int $id): ?array
    {
        self::ensureSchema();
        return Database::fetch(
            'SELECT r.*, u.nickname AS user_name, u.username AS user_username
             FROM store_recharges r LEFT JOIN users u ON r.user_id = u.id
             WHERE r.id = ? LIMIT 1',
            [$id]
        );
    }

    public static function create(array $data): int
    {
        self::ensureSchema();
        $id = Database::insert(
            'INSERT INTO store_recharges (recharge_no, user_id, amount, method, payer_order_no, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW())',
            [
                '',
                (int)$data['user_id'],
                round((float)($data['amount'] ?? 0), 2),
                isset(self::METHOD_LABELS[$data['method'] ?? '']) ? $data['method'] : 'alipay',
                mb_substr((string)($data['payer_order_no'] ?? ''), 0, 160),
                'pending',
            ]
        );
        Database::execute(
            'UPDATE store_recharges SET recharge_no = ? WHERE id = ?',
            [Serial::make('timestamp', 0, 'R'), $id]
        );
        return $id;
    }

    /** 分页查询（后台） */
    public static function paginate(int $page = 1, int $perPage = 20, string $status = 'all', array $filters = []): array
    {
        self::ensureSchema();
        $where = [];
        $params = [];
        if ($status !== 'all' && isset(self::STATUS_LABELS[$status])) {
            $where[] = 'r.status = ?';
            $params[] = $status;
        }
        if (!empty($filters['user_id'])) {
            $where[] = 'r.user_id = ?';
            $params[] = (int)$filters['user_id'];
        }
        if (!empty($filters['search'])) {
            $where[] = '(r.recharge_no LIKE ? OR r.payer_order_no LIKE ? OR u.nickname LIKE ? OR u.username LIKE ?)';
            $like = '%' . $filters['search'] . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $total = (int)Database::fetch(
            'SELECT COUNT(*) AS c FROM store_recharges r LEFT JOIN users u ON r.user_id = u.id ' . $whereSql,
            $params
        )['c'];
        $offset = ($page - 1) * $perPage;
        $items = Database::fetchAll(
            'SELECT r.*, u.nickname AS user_name, u.username AS user_username
             FROM store_recharges r LEFT JOIN users u ON r.user_id = u.id
             ' . $whereSql . '
             ORDER BY r.created_at DESC, r.id DESC
             LIMIT ' . $perPage . ' OFFSET ' . $offset,
            $params
        );
        return ['total' => $total, 'items' => $items];
    }

    /** 各状态数量 */
    public static function counts(): array
    {
        self::ensureSchema();
        $counts = ['all' => 0] + array_fill_keys(array_keys(self::STATUS_LABELS), 0);
        try {
            foreach (Database::fetchAll('SELECT status, COUNT(*) AS c FROM store_recharges GROUP BY status') as $row) {
                if (isset($counts[$row['status']])) {
                    $counts[$row['status']] = (int)$row['c'];
                    $counts['all'] += (int)$row['c'];
                }
            }
        } catch (\Throwable $e) {
            return $counts;
        }
        return $counts;
    }

    /** 某用户的充值记录 */
    public static function byUser(int $userId, int $limit = 50): array
    {
        self::ensureSchema();
        try {
            return Database::fetchAll(
                'SELECT * FROM store_recharges WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT ' . max(1, $limit),
                [$userId]
            );
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * 确认到账：审核通过并把金额加到余额
     * @return array{ok:bool,error?:string}
     */
    public static function approve(int $id, int $adminId, string $note = ''): array
    {
        self::ensureSchema();
        $recharge = self::find($id);
        if ($recharge === null) {
            return ['ok' => false, 'error' => '充值申请不存在。'];
        }
        if ($recharge['status'] !== 'pending') {
            return ['ok' => false, 'error' => '该申请已处理过。'];
        }
        // 先占位更新，避免重复加款
        $affected = Database::execute(
            "UPDATE store_recharges SET status = 'approved', admin_note = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ? AND status = 'pending'",
            [mb_substr($note, 0, 255), $adminId, $id]
        );
        if ($affected !== 1) {
            return ['ok' => false, 'error' => '该申请已处理过。'];
        }
        $result = Wallet::change(
            (int)$recharge['user_id'],
            (float)$recharge['amount'],
            'recharge',
            'recharge',
            $id,
            '充值到账（' . self::methodLabel((string)$recharge['method']) . '）'
        );
        if (empty($result['ok'])) {
            Database::execute(
                "UPDATE store_recharges SET status = 'pending', reviewed_by = NULL, reviewed_at = NULL WHERE id = ?",
                [$id]
            );
            return ['ok' => false, 'error' => $result['error'] ?? '加款失败。'];
        }
        return ['ok' => true];
    }

    /** 驳回申请 */
    public static function reject(int $id, int $adminId, string $note = ''): array
    {
        self::ensureSchema();
        $affected = Database::execute(
            "UPDATE store_recharges SET status = 'rejected', admin_note = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ? AND status = 'pending'",
            [mb_substr($note, 0, 255), $adminId, $id]
        );
        if ($affected !== 1) {
            return ['ok' => false, 'error' => '该申请已处理过。'];
        }
        return ['ok' => true];
    }
}
