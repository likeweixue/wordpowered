<?php
/**
 * 文件上传处理
 */

declare(strict_types=1);

namespace App\Core;

class Upload
{
    /**
     * 上传文件
     * @param array $file $_FILES 中的一项
     * @param string $subdir 子目录（例如 'images'）
     * @return array{success: bool, path?: string, url?: string, error?: string}
     */
    public static function file(array $file, string $subdir = 'uploads'): array
    {
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return ['success' => false, 'error' => self::errorMessage($file['error'])];
        }

        // 文件大小限制（默认 50MB，可在附件设置中调整）
        $maxMb = (int)setting('upload_max_size', 50);
        if ($maxMb <= 0) {
            $maxMb = 50;
        }
        $maxSize = $maxMb * 1024 * 1024;
        if ($file['size'] > $maxSize) {
            return ['success' => false, 'error' => '文件大小超过限制（' . $maxMb . 'MB）。'];
        }

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowed = self::allowedExtensions();
        if (!in_array($ext, $allowed, true)) {
            return ['success' => false, 'error' => '不支持的文件类型：.' . $ext];
        }

        // 生成唯一文件名，防止路径穿越与重名
        $dir = WP_UPLOADS . '/' . date('Y/m');
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $filename = date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
        $fullPath = $dir . '/' . $filename;

        if (!move_uploaded_file($file['tmp_name'], $fullPath)) {
            return ['success' => false, 'error' => '文件保存失败，请检查 uploads 目录权限。'];
        }

        $relative = 'uploads/' . date('Y/m') . '/' . $filename;
        return ['success' => true, 'path' => $relative, 'url' => url($relative)];
    }

    /**
     * 保存已获取的文件内容（用于远程图片转存）
     * @return array{success: bool, path?: string, url?: string, error?: string}
     */
    public static function contents(string $filename, string $binary): array
    {
        $maxMb = (int)setting('upload_max_size', 50);
        if ($maxMb <= 0) {
            $maxMb = 50;
        }
        if ($binary === '') {
            return ['success' => false, 'error' => '文件内容为空。'];
        }
        if (strlen($binary) > $maxMb * 1024 * 1024) {
            return ['success' => false, 'error' => '文件大小超过限制（' . $maxMb . 'MB）。'];
        }

        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if ($ext === '' || !in_array($ext, self::allowedExtensions(), true)) {
            return ['success' => false, 'error' => '不支持的文件类型：.' . $ext];
        }

        $dir = WP_UPLOADS . '/' . date('Y/m');
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            return ['success' => false, 'error' => '文件保存失败，请检查 uploads 目录权限。'];
        }
        $stored = date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
        if (file_put_contents($dir . '/' . $stored, $binary) === false) {
            return ['success' => false, 'error' => '文件保存失败，请检查 uploads 目录权限。'];
        }

        $relative = 'uploads/' . date('Y/m') . '/' . $stored;
        return ['success' => true, 'path' => $relative, 'url' => url($relative)];
    }

    private static function allowedExtensions(): array
    {
        $default = [
            // 图片
            'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'bmp', 'ico',
            // 文档
            'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'md', 'csv',
            // 压缩
            'zip', 'rar', '7z', 'tar', 'gz',
            // 音视频
            'mp3', 'mp4', 'wav', 'ogg', 'webm', 'mov',
        ];

        $custom = trim((string)setting('upload_extensions', ''));
        if ($custom === '') {
            return $default;
        }
        $list = array_values(array_filter(array_map(
            fn($ext) => strtolower(trim($ext, " \t\n\r\0\x0B.")),
            explode(',', $custom)
        )));
        // 始终禁止可执行脚本后缀
        $blocked = ['php', 'php3', 'php4', 'php5', 'phtml', 'pht', 'phar', 'jsp', 'asp', 'aspx', 'exe', 'sh', 'cgi', 'pl'];
        $list = array_values(array_diff($list, $blocked));
        return $list ?: $default;
    }

    private static function errorMessage(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => '文件大小超过服务器限制。',
            UPLOAD_ERR_PARTIAL => '文件仅部分上传，请重试。',
            UPLOAD_ERR_NO_FILE => '未选择文件。',
            default => '上传失败，错误码：' . $code,
        };
    }
}
