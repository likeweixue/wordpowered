<?php
/**
 * 商店订单模型
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Serial;

class StoreOrder
{
    public const STATUS_LABELS = [
        'pending'   => '待付款',
        'paid'      => '待发货',
        'shipped'   => '已发货',
        'completed' => '已完成',
        'cancelled' => '已取消',
    ];

    public const GROUPS = [
        'all'        => '全部',
        'unfinished' => '未完成',
        'completed'  => '已完成',
        'cancelled'  => '已取消',
        'archived'   => '归档',
        'trash'      => '回收站',
    ];

    public const PAY_METHOD_LABELS = [
        'qr'     => '收款码',
        'wallet' => '虚拟货币',
        'wechat' => '微信支付',
        'alipay' => '支付宝',
    ];

    public static function label(string $status): string
    {
        return self::STATUS_LABELS[$status] ?? $status;
    }

    public static function payMethodLabel(string $method): string
    {
        return self::PAY_METHOD_LABELS[$method] ?? '收款码';
    }

    /** 懒建表：老库补上 pay_method 字段 */
    public static function ensureSchema(): void
    {
        static $ready = null;
        if ($ready !== null) {
            return;
        }
        $ready = false;
        try {
            $col = Database::fetch(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'store_orders' AND COLUMN_NAME = 'pay_method' LIMIT 1"
            );
            if (!$col) {
                Database::execute("ALTER TABLE `store_orders` ADD COLUMN `pay_method` VARCHAR(20) NOT NULL DEFAULT 'qr' AFTER `status`");
            }
            foreach ([
                'archived_at' => "ALTER TABLE `store_orders` ADD COLUMN `archived_at` DATETIME NULL DEFAULT NULL",
                'deleted_at'  => "ALTER TABLE `store_orders` ADD COLUMN `deleted_at` DATETIME NULL DEFAULT NULL",
                'deleted_by'  => "ALTER TABLE `store_orders` ADD COLUMN `deleted_by` INT UNSIGNED NOT NULL DEFAULT 0",
            ] as $name => $ddl) {
                $exists = Database::fetch(
                    "SELECT COLUMN_NAME FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'store_orders' AND COLUMN_NAME = ? LIMIT 1",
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

    public static function find(int $id): ?array
    {
        return Database::fetch(
            'SELECT o.*, u.nickname AS buyer_name, u.username AS buyer_username
             FROM store_orders o LEFT JOIN users u ON o.user_id = u.id
             WHERE o.id = ? LIMIT 1',
            [$id]
        );
    }

    public static function findByNo(string $orderNo): ?array
    {
        return Database::fetch(
            'SELECT o.*, u.nickname AS buyer_name, u.username AS buyer_username
             FROM store_orders o LEFT JOIN users u ON o.user_id = u.id
             WHERE o.order_no = ? LIMIT 1',
            [$orderNo]
        );
    }

    /** 按状态分组查询（all / unfinished / completed / cancelled） */
    public static function paginate(
        int $page = 1,
        int $perPage = 20,
        string $group = 'all',
        array $filters = []
    ): array {
        self::ensureSchema();
        $where = [];
        $params = [];
        if ($group === 'trash') {
            $where[] = 'o.deleted_at IS NOT NULL';
        } elseif ($group === 'archived') {
            $where[] = 'o.deleted_at IS NULL AND o.archived_at IS NOT NULL';
        } else {
            $where[] = 'o.deleted_at IS NULL AND o.archived_at IS NULL';
        }
        if ($group === 'unfinished') {
            $where[] = "o.status IN ('pending','paid','shipped')";
        } elseif ($group === 'completed') {
            $where[] = "o.status = 'completed'";
        } elseif ($group === 'cancelled') {
            $where[] = "o.status = 'cancelled'";
        }
        if (!empty($filters['user_id'])) {
            $where[] = 'o.user_id = ?';
            $params[] = (int)$filters['user_id'];
        }
        if (!empty($filters['search'])) {
            $where[] = '(o.order_no LIKE ? OR o.product_title LIKE ? OR o.trade_no LIKE ?)';
            $like = '%' . $filters['search'] . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $total = (int)Database::fetch('SELECT COUNT(*) AS c FROM store_orders o ' . $whereSql, $params)['c'];
        $offset = ($page - 1) * $perPage;
        $rows = Database::fetchAll(
            'SELECT o.*, u.nickname AS buyer_name, u.username AS buyer_username
             FROM store_orders o LEFT JOIN users u ON o.user_id = u.id
             ' . $whereSql . '
             ORDER BY o.created_at DESC
             LIMIT ' . $perPage . ' OFFSET ' . $offset,
            $params
        );
        return ['total' => $total, 'items' => $rows];
    }

    public static function create(array $data): int
    {
        self::ensureSchema();
        $id = Database::insert(
            'INSERT INTO store_orders (order_no, user_id, product_id, product_title, product_cover, quantity, amount, coupon_id, discount_amount, status, pay_method, trade_no, buyer_note, address_snapshot, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())',
            [
                '',
                $data['user_id'] ?: null,
                $data['product_id'],
                $data['product_title'] ?? '',
                $data['product_cover'] ?? '',
                $data['quantity'] ?? 1,
                $data['amount'] ?? 0,
                $data['coupon_id'] ?? null,
                $data['discount_amount'] ?? 0,
                $data['status'] ?? 'pending',
                isset(self::PAY_METHOD_LABELS[$data['pay_method'] ?? '']) ? $data['pay_method'] : 'qr',
                $data['trade_no'] ?? '',
                $data['buyer_note'] ?? '',
                $data['address_snapshot'] ?? '',
            ]
        );
        self::refreshNo($id);
        return $id;
    }

    /**
     * 发货：写入发货内容、累计销量、核销优惠券
     * 传空发货内容时使用商品自带的自动发货内容
     */
    public static function ship(int $id, string $deliveryText = '', string $deliveryFile = ''): bool
    {
        $order = self::find($id);
        if ($order === null) {
            return false;
        }
        $product = Product::find((int)$order['product_id']);
        if ($deliveryText === '' && $deliveryFile === '' && $product !== null) {
            $deliveryText = (string)($product['delivery_text'] ?? '');
            $deliveryFile = (string)($product['delivery_file'] ?? '');
        }
        $now = date('Y-m-d H:i:s');
        self::update($id, [
            'status'        => 'shipped',
            'paid_at'       => $order['paid_at'] ?: $now,
            'shipped_at'    => $now,
            'delivery_text' => $deliveryText,
            'delivery_file' => $deliveryFile,
        ]);
        Product::addSales((int)$order['product_id'], (int)$order['quantity']);
        if (!empty($order['coupon_id'])) {
            StoreCoupon::markUsed((int)$order['coupon_id']);
        }
        return true;
    }

    public static function refreshNo(int $id): void
    {
        $mode = setting('store_order_no_mode', 'timestamp');
        $prefix = (string)setting('store_order_no_prefix', '');
        $no = Serial::make($mode, $id, $prefix);
        Database::execute('UPDATE store_orders SET order_no = ? WHERE id = ?', [$no, $id]);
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
        return Database::execute('UPDATE store_orders SET ' . implode(', ', $sets) . ' WHERE id = ?', $params);
    }

    /** 归档 / 取消归档 */
    public static function archive(int $id): int
    {
        self::ensureSchema();
        return Database::execute('UPDATE store_orders SET archived_at = NOW() WHERE id = ? AND deleted_at IS NULL', [$id]);
    }

    public static function unarchive(int $id): int
    {
        self::ensureSchema();
        return Database::execute('UPDATE store_orders SET archived_at = NULL WHERE id = ?', [$id]);
    }

    /** 移入回收站（软删除） */
    public static function trash(int $id, int $operatorId = 0): int
    {
        self::ensureSchema();
        return Database::execute(
            'UPDATE store_orders SET deleted_at = NOW(), deleted_by = ?, archived_at = NULL WHERE id = ? AND deleted_at IS NULL',
            [$operatorId, $id]
        );
    }

    /** 从回收站恢复 */
    public static function restore(int $id): int
    {
        self::ensureSchema();
        return Database::execute('UPDATE store_orders SET deleted_at = NULL, deleted_by = 0 WHERE id = ?', [$id]);
    }

    /** 用户侧：仅能删除自己的订单 */
    public static function trashOwn(int $id, int $userId): int
    {
        self::ensureSchema();
        return Database::execute(
            'UPDATE store_orders SET deleted_at = NOW(), deleted_by = ?, archived_at = NULL WHERE id = ? AND user_id = ? AND deleted_at IS NULL',
            [$userId, $id, $userId]
        );
    }

    /** 概览统计 */
    public static function stats(): array
    {
        $totalSales = (float)(Database::fetch("SELECT COALESCE(SUM(amount),0) AS s FROM store_orders WHERE status IN ('paid','shipped','completed')")['s'] ?? 0);
        $monthSales = (float)(Database::fetch("SELECT COALESCE(SUM(amount),0) AS s FROM store_orders WHERE status IN ('paid','shipped','completed') AND DATE_FORMAT(created_at,'%Y-%m') = DATE_FORMAT(NOW(),'%Y-%m')")['s'] ?? 0);
        $orderCount = (int)Database::fetch('SELECT COUNT(*) AS c FROM store_orders')['c'];
        $pendingCount = (int)Database::fetch("SELECT COUNT(*) AS c FROM store_orders WHERE status IN ('pending','paid')")['c'];
        $completedCount = (int)Database::fetch("SELECT COUNT(*) AS c FROM store_orders WHERE status = 'completed'")['c'];
        $buyerCount = (int)Database::fetch('SELECT COUNT(DISTINCT user_id) AS c FROM store_orders WHERE user_id IS NOT NULL')['c'];
        return compact('totalSales', 'monthSales', 'orderCount', 'pendingCount', 'completedCount', 'buyerCount');
    }
}
