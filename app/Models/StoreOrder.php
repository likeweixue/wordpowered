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
                'carrier'     => "ALTER TABLE `store_orders` ADD COLUMN `carrier` VARCHAR(60) NOT NULL DEFAULT ''",
                'tracking_no' => "ALTER TABLE `store_orders` ADD COLUMN `tracking_no` VARCHAR(120) NOT NULL DEFAULT ''",
                'months'      => "ALTER TABLE `store_orders` ADD COLUMN `months` INT UNSIGNED NOT NULL DEFAULT 0",
                'auto_renew'  => "ALTER TABLE `store_orders` ADD COLUMN `auto_renew` TINYINT(1) NOT NULL DEFAULT 0",
                'expires_at'  => "ALTER TABLE `store_orders` ADD COLUMN `expires_at` DATETIME NULL DEFAULT NULL",
                'product_type' => "ALTER TABLE `store_orders` ADD COLUMN `product_type` VARCHAR(20) NOT NULL DEFAULT ''",
                'cancel_reason' => "ALTER TABLE `store_orders` ADD COLUMN `cancel_reason` VARCHAR(255) NOT NULL DEFAULT ''",
                'buyer_seen_at' => "ALTER TABLE `store_orders` ADD COLUMN `buyer_seen_at` DATETIME NULL DEFAULT NULL",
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
            'INSERT INTO store_orders (order_no, user_id, product_id, product_title, product_cover, quantity, amount, coupon_id, discount_amount, status, pay_method, trade_no, buyer_note, address_snapshot, months, auto_renew, product_type, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())',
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
                (int)($data['months'] ?? 0),
                !empty($data['auto_renew']) ? 1 : 0,
                Product::normalizeType($data['product_type'] ?? 'virtual'),
            ]
        );
        self::refreshNo($id);
        return $id;
    }

    /**
     * 发货：写入发货内容 / 物流信息、累计销量、核销优惠券
     * 传空发货内容时使用商品自带的自动发货内容
     */
    public static function ship(int $id, string $deliveryText = '', string $deliveryFile = '', string $carrier = '', string $trackingNo = ''): bool
    {
        self::ensureSchema();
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
        $payload = [
            'status'        => 'shipped',
            'paid_at'       => $order['paid_at'] ?: $now,
            'shipped_at'    => $now,
            'delivery_text' => $deliveryText,
            'delivery_file' => $deliveryFile,
        ];
        if ($carrier !== '') {
            $payload['carrier'] = $carrier;
        }
        if ($trackingNo !== '') {
            $payload['tracking_no'] = $trackingNo;
        }
        // 订阅：首次发货即开始计算有效期
        if ($product !== null && Product::normalizeType($product['type'] ?? 'virtual') === 'subscription' && empty($order['expires_at'])) {
            $months = max(1, (int)($order['months'] ?? 0));
            $payload['months'] = $months;
            $payload['expires_at'] = date('Y-m-d H:i:s', strtotime('+' . $months . ' month'));
        }
        self::update($id, $payload);
        Product::addSales((int)$order['product_id'], (int)$order['quantity']);
        if (!empty($order['coupon_id'])) {
            StoreCoupon::markUsed((int)$order['coupon_id']);
        }
        return true;
    }

    /** 订单商品类型：优先用下单快照，老订单回落到商品当前类型 */
    public static function typeOf(array $order): string
    {
        $type = (string)($order['product_type'] ?? '');
        if (isset(Product::TYPES[$type])) {
            return $type;
        }
        $product = Product::find((int)($order['product_id'] ?? 0));
        return $product !== null ? Product::normalizeType($product['type'] ?? 'virtual') : 'virtual';
    }

    /**
     * 取消订单（可备注原因）；虚拟货币支付的金额自动退回余额
     * @return array{ok:bool,refunded:float,message:string}
     */
    public static function cancel(int $id, string $reason = ''): array
    {
        self::ensureSchema();
        $order = self::find($id);
        if ($order === null) {
            return ['ok' => false, 'refunded' => 0.0, 'message' => '订单不存在。'];
        }
        if (!in_array((string)$order['status'], ['pending', 'paid'], true)) {
            return ['ok' => false, 'refunded' => 0.0, 'message' => '当前状态的订单不能取消。'];
        }
        $refunded = 0.0;
        $userId = (int)($order['user_id'] ?? 0);
        if ((string)($order['pay_method'] ?? '') === 'wallet' && !empty($order['paid_at']) && $userId > 0) {
            $amount = round((float)$order['amount'], 2);
            if ($amount > 0) {
                $result = Wallet::change($userId, $amount, 'refund', 'order', $id, '订单取消退款：' . (string)$order['product_title']);
                if (!empty($result['ok'])) {
                    $refunded = $amount;
                }
            }
        }
        self::update($id, [
            'status'        => 'cancelled',
            'cancelled_at'  => date('Y-m-d H:i:s'),
            'cancel_reason' => mb_substr(trim($reason), 0, 200),
        ]);
        if (!empty($order['coupon_id'])) {
            try {
                StoreCoupon::restore((int)$order['coupon_id']);
            } catch (\Throwable $e) {
                // 优惠券回退失败不影响取消结果
            }
        }
        return [
            'ok'       => true,
            'refunded' => $refunded,
            'message'  => $refunded > 0
                ? '订单已取消，¥' . number_format($refunded, 2) . ' 已退回买家虚拟货币余额。'
                : '订单已取消。',
        ];
    }

    /** 买家未查看的发货 / 状态更新订单数（用于侧边栏红点） */
    public static function unseenForUser(int $userId): int
    {
        self::ensureSchema();
        if ($userId <= 0) {
            return 0;
        }
        try {
            return (int)(Database::fetch(
                "SELECT COUNT(*) AS c FROM store_orders
                 WHERE user_id = ? AND status IN ('shipped','completed')
                   AND shipped_at IS NOT NULL
                   AND (buyer_seen_at IS NULL OR buyer_seen_at < shipped_at)",
                [$userId]
            )['c'] ?? 0);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /** 我的库：已购买且未取消 / 未退款的商品订单 */
    public static function libraryForUser(int $userId): array
    {
        self::ensureSchema();
        if ($userId <= 0) {
            return [];
        }
        return Database::fetchAll(
            "SELECT o.*, p.slug AS product_slug, p.cover AS product_cover_now, p.content_type AS product_content_type
             FROM store_orders o
             LEFT JOIN products p ON p.id = o.product_id
             WHERE o.user_id = ? AND o.status IN ('paid','shipped','completed')
               AND o.deleted_at IS NULL
             ORDER BY o.id DESC",
            [$userId]
        );
    }

    /** 买家未查看发货的订单 id 列表（用于订单行上的闪烁提醒） */
    public static function unseenOrderIds(int $userId): array
    {
        self::ensureSchema();
        if ($userId <= 0) {
            return [];
        }
        try {
            $rows = Database::fetchAll(
                "SELECT id FROM store_orders
                 WHERE user_id = ? AND status IN ('shipped','completed')
                   AND shipped_at IS NOT NULL
                   AND (buyer_seen_at IS NULL OR buyer_seen_at < shipped_at)",
                [$userId]
            );
            return array_map(static fn(array $r): int => (int)$r['id'], $rows);
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** 买家查看订单列表后清除发货提醒 */
    public static function markSeenForUser(int $userId): void
    {
        self::ensureSchema();
        if ($userId <= 0) {
            return;
        }
        try {
            Database::execute('UPDATE store_orders SET buyer_seen_at = NOW() WHERE user_id = ? AND buyer_seen_at IS NULL', [$userId]);
        } catch (\Throwable $e) {
            // 字段未就绪时忽略
        }
    }

    /** 关闭 / 开启自动续费 */
    public static function setAutoRenew(int $id, int $userId, bool $enabled): int
    {
        self::ensureSchema();
        return Database::execute(
            'UPDATE store_orders SET auto_renew = ? WHERE id = ? AND user_id = ?',
            [$enabled ? 1 : 0, $id, $userId]
        );
    }
    /**
     * 订阅自动续费：到期后用虚拟货币余额扣费并顺延有效期
     * 余额不足则自动关闭续费，返回提示消息数组
     */
    public static function renewSubscriptions(int $userId): array
    {
        self::ensureSchema();
        if ($userId <= 0) {
            return [];
        }
        $messages = [];
        try {
            $rows = Database::fetchAll(
                "SELECT * FROM store_orders
                 WHERE user_id = ? AND auto_renew = 1 AND months > 0 AND expires_at IS NOT NULL
                   AND expires_at <= NOW() AND status IN ('shipped','completed') AND deleted_at IS NULL
                 ORDER BY expires_at ASC LIMIT 10",
                [$userId]
            );
        } catch (\Throwable $e) {
            return [];
        }
        foreach ($rows as $order) {
            $months = max(1, (int)$order['months']);
            $amount = round((float)$order['amount'], 2);
            $product = Product::find((int)$order['product_id']);
            if ($product !== null && (float)$product['price'] > 0) {
                $amount = round((float)$product['price'] * $months, 2);
            }
            if ($amount <= 0) {
                Database::execute('UPDATE store_orders SET auto_renew = 0 WHERE id = ?', [(int)$order['id']]);
                continue;
            }
            $result = Wallet::change(
                $userId,
                -$amount,
                'consume',
                'order_renew',
                (int)$order['id'],
                '订阅自动续费：' . (string)$order['product_title']
            );
            if (empty($result['ok'])) {
                Database::execute('UPDATE store_orders SET auto_renew = 0 WHERE id = ?', [(int)$order['id']]);
                $messages[] = '「' . (string)$order['product_title'] . '」自动续费失败（' . (string)($result['error'] ?? '余额不足') . '），已关闭自动续费。';
                continue;
            }
            $newExpires = date('Y-m-d H:i:s', strtotime((string)$order['expires_at'] . ' +' . $months . ' month'));
            Database::execute('UPDATE store_orders SET expires_at = ? WHERE id = ?', [$newExpires, (int)$order['id']]);
            $messages[] = '「' . (string)$order['product_title'] . '」已自动续费 ' . $months . ' 个月，扣费 ¥' . number_format($amount, 2) . '，有效期至 ' . $newExpires . '。';
        }
        return $messages;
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
