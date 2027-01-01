<?php
/**
 * 售后工单模型
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class StoreAftersale
{
    public const STATUS_LABELS = [
        'pending'     => '未解决',
        'in_progress' => '解决中',
        'resolved'    => '已解决',
    ];

    public const STATUS_BADGES = [
        'pending'     => 'badge-orange',
        'in_progress' => 'badge-blue',
        'resolved'    => 'badge-green',
    ];

    public static function label(string $status): string
    {
        return self::STATUS_LABELS[$status] ?? $status;
    }

    /** 懒建字段：留言的已读标记（区分店家 / 买家两侧） */
    public static function ensureSchema(): void
    {
        static $ready = null;
        if ($ready !== null) {
            return;
        }
        $ready = false;
        try {
            foreach ([
                'is_read_by_admin' => "ALTER TABLE `store_aftersale_logs` ADD COLUMN `is_read_by_admin` TINYINT(1) NOT NULL DEFAULT 1",
                'is_read_by_user'  => "ALTER TABLE `store_aftersale_logs` ADD COLUMN `is_read_by_user` TINYINT(1) NOT NULL DEFAULT 1",
            ] as $name => $ddl) {
                $exists = Database::fetch(
                    "SELECT COLUMN_NAME FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'store_aftersale_logs' AND COLUMN_NAME = ? LIMIT 1",
                    [$name]
                );
                if (!$exists) {
                    Database::execute($ddl);
                }
            }
            $ready = true;
        } catch (\Throwable $e) {
            $ready = false;
        }
    }

    /** 每个工单的未读买家留言数（店家侧） */
    public static function unreadMapForAdmin(): array
    {
        self::ensureSchema();
        $rows = Database::fetchAll(
            "SELECT aftersale_id, COUNT(*) AS c FROM store_aftersale_logs
             WHERE role = 'user' AND type = 'message' AND is_read_by_admin = 0
             GROUP BY aftersale_id"
        );
        $map = [];
        foreach ($rows as $r) {
            $map[(int)$r['aftersale_id']] = (int)$r['c'];
        }
        return $map;
    }

    /** 店家侧未读总数（用于侧栏闪烁提示） */
    public static function unreadTotalForAdmin(): int
    {
        self::ensureSchema();
        return (int)(Database::fetch(
            "SELECT COUNT(*) AS c FROM store_aftersale_logs
             WHERE role = 'user' AND type = 'message' AND is_read_by_admin = 0"
        )['c'] ?? 0);
    }

    /** 买家侧未读总数（店家回复） */
    public static function unreadTotalForUser(int $userId): int
    {
        self::ensureSchema();
        if ($userId <= 0) {
            return 0;
        }
        return (int)(Database::fetch(
            "SELECT COUNT(*) AS c FROM store_aftersale_logs l
             JOIN store_aftersales a ON a.id = l.aftersale_id
             WHERE a.user_id = ? AND l.role = 'admin' AND l.type = 'message' AND l.is_read_by_user = 0",
            [$userId]
        )['c'] ?? 0);
    }

    /** 打上已读：$side 为 admin / user */
    public static function markRead(int $aftersaleId, string $side): void
    {
        self::ensureSchema();
        $column = $side === 'admin' ? 'is_read_by_admin' : 'is_read_by_user';
        $sender = $side === 'admin' ? 'user' : 'admin';
        Database::execute(
            "UPDATE store_aftersale_logs SET {$column} = 1
             WHERE aftersale_id = ? AND role = ? AND type = 'message' AND {$column} = 0",
            [$aftersaleId, $sender]
        );
    }

    public static function find(int $id): ?array
    {
        return Database::fetch(
            'SELECT a.*, u.nickname AS user_name, u.username AS user_username
             FROM store_aftersales a LEFT JOIN users u ON a.user_id = u.id
             WHERE a.id = ? LIMIT 1',
            [$id]
        );
    }

    /** 分页查询工单 */
    public static function paginate(int $page = 1, int $perPage = 20, string $status = 'all', array $filters = []): array
    {
        $where = [];
        $params = [];
        if ($status !== 'all' && isset(self::STATUS_LABELS[$status])) {
            $where[] = 'a.status = ?';
            $params[] = $status;
        }
        if (!empty($filters['user_id'])) {
            $where[] = 'a.user_id = ?';
            $params[] = (int)$filters['user_id'];
        }
        if (!empty($filters['search'])) {
            $where[] = '(a.order_no LIKE ? OR a.product_title LIKE ? OR a.content LIKE ?)';
            $like = '%' . $filters['search'] . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $total = (int)Database::fetch('SELECT COUNT(*) AS c FROM store_aftersales a ' . $whereSql, $params)['c'];
        $offset = ($page - 1) * $perPage;
        $items = Database::fetchAll(
            'SELECT a.*, u.nickname AS user_name, u.username AS user_username
             FROM store_aftersales a LEFT JOIN users u ON a.user_id = u.id
             ' . $whereSql . '
             ORDER BY a.created_at DESC
             LIMIT ' . $perPage . ' OFFSET ' . $offset,
            $params
        );
        return ['total' => $total, 'items' => $items];
    }

    public static function create(array $data): int
    {
        return Database::insert(
            'INSERT INTO store_aftersales (order_id, order_no, user_id, product_title, content, status, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())',
            [
                (int)($data['order_id'] ?? 0),
                (string)($data['order_no'] ?? ''),
                (int)$data['user_id'],
                (string)($data['product_title'] ?? ''),
                (string)$data['content'],
                'pending',
            ]
        );
    }

    public static function updateStatus(int $id, string $status): int
    {
        if (!isset(self::STATUS_LABELS[$status])) {
            return 0;
        }
        return Database::execute('UPDATE store_aftersales SET status = ?, updated_at = NOW() WHERE id = ?', [$status, $id]);
    }

    /** 统计各状态数量 */
    public static function counts(): array
    {
        $rows = Database::fetchAll('SELECT status, COUNT(*) AS c FROM store_aftersales GROUP BY status');
        $counts = ['all' => 0] + array_fill_keys(array_keys(self::STATUS_LABELS), 0);
        foreach ($rows as $r) {
            if (isset($counts[$r['status']])) {
                $counts[$r['status']] = (int)$r['c'];
                $counts['all'] += (int)$r['c'];
            }
        }
        return $counts;
    }

    /** 某用户的工单列表 */
    public static function byUser(int $userId, int $limit = 50): array
    {
        return Database::fetchAll(
            'SELECT * FROM store_aftersales WHERE user_id = ? ORDER BY created_at DESC LIMIT ' . $limit,
            [$userId]
        );
    }

    /** 工单的留言与进度记录 */
    public static function logs(int $aftersaleId): array
    {
        return Database::fetchAll(
            'SELECT l.*, u.nickname AS author_name, u.username AS author_username
             FROM store_aftersale_logs l LEFT JOIN users u ON l.author_id = u.id
             WHERE l.aftersale_id = ?
             ORDER BY l.created_at ASC, l.id ASC',
            [$aftersaleId]
        );
    }

    /** 追加留言或进度节点 */
    public static function addLog(int $aftersaleId, array $data): int
    {
        self::ensureSchema();
        $role = ($data['role'] ?? 'user') === 'admin' ? 'admin' : 'user';
        $id = Database::insert(
            'INSERT INTO store_aftersale_logs (aftersale_id, author_id, role, type, content, is_read_by_admin, is_read_by_user, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())',
            [
                $aftersaleId,
                $data['author_id'] ?? null,
                $role,
                ($data['type'] ?? 'message') === 'progress' ? 'progress' : 'message',
                (string)($data['content'] ?? ''),
                $role === 'admin' ? 1 : 0,
                $role === 'user' ? 1 : 0,
            ]
        );
        Database::execute('UPDATE store_aftersales SET updated_at = NOW() WHERE id = ?', [$aftersaleId]);
        return $id;
    }
}
