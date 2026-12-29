<?php
/**
 * 文章翻译：语言列表与译文
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class PostTranslation
{
    private static bool $ready = false;

    public static function ensure(): void
    {
        if (self::$ready) {
            return;
        }
        self::$ready = true;
        Database::execute('CREATE TABLE IF NOT EXISTS `post_languages` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `name` VARCHAR(60) NOT NULL,
            `code` VARCHAR(20) NOT NULL,
            `is_source` TINYINT(1) NOT NULL DEFAULT 0,
            `sort` INT NOT NULL DEFAULT 0,
            `created_at` DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_code` (`code`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        Database::execute('CREATE TABLE IF NOT EXISTS `post_translations` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `post_id` INT UNSIGNED NOT NULL,
            `language_id` INT UNSIGNED NOT NULL,
            `title` VARCHAR(255) NOT NULL DEFAULT \'\',
            `excerpt` TEXT NULL,
            `content` LONGTEXT NULL,
            `content_type` VARCHAR(20) NOT NULL DEFAULT \'markdown\',
            `translator_id` INT UNSIGNED NOT NULL DEFAULT 0,
            `updated_at` DATETIME NULL,
            `created_at` DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_post_lang` (`post_id`, `language_id`),
            KEY `idx_language` (`language_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $count = (int)(Database::fetch('SELECT COUNT(*) AS c FROM post_languages')['c'] ?? 0);
        if ($count === 0) {
            $now = date('Y-m-d H:i:s');
            foreach ([
                ['简体中文', 'zh-CN', 1, 0],
                ['繁體中文', 'zh-TW', 0, 10],
                ['English', 'en', 0, 20],
                ['日本語', 'ja', 0, 30],
            ] as $row) {
                Database::insert(
                    'INSERT INTO post_languages (name, code, is_source, sort, created_at) VALUES (?, ?, ?, ?, ?)',
                    [$row[0], $row[1], $row[2], $row[3], $now]
                );
            }
        }
    }

    public static function languages(): array
    {
        self::ensure();
        return Database::fetchAll('SELECT * FROM post_languages ORDER BY is_source DESC, sort ASC, id ASC');
    }

    public static function language(int $id): ?array
    {
        self::ensure();
        return Database::fetch('SELECT * FROM post_languages WHERE id = ? LIMIT 1', [$id]);
    }

    public static function addLanguage(string $name, string $code): int
    {
        self::ensure();
        $maxSort = (int)(Database::fetch('SELECT COALESCE(MAX(sort), 0) AS s FROM post_languages')['s'] ?? 0);
        return Database::insert(
            'INSERT INTO post_languages (name, code, is_source, sort, created_at) VALUES (?, ?, 0, ?, NOW())',
            [$name, $code, $maxSort + 10]
        );
    }

    public static function deleteLanguage(int $id): void
    {
        self::ensure();
        Database::execute('DELETE FROM post_translations WHERE language_id = ?', [$id]);
        Database::execute('DELETE FROM post_languages WHERE id = ? AND is_source = 0', [$id]);
    }

    /** 某篇文章的全部译文，键为 language_id */
    public static function forPost(int $postId): array
    {
        self::ensure();
        $rows = Database::fetchAll('SELECT * FROM post_translations WHERE post_id = ?', [$postId]);
        $map = [];
        foreach ($rows as $row) {
            $map[(int)$row['language_id']] = $row;
        }
        return $map;
    }

    public static function save(int $postId, int $languageId, array $data, int $translatorId): void
    {
        self::ensure();
        $existing = Database::fetch(
            'SELECT id FROM post_translations WHERE post_id = ? AND language_id = ? LIMIT 1',
            [$postId, $languageId]
        );
        $title = (string)($data['title'] ?? '');
        $excerpt = (string)($data['excerpt'] ?? '');
        $content = (string)($data['content'] ?? '');
        if ($existing === null) {
            Database::insert(
                'INSERT INTO post_translations (post_id, language_id, title, excerpt, content, content_type, translator_id, updated_at, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())',
                [$postId, $languageId, $title, $excerpt, $content, 'markdown', $translatorId]
            );
            return;
        }
        Database::execute(
            'UPDATE post_translations SET title = ?, excerpt = ?, content = ?, content_type = ?, translator_id = ?, updated_at = NOW() WHERE id = ?',
            [$title, $excerpt, $content, 'markdown', $translatorId, (int)$existing['id']]
        );
    }

    public static function delete(int $postId, int $languageId): void
    {
        self::ensure();
        Database::execute('DELETE FROM post_translations WHERE post_id = ? AND language_id = ?', [$postId, $languageId]);
    }

    /** 前台可用译文（有内容才算），按语言排序 */
    public static function available(int $postId): array
    {
        try {
            self::ensure();
            return Database::fetchAll(
                'SELECT t.*, l.name AS language_name, l.code AS language_code
                 FROM post_translations t
                 JOIN post_languages l ON l.id = t.language_id
                 WHERE t.post_id = ? AND l.is_source = 0 AND (t.content IS NOT NULL AND t.content <> \'\')
                 ORDER BY l.sort ASC, l.id ASC',
                [$postId]
            );
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** 每篇文章已翻译的语言数量 */
    public static function countMap(): array
    {
        self::ensure();
        $rows = Database::fetchAll(
            'SELECT post_id, COUNT(*) AS c FROM post_translations
             WHERE content IS NOT NULL AND content <> \'\' GROUP BY post_id'
        );
        $map = [];
        foreach ($rows as $row) {
            $map[(int)$row['post_id']] = (int)$row['c'];
        }
        return $map;
    }

    /** 某语言已翻译的文章 id 集合 */
    public static function postIdsByLanguage(int $languageId): array
    {
        self::ensure();
        $rows = Database::fetchAll(
            'SELECT post_id FROM post_translations WHERE language_id = ? AND content IS NOT NULL AND content <> \'\'',
            [$languageId]
        );
        return array_map(static fn($row) => (int)$row['post_id'], $rows);
    }
}
