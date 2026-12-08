<?php
/**
 * 友情链接模型（含链接分类）
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class Link
{
    /** 全部分类（含链接数量） */
    public static function categories(): array
    {
        return Database::fetchAll(
            "SELECT c.*, (SELECT COUNT(*) FROM links l WHERE l.category_id = c.id AND l.status = 'approved') AS link_count
             FROM link_categories c ORDER BY c.sort_order ASC, c.id ASC"
        );
    }

    public static function findCategory(int $id): ?array
    {
        return Database::fetch('SELECT * FROM link_categories WHERE id = ? LIMIT 1', [$id]);
    }

    public static function findCategoryBySlug(string $slug): ?array
    {
        return Database::fetch('SELECT * FROM link_categories WHERE slug = ? LIMIT 1', [$slug]);
    }

    /** 生成不重复的分类别名 */
    public static function uniqueCategorySlug(string $name, string $slug = '', int $excludeId = 0): string
    {
        $slug = trim($slug);
        $base = trim((string)preg_replace('/[^a-zA-Z0-9\x{4e00}-\x{9fa5}-]+/u', '-', $slug !== '' ? $slug : $name), '-');
        if ($base === '') {
            $base = 'links';
        }
        $candidate = $base;
        $suffix = 2;
        while (($existing = self::findCategoryBySlug($candidate)) !== null && (int)$existing['id'] !== $excludeId) {
            $candidate = $base . '-' . $suffix++;
        }
        return $candidate;
    }

    public static function createCategory(array $data): int
    {
        return Database::insert(
            'INSERT INTO link_categories (name, slug, type, sort_order) VALUES (?, ?, ?, ?)',
            [
                $data['name'],
                $data['slug'],
                $data['type'] ?? 'normal',
                (int)($data['sort_order'] ?? 0),
            ]
        );
    }

    public static function updateCategory(int $id, array $data): int
    {
        return Database::execute(
            'UPDATE link_categories SET name = ?, slug = ?, type = ?, sort_order = ? WHERE id = ?',
            [
                $data['name'],
                $data['slug'],
                $data['type'] ?? 'normal',
                (int)($data['sort_order'] ?? 0),
                $id,
            ]
        );
    }

    public static function deleteCategory(int $id): int
    {
        Database::execute('DELETE FROM links WHERE category_id = ?', [$id]);
        return Database::execute('DELETE FROM link_categories WHERE id = ?', [$id]);
    }

    /** 前台：已通过审核的链接 */
    public static function approved(?int $categoryId = null): array
    {
        $sql = "SELECT l.*, c.name AS category_name, c.slug AS category_slug
                FROM links l LEFT JOIN link_categories c ON l.category_id = c.id
                WHERE l.status = 'approved'";
        $params = [];
        if ($categoryId !== null && $categoryId > 0) {
            $sql .= ' AND l.category_id = ?';
            $params[] = $categoryId;
        }
        $sql .= ' ORDER BY l.sort_order ASC, l.id ASC';
        return Database::fetchAll($sql, $params);
    }

    /** 后台：全部链接（按状态、分类过滤） */
    public static function all(string $status = '', int $categoryId = 0): array
    {
        $sql = 'SELECT l.*, c.name AS category_name FROM links l
                LEFT JOIN link_categories c ON l.category_id = c.id WHERE 1=1';
        $params = [];
        if ($status !== '' && $status !== 'all') {
            $sql .= ' AND l.status = ?';
            $params[] = $status;
        }
        if ($categoryId > 0) {
            $sql .= ' AND l.category_id = ?';
            $params[] = $categoryId;
        }
        $sql .= ' ORDER BY l.sort_order ASC, l.id DESC';
        return Database::fetchAll($sql, $params);
    }

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM links WHERE id = ? LIMIT 1', [$id]);
    }

    public static function create(array $data): int
    {
        return Database::insert(
            'INSERT INTO links (category_id, name, url, description, avatar, rss, status, sort_order, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                (int)($data['category_id'] ?? 0),
                $data['name'],
                $data['url'],
                $data['description'] ?? '',
                $data['avatar'] ?? '',
                $data['rss'] ?? '',
                $data['status'] ?? 'pending',
                (int)($data['sort_order'] ?? 0),
                date('Y-m-d H:i:s'),
            ]
        );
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
        return Database::execute('UPDATE links SET ' . implode(', ', $sets) . ' WHERE id = ?', $params);
    }

    public static function delete(int $id): int
    {
        return Database::execute('DELETE FROM links WHERE id = ?', [$id]);
    }

    public static function pendingCount(): int
    {
        return (int)(Database::fetch("SELECT COUNT(*) AS c FROM links WHERE status = 'pending'")['c'] ?? 0);
    }
}
