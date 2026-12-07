<?php
/**
 * 留言板模型
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class Message
{
    /**
     * 后台分页查询一级留言，并附带各留言的回复。
     * @param string $status all|pending|approved|spam
     * @param int|null $userId 仅查某人的留言（个人中心用）
     */
    public static function paginate(int $page = 1, int $perPage = 20, string $status = 'all', ?int $userId = null): array
    {
        $where = ['m.parent_id IS NULL'];
        $params = [];
        if ($status !== 'all') {
            $where[] = 'm.status = ?';
            $params[] = $status;
        }
        if ($userId !== null) {
            $where[] = 'm.user_id = ?';
            $params[] = $userId;
        }
        $whereSql = 'WHERE ' . implode(' AND ', $where);

        $total = (int)Database::fetch('SELECT COUNT(*) AS c FROM messages m ' . $whereSql, $params)['c'];
        $offset = ($page - 1) * $perPage;
        $items = Database::fetchAll(
            'SELECT m.*, u.nickname AS user_nickname, u.username AS user_username
             FROM messages m
             LEFT JOIN users u ON m.user_id = u.id
             ' . $whereSql . '
             ORDER BY m.created_at DESC
             LIMIT ' . $perPage . ' OFFSET ' . $offset,
            $params
        );
        return ['total' => $total, 'items' => self::attachReplies($items, false)];
    }

    /** 前台公开留言：已审核且公开可见，可按回复状态筛选。 */
    public static function publicPaginate(int $page = 1, int $perPage = 20, string $filter = 'all'): array
    {
        $where = "m.parent_id IS NULL AND m.status = 'approved' AND m.visibility = 'public'";
        $replyExists = "EXISTS (SELECT 1 FROM messages r WHERE r.parent_id = m.id AND r.status = 'approved' AND r.visibility = 'public')";
        if ($filter === 'replied') {
            $where .= ' AND ' . $replyExists;
        } elseif ($filter === 'unreplied') {
            $where .= ' AND NOT ' . $replyExists;
        }

        $total = (int)Database::fetch('SELECT COUNT(*) AS c FROM messages m WHERE ' . $where)['c'];
        $offset = ($page - 1) * $perPage;
        $items = Database::fetchAll(
            "SELECT m.*, u.nickname AS user_nickname, u.avatar AS user_avatar
             FROM messages m
             LEFT JOIN users u ON m.user_id = u.id
             WHERE " . $where . "
             ORDER BY m.created_at DESC
             LIMIT " . $perPage . " OFFSET " . $offset
        );
        return ['total' => $total, 'items' => self::attachReplies($items, true)];
    }

    /** 给一级留言挂载回复，避免逐条查询。 */
    private static function attachReplies(array $items, bool $publicOnly): array
    {
        if (!$items) {
            return $items;
        }
        $ids = array_map(static fn(array $item): int => (int)$item['id'], $items);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $where = 'r.parent_id IN (' . $placeholders . ')';
        if ($publicOnly) {
            $where .= " AND r.status = 'approved' AND r.visibility = 'public'";
        }
        $rows = Database::fetchAll(
            'SELECT r.*, u.nickname AS user_nickname
             FROM messages r
             LEFT JOIN users u ON r.user_id = u.id
             WHERE ' . $where . '
             ORDER BY r.created_at ASC',
            $ids
        );
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(int)$row['parent_id']][] = $row;
        }
        foreach ($items as &$item) {
            $item['replies'] = $grouped[(int)$item['id']] ?? [];
        }
        unset($item);
        return $items;
    }

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM messages WHERE id = ?', [$id]);
    }

    public static function create(array $data): int
    {
        return Database::insert(
            'INSERT INTO messages (parent_id, user_id, nickname, email, website, content, status, visibility, ip, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())',
            [
                !empty($data['parent_id']) ? (int)$data['parent_id'] : null,
                $data['user_id'] ?: null,
                $data['nickname'],
                $data['email'] ?? '',
                $data['website'] ?? '',
                $data['content'],
                $data['status'] ?? 'pending',
                $data['visibility'] ?? 'public',
                $data['ip'] ?? '',
            ]
        );
    }

    public static function updateStatus(int $id, string $status): int
    {
        return Database::execute('UPDATE messages SET status = ? WHERE id = ?', [$status, $id]);
    }

    public static function setVisibility(int $id, string $visibility): int
    {
        return Database::execute('UPDATE messages SET visibility = ? WHERE id = ? OR parent_id = ?', [$visibility, $id, $id]);
    }

    public static function delete(int $id): int
    {
        return Database::execute('DELETE FROM messages WHERE id = ? OR parent_id = ?', [$id, $id]);
    }

    public static function count(string $status = 'all'): int
    {
        if ($status === 'all') {
            return (int)Database::fetch('SELECT COUNT(*) AS c FROM messages')['c'];
        }
        return (int)Database::fetch('SELECT COUNT(*) AS c FROM messages WHERE status = ?', [$status])['c'];
    }
}
