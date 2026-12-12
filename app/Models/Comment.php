<?php
/**
 * 评论模型
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class Comment
{
    public static function paginate(int $page = 1, int $perPage = 20, string $status = 'all', ?int $userId = null): array
    {
        $where = [];
        $params = [];
        if ($status !== 'all') {
            $where[] = 'c.status = ?';
            $params[] = $status;
        }
        if ($userId !== null) {
            $where[] = 'c.user_id = ?';
            $params[] = $userId;
        }
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $total = (int)Database::fetch('SELECT COUNT(*) AS c FROM comments c ' . $whereSql, $params)['c'];
        $offset = ($page - 1) * $perPage;
        $items = Database::fetchAll(
            'SELECT c.*, p.title AS post_title, p.slug AS post_slug, u.nickname AS author_name
             FROM comments c
             LEFT JOIN posts p ON c.post_id = p.id
             LEFT JOIN users u ON c.user_id = u.id
             ' . $whereSql . '
             ORDER BY c.created_at DESC
             LIMIT ' . $perPage . ' OFFSET ' . $offset,
            $params
        );
        return ['total' => $total, 'items' => $items];
    }

    /** 某文章已审核通过的评论 */
    public static function byPost(int $postId): array
    {
        return Database::fetchAll(
            "SELECT c.*, u.nickname AS author_name
             FROM comments c
             LEFT JOIN users u ON c.user_id = u.id
             WHERE c.post_id = ? AND c.status = 'approved'
             ORDER BY c.created_at ASC",
            [$postId]
        );
    }

    /** 按指定 ID 顺序读取已审核且所属文章已发布的评论。 */
    public static function byIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $place = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::fetchAll(
            "SELECT c.id, c.post_id, c.user_id, c.content, c.created_at,
                    COALESCE(NULLIF(u.nickname, ''), c.author_name) AS author_name,
                    p.title AS post_title, p.slug AS post_slug
             FROM comments c
             JOIN posts p ON p.id = c.post_id AND p.status = 'published'
             LEFT JOIN users u ON u.id = c.user_id
             WHERE c.id IN ($place) AND c.status = 'approved'",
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

    public static function create(array $data): int
    {
        $autoApprove = (int)setting('comment_auto_approve', 1);
        return Database::insert(
            'INSERT INTO comments (post_id, user_id, author_name, email, content, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW())',
            [
                $data['post_id'],
                $data['user_id'] ?: null,
                $data['author_name'],
                $data['email'] ?? '',
                $data['content'],
                $autoApprove ? 'approved' : 'pending',
            ]
        );
    }

    public static function updateStatus(int $id, string $status): int
    {
        return Database::execute('UPDATE comments SET status = ? WHERE id = ?', [$status, $id]);
    }

    public static function delete(int $id): int
    {
        return Database::execute('DELETE FROM comments WHERE id = ?', [$id]);
    }

    /** 判断评论是否属于指定用户（个人中心删除用） */
    public static function isOwnedBy(int $id, int $userId): bool
    {
        return (bool)Database::fetch('SELECT id FROM comments WHERE id = ? AND user_id = ?', [$id, $userId]);
    }

    public static function count(string $status = 'all'): int
    {
        if ($status === 'all') {
            return (int)Database::fetch('SELECT COUNT(*) AS c FROM comments')['c'];
        }
        return (int)Database::fetch('SELECT COUNT(*) AS c FROM comments WHERE status = ?', [$status])['c'];
    }
}
