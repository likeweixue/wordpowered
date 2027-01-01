<?php
/**
 * 文章模型
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class Post
{
    public static function find(int $id): ?array
    {
        return Database::fetch(
            'SELECT p.*, c.name AS category_name, c.slug AS category_slug, u.nickname AS author_name, u.avatar AS author_avatar
             FROM posts p
             LEFT JOIN categories c ON p.category_id = c.id
             LEFT JOIN users u ON p.author_id = u.id
             WHERE p.id = ? LIMIT 1',
            [$id]
        );
    }

    public static function findBySlug(string $slug): ?array
    {
        return Database::fetch(
            'SELECT p.*, c.name AS category_name, c.slug AS category_slug, u.nickname AS author_name, u.avatar AS author_avatar
             FROM posts p
             LEFT JOIN categories c ON p.category_id = c.id
             LEFT JOIN users u ON p.author_id = u.id
             WHERE p.slug = ? AND p.status = ? LIMIT 1',
            [$slug, 'published']
        );
    }

    /** 按指定 ID 顺序读取已发布文章（用于置顶模块） */
    public static function byIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $place = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::fetchAll(
            "SELECT p.*, c.name AS category_name, c.slug AS category_slug, u.nickname AS author_name, u.avatar AS author_avatar
             FROM posts p
             LEFT JOIN categories c ON p.category_id = c.id
             LEFT JOIN users u ON p.author_id = u.id
             WHERE p.id IN ($place) AND p.status = 'published'",
            $ids
        );
        $map = [];
        foreach ($rows as $row) {
            $map[(int)$row['id']] = $row;
        }
        $out = [];
        foreach ($ids as $id) {
            if (isset($map[$id])) {
                $out[] = $map[$id];
            }
        }
        return $out;
    }

    public static function paginate(int $page = 1, int $perPage = 10, string $status = 'published', ?int $categoryId = null, ?string $search = null, array $filters = []): array
    {
        $where = [];
        $params = [];
        if ($status !== 'all') {
            $where[] = 'p.status = ?';
            $params[] = $status;
        } else {
            // 全部：不包含回收站
            $where[] = "p.status <> 'trash'";
        }
        if ($categoryId !== null) {
            $where[] = 'p.category_id = ?';
            $params[] = $categoryId;
        }
        if ($search !== null && $search !== '') {
            $where[] = '(p.title LIKE ? OR p.content LIKE ?)';
            $params[] = '%' . $search . '%';
            $params[] = '%' . $search . '%';
        }
        // 筛选：作者
        if (!empty($filters['author_id'])) {
            $where[] = 'p.author_id = ?';
            $params[] = (int)$filters['author_id'];
        }
        // 筛选：标签
        if (!empty($filters['tag_id'])) {
            $where[] = 'p.id IN (SELECT post_id FROM post_tag WHERE tag_id = ?)';
            $params[] = (int)$filters['tag_id'];
        }
        // 筛选：可见性（公开/私密，映射到 status）
        if (!empty($filters['visibility'])) {
            $where[] = 'p.status = ?';
            $params[] = $filters['visibility'];
        }
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $total = (int)Database::fetch(
            'SELECT COUNT(*) AS c FROM posts p ' . $whereSql,
            $params
        )['c'];

        $offset = ($page - 1) * $perPage;
        $rows = Database::fetchAll(
            'SELECT p.*, c.name AS category_name, c.slug AS category_slug, u.nickname AS author_name, u.avatar AS author_avatar
             FROM posts p
             LEFT JOIN categories c ON p.category_id = c.id
             LEFT JOIN users u ON p.author_id = u.id
             ' . $whereSql . '
             ORDER BY p.created_at DESC
             LIMIT ' . $perPage . ' OFFSET ' . $offset,
            $params
        );

        return ['total' => $total, 'items' => $rows];
    }

    public static function tags(int $postId): array
    {
        return Database::fetchAll(
            'SELECT t.* FROM tags t
             JOIN post_tag pt ON pt.tag_id = t.id
             WHERE pt.post_id = ?
             ORDER BY t.name ASC',
            [$postId]
        );
    }

    public static function create(array $data): int
    {
        return Database::insert(
            'INSERT INTO posts (title, slug, content, content_type, excerpt, status, category_id, author_id, cover, comment_status, access_type, access_password, access_price, access_time_start, access_time_end, access_roles, access_users, views, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, NOW(), NOW())',
            [
                $data['title'],
                $data['slug'],
                $data['content'],
                $data['content_type'] ?? 'html',
                $data['excerpt'] ?? '',
                $data['status'] ?? 'draft',
                $data['category_id'] ?: null,
                $data['author_id'],
                $data['cover'] ?? '',
                $data['comment_status'] ?? 'open',
                $data['access_type'] ?? 'public',
                $data['access_password'] ?? '',
                $data['access_price'] ?? 0,
                $data['access_time_start'] ?? '',
                $data['access_time_end'] ?? '',
                $data['access_roles'] ?? '',
                $data['access_users'] ?? '',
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
        $sets[] = 'updated_at = NOW()';
        $params[] = $id;
        return Database::execute('UPDATE posts SET ' . implode(', ', $sets) . ' WHERE id = ?', $params);
    }

    public static function delete(int $id): int
    {
        Database::execute('DELETE FROM post_tag WHERE post_id = ?', [$id]);
        Database::execute('DELETE FROM comments WHERE post_id = ?', [$id]);
        PostRevision::deleteForPost($id);
        return Database::execute('DELETE FROM posts WHERE id = ?', [$id]);
    }

    /** 移入回收站 */
    public static function trash(int $id): int
    {
        return Database::execute("UPDATE posts SET status = 'trash' WHERE id = ?", [$id]);
    }

    /** 从回收站恢复：曾发布过的恢复为已发布，其余恢复为草稿 */
    public static function restore(int $id): int
    {
        $post = self::find($id);
        if ($post === null) {
            return 0;
        }
        $status = !empty($post['published_at']) ? 'published' : 'draft';
        return self::update($id, ['status' => $status]);
    }

    /** 清空回收站 */
    public static function emptyTrash(): int
    {
        $rows = Database::fetchAll("SELECT id FROM posts WHERE status = 'trash'");
        $count = 0;
        foreach ($rows as $row) {
            self::delete((int)$row['id']);
            $count++;
        }
        return $count;
    }

    public static function trashCount(): int
    {
        return (int)Database::fetch("SELECT COUNT(*) AS c FROM posts WHERE status = 'trash'")['c'];
    }

    public static function count(string $status = 'all'): int
    {
        if ($status === 'all') {
            return (int)Database::fetch("SELECT COUNT(*) AS c FROM posts WHERE status <> 'trash'")['c'];
        }
        return (int)Database::fetch('SELECT COUNT(*) AS c FROM posts WHERE status = ?', [$status])['c'];
    }

    /** 同步文章标签 */
    public static function syncTags(int $postId, array $tagIds): void
    {
        Database::execute('DELETE FROM post_tag WHERE post_id = ?', [$postId]);
        foreach (array_unique($tagIds) as $tagId) {
            Database::execute('INSERT INTO post_tag (post_id, tag_id) VALUES (?, ?)', [$postId, $tagId]);
        }
    }

    /** 浏览量 +1 */
    public static function incrementViews(int $id): void
    {
        Database::execute('UPDATE posts SET views = views + 1 WHERE id = ?', [$id]);
    }

    /** 归档统计 */
    public static function archive(): array
    {
        return Database::fetchAll(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS c
             FROM posts WHERE status = 'published'
             GROUP BY ym ORDER BY ym DESC"
        );
    }
}
