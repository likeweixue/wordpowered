<?php
/**
 * 版本更新：订阅 GitHub Releases，支持面板内在线升级
 */

declare(strict_types=1);

namespace App\Core;

class Updater
{
    private const REPO = 'likeweixue/wordpowered';
    private const CACHE_TTL = 1800;   // 检查成功缓存 30 分钟（打开「检查更新」或点「重新检查」会立即重新请求）
    private const FAIL_TTL = 600;     // 检查失败 10 分钟内不重试

    /** 当前安装版本 */
    public static function currentVersion(): string
    {
        return defined('WP_VERSION') ? (string)WP_VERSION : '0.0.0';
    }

    private static function cacheFile(): string
    {
        return rtrim(sys_get_temp_dir(), '/\\') . '/wp_update_' . md5(dirname(__DIR__, 2)) . '.json';
    }

    /**
     * 版本信息：current / latest / update / body / url / tag / published_at
     * $force = true 时忽略缓存强制请求 GitHub
     */
    public static function info(bool $force = false): array
    {
        $now = time();
        $cached = self::readCache();
        if (!$force && $cached !== null) {
            // 以当前常量封顶，避免旧缓存里更大的 ttl 继续生效
            $ttl = min((int)($cached['ttl'] ?? self::CACHE_TTL), self::CACHE_TTL);
            if (($now - (int)($cached['fetched_at'] ?? 0)) < $ttl) {
                return self::decorate($cached);
            }
        }
        $data = self::fetch();
        if ($data === null) {
            // 请求失败：保留旧数据，但短时间内不再重试，避免拖慢后台
            $data = $cached ?? ['version' => '', 'tag' => '', 'body' => '', 'url' => '', 'published_at' => ''];
            $data['ttl'] = self::FAIL_TTL;
            $data['error'] = true;
        } else {
            $data['ttl'] = self::CACHE_TTL;
            $data['error'] = false;
        }
        $data['fetched_at'] = $now;
        self::writeCache($data);
        return self::decorate($data);
    }

    /** 只读缓存（不发网络请求），用于后台每个页面的红点判断 */
    public static function cached(): array
    {
        $data = self::readCache();
        if ($data === null) {
            return self::decorate([]);
        }
        return self::decorate($data);
    }

    /** 是否有新版本（默认只读缓存，不阻塞页面） */
    public static function hasUpdate(): bool
    {
        try {
            return (bool)(self::info()['update'] ?? false);
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function decorate(array $data): array
    {
        $current = self::currentVersion();
        $latest = (string)($data['version'] ?? '');
        $data['current'] = $current;
        $data['update'] = $latest !== '' && version_compare($latest, $current, '>');
        return $data;
    }

    /** 请求 GitHub Releases 最新版本 */
    public static function fetch(): ?array
    {
        $raw = self::http('https://api.github.com/repos/' . self::REPO . '/releases/latest', 6);
        if ($raw === null) {
            return null;
        }
        $json = json_decode($raw, true);
        if (!is_array($json) || empty($json['tag_name'])) {
            return null;
        }
        $tag = (string)$json['tag_name'];
        return [
            'version' => ltrim($tag, 'vV'),
            'tag' => $tag,
            'name' => (string)($json['name'] ?? $tag),
            'body' => (string)($json['body'] ?? ''),
            'url' => (string)($json['html_url'] ?? ''),
            'published_at' => (string)($json['published_at'] ?? ''),
        ];
    }

    /**
     * 在线升级：下载 GitHub 源码包并覆盖程序文件
     * 不覆盖 config/config.php、public/uploads、backups 等用户数据
     */
    public static function install(): array
    {
        if (!class_exists('ZipArchive')) {
            return ['ok' => false, 'error' => '服务器缺少 zip 扩展，无法在线升级，请前往 GitHub 手动下载。'];
        }
        $info = self::info(true);
        if (empty($info['update'])) {
            return ['ok' => false, 'error' => '当前已是最新版本（' . self::currentVersion() . '）。'];
        }
        $tag = (string)($info['tag'] ?: 'v' . $info['version']);
        $zipUrl = 'https://codeload.github.com/' . self::REPO . '/zip/refs/tags/' . rawurlencode($tag);
        $raw = self::http($zipUrl, 120);
        if ($raw === null || strlen($raw) < 4096) {
            return ['ok' => false, 'error' => '下载更新包失败，请检查服务器网络，或前往 GitHub 手动下载。'];
        }

        $tmpZip = tempnam(sys_get_temp_dir(), 'wpupd_');
        file_put_contents($tmpZip, $raw);
        $zip = new \ZipArchive();
        if ($zip->open($tmpZip) !== true) {
            @unlink($tmpZip);
            return ['ok' => false, 'error' => '更新包解压失败。'];
        }
        $extract = rtrim(sys_get_temp_dir(), '/\\') . '/wpupd_' . uniqid();
        @mkdir($extract, 0755, true);
        $zip->extractTo($extract);
        $zip->close();
        @unlink($tmpZip);

        // 源码包通常在顶层多一层目录
        $root = $extract;
        $entries = array_values(array_filter((array)scandir($extract), static fn($f) => $f !== '.' && $f !== '..'));
        if (count($entries) === 1 && is_dir($extract . '/' . $entries[0])) {
            $root = $extract . '/' . $entries[0];
        }

        $base = dirname(__DIR__, 2);
        // 预检：程序目录必须可写，否则会出现“提示成功但文件没变”的半更新
        if (!is_writable($base) || !is_writable($base . '/app/bootstrap.php')) {
            self::removeTree($extract);
            return ['ok' => false, 'error' => '程序目录不可写（' . $base . '），请先将站点文件属主改为 PHP 运行用户后再试。'];
        }
        $skip = ['config/config.php', 'install/.lock', '.git', '.github', 'public/uploads', 'backups', 'node_modules', 'vendor'];
        $files = 0;
        $failed = 0;

        /** @var \SplFileInfo $file */
        foreach (new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        ) as $file) {
            $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            foreach ($skip as $prefix) {
                if ($rel === $prefix || str_starts_with($rel, $prefix . '/')) {
                    continue 2;
                }
            }
            $target = $base . '/' . $rel;
            if ($file->isDir()) {
                if (!is_dir($target)) {
                    @mkdir($target, 0755, true);
                }
                continue;
            }
            if (!is_dir(dirname($target))) {
                @mkdir(dirname($target), 0755, true);
            }
            if (@copy($file->getPathname(), $target)) {
                $files++;
                continue;
            }
            // 权限不足时尝试接管权限后重试
            @chmod(dirname($target), 0755);
            @chmod($target, 0644);
            if (@copy($file->getPathname(), $target)) {
                $files++;
            } else {
                $failed++;
            }
        }

        self::removeTree($extract);
        @unlink(self::cacheFile());

        if ($files === 0) {
            return ['ok' => false, 'error' => '没有写入任何文件，请检查站点目录权限。'];
        }
        return [
            'ok' => true,
            'version' => (string)$info['version'],
            'files' => $files,
            'failed' => $failed,
        ];
    }

    private static function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($dir);
    }

    private static function readCache(): ?array
    {
        $file = self::cacheFile();
        if (!is_file($file)) {
            return null;
        }
        $raw = @file_get_contents($file);
        if ($raw === false || $raw === '') {
            return null;
        }
        $json = json_decode($raw, true);
        return is_array($json) ? $json : null;
    }

    private static function writeCache(array $data): void
    {
        @file_put_contents(self::cacheFile(), json_encode($data, JSON_UNESCAPED_UNICODE));
    }

    private static function http(string $url, int $timeout = 6): ?string
    {
        $ua = 'Wordpowered/' . self::currentVersion();
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_USERAGENT => $ua,
                CURLOPT_HTTPHEADER => ['Accept: application/vnd.github+json'],
            ]);
            $raw = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($raw === false || $code < 200 || $code >= 300) {
                return null;
            }
            return (string)$raw;
        }

        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => $timeout,
                'header' => "User-Agent: {$ua}\r\nAccept: application/vnd.github+json\r\n",
            ],
        ]);
        $raw = @file_get_contents($url, false, $ctx);
        return $raw === false ? null : $raw;
    }
}
