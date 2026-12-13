<?php
/**
 * 数据库备份：导出、定时执行、保留份数、远端存储（S3 兼容 / WebDAV）
 */

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Setting;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Throwable;

class BackupService
{
    public const DEFAULT_KEEP = 7;
    public const DEFAULT_TIMEZONE = 'Asia/Shanghai';

    /** 读取定时备份设置 */
    public static function schedule(): array
    {
        $freq = (string)setting('backup_schedule_freq', 'daily');
        if (!in_array($freq, ['daily', 'weekly', 'monthly'], true)) {
            $freq = 'daily';
        }
        $time = (string)setting('backup_schedule_time', '03:00');
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            $time = '03:00';
        }
        $timezone = (string)setting('backup_schedule_timezone', self::DEFAULT_TIMEZONE);
        try {
            new DateTimeZone($timezone);
        } catch (Throwable $e) {
            $timezone = self::DEFAULT_TIMEZONE;
        }
        $weekday = (int)setting('backup_schedule_weekday', '1');
        $weekday = max(1, min(7, $weekday));
        $monthday = (int)setting('backup_schedule_monthday', '1');
        $monthday = max(1, min(28, $monthday));
        $keep = (int)setting('backup_schedule_keep', (string)self::DEFAULT_KEEP);
        $keep = max(1, min(100, $keep));

        return [
            'enabled'   => (string)setting('backup_schedule_enabled', '0') === '1',
            'freq'      => $freq,
            'time'      => $time,
            'timezone'  => $timezone,
            'weekday'   => $weekday,
            'monthday'  => $monthday,
            'keep'      => $keep,
            'last_run'  => (int)setting('backup_last_run', '0'),
        ];
    }

    /** 读取存储设置 */
    public static function storage(): array
    {
        $type = (string)setting('backup_storage', 'local');
        if (!in_array($type, ['local', 's3', 'webdav'], true)) {
            $type = 'local';
        }
        return [
            'type'        => $type,
            's3_endpoint' => (string)setting('backup_s3_endpoint', ''),
            's3_bucket'   => (string)setting('backup_s3_bucket', ''),
            's3_region'   => (string)setting('backup_s3_region', 'us-east-1'),
            's3_key'      => (string)setting('backup_s3_key', ''),
            's3_secret'   => (string)setting('backup_s3_secret', ''),
            's3_prefix'   => (string)setting('backup_s3_prefix', ''),
            's3_path_style' => (string)setting('backup_s3_path_style', '0') === '1',
            'webdav_url'  => (string)setting('backup_webdav_url', ''),
            'webdav_user' => (string)setting('backup_webdav_user', ''),
            'webdav_pass' => (string)setting('backup_webdav_pass', ''),
            'webdav_dir'  => (string)setting('backup_webdav_dir', ''),
        ];
    }

    /** 备份目录 */
    public static function backupDir(): string
    {
        $dir = WP_ROOT . '/backups';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        return $dir;
    }

    /** 列出备份文件（按时间倒序） */
    public static function backups(): array
    {
        $list = [];
        foreach (glob(self::backupDir() . '/*.sql') ?: [] as $file) {
            $list[] = [
                'name' => basename($file),
                'size' => (int)filesize($file),
                'time' => (int)filemtime($file),
            ];
        }
        usort($list, fn($a, $b) => $b['time'] <=> $a['time']);
        return $list;
    }

    /** 创建一次数据库备份（本地） */
    public static function createDump(): array
    {
        @set_time_limit(300);
        $dir = self::backupDir();
        $name = 'backup_' . date('Ymd_His') . '.sql';
        $path = $dir . '/' . $name;
        $i = 1;
        while (is_file($path)) {
            $name = 'backup_' . date('Ymd_His') . '_' . $i . '.sql';
            $path = $dir . '/' . $name;
            $i++;
        }

        $db = Database::getInstance();
        $dbName = (string)config('db.database');

        $out = "-- Wordpowered Database Backup\n";
        $out .= "-- Generated: " . date('Y-m-d H:i:s') . "\n";
        $out .= "-- Database: {$dbName}\n\n";
        $out .= "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n";

        $tables = $db->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($tables as $table) {
            $create = $db->query("SHOW CREATE TABLE `$table`")->fetch();
            $out .= "DROP TABLE IF EXISTS `$table`;\n";
            $out .= $create['Create Table'] . ";\n\n";

            $rows = $db->query("SELECT * FROM `$table`")->fetchAll(\PDO::FETCH_ASSOC);
            if ($rows) {
                $out .= "INSERT INTO `$table` VALUES\n";
                $lines = [];
                foreach ($rows as $row) {
                    $vals = array_map(function ($v) use ($db) {
                        if ($v === null) {
                            return 'NULL';
                        }
                        return $db->quote((string)$v);
                    }, array_values($row));
                    $lines[] = '(' . implode(', ', $vals) . ')';
                }
                $out .= implode(",\n", $lines) . ";\n\n";
            }
        }
        $out .= "SET FOREIGN_KEY_CHECKS = 1;\n";

        if (file_put_contents($path, $out) === false) {
            throw new RuntimeException('备份文件写入失败，请检查 backups/ 目录权限。');
        }

        return [
            'name' => $name,
            'path' => $path,
            'size' => (int)filesize($path),
            'time' => (int)filemtime($path),
        ];
    }

    /**
     * 执行一次备份：本地导出 → 远端上传 → 按保留份数清理。
     */
    public static function run(): array
    {
        $dump = self::createDump();
        $storage = self::storage();
        $warnings = [];

        if ($storage['type'] !== 'local') {
            try {
                self::upload($dump['path'], $dump['name'], $storage);
            } catch (Throwable $e) {
                $warnings[] = '远端上传失败：' . $e->getMessage();
            }
        }

        $pruned = self::prune(self::schedule()['keep'], $storage, $warnings);
        Setting::save(['backup_last_run' => (string)time()]);

        return [
            'name'     => $dump['name'],
            'size'     => $dump['size'],
            'storage'  => $storage['type'],
            'pruned'   => $pruned,
            'warnings' => $warnings,
        ];
    }

    /**
     * 从本地 SQL 备份恢复数据库（会覆盖当前数据，调用前应先创建安全备份）。
     */
    public static function restore(string $path): void
    {
        @set_time_limit(0);
        if (!is_file($path)) {
            throw new RuntimeException('备份文件不存在。');
        }
        $sql = file_get_contents($path);
        if ($sql === false || trim($sql) === '') {
            throw new RuntimeException('备份文件为空或无法读取。');
        }

        $statements = self::splitSql($sql);
        if (!$statements) {
            throw new RuntimeException('备份文件中没有可执行的 SQL 语句。');
        }

        $db = Database::getInstance();
        try {
            foreach ($statements as $index => $statement) {
                try {
                    $db->exec($statement);
                } catch (Throwable $e) {
                    $snippet = mb_substr(preg_replace('/\s+/', ' ', $statement) ?? '', 0, 120);
                    throw new RuntimeException('第 ' . ($index + 1) . ' 条语句执行失败：' . $e->getMessage() . '（' . $snippet . '）');
                }
            }
        } finally {
            try {
                $db->exec('SET FOREIGN_KEY_CHECKS = 1');
            } catch (Throwable $e) {
                // 忽略
            }
        }
    }

    /** 按分号拆分 SQL，正确处理引号、反引号与注释 */
    private static function splitSql(string $sql): array
    {
        $statements = [];
        $buffer = '';
        $length = strlen($sql);
        $quote = null;

        for ($i = 0; $i < $length; $i++) {
            $ch = $sql[$i];

            if ($quote !== null) {
                $buffer .= $ch;
                if ($ch === '\\' && $i + 1 < $length) {
                    $buffer .= $sql[++$i];
                    continue;
                }
                if ($ch === $quote) {
                    if ($i + 1 < $length && $sql[$i + 1] === $quote) {
                        $buffer .= $sql[++$i];
                        continue;
                    }
                    $quote = null;
                }
                continue;
            }

            if ($ch === "'" || $ch === '"' || $ch === '`') {
                $quote = $ch;
                $buffer .= $ch;
                continue;
            }

            // 行注释：-- 后必须跟空白，或 #
            if ($ch === '-' && $i + 1 < $length && $sql[$i + 1] === '-'
                && ($i + 2 >= $length || ctype_space($sql[$i + 2]))) {
                while ($i < $length && $sql[$i] !== "\n") {
                    $i++;
                }
                continue;
            }
            if ($ch === '#') {
                while ($i < $length && $sql[$i] !== "\n") {
                    $i++;
                }
                continue;
            }

            if ($ch === ';') {
                $statement = trim($buffer);
                if ($statement !== '') {
                    $statements[] = $statement;
                }
                $buffer = '';
                continue;
            }

            $buffer .= $ch;
        }

        $tail = trim($buffer);
        if ($tail !== '') {
            $statements[] = $tail;
        }

        return $statements;
    }

    /** 到期则执行定时备份（带文件锁，避免并发） */
    public static function runDueIfNeeded(): array
    {
        $schedule = self::schedule();
        if (!$schedule['enabled']) {
            return ['ok' => true, 'skipped' => 'disabled'];
        }
        if (!self::isDue($schedule)) {
            return ['ok' => true, 'skipped' => 'not_due'];
        }

        $lock = self::acquireLock();
        if ($lock === null) {
            return ['ok' => true, 'skipped' => 'locked'];
        }

        try {
            if (!self::isDue(self::schedule())) {
                return ['ok' => true, 'skipped' => 'not_due'];
            }
            $result = self::run();
            return ['ok' => true] + $result;
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        } finally {
            self::releaseLock($lock);
        }
    }

    public static function isDue(array $schedule, ?int $now = null): bool
    {
        if (!$schedule['enabled']) {
            return false;
        }
        $now = $now ?? time();
        $occurrence = self::lastOccurrence($schedule, $now);
        if ($occurrence === null) {
            return false;
        }
        return (int)$schedule['last_run'] < $occurrence;
    }

    /** 下一次执行时间戳（用于展示） */
    public static function nextRunAt(array $schedule, ?int $now = null): ?int
    {
        if (!$schedule['enabled']) {
            return null;
        }
        $now = $now ?? time();
        $tz = new DateTimeZone($schedule['timezone']);
        $nowDt = (new DateTimeImmutable('@' . $now))->setTimezone($tz);
        [$hour, $minute] = array_map('intval', explode(':', $schedule['time']));

        switch ($schedule['freq']) {
            case 'weekly':
                $candidate = $nowDt->setTime($hour, $minute, 0);
                $diff = ($schedule['weekday'] - (int)$nowDt->format('N') + 7) % 7;
                $candidate = $candidate->modify('+' . $diff . ' days');
                if ($candidate <= $nowDt) {
                    $candidate = $candidate->modify('+7 days');
                }
                return $candidate->getTimestamp();

            case 'monthly':
                $day = $schedule['monthday'];
                $candidate = $nowDt->setDate((int)$nowDt->format('Y'), (int)$nowDt->format('n'), $day)->setTime($hour, $minute, 0);
                if ($candidate <= $nowDt) {
                    $next = $nowDt->modify('first day of next month');
                    $candidate = $next->setDate((int)$next->format('Y'), (int)$next->format('n'), $day)->setTime($hour, $minute, 0);
                }
                return $candidate->getTimestamp();

            default:
                $candidate = $nowDt->setTime($hour, $minute, 0);
                if ($candidate <= $nowDt) {
                    $candidate = $candidate->modify('+1 day');
                }
                return $candidate->getTimestamp();
        }
    }

    /** 最近一次应执行的时间点（早于或等于 $now） */
    private static function lastOccurrence(array $schedule, int $now): ?int
    {
        $tz = new DateTimeZone($schedule['timezone']);
        $nowDt = (new DateTimeImmutable('@' . $now))->setTimezone($tz);
        [$hour, $minute] = array_map('intval', explode(':', $schedule['time']));

        switch ($schedule['freq']) {
            case 'weekly':
                $candidate = $nowDt->setTime($hour, $minute, 0);
                $diff = ((int)$nowDt->format('N') - $schedule['weekday'] + 7) % 7;
                $candidate = $candidate->modify('-' . $diff . ' days');
                if ($candidate > $nowDt) {
                    $candidate = $candidate->modify('-7 days');
                }
                return $candidate->getTimestamp();

            case 'monthly':
                $day = $schedule['monthday'];
                $candidate = $nowDt->setDate((int)$nowDt->format('Y'), (int)$nowDt->format('n'), $day)->setTime($hour, $minute, 0);
                if ($candidate > $nowDt) {
                    $prev = $nowDt->modify('first day of last month');
                    $candidate = $prev->setDate((int)$prev->format('Y'), (int)$prev->format('n'), $day)->setTime($hour, $minute, 0);
                }
                return $candidate->getTimestamp();

            default:
                $candidate = $nowDt->setTime($hour, $minute, 0);
                if ($candidate > $nowDt) {
                    $candidate = $candidate->modify('-1 day');
                }
                return $candidate->getTimestamp();
        }
    }

    /** 保留最近 N 份，返回清理数量 */
    private static function prune(int $keep, array $storage, array &$warnings): int
    {
        $files = self::backups();
        $remove = array_slice($files, $keep);
        $count = 0;
        foreach ($remove as $item) {
            $path = self::backupDir() . '/' . $item['name'];
            if (is_file($path) && @unlink($path)) {
                $count++;
                if ($storage['type'] !== 'local') {
                    try {
                        self::deleteRemote($item['name'], $storage);
                    } catch (Throwable $e) {
                        $warnings[] = '远端旧备份删除失败（' . $item['name'] . '）：' . $e->getMessage();
                    }
                }
            }
        }
        return $count;
    }

    /** 测试远端存储连接：上传并删除一个临时文件 */
    public static function testStorage(): array
    {
        $storage = self::storage();
        if ($storage['type'] === 'local') {
            $dir = self::backupDir();
            if (!is_writable($dir)) {
                return ['ok' => false, 'error' => 'backups/ 目录不可写。'];
            }
            return ['ok' => true, 'message' => '本机存储正常，备份会保存到 backups/ 目录。'];
        }

        $name = 'wordpowered-storage-test-' . date('YmdHis') . '.txt';
        $tmp = tempnam(sys_get_temp_dir(), 'wpstore');
        if ($tmp === false) {
            return ['ok' => false, 'error' => '无法创建临时文件。'];
        }
        file_put_contents($tmp, 'Wordpowered storage test');
        try {
            self::upload($tmp, $name, $storage);
            self::deleteRemote($name, $storage);
            return ['ok' => true, 'message' => '存储连接正常，测试文件已上传并删除。'];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        } finally {
            @unlink($tmp);
        }
    }

    /** 远端上传 */
    private static function upload(string $path, string $name, array $storage): void
    {
        if ($storage['type'] === 's3') {
            self::s3Request('PUT', $name, $storage, $path);
            return;
        }
        if ($storage['type'] === 'webdav') {
            self::webdavPut($path, $name, $storage);
            return;
        }
        throw new RuntimeException('未知的存储类型。');
    }

    /** 删除远端副本（手动删除本地备份时调用） */
    public static function deleteRemoteFile(string $name): void
    {
        $storage = self::storage();
        if ($storage['type'] !== 'local') {
            self::deleteRemote($name, $storage);
        }
    }

    private static function deleteRemote(string $name, array $storage): void
    {
        if ($storage['type'] === 's3') {
            self::s3Request('DELETE', $name, $storage, null);
            return;
        }
        if ($storage['type'] === 'webdav') {
            self::webdavDelete($name, $storage);
        }
    }

    // ===== S3 兼容对象存储（Signature V4） =====

    private static function s3Request(string $method, string $name, array $s, ?string $file): void
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('服务器未启用 cURL。');
        }
        if ($s['s3_endpoint'] === '' || $s['s3_bucket'] === '' || $s['s3_key'] === '' || $s['s3_secret'] === '') {
            throw new RuntimeException('请先填写完整的对象存储配置（Endpoint、Bucket、Access Key、Secret Key）。');
        }

        $endpoint = rtrim($s['s3_endpoint'], '/');
        $parts = parse_url($endpoint);
        if (!$parts || empty($parts['host'])) {
            throw new RuntimeException('对象存储 Endpoint 格式不正确。');
        }
        $scheme = $parts['scheme'] ?? 'https';
        $port = isset($parts['port']) ? ':' . $parts['port'] : '';
        $host = $parts['host'] . $port;
        $basePath = rtrim($parts['path'] ?? '', '/');

        $key = trim($s['s3_prefix'], '/');
        $key = $key !== '' ? $key . '/' . $name : $name;
        $encodedKey = implode('/', array_map('rawurlencode', explode('/', $key)));

        if ($s['s3_path_style']) {
            $uri = $basePath . '/' . rawurlencode($s['s3_bucket']) . '/' . $encodedKey;
            $hostHeader = $host;
            $url = $scheme . '://' . $host . $uri;
        } else {
            $uri = $basePath . '/' . $encodedKey;
            $hostHeader = $s['s3_bucket'] . '.' . $host;
            $url = $scheme . '://' . $hostHeader . $uri;
        }

        $region = $s['s3_region'] !== '' ? $s['s3_region'] : 'us-east-1';
        $amzDate = gmdate('Ymd\THis\Z');
        $dateStamp = gmdate('Ymd');
        $payloadHash = $file !== null ? hash_file('sha256', $file) : hash('sha256', '');

        $canonicalHeaders = "host:{$hostHeader}\n"
            . "x-amz-content-sha256:{$payloadHash}\n"
            . "x-amz-date:{$amzDate}\n";
        $signedHeaders = 'host;x-amz-content-sha256;x-amz-date';
        $canonicalRequest = $method . "\n" . $uri . "\n\n" . $canonicalHeaders . "\n" . $signedHeaders . "\n" . $payloadHash;

        $scope = $dateStamp . '/' . $region . '/s3/aws4_request';
        $stringToSign = "AWS4-HMAC-SHA256\n{$amzDate}\n{$scope}\n" . hash('sha256', $canonicalRequest);

        $kDate = hash_hmac('sha256', $dateStamp, 'AWS4' . $s['s3_secret'], true);
        $kRegion = hash_hmac('sha256', $region, $kDate, true);
        $kService = hash_hmac('sha256', 's3', $kRegion, true);
        $kSigning = hash_hmac('sha256', 'aws4_request', $kService, true);
        $signature = hash_hmac('sha256', $stringToSign, $kSigning);

        $authorization = 'AWS4-HMAC-SHA256 Credential=' . $s['s3_key'] . '/' . $scope
            . ', SignedHeaders=' . $signedHeaders . ', Signature=' . $signature;

        $headers = [
            'Authorization: ' . $authorization,
            'x-amz-content-sha256: ' . $payloadHash,
            'x-amz-date: ' . $amzDate,
        ];

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT        => 600,
            CURLOPT_HTTPHEADER     => $headers,
        ]);

        $fp = null;
        if ($method === 'PUT') {
            if ($file === null || !is_file($file)) {
                curl_close($ch);
                throw new RuntimeException('备份文件不存在，无法上传。');
            }
            $fp = fopen($file, 'rb');
            if ($fp === false) {
                curl_close($ch);
                throw new RuntimeException('无法读取备份文件。');
            }
            $headers[] = 'Content-Type: application/sql';
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_UPLOAD, true);
            curl_setopt($ch, CURLOPT_INFILE, $fp);
            curl_setopt($ch, CURLOPT_INFILESIZE, (int)filesize($file));
        } else {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        }

        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        if ($fp !== null) {
            fclose($fp);
        }
        curl_close($ch);

        if ($body === false || $code < 200 || $code >= 300) {
            $detail = $body !== false && $body !== '' ? '：' . mb_substr((string)$body, 0, 200) : '';
            throw new RuntimeException('对象存储请求失败（HTTP ' . $code . ($error !== '' ? '，' . $error : '') . '）' . $detail);
        }
    }

    // ===== WebDAV =====

    private static function webdavPut(string $path, string $name, array $s): void
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('服务器未启用 cURL。');
        }
        if ($s['webdav_url'] === '') {
            throw new RuntimeException('请先填写 WebDAV 地址。');
        }
        $fileUrl = self::webdavFileUrl($name, $s, true);

        $fp = fopen($path, 'rb');
        if ($fp === false) {
            throw new RuntimeException('无法读取备份文件。');
        }
        $ch = curl_init($fileUrl);
        curl_setopt_array($ch, [
            CURLOPT_UPLOAD         => true,
            CURLOPT_INFILE         => $fp,
            CURLOPT_INFILESIZE     => (int)filesize($path),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT        => 600,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/sql'],
        ]);
        if ($s['webdav_user'] !== '') {
            curl_setopt($ch, CURLOPT_USERPWD, $s['webdav_user'] . ':' . $s['webdav_pass']);
        }
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        fclose($fp);
        curl_close($ch);

        if ($body === false || $code < 200 || $code >= 300) {
            throw new RuntimeException('WebDAV 上传失败（HTTP ' . $code . ($error !== '' ? '，' . $error : '') . '）');
        }
    }

    private static function webdavDelete(string $name, array $s): void
    {
        $fileUrl = self::webdavFileUrl($name, $s, false);
        $ch = curl_init($fileUrl);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => 'DELETE',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT        => 120,
        ]);
        if ($s['webdav_user'] !== '') {
            curl_setopt($ch, CURLOPT_USERPWD, $s['webdav_user'] . ':' . $s['webdav_pass']);
        }
        curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code === 404) {
            return;
        }
        if ($code < 200 || $code >= 300) {
            throw new RuntimeException('WebDAV 删除失败（HTTP ' . $code . '）');
        }
    }

    private static function webdavFileUrl(string $name, array $s, bool $createDir): string
    {
        $base = rtrim($s['webdav_url'], '/');
        $dir = trim($s['webdav_dir'], '/');
        $url = $base;
        if ($dir !== '') {
            foreach (explode('/', $dir) as $segment) {
                if ($segment === '') {
                    continue;
                }
                $url .= '/' . rawurlencode($segment);
                if ($createDir) {
                    self::webdavMkcol($url, $s);
                }
            }
        }
        return $url . '/' . rawurlencode($name);
    }

    private static function webdavMkcol(string $url, array $s): void
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => 'MKCOL',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 30,
        ]);
        if ($s['webdav_user'] !== '') {
            curl_setopt($ch, CURLOPT_USERPWD, $s['webdav_user'] . ':' . $s['webdav_pass']);
        }
        curl_exec($ch);
        $_code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        // 已存在（405）、无权限等由后续 PUT 给出真实错误
    }

    // ===== 并发锁 =====

    /** @return resource|null */
    private static function acquireLock()
    {
        $path = self::backupDir() . '/.backup.lock';
        $fp = @fopen($path, 'c');
        if ($fp === false) {
            return null;
        }
        if (!flock($fp, LOCK_EX | LOCK_NB)) {
            fclose($fp);
            return null;
        }
        return $fp;
    }

    /** @param resource $fp */
    private static function releaseLock($fp): void
    {
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}
