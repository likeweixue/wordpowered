<?php
/**
 * 图床图片转存：下载远程图片并写入本站附件库
 */

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Upload;
use App\Models\Attachment;
use App\Models\Setting;

class Transloader
{
    private const FOLDER_NAME = '转存文件';

    /**
     * @return array{ok: bool, error?: string, id?: int, url?: string, path?: string, filename?: string, folder_id?: int}
     */
    public static function fromUrl(string $url, ?int $userId = null): array
    {
        $url = trim($url);
        if ($url === '' || !preg_match('#^https?://#i', $url) || !filter_var($url, FILTER_VALIDATE_URL)) {
            return ['ok' => false, 'error' => '请输入有效的 http/https 图片地址。'];
        }

        $remote = self::download($url);
        if (!$remote['ok']) {
            return $remote;
        }

        $mime = $remote['mime'];
        if (!preg_match('#^image/#i', $mime)) {
            return ['ok' => false, 'error' => '该链接不是图片文件' . ($mime !== '' ? '（' . $mime . '）' : '') . '。'];
        }
        if ($mime === 'image/svg+xml') {
            return ['ok' => false, 'error' => '出于安全考虑，暂不支持转存 SVG 图片。'];
        }

        $filename = self::buildFilename($remote['url'], $mime);
        if ($filename === '') {
            return ['ok' => false, 'error' => '不支持的图片格式，暂时只能转存 JPG、PNG、GIF、WebP、BMP、ICO。'];
        }
        $up = Upload::contents($filename, $remote['body']);
        if (!$up['success']) {
            return ['ok' => false, 'error' => $up['error'] ?? '文件保存失败。'];
        }

        $folderId = self::targetFolderId();
        $id = Attachment::create([
            'filename' => $filename,
            'path' => $up['path'],
            'mime' => $mime,
            'size' => strlen($remote['body']),
            'user_id' => $userId,
            'folder_id' => $folderId,
            'tag' => '转存',
        ]);

        return [
            'ok' => true,
            'id' => $id,
            'url' => $up['url'],
            'path' => $up['path'],
            'filename' => $filename,
            'folder_id' => $folderId,
        ];
    }

    /** @return array{ok: bool, error?: string, body?: string, mime?: string, url?: string} */
    private static function download(string $url): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'error' => '服务器未启用 cURL，无法转存远程图片。'];
        }

        $maxMb = (int)setting('upload_max_size', 50);
        if ($maxMb <= 0) {
            $maxMb = 50;
        }
        $maxBytes = $maxMb * 1024 * 1024;
        $body = '';
        $tooLarge = false;

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; Wordpowered-Transloader/1.0)',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body, &$tooLarge, $maxBytes): int {
                if (strlen($body) + strlen($chunk) > $maxBytes) {
                    $tooLarge = true;
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);

        $ok = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $mime = strtolower(trim((string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE)));
        $effective = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        curl_close($ch);

        if ($tooLarge) {
            return ['ok' => false, 'error' => '图片超过大小限制（' . $maxMb . 'MB）。'];
        }
        if (!$ok || $errno !== 0) {
            return ['ok' => false, 'error' => '下载失败：' . ($error !== '' ? $error : '网络错误')];
        }
        if ($status < 200 || $status >= 300) {
            return ['ok' => false, 'error' => '下载失败：目标返回 HTTP ' . $status . '。'];
        }
        if ($body === '') {
            return ['ok' => false, 'error' => '下载内容为空。'];
        }

        $mime = trim(explode(';', $mime)[0]);
        if ($mime === '') {
            $mime = self::detectMime($body);
        }

        return ['ok' => true, 'body' => $body, 'mime' => $mime, 'url' => $effective !== '' ? $effective : $url];
    }

    private static function detectMime(string $body): string
    {
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $mime = (string)finfo_buffer($finfo, $body);
                finfo_close($finfo);
                if ($mime !== '') {
                    return $mime;
                }
            }
        }
        if (function_exists('getimagesizefromstring')) {
            $info = @getimagesizefromstring($body);
            if (is_array($info) && !empty($info['mime'])) {
                return (string)$info['mime'];
            }
        }
        return '';
    }

    private static function buildFilename(string $url, string $mime): string
    {
        $path = (string)parse_url($url, PHP_URL_PATH);
        $name = rawurldecode(basename($path));
        $name = trim((string)preg_replace('/[^\p{L}\p{N}._-]+/u', '-', $name), '-.');

        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'ico'];
        $map = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            'image/bmp' => 'bmp',
            'image/x-icon' => 'ico',
            'image/vnd.microsoft.icon' => 'ico',
        ];
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed, true)) {
            $ext = $map[$mime] ?? '';
        }
        if ($ext === '') {
            return '';
        }

        $base = $name !== '' ? (string)pathinfo($name, PATHINFO_FILENAME) : '';
        if ($base === '') {
            $base = 'remote-' . date('Ymd-His');
        }
        $base = mb_substr($base, 0, 80);
        return $base . '.' . $ext;
    }

    /** 读取或自动创建「转存文件」文件夹 */
    private static function targetFolderId(): int
    {
        $id = (int)setting('transload_folder_id', 0);
        if ($id > 0) {
            $exists = Database::fetch('SELECT id FROM attachment_folders WHERE id = ?', [$id]);
            if ($exists) {
                return $id;
            }
        }

        $folder = Database::fetch('SELECT id FROM attachment_folders WHERE name = ? ORDER BY id ASC LIMIT 1', [self::FOLDER_NAME]);
        if ($folder) {
            $id = (int)$folder['id'];
        } else {
            Database::execute(
                'INSERT INTO attachment_folders (name, slug, created_at) VALUES (?, ?, NOW())',
                [self::FOLDER_NAME, 'transload']
            );
            $id = (int)Database::getInstance()->lastInsertId();
        }
        Setting::save(['transload_folder_id' => $id]);
        return $id;
    }
}
