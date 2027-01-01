<?php
/**
 * 商品模型
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Serial;

class Product
{
    /** 商品类型（创建后不可修改） */
    public const TYPES = [
        'virtual'      => '虚拟物品',
        'physical'     => '实体',
        'subscription' => '订阅',
    ];

    public const TYPE_DESCS = [
        'virtual'      => '付款后自动发货，买家在个人中心查看发货内容（激活码 / 下载地址等），无需物流。',
        'physical'     => '需要物流配送，发货时填写物流公司与快递单号，买家可查看物流详情。',
        'subscription' => '按月订阅，买家可选择一次购买几个月，支持自动续费（用虚拟货币自动扣费）。',
    ];

    public static function typeLabel(string $type): string
    {
        return self::TYPES[$type] ?? '虚拟物品';
    }

    /** 规范化商品类型 */
    public static function normalizeType(mixed $type): string
    {
        $type = (string)$type;
        return isset(self::TYPES[$type]) ? $type : 'virtual';
    }

    public static function find(int $id): ?array
    {
        return Database::fetch(
            'SELECT p.*, c.name AS category_name, c.slug AS category_slug, u.nickname AS author_name
             FROM products p
             LEFT JOIN product_categories c ON p.category_id = c.id
             LEFT JOIN users u ON p.author_id = u.id
             WHERE p.id = ? LIMIT 1',
            [$id]
        );
    }

    public static function findBySlug(string $slug): ?array
    {
        self::ensureSchema();
        return Database::fetch(
            'SELECT p.*, c.name AS category_name, c.slug AS category_slug, u.nickname AS author_name
             FROM products p
             LEFT JOIN product_categories c ON p.category_id = c.id
             LEFT JOIN users u ON p.author_id = u.id
             WHERE p.slug = ? AND p.status = ?
               AND (p.publish_at IS NULL OR p.publish_at <= NOW())
               AND (p.unpublish_at IS NULL OR p.unpublish_at > NOW())
             LIMIT 1',
            [$slug, 'published']
        );
    }

    public static function paginate(
        int $page = 1,
        int $perPage = 12,
        string $status = 'published',
        ?int $categoryId = null,
        ?string $search = null,
        array $filters = []
    ): array {
        self::ensureSchema();
        $where = [];
        $params = [];
        if ($status !== 'all') {
            $where[] = 'p.status = ?';
            $params[] = $status;
        }
        if ($categoryId !== null) {
            $where[] = 'p.category_id = ?';
            $params[] = $categoryId;
        }
        if ($search !== null && $search !== '') {
            $where[] = '(p.title LIKE ? OR p.description LIKE ?)';
            $params[] = '%' . $search . '%';
            $params[] = '%' . $search . '%';
        }
        if (!empty($filters['author_id'])) {
            $where[] = 'p.author_id = ?';
            $params[] = (int)$filters['author_id'];
        }
        if (!empty($filters['tag_id'])) {
            $where[] = 'p.id IN (SELECT product_id FROM product_tag WHERE tag_id = ?)';
            $params[] = (int)$filters['tag_id'];
        }
        // 前台按定时上下架时间过滤（后台列表不过滤，便于预览定时商品）
        if (!empty($filters['publish_window'])) {
            $where[] = '(p.publish_at IS NULL OR p.publish_at <= NOW())';
            $where[] = '(p.unpublish_at IS NULL OR p.unpublish_at > NOW())';
        }
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        // 排序：默认按排序值；支持按商品号 / 库存 / 价格 / 销量
        $orderMap = [
            'id'    => 'p.id',
            'stock' => 'p.stock',
            'price' => 'p.price',
            'sales' => 'p.sales',
        ];
        $orderKey = (string)($filters['order_by'] ?? '');
        $orderDir = strtolower((string)($filters['order_dir'] ?? 'asc')) === 'desc' ? 'DESC' : 'ASC';
        $orderSql = isset($orderMap[$orderKey])
            ? $orderMap[$orderKey] . ' ' . $orderDir . ', p.id DESC'
            : 'p.sort_order DESC, p.created_at DESC';

        $total = (int)Database::fetch('SELECT COUNT(*) AS c FROM products p ' . $whereSql, $params)['c'];
        $offset = ($page - 1) * $perPage;
        $rows = Database::fetchAll(
            'SELECT p.*, c.name AS category_name, c.slug AS category_slug, u.nickname AS author_name
             FROM products p
             LEFT JOIN product_categories c ON p.category_id = c.id
             LEFT JOIN users u ON p.author_id = u.id
             ' . $whereSql . '
             ORDER BY ' . $orderSql . '
             LIMIT ' . $perPage . ' OFFSET ' . $offset,
            $params
        );
        return ['total' => $total, 'items' => $rows];
    }

    /** 懒建字段：商品图集、商品类型、正文格式、订阅配置 */
    public static function ensureSchema(): void
    {
        static $ready = null;
        if ($ready !== null) {
            return;
        }
        $ready = false;
        try {
            $columns = [
                'gallery'       => "ALTER TABLE `products` ADD COLUMN `gallery` TEXT NULL",
                'type'          => "ALTER TABLE `products` ADD COLUMN `type` VARCHAR(20) NOT NULL DEFAULT 'virtual'",
                'content_type'  => "ALTER TABLE `products` ADD COLUMN `content_type` VARCHAR(20) NOT NULL DEFAULT 'html'",
                'sub_months'    => "ALTER TABLE `products` ADD COLUMN `sub_months` VARCHAR(120) NOT NULL DEFAULT '1,3,6,12'",
                'sub_auto_renew' => "ALTER TABLE `products` ADD COLUMN `sub_auto_renew` TINYINT(1) NOT NULL DEFAULT 1",
                'publish_at'    => "ALTER TABLE `products` ADD COLUMN `publish_at` DATETIME NULL DEFAULT NULL",
                'unpublish_at'  => "ALTER TABLE `products` ADD COLUMN `unpublish_at` DATETIME NULL DEFAULT NULL",
            ];
            foreach ($columns as $name => $ddl) {
                $exists = Database::fetch(
                    "SELECT COLUMN_NAME FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = ? LIMIT 1",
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

    /** 订阅商品可选购买月数 */
    public static function monthOptions(array $product): array
    {
        $raw = trim((string)($product['sub_months'] ?? ''));
        if ($raw === '') {
            $raw = '1,3,6,12';
        }
        $list = [];
        foreach (preg_split('/[,，\s]+/', $raw) ?: [] as $item) {
            $n = (int)$item;
            if ($n > 0 && $n <= 120 && !in_array($n, $list, true)) {
                $list[] = $n;
            }
        }
        sort($list);
        return $list ?: [1];
    }

    /** 时间值转 datetime-local 输入框格式 */
    public static function datetimeLocal(mixed $value): string
    {
        $raw = trim((string)$value);
        if ($raw === '' || $raw === '0000-00-00 00:00:00') {
            return '';
        }
        $ts = strtotime($raw);
        return $ts !== false ? date('Y-m-d\TH:i', $ts) : '';
    }

    /** 规范化「可选月数」输入 */
    public static function normalizeMonths(mixed $input): string
    {
        $list = [];
        foreach (preg_split('/[,，\s]+/', (string)$input) ?: [] as $item) {
            $n = (int)$item;
            if ($n > 0 && $n <= 120 && !in_array($n, $list, true)) {
                $list[] = $n;
            }
        }
        sort($list);
        return $list ? implode(',', $list) : '1';
    }

    /** 商品图集：返回图片地址数组 */
    public static function gallery(array $product): array
    {
        $raw = $product['gallery'] ?? '';
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $list = json_decode($raw, true);
        if (!is_array($list)) {
            return [];
        }
        return array_values(array_filter(array_map('strval', $list), fn($v) => $v !== ''));
    }

    public static function create(array $data): int
    {
        self::ensureVariantsColumn();
        self::ensureSchema();
        $id = Database::insert(
            'INSERT INTO products (product_no, title, slug, description, content, content_type, cover, price, original_price, category_id, author_id, status, stock, sales, delivery_text, delivery_file, sort_order, variants, type, sub_months, sub_auto_renew, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())',
            [
                '',
                $data['title'],
                $data['slug'],
                $data['description'] ?? '',
                $data['content'] ?? '',
                $data['content_type'] ?? 'html',
                $data['cover'] ?? '',
                $data['price'] ?? 0,
                $data['original_price'] ?? 0,
                $data['category_id'] ?: null,
                $data['author_id'],
                $data['status'] ?? 'draft',
                $data['stock'] ?? -1,
                $data['delivery_text'] ?? '',
                $data['delivery_file'] ?? '',
                $data['sort_order'] ?? 0,
                $data['variants'] ?? '',
                self::normalizeType($data['type'] ?? 'virtual'),
                $data['sub_months'] ?? '1,3,6,12',
                !empty($data['sub_auto_renew']) ? 1 : 0,
            ]
        );
        self::refreshNo($id);
        return $id;
    }

    /** 套餐字段：老库首次使用时自动补齐 */
    public static function ensureVariantsColumn(): void
    {
        static $ready = null;
        if ($ready !== null) {
            return;
        }
        $ready = false;
        try {
            $col = Database::fetch("SHOW COLUMNS FROM products LIKE 'variants'");
            if (!$col) {
                Database::execute('ALTER TABLE products ADD COLUMN variants TEXT NULL');
            }
            $ready = true;
        } catch (\Throwable $e) {
            $ready = false;
        }
    }

    /** 读取商品套餐列表（名称 / 价格 / 原价 / 库存） */
    public static function variants(array $product): array
    {
        self::ensureVariantsColumn();
        $raw = trim((string)($product['variants'] ?? ''));
        if ($raw === '') {
            return [];
        }
        $list = json_decode($raw, true);
        if (!is_array($list)) {
            return [];
        }
        $out = [];
        foreach ($list as $item) {
            if (!is_array($item) || trim((string)($item['name'] ?? '')) === '') {
                continue;
            }
            $out[] = [
                'name' => (string)$item['name'],
                'price' => (float)($item['price'] ?? 0),
                'original_price' => (float)($item['original_price'] ?? 0),
                'stock' => isset($item['stock']) && $item['stock'] !== '' ? (int)$item['stock'] : -1,
            ];
        }
        return $out;
    }

    /** 套餐 JSON 规范化（后台提交） */
    public static function normalizeVariants(mixed $input): string
    {
        $rows = is_string($input) ? json_decode($input, true) : $input;
        if (!is_array($rows)) {
            return '';
        }
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $name = trim((string)($row['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $out[] = [
                'name' => $name,
                'price' => round((float)($row['price'] ?? 0), 2),
                'original_price' => round((float)($row['original_price'] ?? 0), 2),
                'stock' => trim((string)($row['stock'] ?? '')) === '' ? -1 : (int)$row['stock'],
            ];
        }
        return $out ? json_encode($out, JSON_UNESCAPED_UNICODE) : '';
    }

    public static function update(int $id, array $data): int
    {
        self::ensureVariantsColumn();
        self::ensureSchema();
        $sets = [];
        $params = [];
        foreach ($data as $key => $value) {
            $sets[] = "`$key` = ?";
            $params[] = $value;
        }
        $sets[] = 'updated_at = NOW()';
        $params[] = $id;
        $rows = Database::execute('UPDATE products SET ' . implode(', ', $sets) . ' WHERE id = ?', $params);
        self::refreshNo($id);
        return $rows;
    }

    /** 按设置生成商品号（自增模式需知道 ID） */
    public static function refreshNo(int $id): void
    {
        $mode = setting('store_product_no_mode', 'increment');
        $prefix = (string)setting('store_product_no_prefix', '');
        $no = Serial::make($mode, $id, $prefix);
        Database::execute('UPDATE products SET product_no = ? WHERE id = ?', [$no, $id]);
    }

    public static function delete(int $id): int
    {
        Database::execute('DELETE FROM product_tag WHERE product_id = ?', [$id]);
        return Database::execute('DELETE FROM products WHERE id = ?', [$id]);
    }

    public static function tags(int $productId): array
    {
        return Database::fetchAll(
            'SELECT t.* FROM product_tags t
             JOIN product_tag pt ON pt.tag_id = t.id
             WHERE pt.product_id = ? ORDER BY t.name ASC',
            [$productId]
        );
    }

    public static function syncTags(int $productId, array $tagIds): void
    {
        Database::execute('DELETE FROM product_tag WHERE product_id = ?', [$productId]);
        foreach (array_unique($tagIds) as $tagId) {
            Database::execute('INSERT INTO product_tag (product_id, tag_id) VALUES (?, ?)', [$productId, (int)$tagId]);
        }
    }

    /** 生成可访问且不重复的商品 slug */
    public static function uniqueSlug(string $title, string $slug = '', int $excludeId = 0): string
    {
        $slug = trim($slug);
        $base = trim((string)preg_replace('/[^a-zA-Z0-9\x{4e00}-\x{9fa5}-]+/u', '-', $slug !== '' ? $slug : $title), '-');
        if ($base === '') {
            $base = 'product';
        }
        $candidate = $base;
        $suffix = 2;
        while (($existing = self::findBySlugAny($candidate)) !== null && (int)$existing['id'] !== $excludeId) {
            $candidate = $base . '-' . $suffix++;
        }
        return $candidate;
    }

    private static function findBySlugAny(string $slug): ?array
    {
        return Database::fetch('SELECT id FROM products WHERE slug = ? LIMIT 1', [$slug]);
    }

    /** 增加销量 */
    public static function addSales(int $id, int $qty = 1): void
    {
        Database::execute('UPDATE products SET sales = sales + ? WHERE id = ?', [$qty, $id]);
    }

    public static function count(string $status = 'all'): int
    {
        if ($status === 'all') {
            return (int)Database::fetch('SELECT COUNT(*) AS c FROM products')['c'];
        }
        return (int)Database::fetch('SELECT COUNT(*) AS c FROM products WHERE status = ?', [$status])['c'];
    }
}
