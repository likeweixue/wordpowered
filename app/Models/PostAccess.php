<?php
/**
 * 文章阅读权限：整篇权限 + 正文区域权限（暗号 / 付费 / 时间段 / 登录 / 专属）
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;

class PostAccess
{
    public const TYPES = [
        'public'   => '公开',
        'login'    => '登录可见',
        'password' => '暗号',
        'paid'     => '付费阅读',
        'time'     => '时间段',
        'role'     => '专属',
    ];

    /** 懒建字段与付费记录表 */
    public static function ensureSchema(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        try {
            $columns = Database::fetchAll(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'posts'"
            );
            $names = array_map(static fn (array $row): string => (string)$row['COLUMN_NAME'], $columns);
            $adds = [
                'access_type'       => "VARCHAR(20) NOT NULL DEFAULT 'public'",
                'access_password'   => "VARCHAR(120) NOT NULL DEFAULT ''",
                'access_price'      => 'DECIMAL(10,2) NOT NULL DEFAULT 0.00',
                'access_time_start' => "VARCHAR(5) NOT NULL DEFAULT ''",
                'access_time_end'   => "VARCHAR(5) NOT NULL DEFAULT ''",
                'access_roles'      => "VARCHAR(255) NOT NULL DEFAULT ''",
                'access_users'      => "VARCHAR(255) NOT NULL DEFAULT ''",
            ];
            foreach ($adds as $column => $definition) {
                if (!in_array($column, $names, true)) {
                    Database::execute('ALTER TABLE `posts` ADD COLUMN `' . $column . '` ' . $definition);
                }
            }
            Database::execute("CREATE TABLE IF NOT EXISTS `post_access_purchases` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `post_id` INT UNSIGNED NOT NULL,
                `gate_key` VARCHAR(40) NOT NULL DEFAULT 'post',
                `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `created_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_user_post_gate` (`user_id`, `post_id`, `gate_key`),
                KEY `idx_post` (`post_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } catch (\Throwable $e) {
            // 表结构不可用时按公开内容处理
        }
    }

    public static function typeLabel(string $type): string
    {
        return self::TYPES[$type] ?? $type;
    }

    /** 文章权限配置（兼容旧数据） */
    public static function config(array $post): array
    {
        $type = (string)($post['access_type'] ?? 'public');
        if (!isset(self::TYPES[$type])) {
            $type = 'public';
        }
        return [
            'type'       => $type,
            'password'   => (string)($post['access_password'] ?? ''),
            'price'      => round((float)($post['access_price'] ?? 0), 2),
            'time_start' => (string)($post['access_time_start'] ?? ''),
            'time_end'   => (string)($post['access_time_end'] ?? ''),
            'roles'      => self::splitList((string)($post['access_roles'] ?? '')),
            'users'      => self::splitList((string)($post['access_users'] ?? '')),
        ];
    }

    /** 逗号 / 空格分隔的名单 */
    public static function splitList(string $value): array
    {
        $items = preg_split('/[\s,，]+/u', trim($value)) ?: [];
        return array_values(array_filter(array_map('trim', $items), static fn ($v) => $v !== ''));
    }

    /** 当前用户（未登录返回 null） */
    private static function user(): ?array
    {
        return Auth::check() ? Auth::user() : null;
    }

    /** 管理员或作者本人不受限制 */
    private static function isOwnerOrAdmin(array $post, ?array $user): bool
    {
        if ($user === null) {
            return false;
        }
        if (Auth::isAdmin()) {
            return true;
        }
        return isset($post['author_id']) && (int)$user['id'] === (int)$post['author_id'];
    }

    /** 时间段是否命中（支持跨零点，如 22:00 ~ 06:00；留空表示不限） */
    public static function inTimeWindow(string $start, string $end): bool
    {
        $start = trim($start);
        $end = trim($end);
        if ($start === '' && $end === '') {
            return true;
        }
        $now = (int)date('H') * 60 + (int)date('i');
        $parse = static function (string $value): ?int {
            if (!preg_match('/^(\d{1,2}):(\d{2})$/', trim($value), $m)) {
                return null;
            }
            return min(23, (int)$m[1]) * 60 + min(59, (int)$m[2]);
        };
        $startMin = $parse($start);
        $endMin = $parse($end);
        if ($startMin === null && $endMin === null) {
            return true;
        }
        if ($startMin === null) {
            return $now <= $endMin;
        }
        if ($endMin === null) {
            return $now >= $startMin;
        }
        if ($startMin <= $endMin) {
            return $now >= $startMin && $now <= $endMin;
        }
        return $now >= $startMin || $now <= $endMin;
    }

    /** 角色 / 指定用户是否命中 */
    public static function inRoleList(array $roles, array $users, ?array $user): bool
    {
        if ($user === null) {
            return false;
        }
        if ($roles && in_array((string)($user['role'] ?? ''), $roles, true)) {
            return true;
        }
        if ($users) {
            foreach ($users as $item) {
                if ((string)$user['id'] === (string)$item || (string)$user['username'] === (string)$item) {
                    return true;
                }
            }
        }
        return false;
    }

    /** 会话内是否已解锁某篇 / 某个区域 */
    public static function granted(int $postId, string $key): bool
    {
        return !empty($_SESSION['wp_access_grants'][$postId][$key]);
    }

    public static function grant(int $postId, string $key): void
    {
        if (!isset($_SESSION['wp_access_grants']) || !is_array($_SESSION['wp_access_grants'])) {
            $_SESSION['wp_access_grants'] = [];
        }
        $_SESSION['wp_access_grants'][$postId][$key] = true;
    }

    /** 是否已付费购买（整篇或某个区域） */
    public static function purchased(int $postId, string $gateKey): bool
    {
        $user = self::user();
        if ($user === null) {
            return false;
        }
        self::ensureSchema();
        try {
            $row = Database::fetch(
                'SELECT id FROM post_access_purchases WHERE user_id = ? AND post_id = ? AND gate_key = ? LIMIT 1',
                [(int)$user['id'], $postId, $gateKey]
            );
            return $row !== null;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * 判断整篇权限
     * @return array{ok:bool,type:string,message:string,cfg:array}
     */
    public static function check(array $post): array
    {
        self::ensureSchema();
        $cfg = self::config($post);
        $user = self::user();
        if ($cfg['type'] === 'public' || self::isOwnerOrAdmin($post, $user)) {
            return ['ok' => true, 'type' => $cfg['type'], 'message' => '', 'cfg' => $cfg];
        }
        return self::evaluate($cfg, (int)$post['id'], 'post', $user);
    }

    /**
     * 判断某个权限配置是否可访问
     * @return array{ok:bool,type:string,message:string,cfg:array}
     */
    public static function evaluate(array $cfg, int $postId, string $gateKey, ?array $user): array
    {
        $result = ['ok' => false, 'type' => $cfg['type'], 'message' => '', 'cfg' => $cfg];
        switch ($cfg['type']) {
            case 'public':
                $result['ok'] = true;
                return $result;
            case 'login':
                if ($user === null) {
                    $result['message'] = '登录后即可阅读。';
                } else {
                    $result['ok'] = true;
                }
                return $result;
            case 'password':
                if ($cfg['password'] === '' || self::granted($postId, $gateKey)) {
                    $result['ok'] = true;
                } else {
                    $result['message'] = '请输入暗号后阅读。';
                }
                return $result;
            case 'paid':
                if ($cfg['price'] <= 0 || self::purchased($postId, $gateKey)) {
                    $result['ok'] = true;
                } elseif ($user === null) {
                    $result['message'] = '登录并支付 ' . Wallet::format($cfg['price']) . ' 后即可阅读。';
                } else {
                    $result['message'] = '付费 ' . Wallet::format($cfg['price']) . ' 后即可阅读。';
                }
                return $result;
            case 'time':
                if (self::inTimeWindow($cfg['time_start'], $cfg['time_end'])) {
                    $result['ok'] = true;
                } else {
                    $result['message'] = '该内容仅在 ' . $cfg['time_start'] . ' ~ ' . $cfg['time_end'] . ' 之间开放阅读。';
                }
                return $result;
            case 'role':
                if (self::inRoleList($cfg['roles'], $cfg['users'], $user)) {
                    $result['ok'] = true;
                } elseif ($user === null) {
                    $result['message'] = '该内容仅对指定用户开放，请先登录。';
                } else {
                    $result['message'] = '该内容仅对指定用户组或指定用户开放。';
                }
                return $result;
        }
        $result['ok'] = true;
        return $result;
    }

    /** 整篇权限被拦截时的占位内容 */
    public static function lockedHtml(array $post, array $result): string
    {
        $user = self::user();
        $cfg = $result['cfg'];
        $postId = (int)$post['id'];
        $loginUrl = url('admin/login.php?redirect=' . rawurlencode('article/' . (string)$post['slug']));
        $html = '<div class="wp-access-lock">';
        $html .= '<div class="wp-access-lock-badge">受限内容</div>';
        $html .= '<h3 class="wp-access-lock-title">' . e(self::typeLabel($cfg['type'])) . '阅读</h3>';
        $html .= '<p class="wp-access-lock-text">' . e($result['message']) . '</p>';
        $html .= self::actionHtml($cfg, $postId, 'post', $user, $loginUrl);
        $html .= '</div>';
        return $html;
    }

    /** 区域内权限被拦截时的占位内容 */
    private static function gateLockedHtml(array $cfg, int $postId, string $gateKey, array $result, string $slug): string
    {
        $user = self::user();
        $loginUrl = url('admin/login.php?redirect=' . rawurlencode('article/' . $slug));
        $html = '<div class="wp-access-lock wp-access-lock-inline">';
        $html .= '<div class="wp-access-lock-badge">受限区域</div>';
        $html .= '<p class="wp-access-lock-text">' . e($result['message']) . '</p>';
        $html .= self::actionHtml($cfg, $postId, $gateKey, $user, $loginUrl);
        $html .= '</div>';
        return $html;
    }

    /** 解锁 / 购买表单 */
    private static function actionHtml(array $cfg, int $postId, string $gateKey, ?array $user, string $loginUrl): string
    {
        if ($cfg['type'] === 'password') {
            return '<form method="post" action="" class="wp-access-form">'
                . csrf_field()
                . '<input type="hidden" name="action" value="wp_access_unlock">'
                . '<input type="hidden" name="post_id" value="' . $postId . '">'
                . '<input type="hidden" name="gate_key" value="' . e($gateKey) . '">'
                . '<input type="password" name="access_password" placeholder="请输入暗号" required>'
                . '<button type="submit" class="wp-access-btn">解锁阅读</button>'
                . '</form>';
        }
        if ($cfg['type'] === 'paid') {
            if ($user === null) {
                return '<a class="wp-access-btn" href="' . e($loginUrl) . '">登录后支付</a>';
            }
            $balance = Wallet::balance((int)$user['id']);
            $html = '<form method="post" action="" class="wp-access-form">'
                . csrf_field()
                . '<input type="hidden" name="action" value="wp_access_buy">'
                . '<input type="hidden" name="post_id" value="' . $postId . '">'
                . '<input type="hidden" name="gate_key" value="' . e($gateKey) . '">'
                . '<button type="submit" class="wp-access-btn">支付 ' . e(Wallet::format($cfg['price'])) . ' 阅读</button>'
                . '</form>';
            $html .= '<p class="wp-access-balance">当前虚拟货币余额 ' . e(Wallet::format($balance)) . '</p>';
            return $html;
        }
        if ($cfg['type'] === 'login') {
            return '<a class="wp-access-btn" href="' . e($loginUrl) . '">去登录</a>';
        }
        return '';
    }

    /**
     * 从正文中取出某个区域权限块的配置
     */
    public static function gateConfig(string $content, string $gateKey): ?array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{1,40}$/', $gateKey)) {
            return null;
        }
        $pattern = '/<div[^>]*data-gate-id\s*=\s*"' . preg_quote($gateKey, '/') . '"[^>]*>/i';
        if (!preg_match($pattern, $content, $match)) {
            return null;
        }
        $attrs = [];
        if (preg_match_all('/(data-[a-z-]+)\s*=\s*"([^"]*)"/i', $match[0], $matches, PREG_SET_ORDER)) {
            foreach ($matches as $item) {
                $attrs[strtolower($item[1])] = html_entity_decode($item[2], ENT_QUOTES, 'UTF-8');
            }
        }
        $type = (string)($attrs['data-type'] ?? 'public');
        if (!isset(self::TYPES[$type])) {
            $type = 'public';
        }
        return [
            'type'       => $type,
            'password'   => (string)($attrs['data-password'] ?? ''),
            'price'      => round((float)($attrs['data-price'] ?? 0), 2),
            'time_start' => (string)($attrs['data-time-start'] ?? ''),
            'time_end'   => (string)($attrs['data-time-end'] ?? ''),
            'roles'      => self::splitList((string)($attrs['data-roles'] ?? '')),
            'users'      => self::splitList((string)($attrs['data-users'] ?? '')),
        ];
    }

    /**
     * 处理阅读权限的提交（解锁 / 购买）
     */
    public static function handleRequest(array $post): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }
        $action = (string)($_POST['action'] ?? '');
        if (!in_array($action, ['wp_access_unlock', 'wp_access_buy'], true)) {
            return;
        }
        if (!Csrf::verify($_POST['_token'] ?? '')) {
            flash('error', '会话已过期，请重试。');
            redirect('article/' . $post['slug']);
        }
        $postId = (int)$post['id'];
        $gateKey = (string)($_POST['gate_key'] ?? 'post');
        if ($gateKey === '') {
            $gateKey = 'post';
        }
        // 区域权限使用区域自身的配置，整篇权限使用文章配置
        $cfg = self::config($post);
        if ($gateKey !== 'post') {
            $gateCfg = self::gateConfig((string)$post['content'], $gateKey);
            if ($gateCfg !== null) {
                $cfg = $gateCfg;
            }
        }
        self::ensureSchema();

        if ($action === 'wp_access_unlock') {
            $input = (string)($_POST['access_password'] ?? '');
            if ($cfg['password'] !== '' && hash_equals($cfg['password'], $input)) {
                self::grant($postId, $gateKey);
                flash('success', '暗号正确，内容已解锁。');
            } else {
                flash('error', '暗号不正确。');
            }
            redirect('article/' . $post['slug']);
        }

        $user = self::user();
        if ($user === null) {
            flash('error', '请先登录后再购买。');
            redirect('article/' . $post['slug']);
        }
        if ($cfg['type'] !== 'paid' || $cfg['price'] <= 0) {
            flash('error', '该内容无需付费。');
            redirect('article/' . $post['slug']);
        }
        if (self::purchased($postId, $gateKey)) {
            flash('success', '你已购买过该内容。');
            redirect('article/' . $post['slug']);
        }
        $change = Wallet::change(
            (int)$user['id'],
            -$cfg['price'],
            'consume',
            'post',
            $postId,
            '购买阅读权限：' . (string)$post['title']
        );
        if (empty($change['ok'])) {
            flash('error', (string)($change['error'] ?? '支付失败。'));
            redirect('article/' . $post['slug']);
        }
        try {
            Database::insert(
                'INSERT INTO post_access_purchases (user_id, post_id, gate_key, amount, created_at) VALUES (?, ?, ?, ?, NOW())',
                [(int)$user['id'], $postId, $gateKey, $cfg['price']]
            );
        } catch (\Throwable $e) {
            // 重复购买时忽略唯一键冲突
        }
        flash('success', '支付成功，内容已解锁。');
        redirect('article/' . $post['slug']);
    }

    /**
     * 处理正文中的区域权限块
     */
    public static function renderGates(string $html, array $post): string
    {
        if (stripos($html, 'data-wp-gate') === false) {
            return $html;
        }
        self::ensureSchema();
        $postId = (int)$post['id'];
        $output = '';
        $offset = 0;
        $length = strlen($html);
        while (($pos = stripos($html, '<div class="wp-gate"', $offset)) !== false) {
            $output .= substr($html, $offset, $pos - $offset);
            $tagEnd = strpos($html, '>', $pos);
            if ($tagEnd === false) {
                $output .= substr($html, $pos);
                return $output;
            }
            $openTag = substr($html, $pos, $tagEnd - $pos + 1);
            // 平衡 div 找到闭合位置
            $depth = 1;
            $cursor = $tagEnd + 1;
            $inner = '';
            $nextOffset = $length;
            while ($cursor < $length) {
                $openPos = stripos($html, '<div', $cursor);
                $closePos = stripos($html, '</div>', $cursor);
                if ($closePos === false) {
                    $inner = substr($html, $tagEnd + 1);
                    $nextOffset = $length;
                    break;
                }
                if ($openPos !== false && $openPos < $closePos) {
                    $depth++;
                    $cursor = $openPos + 4;
                    continue;
                }
                $depth--;
                if ($depth === 0) {
                    $inner = substr($html, $tagEnd + 1, $closePos - ($tagEnd + 1));
                    $nextOffset = $closePos + 6;
                    break;
                }
                $cursor = $closePos + 6;
            }
            $attrs = [];
            if (preg_match_all('/(data-[a-z-]+)\s*=\s*"([^"]*)"/i', $openTag, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    $attrs[strtolower($match[1])] = html_entity_decode($match[2], ENT_QUOTES, 'UTF-8');
                }
            }
            $gateId = trim((string)($attrs['data-gate-id'] ?? ''));
            if ($gateId === '') {
                $gateId = 'g' . substr(md5($openTag), 0, 10);
            }
            $type = (string)($attrs['data-type'] ?? 'public');
            if (!isset(self::TYPES[$type])) {
                $type = 'public';
            }
            $cfg = [
                'type'       => $type,
                'password'   => (string)($attrs['data-password'] ?? ''),
                'price'      => round((float)($attrs['data-price'] ?? 0), 2),
                'time_start' => (string)($attrs['data-time-start'] ?? ''),
                'time_end'   => (string)($attrs['data-time-end'] ?? ''),
                'roles'      => self::splitList((string)($attrs['data-roles'] ?? '')),
                'users'      => self::splitList((string)($attrs['data-users'] ?? '')),
            ];
            $user = self::user();
            if ($cfg['type'] === 'public' || self::isOwnerOrAdmin($post, $user)) {
                $output .= $inner;
            } else {
                $result = self::evaluate($cfg, $postId, $gateId, $user);
                $output .= $result['ok'] ? $inner : self::gateLockedHtml($cfg, $postId, $gateId, $result, (string)$post['slug']);
            }
            $offset = $nextOffset;
        }
        $output .= substr($html, $offset);
        return $output;
    }
}
