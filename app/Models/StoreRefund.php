<?php
/**
 * 虚拟货币退款申请
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Serial;

class StoreRefund
{
    public const STATUS_LABELS = [
        'pending'  => '待处理',
        'approved' => '已退款',
        'rejected' => '已驳回',
    ];

    public const STATUS_BADGES = [
        'pending'  => 'badge-orange',
        'approved' => 'badge-green',
        'rejected' => 'badge-gray',
    ];

    public const METHOD_LABELS = [
        'alipay' => '支付宝',
        'wechat' => '微信',
        'bank'   => '银行卡',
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
            Database::execute('CREATE TABLE IF NOT EXISTS `store_refunds` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `refund_no` VARCHAR(64) NOT NULL,
                `user_id` INT UNSIGNED NOT NULL,
                `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `fee` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `net_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `method` VARCHAR(20) NOT NULL DEFAULT \'alipay\',
                `account` VARCHAR(160) NOT NULL DEFAULT \'\',
                `reason` VARCHAR(255) NOT NULL DEFAULT \'\',
                `status` VARCHAR(20) NOT NULL DEFAULT \'pending\',
                `admin_note` VARCHAR(255) NOT NULL DEFAULT \'\',
                `reviewed_by` INT UNSIGNED NULL,
                `reviewed_at` DATETIME NULL,
                `created_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_refund_no` (`refund_no`),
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
             FROM store_refunds r LEFT JOIN users u ON r.user_id = u.id
             WHERE r.id = ? LIMIT 1',
            [$id]
        );
    }

    public static function create(array $data): int
    {
        self::ensureSchema();
        $amounts = Wallet::refundAmounts((float)($data['amount'] ?? 0));
        $id = Database::insert(
            'INSERT INTO store_refunds (refund_no, user_id, amount, fee, net_amount, method, account, reason, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())',
            [
                '',
                (int)$data['user_id'],
                $amounts['amount'],
                $amounts['fee'],
                $amounts['net'],
                isset(self::METHOD_LABELS[$data['method'] ?? '']) ? $data['method'] : 'alipay',
                mb_substr((string)($data['account'] ?? ''), 0, 160),
                mb_substr((string)($data['reason'] ?? ''), 0, 255),
                'pending',
            ]
        );
        Database::execute(
            'UPDATE store_refunds SET refund_no = ? WHERE id = ?',
            [Serial::make('timestamp', 0, 'F'), $id]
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
            $where[] = '(r.refund_no LIKE ? OR r.account LIKE ? OR u.nickname LIKE ? OR u.username LIKE ?)';
            $like = '%' . $filters['search'] . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        try {
            $total = (int)Database::fetch(
                'SELECT COUNT(*) AS c FROM store_refunds r LEFT JOIN users u ON r.user_id = u.id ' . $whereSql,
                $params
            )['c'];
            $offset = ($page - 1) * $perPage;
            $items = Database::fetchAll(
                'SELECT r.*, u.nickname AS user_name, u.username AS user_username
                 FROM store_refunds r LEFT JOIN users u ON r.user_id = u.id
                 ' . $whereSql . '
                 ORDER BY r.created_at DESC, r.id DESC
                 LIMIT ' . $perPage . ' OFFSET ' . $offset,
                $params
            );
            return ['total' => $total, 'items' => $items];
        } catch (\Throwable $e) {
            return ['total' => 0, 'items' => []];
        }
    }

    /** 各状态数量 */
    public static function counts(): array
    {
        self::ensureSchema();
        $counts = ['all' => 0] + array_fill_keys(array_keys(self::STATUS_LABELS), 0);
        try {
            foreach (Database::fetchAll('SELECT status, COUNT(*) AS c FROM store_refunds GROUP BY status') as $row) {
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

    /** 某用户的退款记录 */
    public static function byUser(int $userId, int $limit = 50): array
    {
        self::ensureSchema();
        try {
            return Database::fetchAll(
                'SELECT * FROM store_refunds WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT ' . max(1, $limit),
                [$userId]
            );
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * 通过退款：从余额扣除退款金额（手续费按申请时记录），并写入流水
     * @return array{ok:bool,error?:string}
     */
    public static function approve(int $id, int $adminId, string $note = ''): array
    {
        self::ensureSchema();
        $refund = self::find($id);
        if ($refund === null) {
            return ['ok' => false, 'error' => '退款申请不存在。'];
        }
        if ($refund['status'] !== 'pending') {
            return ['ok' => false, 'error' => '该申请已处理过。'];
        }
        $amount = round((float)$refund['amount'], 2);
        if (Wallet::balance((int)$refund['user_id']) < $amount) {
            return ['ok' => false, 'error' => '用户当前余额不足以退款，请先与用户确认。'];
        }
        $affected = Database::execute(
            "UPDATE store_refunds SET status = 'approved', admin_note = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ? AND status = 'pending'",
            [mb_substr($note, 0, 255), $adminId, $id]
        );
        if ($affected !== 1) {
            return ['ok' => false, 'error' => '该申请已处理过。'];
        }
        $remark = '退款 ' . (string)$refund['refund_no'];
        if ((float)$refund['fee'] > 0) {
            $remark .= '（手续费 ¥' . number_format((float)$refund['fee'], 2) . '，实退 ¥' . number_format((float)$refund['net_amount'], 2) . '）';
        }
        $result = Wallet::change(
            (int)$refund['user_id'],
            -$amount,
            'refund',
            'refund',
            $id,
            $remark
        );
        if (empty($result['ok'])) {
            Database::execute(
                "UPDATE store_refunds SET status = 'pending', reviewed_by = NULL, reviewed_at = NULL WHERE id = ?",
                [$id]
            );
            return ['ok' => false, 'error' => $result['error'] ?? '扣减余额失败。'];
        }
        return ['ok' => true];
    }

    /** 驳回退款申请 */
    public static function reject(int $id, int $adminId, string $note = ''): array
    {
        self::ensureSchema();
        $affected = Database::execute(
            "UPDATE store_refunds SET status = 'rejected', admin_note = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ? AND status = 'pending'",
            [mb_substr($note, 0, 255), $adminId, $id]
        );
        if ($affected !== 1) {
            return ['ok' => false, 'error' => '该申请已处理过。'];
        }
        return ['ok' => true];
    }
}
