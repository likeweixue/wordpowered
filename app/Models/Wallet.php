<?php
/**
 * 虚拟货币（站内余额）
 * 余额存在 users.balance，流水存在 store_wallet_logs
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class Wallet
{
    public const TYPE_LABELS = [
        'recharge' => '充值',
        'consume'  => '消费',
        'refund'   => '退款',
        'adjust'   => '调整',
    ];

    /** 可选计价币种（展示用，站内金额仍以人民币结算） */
    public const CURRENCIES = [
        'CNY' => ['name' => '人民币', 'symbol' => '¥',   'decimals' => 2],
        'USD' => ['name' => '美元',   'symbol' => '$',   'decimals' => 2],
        'JPY' => ['name' => '日元',   'symbol' => 'JP¥', 'decimals' => 0],
        'HKD' => ['name' => '港元',   'symbol' => 'HK$', 'decimals' => 2],
        'TWD' => ['name' => '新台币', 'symbol' => 'NT$', 'decimals' => 0],
        'EUR' => ['name' => '欧元',   'symbol' => '€',   'decimals' => 2],
        'GBP' => ['name' => '英镑',   'symbol' => '£',   'decimals' => 2],
    ];

    /** 协议显示频率 */
    public const AGREEMENT_FREQS = [
        'always'  => '每次点击「充值」都显示',
        'daily'   => '每天显示一次',
        'session' => '每个会话显示一次',
        'once'    => '只显示一次',
        'never'   => '不显示',
    ];

    /** 协议内容格式 */
    public const AGREEMENT_FORMATS = [
        'markdown' => 'Markdown',
        'html'     => '富文本（HTML）',
        'bbcode'   => 'BBCode',
        'yitext'   => '易文本（YiText）',
    ];

    /** 懒建表：users.balance 字段 + 流水表 */
    public static function ensureSchema(): void
    {
        static $ready = null;
        if ($ready !== null) {
            return;
        }
        $ready = false;
        try {
            $hasBalance = Database::fetch(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'balance' LIMIT 1"
            );
            if (!$hasBalance) {
                Database::execute('ALTER TABLE `users` ADD COLUMN `balance` DECIMAL(10,2) NOT NULL DEFAULT 0.00');
            }
            Database::execute("CREATE TABLE IF NOT EXISTS `store_wallet_logs` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `type` VARCHAR(20) NOT NULL DEFAULT 'adjust',
                `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `balance_after` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                `ref_type` VARCHAR(20) NOT NULL DEFAULT '',
                `ref_id` INT UNSIGNED NOT NULL DEFAULT 0,
                `remark` VARCHAR(255) NOT NULL DEFAULT '',
                `created_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_user` (`user_id`),
                KEY `idx_type` (`type`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $ready = true;
        } catch (\Throwable $e) {
            $ready = false;
        }
    }

    public static function label(string $type): string
    {
        return self::TYPE_LABELS[$type] ?? $type;
    }

    /** 当前余额 */
    public static function balance(int $userId): float
    {
        self::ensureSchema();
        try {
            $row = Database::fetch('SELECT balance FROM users WHERE id = ? LIMIT 1', [$userId]);
            return round((float)($row['balance'] ?? 0), 2);
        } catch (\Throwable $e) {
            return 0.0;
        }
    }

    /**
     * 余额变动（正数增加、负数扣减），同时写入流水
     * @return array{ok:bool,balance:float,error?:string}
     */
    public static function change(
        int $userId,
        float $amount,
        string $type,
        string $refType = '',
        int $refId = 0,
        string $remark = ''
    ): array {
        self::ensureSchema();
        $amount = round($amount, 2);
        if ($userId <= 0 || $amount == 0.0) {
            return ['ok' => false, 'balance' => self::balance($userId), 'error' => '金额无效。'];
        }
        if (!isset(self::TYPE_LABELS[$type])) {
            $type = 'adjust';
        }
        $pdo = Database::getInstance();
        $before = 0.0;
        try {
            $pdo->beginTransaction();
            $row = Database::fetch('SELECT balance FROM users WHERE id = ? FOR UPDATE', [$userId]);
            if ($row === null) {
                $pdo->rollBack();
                return ['ok' => false, 'balance' => 0.0, 'error' => '用户不存在。'];
            }
            $before = round((float)$row['balance'], 2);
            $after = round($before + $amount, 2);
            if ($after < 0) {
                $pdo->rollBack();
                return ['ok' => false, 'balance' => $before, 'error' => '余额不足。'];
            }
            Database::execute('UPDATE users SET balance = ? WHERE id = ?', [$after, $userId]);
            Database::insert(
                'INSERT INTO store_wallet_logs (user_id, type, amount, balance_after, ref_type, ref_id, remark, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, NOW())',
                [$userId, $type, $amount, $after, $refType, $refId, mb_substr($remark, 0, 200)]
            );
            $pdo->commit();
            return ['ok' => true, 'balance' => $after];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['ok' => false, 'balance' => $before, 'error' => '余额操作失败，请稍后重试。'];
        }
    }

    /** 某用户的流水 */
    public static function logs(int $userId, int $limit = 100): array
    {
        self::ensureSchema();
        try {
            return Database::fetchAll(
                'SELECT * FROM store_wallet_logs WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT ' . max(1, $limit),
                [$userId]
            );
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** 后台流水列表（可按用户 / 类型 / 关键词筛选） */
    public static function paginateLogs(int $page = 1, int $perPage = 20, array $filters = []): array
    {
        self::ensureSchema();
        $where = [];
        $params = [];
        if (!empty($filters['user_id'])) {
            $where[] = 'l.user_id = ?';
            $params[] = (int)$filters['user_id'];
        }
        if (!empty($filters['type']) && isset(self::TYPE_LABELS[$filters['type']])) {
            $where[] = 'l.type = ?';
            $params[] = $filters['type'];
        }
        if (!empty($filters['search'])) {
            $where[] = '(u.nickname LIKE ? OR u.username LIKE ? OR l.remark LIKE ?)';
            $like = '%' . $filters['search'] . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        try {
            $total = (int)Database::fetch(
                'SELECT COUNT(*) AS c FROM store_wallet_logs l LEFT JOIN users u ON l.user_id = u.id ' . $whereSql,
                $params
            )['c'];
            $offset = ($page - 1) * $perPage;
            $items = Database::fetchAll(
                'SELECT l.*, u.nickname AS user_name, u.username AS user_username
                 FROM store_wallet_logs l LEFT JOIN users u ON l.user_id = u.id
                 ' . $whereSql . '
                 ORDER BY l.created_at DESC, l.id DESC
                 LIMIT ' . $perPage . ' OFFSET ' . $offset,
                $params
            );
            return ['total' => $total, 'items' => $items];
        } catch (\Throwable $e) {
            return ['total' => 0, 'items' => []];
        }
    }

    /** 全站概览 */
    public static function stats(): array
    {
        self::ensureSchema();
        try {
            $total = (float)(Database::fetch('SELECT COALESCE(SUM(balance),0) AS s FROM users')['s'] ?? 0);
            $recharged = (float)(Database::fetch(
                "SELECT COALESCE(SUM(amount),0) AS s FROM store_wallet_logs WHERE type = 'recharge'"
            )['s'] ?? 0);
            $consumed = (float)(Database::fetch(
                "SELECT COALESCE(SUM(-amount),0) AS s FROM store_wallet_logs WHERE type = 'consume'"
            )['s'] ?? 0);
            return compact('total', 'recharged', 'consumed');
        } catch (\Throwable $e) {
            return ['total' => 0.0, 'recharged' => 0.0, 'consumed' => 0.0];
        }
    }

    // ===== 配置读取（币种 / 协议 / 退款） =====

    /** 计价币种（汇率表示 1 元人民币 = X 该币种，仅影响前台展示） */
    public static function currency(): array
    {
        $code = (string)setting('store_wallet_currency', 'CNY');
        if (!isset(self::CURRENCIES[$code])) {
            $code = 'CNY';
        }
        $rate = (float)setting('store_wallet_currency_rate', '1');
        if ($rate <= 0) {
            $rate = 1.0;
        }
        return [
            'code'     => $code,
            'name'     => self::CURRENCIES[$code]['name'],
            'symbol'   => self::CURRENCIES[$code]['symbol'],
            'decimals' => self::CURRENCIES[$code]['decimals'],
            'rate'     => $rate,
        ];
    }

    /** 按币种格式化金额（入参为人民币金额） */
    public static function format(float $amount): string
    {
        $currency = self::currency();
        return $currency['symbol'] . number_format($amount * $currency['rate'], $currency['decimals']);
    }

    /** 默认的虚拟货币使用协议 */
    public static function defaultAgreement(): string
    {
        $site = (string)setting('site_name', '本站');
        return "## 虚拟货币使用协议\n\n"
            . "1. **{$site}** 的虚拟货币是本站发行的、仅在本站内部流通的**私有虚拟凭证**，不具备法定货币地位。\n"
            . "2. 虚拟货币**只能用于购买本站提供的商品与服务**，不得用于站外交易、转让、提现或兑换。\n"
            . "3. 虚拟货币**不能兑换人民币**（或任何其他法定货币），本站不提供任何形式的提现服务。\n"
            . "4. 充值成功后余额将计入你的账户，下单时选择「虚拟货币」支付即可即时自动发货。\n"
            . "5. 如需退款，请按本站退款规则提交申请，审核通过后按原支付渠道退回；已消费部分不予退还，退款可能按比例收取手续费。\n"
            . "6. 本站保留在法律允许的范围内对本协议及虚拟货币规则的最终解释权。\n\n"
            . "点击「我已知晓」即表示你已阅读并同意上述内容。";
    }

    /** 协议配置（原文、格式、显示频率、渲染后的 HTML） */
    public static function agreement(): array
    {
        $text = (string)setting('store_wallet_agreement', '');
        if (trim($text) === '') {
            $text = self::defaultAgreement();
        }
        $format = (string)setting('store_wallet_agreement_format', 'markdown');
        if (!isset(self::AGREEMENT_FORMATS[$format])) {
            $format = 'markdown';
        }
        $freq = (string)setting('store_wallet_agreement_freq', 'always');
        if (!isset(self::AGREEMENT_FREQS[$freq])) {
            $freq = 'always';
        }
        $html = '';
        if (function_exists('render_content')) {
            try {
                $html = (string)render_content($text, $format);
            } catch (\Throwable $e) {
                $html = '';
            }
        }
        if (trim($html) === '') {
            $html = nl2br(e($text));
        }
        return ['text' => $text, 'format' => $format, 'freq' => $freq, 'html' => $html];
    }

    /** 退款功能是否开启 */
    public static function refundEnabled(): bool
    {
        return setting('store_wallet_refund_enabled', '1') === '1';
    }

    /** 退款手续费配置 */
    public static function refundFee(): array
    {
        $enabled = setting('store_wallet_refund_fee_enabled', '1') === '1';
        $rate = max(0.0, min(100.0, (float)setting('store_wallet_refund_fee_rate', '0.1')));
        return ['enabled' => $enabled, 'rate' => $rate];
    }

    /** 按退款金额计算手续费与实退金额 */
    public static function refundAmounts(float $amount): array
    {
        $amount = round(max(0.0, $amount), 2);
        $fee = self::refundFee();
        $feeAmount = $fee['enabled'] ? round($amount * $fee['rate'] / 100, 2) : 0.0;
        $feeAmount = min($feeAmount, $amount);
        return ['amount' => $amount, 'fee' => $feeAmount, 'net' => round($amount - $feeAmount, 2)];
    }
}
