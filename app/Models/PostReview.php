<?php
/**
 * 文章审核：按用户等级配置的层层审核流
 *
 * posts 表使用懒补列：
 *   review_status   pending / approved / rejected，NULL 表示从未进入审核
 *   review_note     不通过原因
 *   review_step     当前审核环节（review_reviewers 数组下标）
 *   review_reviewers 审核人 ID 列表（JSON，按顺序依次审核）
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class PostReview
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    /** 可配置审核的用户等级 */
    public const ROLES = [
        'subscriber' => '订阅者',
        'author' => '作者',
        'editor' => '编辑',
    ];

    /** 懒建表 / 补列 */
    public static function ensureSchema(): void
    {
        static $ready = null;
        if ($ready !== null) {
            return;
        }
        $ready = false;
        try {
            $columns = [
                'review_status'    => "VARCHAR(20) NULL",
                'review_note'      => "TEXT NULL",
                'review_step'      => "INT NOT NULL DEFAULT 0",
                'review_reviewers' => "TEXT NULL",
            ];
            foreach ($columns as $name => $def) {
                // SHOW COLUMNS 不支持预处理占位符，改用 information_schema 判断
                $exists = Database::fetch(
                    'SELECT 1 AS ok FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1',
                    ['posts', $name]
                );
                if (!$exists) {
                    Database::execute('ALTER TABLE `posts` ADD COLUMN `' . $name . '` ' . $def);
                }
            }
            Database::execute('CREATE TABLE IF NOT EXISTS `post_reviews` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `post_id` INT UNSIGNED NOT NULL,
                `user_id` INT UNSIGNED NOT NULL DEFAULT 0,
                `action` VARCHAR(20) NOT NULL DEFAULT \'comment\',
                `note` TEXT NULL,
                `created_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_post_id` (`post_id`, `id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            Database::execute('CREATE TABLE IF NOT EXISTS `post_annotations` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `post_id` INT UNSIGNED NOT NULL,
                `user_id` INT UNSIGNED NOT NULL DEFAULT 0,
                `quote` VARCHAR(500) NOT NULL DEFAULT \'\',
                `note` TEXT NULL,
                `created_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_post_id` (`post_id`, `id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $ready = true;
        } catch (\Throwable $e) {
            $ready = false;
        }
    }

    /** 读取审核配置：目标角色 + 审核角色链 */
    public static function config(): array
    {
        $targets = json_decode((string)setting('post_review_targets', ''), true);
        $chain = json_decode((string)setting('post_review_chain', ''), true);
        return [
            'enabled' => setting('post_review_enabled', '0') === '1',
            'targets' => is_array($targets) ? array_values(array_map('strval', $targets)) : [],
            'chain'   => is_array($chain) ? array_values(array_filter($chain, 'is_array')) : [],
        ];
    }

    /** 该角色投稿是否需要审核 */
    public static function roleEnabled(string $role): bool
    {
        $conf = self::config();
        if (!$conf['enabled'] || $role === '') {
            return false;
        }
        return in_array($role, $conf['targets'], true);
    }

    /**
     * 某角色的审核人链（按审核角色顺序）
     * 每个环节优先使用配置的具体审核人，未配置时取该角色第一位用户；全空则默认管理员审核
     */
    public static function chainFor(string $role): array
    {
        if (!self::roleEnabled($role)) {
            return [];
        }
        $conf = self::config();
        $ids = [];
        foreach ($conf['chain'] as $step) {
            $uid = (int)($step['user'] ?? 0);
            if ($uid > 0) {
                $ids[] = $uid;
                continue;
            }
            $roleSlug = (string)($step['role'] ?? '');
            if ($roleSlug === '') {
                continue;
            }
            $row = Database::fetch('SELECT id FROM users WHERE role = ? ORDER BY id ASC LIMIT 1', [$roleSlug]);
            if ($row) {
                $ids[] = (int)$row['id'];
            }
        }
        if (!$ids) {
            $ids = array_map(
                static fn($row) => (int)$row['id'],
                Database::fetchAll("SELECT id FROM users WHERE role = 'admin' ORDER BY id ASC")
            );
        }
        return array_values(array_unique($ids));
    }

    /** 该用户发布文章是否需要审核（管理员不受限制） */
    public static function needsReview(array $user): bool
    {
        $role = (string)($user['role'] ?? '');
        if ($role === 'admin' || $role === '') {
            return false;
        }
        return self::roleEnabled($role);
    }

    /** 是否为审核人（命中任一目标角色的审核链） */
    public static function isReviewer(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        $conf = self::config();
        if (!$conf['enabled']) {
            return false;
        }
        foreach ($conf['targets'] as $target) {
            if (in_array($userId, self::chainFor((string)$target), true)) {
                return true;
            }
        }
        return false;
    }

    /** 判断审核人能否处理某篇文章 */
    public static function canHandle(array $post, int $userId, bool $isAdmin): bool
    {
        if ($isAdmin) {
            return true;
        }
        $chain = self::chain($post);
        return in_array($userId, $chain, true);
    }

    public static function chain(array $post): array
    {
        $chain = json_decode((string)($post['review_reviewers'] ?? ''), true);
        if (!is_array($chain)) {
            return [];
        }
        return array_values(array_filter(array_map('intval', $chain)));
    }

    /** 是否是当前环节的审核人（管理员可随时处理） */
    public static function canActNow(array $post, int $userId, bool $isAdmin): bool
    {
        if ($isAdmin) {
            return true;
        }
        if (!self::canHandle($post, $userId, false)) {
            return false;
        }
        $chain = self::chain($post);
        $step = (int)($post['review_step'] ?? 0);
        return $chain !== [] && (int)($chain[$step] ?? 0) === $userId;
    }

    /** 提交审核（无审核人链时直接通过） */
    public static function submit(int $postId, array $user): array
    {
        self::ensureSchema();
        $role = (string)($user['role'] ?? '');
        $chain = self::chainFor($role);
        $post = Post::find($postId);
        if ($post === null) {
            return ['ok' => false, 'error' => '文章不存在'];
        }
        if (!$chain) {
            Post::update($postId, [
                'review_status'    => self::STATUS_APPROVED,
                'review_note'      => null,
                'review_step'      => 0,
                'review_reviewers' => null,
                'status'           => 'published',
                'published_at'     => !empty($post['published_at']) ? $post['published_at'] : date('Y-m-d H:i:s'),
            ]);
            self::log($postId, (int)($user['id'] ?? 0), 'submit', '未配置审核人，系统自动通过并发布');
            return ['ok' => true, 'published' => true];
        }
        Post::update($postId, [
            'review_status'    => self::STATUS_PENDING,
            'review_note'      => null,
            'review_step'      => 0,
            'review_reviewers' => json_encode($chain),
        ]);
        self::log($postId, (int)($user['id'] ?? 0), 'submit', '提交审核，审核流程：' . implode(' → ', self::names($chain)));
        return ['ok' => true, 'published' => false, 'chain' => $chain];
    }

    /** 通过当前环节；返回下一个审核人提示 */
    public static function approve(int $postId, int $userId, string $note = '', bool $override = false): array
    {
        self::ensureSchema();
        $post = Post::find($postId);
        if ($post === null) {
            return ['ok' => false, 'error' => '文章不存在'];
        }
        if (($post['review_status'] ?? '') !== self::STATUS_PENDING) {
            return ['ok' => false, 'error' => '该文章当前不在待审核状态'];
        }
        if (!self::canHandle($post, $userId, $override)) {
            return ['ok' => false, 'error' => '你不是这篇文章的审核人'];
        }
        if (!self::canActNow($post, $userId, $override)) {
            return ['ok' => false, 'error' => '当前审核环节还未轮到你'];
        }
        $chain = self::chain($post);
        $step = (int)($post['review_step'] ?? 0);
        $next = $step + 1;
        if ($chain && $next < count($chain)) {
            Post::update($postId, ['review_step' => $next]);
            self::log($postId, $userId, 'approve', ($note !== '' ? $note . '（' : '') . '本环节通过，流转至 ' . self::nameOf($chain[$next]) . ($note !== '' ? '）' : ''));
            return ['ok' => true, 'stage' => 'next', 'next' => self::nameOf($chain[$next])];
        }
        $data = [
            'review_status' => self::STATUS_APPROVED,
            'review_note'   => null,
            'review_step'   => count($chain),
            'status'        => 'published',
            'published_at'  => !empty($post['published_at']) ? $post['published_at'] : date('Y-m-d H:i:s'),
        ];
        // 已发布文章的「待发布更新」在通过后合并上线
        if (!empty($post['draft_content'])) {
            $data['title'] = ($post['draft_title'] ?? '') !== '' ? $post['draft_title'] : $post['title'];
            $data['content'] = $post['draft_content'];
            $data['content_type'] = ($post['draft_content_type'] ?? '') !== '' ? $post['draft_content_type'] : ($post['content_type'] ?? 'html');
            $data['excerpt'] = (string)($post['draft_excerpt'] ?? '');
            $data['draft_title'] = null;
            $data['draft_content'] = null;
            $data['draft_excerpt'] = null;
            $data['draft_content_type'] = null;
        }
        Post::update($postId, $data);
        self::log($postId, $userId, 'approve', $note !== '' ? $note : '审核通过，文章已发布');
        return ['ok' => true, 'stage' => 'done'];
    }

    /** 驳回（必须填写原因） */
    public static function reject(int $postId, int $userId, string $note, bool $override = false): array
    {
        self::ensureSchema();
        $note = trim($note);
        if ($note === '') {
            return ['ok' => false, 'error' => '请填写不通过的原因，方便作者修改'];
        }
        $post = Post::find($postId);
        if ($post === null) {
            return ['ok' => false, 'error' => '文章不存在'];
        }
        if (($post['review_status'] ?? '') !== self::STATUS_PENDING) {
            return ['ok' => false, 'error' => '该文章当前不在待审核状态'];
        }
        if (!self::canHandle($post, $userId, $override)) {
            return ['ok' => false, 'error' => '你不是这篇文章的审核人'];
        }
        if (!self::canActNow($post, $userId, $override)) {
            return ['ok' => false, 'error' => '当前审核环节还未轮到你'];
        }
        Post::update($postId, [
            'review_status' => self::STATUS_REJECTED,
            'review_note'   => $note,
        ]);
        self::log($postId, $userId, 'reject', $note);
        return ['ok' => true];
    }

    /** 审核记录（时间线） */
    public static function timeline(int $postId): array
    {
        self::ensureSchema();
        return Database::fetchAll(
            'SELECT r.*, u.nickname AS user_name, u.avatar AS user_avatar, u.role AS user_role
             FROM post_reviews r LEFT JOIN users u ON r.user_id = u.id
             WHERE r.post_id = ? ORDER BY r.id ASC',
            [$postId]
        );
    }

    /** 批注列表 */
    public static function annotations(int $postId): array
    {
        self::ensureSchema();
        return Database::fetchAll(
            'SELECT a.*, u.nickname AS user_name, u.avatar AS user_avatar
             FROM post_annotations a LEFT JOIN users u ON a.user_id = u.id
             WHERE a.post_id = ? ORDER BY a.id ASC',
            [$postId]
        );
    }

    public static function addAnnotation(int $postId, int $userId, string $quote, string $note): int
    {
        self::ensureSchema();
        $quote = mb_substr(trim($quote), 0, 500);
        $note = trim($note);
        $id = Database::insert(
            'INSERT INTO post_annotations (post_id, user_id, quote, note, created_at) VALUES (?, ?, ?, ?, NOW())',
            [$postId, $userId, $quote, $note]
        );
        self::log($postId, $userId, 'annotate', ($quote !== '' ? '「' . $quote . '」' : '') . $note);
        return $id;
    }

    public static function deleteAnnotation(int $id, int $postId): void
    {
        self::ensureSchema();
        Database::execute('DELETE FROM post_annotations WHERE id = ? AND post_id = ?', [$id, $postId]);
    }

    /** 按状态分页取文章；$reviewerId 非空时只取该审核人链内的文章 */
    public static function paginate(string $status, ?int $reviewerId = null, int $page = 1, int $perPage = 20): array
    {
        self::ensureSchema();
        $rows = Database::fetchAll(
            'SELECT p.*, u.nickname AS author_name, u.avatar AS author_avatar, c.name AS category_name
             FROM posts p
             LEFT JOIN users u ON p.author_id = u.id
             LEFT JOIN categories c ON p.category_id = c.id
             WHERE p.review_status = ?
             ORDER BY p.updated_at DESC, p.id DESC',
            [$status]
        );
        if ($reviewerId !== null) {
            $rows = array_values(array_filter($rows, static function ($row) use ($reviewerId, $status) {
                $chain = self::chain($row);
                if (!$chain) {
                    return false;
                }
                if ($status === self::STATUS_PENDING) {
                    // 待审核：只显示轮到自己的环节
                    $step = (int)($row['review_step'] ?? 0);
                    return (int)($chain[$step] ?? 0) === $reviewerId;
                }
                return in_array($reviewerId, $chain, true);
            }));
        }
        $total = count($rows);
        $offset = max(0, ($page - 1) * $perPage);
        return ['total' => $total, 'items' => array_slice($rows, $offset, $perPage)];
    }

    public static function countByStatus(string $status, ?int $reviewerId = null): int
    {
        return self::paginate($status, $reviewerId, 1, 999999)['total'];
    }

    /** 当前用户可见的待审核数量 */
    public static function pendingCountFor(int $userId, bool $isAdmin): int
    {
        return self::countByStatus(self::STATUS_PENDING, $isAdmin ? null : $userId);
    }

    /** 用户名列表 */
    public static function names(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (!$ids) {
            return [];
        }
        $place = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::fetchAll('SELECT id, nickname FROM users WHERE id IN (' . $place . ')', $ids);
        $map = [];
        foreach ($rows as $row) {
            $map[(int)$row['id']] = (string)$row['nickname'];
        }
        $out = [];
        foreach ($ids as $id) {
            $out[] = $map[$id] ?? ('用户#' . $id);
        }
        return $out;
    }

    public static function nameOf(int $userId): string
    {
        $names = self::names([$userId]);
        return $names[0] ?? ('用户#' . $userId);
    }

    /** 状态中文名 */
    public static function label(string $status): string
    {
        return match ($status) {
            self::STATUS_PENDING  => '待审核',
            self::STATUS_APPROVED => '已审核',
            self::STATUS_REJECTED => '不通过',
            default               => '未提交',
        };
    }

    public static function log(int $postId, int $userId, string $action, string $note): void
    {
        self::ensureSchema();
        Database::insert(
            'INSERT INTO post_reviews (post_id, user_id, action, note, created_at) VALUES (?, ?, ?, ?, NOW())',
            [$postId, $userId, $action, $note]
        );
    }

    /** 动作中文名 */
    public static function actionLabel(string $action): string
    {
        return match ($action) {
            'submit'   => '发起审核',
            'approve'  => '审核通过',
            'reject'   => '审核不通过',
            'annotate' => '添加批注',
            default    => '审核记录',
        };
    }
}
