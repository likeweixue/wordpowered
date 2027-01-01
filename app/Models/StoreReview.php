<?php
/**
 * 商店 - 商品评价
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class StoreReview
{
    public const RATINGS = [
        'good' => '好评',
        'bad'  => '差评',
    ];

    private static ?bool $ready = null;

    public static function ensureSchema(): void
    {
        if (self::$ready) {
            return;
        }
        self::$ready = true;
        Database::execute(
            "CREATE TABLE IF NOT EXISTS `store_reviews` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `order_id` INT UNSIGNED NOT NULL DEFAULT 0,
                `product_id` INT UNSIGNED NOT NULL DEFAULT 0,
                `user_id` INT UNSIGNED NOT NULL DEFAULT 0,
                `rating` VARCHAR(10) NOT NULL DEFAULT 'good',
                `content` MEDIUMTEXT NULL,
                `content_type` VARCHAR(20) NOT NULL DEFAULT 'html',
                `reply` MEDIUMTEXT NULL,
                `replied_at` DATETIME NULL DEFAULT NULL,
                `status` VARCHAR(10) NOT NULL DEFAULT 'visible',
                `created_at` DATETIME NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_order` (`order_id`),
                KEY `idx_product` (`product_id`),
                KEY `idx_user` (`user_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    public static function findByOrder(int $orderId): ?array
    {
        self::ensureSchema();
        return Database::fetch('SELECT * FROM store_reviews WHERE order_id = ? LIMIT 1', [$orderId]);
    }

    public static function find(int $id): ?array
    {
        self::ensureSchema();
        return Database::fetch('SELECT * FROM store_reviews WHERE id = ? LIMIT 1', [$id]);
    }

    /** 同一订单只允许一条评价，重复提交视为修改 */
    public static function saveForOrder(array $order, string $rating, string $content, string $contentType = 'html'): int
    {
        self::ensureSchema();
        $rating = isset(self::RATINGS[$rating]) ? $rating : 'good';
        $contentType = in_array($contentType, ['html', 'markdown', 'bbcode', 'yitext'], true) ? $contentType : 'html';
        $orderId = (int)($order['id'] ?? 0);
        $existing = self::findByOrder($orderId);
        if ($existing !== null) {
            Database::execute(
                'UPDATE store_reviews SET rating = ?, content = ?, content_type = ?, status = ?, created_at = NOW() WHERE id = ?',
                [$rating, $content, $contentType, 'visible', (int)$existing['id']]
            );
            return (int)$existing['id'];
        }
        return (int)Database::insert(
            'INSERT INTO store_reviews (order_id, product_id, user_id, rating, content, content_type, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())',
            [
                $orderId,
                (int)($order['product_id'] ?? 0),
                (int)($order['user_id'] ?? 0),
                $rating,
                $content,
                $contentType,
                'visible',
            ]
        );
    }

    /** 某个用户所有订单的评价，返回 [order_id => 评价] */
    public static function mapForUser(int $userId): array
    {
        self::ensureSchema();
        if ($userId <= 0) {
            return [];
        }
        $rows = Database::fetchAll('SELECT * FROM store_reviews WHERE user_id = ?', [$userId]);
        $map = [];
        foreach ($rows as $row) {
            $map[(int)$row['order_id']] = $row;
        }
        return $map;
    }

    /** 商品评价列表 */
    public static function forProduct(int $productId, string $filter = 'all', int $limit = 20, int $offset = 0): array
    {
        self::ensureSchema();
        $where = ["r.product_id = ?", "r.status = 'visible'"];
        $params = [$productId];
        if ($filter === 'good' || $filter === 'bad') {
            $where[] = 'r.rating = ?';
            $params[] = $filter;
        }
        $sql = 'SELECT r.*, u.nickname AS user_nickname, u.username AS user_name, u.avatar AS user_avatar
                FROM store_reviews r
                LEFT JOIN users u ON r.user_id = u.id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY r.id DESC
                LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset);
        return Database::fetchAll($sql, $params);
    }

    /** 评价统计：好评 / 差评数量与综合评价 */
    public static function summary(int $productId): array
    {
        self::ensureSchema();
        $row = Database::fetch(
            "SELECT
                SUM(CASE WHEN rating = 'good' THEN 1 ELSE 0 END) AS good_count,
                SUM(CASE WHEN rating = 'bad' THEN 1 ELSE 0 END) AS bad_count
             FROM store_reviews WHERE product_id = ? AND status = 'visible'",
            [$productId]
        ) ?? [];
        $good = (int)($row['good_count'] ?? 0);
        $bad = (int)($row['bad_count'] ?? 0);
        $total = $good + $bad;
        $rate = $total > 0 ? $good / $total : 0.0;
        if ($total === 0) {
            $label = '暂无评价';
        } elseif ($total >= 3 && $rate >= 0.9) {
            $label = '好评如潮';
        } elseif ($rate >= 0.7) {
            $label = '特别好评';
        } elseif ($rate >= 0.5) {
            $label = '褒贬不一';
        } elseif ($rate >= 0.3) {
            $label = '差评居多';
        } else {
            $label = '差评如潮';
        }
        return [
            'good'  => $good,
            'bad'   => $bad,
            'total' => $total,
            'rate'  => $rate,
            'label' => $label,
        ];
    }

    /** 站长回复 */
    public static function reply(int $id, string $text): void
    {
        self::ensureSchema();
        Database::execute('UPDATE store_reviews SET reply = ?, replied_at = NOW() WHERE id = ?', [$text, $id]);
    }

    /** 显示 / 隐藏评价 */
    public static function setStatus(int $id, string $status): void
    {
        self::ensureSchema();
        Database::execute('UPDATE store_reviews SET status = ? WHERE id = ?', [$status === 'hidden' ? 'hidden' : 'visible', $id]);
    }

    public static function delete(int $id): void
    {
        self::ensureSchema();
        Database::execute('DELETE FROM store_reviews WHERE id = ?', [$id]);
    }
}
