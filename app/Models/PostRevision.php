<?php
/**
 * 文章历史版本与差异对比
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class PostRevision
{
    private static bool $ready = false;

    private static function ensure(): void
    {
        if (self::$ready) {
            return;
        }
        Database::execute('CREATE TABLE IF NOT EXISTS `post_revisions` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `post_id` INT UNSIGNED NOT NULL,
            `title` VARCHAR(255) NOT NULL,
            `content` LONGTEXT NOT NULL,
            `content_type` VARCHAR(20) NOT NULL DEFAULT \'html\',
            `excerpt` TEXT NULL,
            `status` VARCHAR(20) NOT NULL DEFAULT \'draft\',
            `author_id` INT UNSIGNED NOT NULL,
            `created_at` DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_post_id` (`post_id`, `id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        self::$ready = true;
    }

    public static function record(int $postId, array $data, string $status, int $authorId): int
    {
        self::ensure();
        return Database::insert(
            'INSERT INTO post_revisions (post_id, title, content, content_type, excerpt, status, author_id, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())',
            [
                $postId,
                (string)($data['title'] ?? ''),
                (string)($data['content'] ?? ''),
                (string)($data['content_type'] ?? 'html'),
                (string)($data['excerpt'] ?? ''),
                $status,
                $authorId,
            ]
        );
    }

    public static function forPost(int $postId): array
    {
        self::ensure();
        return Database::fetchAll(
            'SELECT r.id, r.post_id, r.title, r.status, r.author_id, r.created_at,
                    u.nickname AS author_name, u.username
             FROM post_revisions r
             LEFT JOIN users u ON r.author_id = u.id
             WHERE r.post_id = ?
             ORDER BY r.id DESC
             LIMIT 200',
            [$postId]
        );
    }

    public static function compare(int $oldId, int $newId, int $postId): ?array
    {
        self::ensure();
        $old = self::findForPost($oldId, $postId);
        $new = self::findForPost($newId, $postId);
        if ($old === null || $new === null) {
            return null;
        }

        [$oldLines, $oldTruncated] = self::textLines($old);
        [$newLines, $newTruncated] = self::textLines($new);
        $changes = self::diffLines($oldLines, $newLines);
        $additions = 0;
        $deletions = 0;
        foreach ($changes as $change) {
            if ($change['type'] === 'add') {
                $additions++;
            } elseif ($change['type'] === 'del') {
                $deletions++;
            }
        }

        return [
            'old' => self::meta($old),
            'new' => self::meta($new),
            'changes' => $changes,
            'additions' => $additions,
            'deletions' => $deletions,
            'truncated' => $oldTruncated || $newTruncated,
        ];
    }

    public static function deleteForPost(int $postId): void
    {
        self::ensure();
        Database::execute('DELETE FROM post_revisions WHERE post_id = ?', [$postId]);
    }

    private static function findForPost(int $id, int $postId): ?array
    {
        return Database::fetch(
            'SELECT r.*, u.nickname AS author_name, u.username
             FROM post_revisions r
             LEFT JOIN users u ON r.author_id = u.id
             WHERE r.id = ? AND r.post_id = ? LIMIT 1',
            [$id, $postId]
        );
    }

    private static function meta(array $revision): array
    {
        return [
            'id' => (int)$revision['id'],
            'title' => (string)$revision['title'],
            'status' => (string)$revision['status'],
            'author_name' => (string)($revision['author_name'] ?: $revision['username'] ?? ''),
            'created_at' => (string)$revision['created_at'],
        ];
    }

    private static function textLines(array $revision): array
    {
        $html = render_content((string)$revision['content'], (string)$revision['content_type']);
        $html = preg_replace(
            '/<(?:br|\/p|\/div|\/h[1-6]|\/li|\/blockquote|\/pre|\/tr)\b[^>]*>/i',
            "\n",
            $html
        ) ?? $html;
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $parts = preg_split('/\n+|(?<=[。！？!?；;])|(?<=\.)\s+/u', $text) ?: [];
        $lines = ['标题：' . trim((string)$revision['title'])];
        foreach ($parts as $part) {
            $line = trim($part);
            if ($line !== '') {
                $lines[] = $line;
            }
        }

        $truncated = count($lines) > 400;
        if ($truncated) {
            $lines = array_slice($lines, 0, 400);
            $lines[] = '……（内容过长，仅对比前 400 段）';
        }
        return [$lines, $truncated];
    }

    private static function diffLines(array $oldLines, array $newLines): array
    {
        $oldCount = count($oldLines);
        $newCount = count($newLines);
        $dp = [array_fill(0, $newCount + 1, 0)];
        for ($i = 1; $i <= $oldCount; $i++) {
            $dp[$i] = array_fill(0, $newCount + 1, 0);
            for ($j = 1; $j <= $newCount; $j++) {
                $dp[$i][$j] = $oldLines[$i - 1] === $newLines[$j - 1]
                    ? $dp[$i - 1][$j - 1] + 1
                    : max($dp[$i - 1][$j], $dp[$i][$j - 1]);
            }
        }

        $changes = [];
        $i = $oldCount;
        $j = $newCount;
        while ($i > 0 || $j > 0) {
            if ($i > 0 && $j > 0 && $oldLines[$i - 1] === $newLines[$j - 1]) {
                $changes[] = ['type' => 'same', 'text' => $oldLines[$i - 1]];
                $i--;
                $j--;
            } elseif ($i > 0 && ($j === 0 || $dp[$i - 1][$j] >= $dp[$i][$j - 1])) {
                $changes[] = ['type' => 'del', 'text' => $oldLines[$i - 1]];
                $i--;
            } else {
                $changes[] = ['type' => 'add', 'text' => $newLines[$j - 1]];
                $j--;
            }
        }
        $changes = array_reverse($changes);

        $oldLine = 1;
        $newLine = 1;
        foreach ($changes as &$change) {
            $change['old_line'] = $change['type'] === 'add' ? null : $oldLine++;
            $change['new_line'] = $change['type'] === 'del' ? null : $newLine++;
        }
        unset($change);
        return $changes;
    }
}
