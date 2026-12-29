<?php
/**
 * 双重认证：验证器动态码（TOTP）、恢复码、通行密钥存储与敏感操作验证
 */

declare(strict_types=1);

namespace App\Core;

class TwoFactor
{
    private static bool $ready = false;

    private const B32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** 敏感操作验证通过后的有效期（秒） */
    private const VERIFIED_TTL = 900;

    private static function ensure(): void
    {
        if (self::$ready) {
            return;
        }
        self::$ready = true;
        Database::execute('CREATE TABLE IF NOT EXISTS `user_twofactor` (
            `user_id` INT UNSIGNED NOT NULL,
            `secret` VARCHAR(64) NOT NULL DEFAULT \'\',
            `enabled` TINYINT(1) NOT NULL DEFAULT 0,
            `sensitive_verify` TINYINT(1) NOT NULL DEFAULT 1,
            `recovery_codes` TEXT NULL,
            `enabled_at` DATETIME NULL,
            PRIMARY KEY (`user_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        Database::execute('CREATE TABLE IF NOT EXISTS `user_passkeys` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `user_id` INT UNSIGNED NOT NULL,
            `credential_id` VARCHAR(255) NOT NULL,
            `public_key` TEXT NOT NULL,
            `sign_count` INT UNSIGNED NOT NULL DEFAULT 0,
            `label` VARCHAR(120) NOT NULL DEFAULT \'\',
            `created_at` DATETIME NOT NULL,
            `last_used_at` DATETIME NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_credential` (`credential_id`),
            KEY `idx_user` (`user_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    // ===== 基础设置 =====

    public static function settings(int $userId): array
    {
        $default = [
            'enabled'    => false,
            'sensitive'  => true,
            'recovery'   => 0,
            'enabled_at' => null,
            'secret'     => '',
        ];
        if ($userId <= 0) {
            return $default;
        }
        try {
            self::ensure();
            $row = Database::fetch('SELECT * FROM user_twofactor WHERE user_id = ? LIMIT 1', [$userId]);
        } catch (\Throwable $e) {
            return $default;
        }
        $enabled = $row !== null && (int)($row['enabled'] ?? 0) === 1;
        return [
            'enabled'    => $enabled,
            'sensitive'  => $row === null ? true : (int)($row['sensitive_verify'] ?? 1) === 1,
            'recovery'   => count(self::recoveryList($userId)),
            'enabled_at' => $row['enabled_at'] ?? null,
            'secret'     => $enabled ? (string)($row['secret'] ?? '') : '',
        ];
    }

    public static function isEnabled(int $userId): bool
    {
        return self::settings($userId)['enabled'];
    }

    private static function save(int $userId, array $data): void
    {
        self::ensure();
        $row = Database::fetch('SELECT user_id FROM user_twofactor WHERE user_id = ? LIMIT 1', [$userId]);
        if ($row === null) {
            Database::insert(
                'INSERT INTO user_twofactor (user_id, secret, enabled, sensitive_verify, recovery_codes, enabled_at) VALUES (?, ?, ?, ?, ?, ?)',
                [
                    $userId,
                    (string)($data['secret'] ?? ''),
                    !empty($data['enabled']) ? 1 : 0,
                    array_key_exists('sensitive', $data) ? (!empty($data['sensitive']) ? 1 : 0) : 1,
                    $data['recovery_codes'] ?? null,
                    $data['enabled_at'] ?? null,
                ]
            );
            return;
        }
        $sets = ['secret = ?', 'enabled = ?'];
        $params = [(string)($data['secret'] ?? ''), !empty($data['enabled']) ? 1 : 0];
        if (array_key_exists('sensitive', $data)) {
            $sets[] = 'sensitive_verify = ?';
            $params[] = !empty($data['sensitive']) ? 1 : 0;
        }
        if (array_key_exists('recovery_codes', $data)) {
            $sets[] = 'recovery_codes = ?';
            $params[] = $data['recovery_codes'];
        }
        if (array_key_exists('enabled_at', $data)) {
            $sets[] = 'enabled_at = ?';
            $params[] = $data['enabled_at'];
        }
        $params[] = $userId;
        Database::execute('UPDATE user_twofactor SET ' . implode(', ', $sets) . ' WHERE user_id = ?', $params);
    }

    public static function setSensitiveVerify(int $userId, bool $on): void
    {
        self::save($userId, ['secret' => (string)self::rawSecret($userId), 'enabled' => self::isEnabled($userId), 'sensitive' => $on]);
    }

    private static function rawSecret(int $userId): string
    {
        $row = Database::fetch('SELECT secret FROM user_twofactor WHERE user_id = ? LIMIT 1', [$userId]);
        return (string)($row['secret'] ?? '');
    }

    // ===== 绑定 / 解绑验证器 =====

    /** 生成待确认的密钥并暂存在会话中，返回 otpauth 链接 */
    public static function beginSetup(int $userId, string $account, string $issuer): array
    {
        $secret = self::randomSecret();
        $_SESSION['wp_2fa_setup'] = ['user_id' => $userId, 'secret' => $secret, 'ts' => time()];
        return [
            'secret' => $secret,
            'uri'    => self::otpauthUri($secret, $account, $issuer),
        ];
    }

    /** 校验待确认密钥的动态码，成功后开户并返回恢复码 */
    public static function confirmSetup(int $userId, string $code): array
    {
        $pending = $_SESSION['wp_2fa_setup'] ?? null;
        if (!is_array($pending) || (int)($pending['user_id'] ?? 0) !== $userId) {
            return ['ok' => false, 'error' => '绑定会话已过期，请重新开始绑定。'];
        }
        if (time() - (int)($pending['ts'] ?? 0) > 1800) {
            unset($_SESSION['wp_2fa_setup']);
            return ['ok' => false, 'error' => '绑定会话已过期，请重新开始绑定。'];
        }
        $secret = (string)($pending['secret'] ?? '');
        if ($secret === '' || !self::verifyTotp($secret, $code)) {
            return ['ok' => false, 'error' => '动态码不正确，请确认验证器时间是否准确后重试。'];
        }
        $codes = self::generateRecoveryCodes();
        self::save($userId, [
            'secret'         => $secret,
            'enabled'        => true,
            'sensitive'      => true,
            'recovery_codes' => json_encode(self::hashCodes($codes), JSON_UNESCAPED_UNICODE),
            'enabled_at'     => date('Y-m-d H:i:s'),
        ]);
        unset($_SESSION['wp_2fa_setup']);
        self::resetVerifyWindow();
        return ['ok' => true, 'codes' => $codes];
    }

    public static function disable(int $userId): void
    {
        self::save($userId, ['secret' => '', 'enabled' => false, 'recovery_codes' => null, 'enabled_at' => null]);
        unset($_SESSION['wp_2fa_setup']);
    }

    /** 重新生成恢复码 */
    public static function regenerateRecoveryCodes(int $userId): array
    {
        $codes = self::generateRecoveryCodes();
        self::save($userId, [
            'secret'         => self::rawSecret($userId),
            'enabled'        => self::isEnabled($userId),
            'recovery_codes' => json_encode(self::hashCodes($codes), JSON_UNESCAPED_UNICODE),
        ]);
        return $codes;
    }

    // ===== 校验 =====

    /** 校验动态码或恢复码（自动识别 6 位数字 / 恢复码格式） */
    public static function verifyCode(int $userId, string $code): bool
    {
        $code = trim(preg_replace('/\s+/', '', $code) ?? '');
        if ($code === '' || $userId <= 0) {
            return false;
        }
        $settings = self::settings($userId);
        if (!$settings['enabled'] || $settings['secret'] === '') {
            return false;
        }
        if (preg_match('/^\d{6}$/', $code)) {
            return self::verifyTotp($settings['secret'], $code);
        }
        return self::consumeRecoveryCode($userId, $code);
    }

    public static function verifyTotp(string $secret, string $code): bool
    {
        $code = preg_replace('/\D/', '', $code) ?? '';
        if (strlen($code) !== 6 || $secret === '') {
            return false;
        }
        foreach ([-1, 0, 1] as $offset) {
            if (hash_equals(self::code($secret, $offset), $code)) {
                return true;
            }
        }
        return false;
    }

    /** 生成 RFC 6238 动态码（30 秒一步，HMAC-SHA1） */
    public static function code(string $secret, int $offset = 0): string
    {
        $key = self::base32Decode($secret);
        if ($key === '') {
            return '';
        }
        $counter = intdiv(time(), 30) + $offset;
        $bin = pack('N2', 0, $counter);
        $hash = hash_hmac('sha1', $bin, $key, true);
        $o = ord($hash[19]) & 0x0f;
        $value = ((ord($hash[$o]) & 0x7f) << 24)
            | (ord($hash[$o + 1]) << 16)
            | (ord($hash[$o + 2]) << 8)
            | ord($hash[$o + 3]);
        return str_pad((string)($value % 1000000), 6, '0', STR_PAD_LEFT);
    }

    public static function otpauthUri(string $secret, string $account, string $issuer): string
    {
        $label = rawurlencode($issuer) . ':' . rawurlencode($account);
        return 'otpauth://totp/' . $label . '?secret=' . $secret
            . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=30';
    }

    // ===== 恢复码 =====

    public static function generateRecoveryCodes(int $count = 8): array
    {
        $codes = [];
        for ($i = 0; $i < $count; $i++) {
            $raw = self::base32Encode(random_bytes(5));
            $codes[] = substr($raw, 0, 4) . '-' . substr($raw, 4, 4);
        }
        return $codes;
    }

    private static function hashCodes(array $codes): array
    {
        return array_map(static fn(string $c): string => password_hash(self::normalizeCode($c), PASSWORD_DEFAULT), $codes);
    }

    private static function normalizeCode(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
    }

    public static function recoveryList(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }
        try {
            $row = Database::fetch('SELECT recovery_codes FROM user_twofactor WHERE user_id = ? LIMIT 1', [$userId]);
        } catch (\Throwable $e) {
            return [];
        }
        $list = json_decode((string)($row['recovery_codes'] ?? ''), true);
        return is_array($list) ? $list : [];
    }

    private static function consumeRecoveryCode(int $userId, string $code): bool
    {
        $list = self::recoveryList($userId);
        if ($list === []) {
            return false;
        }
        $normalized = self::normalizeCode($code);
        $left = [];
        $matched = false;
        foreach ($list as $hash) {
            if (!$matched && password_verify($normalized, (string)$hash)) {
                $matched = true;
                continue;
            }
            $left[] = $hash;
        }
        if (!$matched) {
            return false;
        }
        self::save($userId, [
            'secret'         => self::rawSecret($userId),
            'enabled'        => self::isEnabled($userId),
            'recovery_codes' => json_encode($left, JSON_UNESCAPED_UNICODE),
        ]);
        return true;
    }

    // ===== 敏感操作验证窗口 =====

    public static function markVerified(): void
    {
        $_SESSION['wp_otp_ok'] = time() + self::VERIFIED_TTL;
        unset($_SESSION['wp_otp_flag']);
    }

    /** 清空已验证窗口，使下一次敏感操作必须重新输入动态码 */
    public static function resetVerifyWindow(): void
    {
        unset($_SESSION['wp_otp_ok'], $_SESSION['wp_otp_flag']);
    }

    public static function verifiedRecently(): bool
    {
        return (int)($_SESSION['wp_otp_ok'] ?? 0) > time();
    }

    public static function needsSensitiveVerify(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        // 每个会话 30 秒内复用判断结果，避免每次页面加载都查表
        $cache = $_SESSION['wp_otp_flag'] ?? null;
        if (
            is_array($cache)
            && (int)($cache['uid'] ?? 0) === $userId
            && time() - (int)($cache['t'] ?? 0) < 30
        ) {
            return (bool)($cache['v'] ?? false);
        }
        $settings = self::settings($userId);
        $need = $settings['enabled'] && $settings['sensitive'] && !self::verifiedRecently();
        $_SESSION['wp_otp_flag'] = ['uid' => $userId, 't' => time(), 'v' => $need];
        return $need;
    }

    public static function requireSensitive(int $userId, string $fallbackUrl): void
    {
        if (!self::needsSensitiveVerify($userId)) {
            return;
        }
        $code = (string)($_POST['_otp'] ?? $_SERVER['HTTP_X_WP_OTP'] ?? '');
        if (self::verifyCode($userId, $code)) {
            self::markVerified();
            return;
        }
        flash('error', '该操作需要二次验证：请输入验证器动态码或恢复码后重试。');
        redirect($fallbackUrl);
    }

    // ===== Base32 =====

    public static function randomSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    public static function base32Encode(string $raw): string
    {
        if ($raw === '') {
            return '';
        }
        $out = '';
        $bits = 0;
        $value = 0;
        $len = strlen($raw);
        for ($i = 0; $i < $len; $i++) {
            $value = ($value << 8) | ord($raw[$i]);
            $bits += 8;
            while ($bits >= 5) {
                $out .= self::B32_ALPHABET[($value >> ($bits - 5)) & 31];
                $bits -= 5;
            }
        }
        if ($bits > 0) {
            $out .= self::B32_ALPHABET[($value << (5 - $bits)) & 31];
        }
        return $out;
    }

    public static function base32Decode(string $b32): string
    {
        $b32 = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $b32) ?? '');
        $out = '';
        $bits = 0;
        $value = 0;
        $len = strlen($b32);
        for ($i = 0; $i < $len; $i++) {
            $pos = strpos(self::B32_ALPHABET, $b32[$i]);
            if ($pos === false) {
                return '';
            }
            $value = ($value << 5) | $pos;
            $bits += 5;
            if ($bits >= 8) {
                $out .= chr(($value >> ($bits - 8)) & 0xFF);
                $bits -= 8;
            }
        }
        return $out;
    }
}
