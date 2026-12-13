<?php
/**
 * 博客数据迁移
 * 支持解析 WordPress（WXR）、Halo（JSON / Markdown）、Hexo（Markdown）、Typecho（XML）、RSS / Atom，
 * 并把文章、页面、分类、标签、评论与图片合并进当前站点。
 */

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Markdown;
use App\Models\Attachment;
use App\Models\Category;
use App\Models\Post;
use App\Models\Tag;
use DOMDocument;
use DOMElement;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;
use ZipArchive;

class Migrator
{
    /** 支持的来源 */
    public const SOURCES = [
        'auto'      => '自动识别',
        'wordpress' => 'WordPress',
        'halo'      => 'Halo',
        'hexo'      => 'Hexo / Markdown',
        'typecho'   => 'Typecho',
        'rss'       => 'RSS / Atom',
    ];

    private const MAX_UPLOAD_BYTES = 209715200; // 200MB
    private const MAX_ENTRIES = 8000;
    private const MAX_UNCOMPRESSED_BYTES = 536870912; // 500MB
    private const MAX_POSTS = 5000;
    private const MAX_IMAGES = 2000;
    private const MAX_IMAGE_BYTES = 20971520; // 单张图片 20MB
    private const STAGE_TTL = 21600; // 6 小时

    private const IMAGE_EXT = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'ico', 'svg'];

    public static function maxUploadBytes(): int
    {
        return self::MAX_UPLOAD_BYTES;
    }

    public static function maxUploadMb(): int
    {
        return (int)(self::MAX_UPLOAD_BYTES / 1024 / 1024);
    }

    /**
     * 接收上传文件 / RSS 地址，解压并解析，生成预览。
     *
     * @return array{ok: bool, error?: string, token?: string, preview?: array}
     */
    public static function begin(string $tmpFile, string $originalName, string $source = 'auto', string $rssUrl = ''): array
    {
        if (!isset(self::SOURCES[$source])) {
            $source = 'auto';
        }

        $token = bin2hex(random_bytes(16));
        $dir = self::stageDir($token);
        $filesDir = $dir . '/files';

        try {
            if (!mkdir($filesDir, 0700, true) && !is_dir($filesDir)) {
                throw new RuntimeException('无法创建临时目录，请检查服务器 /tmp 权限。');
            }

            $warnings = [];

            if ($rssUrl !== '') {
                $body = self::fetchUrl($rssUrl);
                file_put_contents($filesDir . '/rss-feed.xml', $body);
                $source = 'rss';
                $originalName = $originalName !== '' ? $originalName : $rssUrl;
            } else {
                if ($tmpFile === '' || !is_file($tmpFile)) {
                    throw new RuntimeException('请选择要上传的备份文件。');
                }
                if ((int)@filesize($tmpFile) > self::MAX_UPLOAD_BYTES) {
                    throw new RuntimeException('文件超过 ' . self::maxUploadMb() . 'MB，请拆分后再导入。');
                }
                $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
                if (!in_array($ext, ['zip', 'xml', 'rss', 'json', 'md', 'txt'], true)) {
                    throw new RuntimeException('不支持的文件类型：.' . $ext . '，请上传 .zip / .xml / .json 备份文件。');
                }
                $target = $filesDir . '/upload-' . substr(sha1($originalName . $token), 0, 8) . '.' . $ext;
                if (!move_uploaded_file($tmpFile, $target) && !@copy($tmpFile, $target)) {
                    throw new RuntimeException('文件保存失败，请检查服务器临时目录权限。');
                }
                if ($ext === 'zip') {
                    $warnings = array_merge($warnings, self::extractZip($target, $filesDir));
                    @unlink($target);
                }
            }

            $files = self::scanFiles($filesDir);
            if (!$files) {
                throw new RuntimeException('压缩包里没有找到可读取的文件。');
            }

            [$kind, $notes] = self::detectKind($files, $filesDir, $source);
            $warnings = array_merge($warnings, $notes);

            $data = self::analyze($filesDir, $files, $kind);
            $data['warnings'] = array_merge($data['warnings'], $warnings);
            $data['file_name'] = $originalName;

            $postCount = count($data['posts']);
            $pageCount = count($data['pages']);
            if ($postCount === 0 && $pageCount === 0) {
                throw new RuntimeException('没有解析到文章或页面。请确认备份文件完整，或改用 RSS 地址迁移。');
            }
            if ($postCount > self::MAX_POSTS) {
                $data['posts'] = array_slice($data['posts'], 0, self::MAX_POSTS);
                $data['warnings'][] = '文章数量超过 ' . self::MAX_POSTS . ' 篇，仅处理前 ' . self::MAX_POSTS . ' 篇。';
            }

            $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            if ($json === false) {
                throw new RuntimeException('解析结果序列化失败，请重试。');
            }
            file_put_contents($dir . '/data.json', $json);

            return [
                'ok'      => true,
                'token'   => $token,
                'preview' => self::buildPreview($data),
            ];
        } catch (Throwable $e) {
            self::removeDir($dir);
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * 执行导入。
     */
    public static function import(string $token, array $options, int $authorId): array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
            throw new RuntimeException('迁移会话无效，请重新上传备份文件。');
        }
        $dir = self::stageDir($token);
        $dataFile = $dir . '/data.json';
        if (!is_file($dataFile) || (time() - (int)filemtime($dataFile)) > self::STAGE_TTL) {
            self::removeDir($dir);
            throw new RuntimeException('迁移会话已过期，请重新上传备份文件。');
        }

        $data = json_decode((string)file_get_contents($dataFile), true);
        if (!is_array($data)) {
            throw new RuntimeException('迁移数据已损坏，请重新上传。');
        }

        @set_time_limit(300);

        $overwrite = !empty($options['overwrite']);
        $importComments = !empty($options['comments']);
        $importImages = !empty($options['images']);

        $result = [
            'posts_created'     => 0,
            'posts_updated'     => 0,
            'posts_skipped'     => 0,
            'pages_created'     => 0,
            'pages_updated'     => 0,
            'pages_skipped'     => 0,
            'categories_created' => 0,
            'tags_created'      => 0,
            'comments_imported' => 0,
            'comments_skipped'  => 0,
            'images_imported'   => 0,
            'images_failed'     => 0,
            'warnings'          => $data['warnings'] ?? [],
        ];

        $db = Database::getInstance();
        $copiedFiles = [];
        $db->beginTransaction();
        try {
            // 图片先落盘，便于正文替换
            $imageMap = [];
            if ($importImages && !empty($data['images'])) {
                $imageMap = self::importImages($data['images'], $dir . '/files', $authorId, $result, $copiedFiles);
            }

            // 分类
            $catIds = [];
            foreach (($data['categories'] ?? []) as $cat) {
                $slug = (string)($cat['slug'] ?? '');
                $name = (string)($cat['name'] ?? '');
                if ($name === '') {
                    continue;
                }
                $slug = self::slugify($slug !== '' ? $slug : $name);
                $existing = Category::findBySlug($slug);
                if ($existing) {
                    $catIds[$slug] = (int)$existing['id'];
                } else {
                    $catIds[$slug] = Category::create(['name' => $name, 'slug' => $slug]);
                    $result['categories_created']++;
                }
            }

            // 标签
            $tagIds = [];
            foreach (($data['tags'] ?? []) as $tag) {
                $slug = (string)($tag['slug'] ?? '');
                $name = (string)($tag['name'] ?? '');
                if ($name === '') {
                    continue;
                }
                $slug = self::slugify($slug !== '' ? $slug : $name);
                $existing = Tag::findBySlug($slug);
                if ($existing) {
                    $tagIds[$slug] = (int)$existing['id'];
                } else {
                    $tagIds[$slug] = Tag::create(['name' => $name, 'slug' => $slug]);
                    $result['tags_created']++;
                }
            }

            // 文章
            foreach (($data['posts'] ?? []) as $post) {
                $title = mb_substr(trim((string)($post['title'] ?? '')) ?: '未命名文章', 0, 250);
                $slug = self::slugify((string)($post['slug'] ?? '')) ?: self::slugify($title);
                $content = self::cleanHtml((string)($post['content'] ?? ''));
                if ($imageMap) {
                    $content = self::rewriteImageUrls($content, $imageMap);
                }
                $excerpt = trim((string)($post['excerpt'] ?? ''));
                if ($excerpt === '') {
                    $excerpt = \excerpt($content, 150);
                }
                $status = ($post['status'] ?? 'published') === 'draft' ? 'draft' : 'published';
                $publishedAt = self::normalizeDate((string)($post['published_at'] ?? ''));
                $categorySlug = (string)($post['category_slug'] ?? '');
                $categoryId = $categorySlug !== '' ? ($catIds[$categorySlug] ?? null) : null;

                $cover = (string)($post['cover'] ?? '');
                if ($cover !== '' && $imageMap) {
                    $cover = self::mapCover($cover, $imageMap);
                }

                $existing = Database::fetch('SELECT id FROM posts WHERE slug = ? LIMIT 1', [$slug]);
                $postId = 0;
                if ($existing) {
                    $postId = (int)$existing['id'];
                    if ($overwrite) {
                        Database::execute(
                            'UPDATE posts SET title = ?, content = ?, content_type = ?, excerpt = ?, status = ?, category_id = ?, cover = ?, published_at = ?, updated_at = ? WHERE id = ?',
                            [$title, $content, 'html', $excerpt, $status, $categoryId, $cover, $publishedAt, date('Y-m-d H:i:s'), $postId]
                        );
                        self::syncPostTags($postId, $post['tags'] ?? [], $tagIds, $result);
                        $result['posts_updated']++;
                    } else {
                        $result['posts_skipped']++;
                    }
                } else {
                    $slug = self::uniqueSlug('posts', $slug);
                    $postId = Database::insert(
                        'INSERT INTO posts (title, slug, content, content_type, excerpt, status, comment_status, category_id, author_id, cover, views, published_at, created_at, updated_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?)',
                        [$title, $slug, $content, 'html', $excerpt, $status, 'open', $categoryId, $authorId, $cover, $publishedAt, $publishedAt, date('Y-m-d H:i:s')]
                    );
                    self::syncPostTags($postId, $post['tags'] ?? [], $tagIds, $result);
                    $result['posts_created']++;
                }

                if ($importComments && !empty($post['comments'])) {
                    foreach ($post['comments'] as $comment) {
                        $author = mb_substr(trim((string)($comment['author'] ?? '')), 0, 60);
                        $text = self::cleanComment((string)($comment['content'] ?? ''));
                        if ($text === '') {
                            continue;
                        }
                        $createdAt = self::normalizeDate((string)($comment['created_at'] ?? ''));
                        $dup = Database::fetch(
                            'SELECT id FROM comments WHERE post_id = ? AND author_name = ? AND created_at = ? AND content = ? LIMIT 1',
                            [$postId, $author !== '' ? $author : '访客', $createdAt, $text]
                        );
                        if ($dup) {
                            $result['comments_skipped']++;
                            continue;
                        }
                        Database::insert(
                            'INSERT INTO comments (post_id, user_id, author_name, email, content, status, created_at) VALUES (?, NULL, ?, ?, ?, ?, ?)',
                            [$postId, $author !== '' ? $author : '访客', (string)($comment['email'] ?? ''), $text, 'approved', $createdAt]
                        );
                        $result['comments_imported']++;
                    }
                }
            }

            // 页面
            foreach (($data['pages'] ?? []) as $page) {
                $title = mb_substr(trim((string)($page['title'] ?? '')) ?: '未命名页面', 0, 250);
                $slug = self::slugify((string)($page['slug'] ?? '')) ?: self::slugify($title);
                $content = self::cleanHtml((string)($page['content'] ?? ''));
                if ($imageMap) {
                    $content = self::rewriteImageUrls($content, $imageMap);
                }
                $status = ($page['status'] ?? 'published') === 'draft' ? 'draft' : 'published';
                $publishedAt = self::normalizeDate((string)($page['published_at'] ?? ''));

                $existing = Database::fetch('SELECT id FROM pages WHERE slug = ? LIMIT 1', [$slug]);
                if ($existing) {
                    if ($overwrite) {
                        Database::execute(
                            'UPDATE pages SET title = ?, content = ?, status = ?, updated_at = ? WHERE id = ?',
                            [$title, $content, $status, date('Y-m-d H:i:s'), (int)$existing['id']]
                        );
                        $result['pages_updated']++;
                    } else {
                        $result['pages_skipped']++;
                    }
                } else {
                    $slug = self::uniqueSlug('pages', $slug);
                    Database::insert(
                        'INSERT INTO pages (title, slug, content, status, author_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
                        [$title, $slug, $content, $status, $authorId, $publishedAt, date('Y-m-d H:i:s')]
                    );
                    $result['pages_created']++;
                }
            }

            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            foreach ($copiedFiles as $file) {
                @unlink($file);
            }
            throw $e;
        }

        self::removeDir($dir);

        if ($result['images_failed'] > 0) {
            $result['warnings'][] = '有 ' . $result['images_failed'] . ' 张图片复制失败，正文中的原链接保持不变。';
        }

        return $result;
    }

    /** 取消并清理暂存目录 */
    public static function discard(string $token): bool
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
            return false;
        }
        $dir = self::stageDir($token);
        if (!is_dir($dir)) {
            return false;
        }
        self::removeDir($dir);
        return true;
    }

    /** 清理超过有效期的暂存目录 */
    public static function cleanupStale(): void
    {
        $pattern = rtrim(sys_get_temp_dir(), '/\\') . '/wp-migrate-*';
        foreach (glob($pattern) ?: [] as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            $mtime = (int)@filemtime($dir . '/data.json');
            if ($mtime === 0) {
                $mtime = (int)@filemtime($dir);
            }
            if ($mtime > 0 && (time() - $mtime) > self::STAGE_TTL) {
                self::removeDir($dir);
            }
        }
    }

    // ===== 暂存 =====

    private static function stageDir(string $token): string
    {
        return rtrim(sys_get_temp_dir(), '/\\') . '/wp-migrate-' . $token;
    }

    private static function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($iterator as $item) {
                if ($item->isDir()) {
                    @rmdir($item->getPathname());
                } else {
                    @unlink($item->getPathname());
                }
            }
            @rmdir($dir);
        } catch (Throwable $e) {
            // 忽略清理失败
        }
    }

    /**
     * 解压 zip（防止路径穿越，限制条目数与解压体积）。
     *
     * @return string[] 警告
     */
    private static function extractZip(string $zipPath, string $filesDir): array
    {
        $warnings = [];
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('服务器未启用 ZIP 扩展，无法解压。请上传 .xml / .json 文件，或联系主机开启 zip。');
        }
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('压缩包无法打开，文件可能已损坏或不是 zip 格式。');
        }
        if ($zip->numFiles > self::MAX_ENTRIES) {
            $zip->close();
            throw new RuntimeException('压缩包内文件数量过多（超过 ' . self::MAX_ENTRIES . ' 个）。');
        }

        $total = 0;
        $skipped = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if (!$stat) {
                continue;
            }
            $name = str_replace('\\', '/', (string)$stat['name']);
            if (str_ends_with($name, '/')) {
                continue;
            }
            if (str_starts_with($name, '__MACOSX/') || basename($name) === '.DS_Store') {
                continue;
            }
            if (!preg_match('//u', $name)) {
                $converted = @iconv('GB18030', 'UTF-8//IGNORE', $name);
                if (is_string($converted) && $converted !== '') {
                    $name = $converted;
                }
            }
            // 路径穿越 / 绝对路径
            if (
                str_contains($name, "\0")
                || str_starts_with($name, '/')
                || preg_match('#(^|/)\.\.(/|$)#', $name)
                || preg_match('#^[a-zA-Z]:#', $name)
            ) {
                $skipped++;
                continue;
            }

            $total += (int)$stat['size'];
            if ($total > self::MAX_UNCOMPRESSED_BYTES) {
                $zip->close();
                throw new RuntimeException('压缩包解压后超过 500MB，请拆分后再导入。');
            }

            $target = $filesDir . '/' . $name;
            $parent = dirname($target);
            if (!is_dir($parent) && !mkdir($parent, 0700, true) && !is_dir($parent)) {
                $skipped++;
                continue;
            }
            $stream = $zip->getStream($name);
            if (!$stream) {
                $skipped++;
                continue;
            }
            $out = @fopen($target, 'wb');
            if (!$out) {
                fclose($stream);
                $skipped++;
                continue;
            }
            stream_copy_to_stream($stream, $out);
            fclose($stream);
            fclose($out);
        }
        $zip->close();

        if ($skipped > 0) {
            $warnings[] = '压缩包内有 ' . $skipped . ' 个文件因路径异常或无法写入被跳过。';
        }
        return $warnings;
    }

    /** 抓取 RSS 地址内容（仅允许公网 http/https） */
    private static function fetchUrl(string $url): string
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('服务器未启用 cURL，无法抓取 RSS 地址，请改为上传 RSS 文件。');
        }
        $safe = \wp_link_url_safe($url);
        if ($safe === '') {
            throw new RuntimeException('RSS 地址无效（仅支持公网 http/https 地址）。');
        }
        $ch = curl_init($safe);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_USERAGENT      => 'Wordpowered-Migrator/1.0',
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (!is_string($body) || $body === '') {
            throw new RuntimeException('无法读取 RSS 地址内容，请检查地址或稍后重试。');
        }
        if ($code >= 400) {
            throw new RuntimeException('RSS 地址返回 HTTP ' . $code . '。');
        }
        if (strlen($body) > 20 * 1024 * 1024) {
            throw new RuntimeException('RSS 内容超过 20MB，请改为上传文件。');
        }
        return $body;
    }

    // ===== 文件扫描与格式识别 =====

    /** @return string[] 相对路径 */
    private static function scanFiles(string $dir): array
    {
        $out = [];
        if (!is_dir($dir)) {
            return $out;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );
        $base = strlen(rtrim($dir, '/')) + 1;
        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $rel = str_replace('\\', '/', substr($file->getPathname(), $base));
            if ($rel === '' || str_starts_with($rel, '__MACOSX/') || basename($rel) === '.DS_Store') {
                continue;
            }
            $out[] = $rel;
            if (count($out) >= 20000) {
                break;
            }
        }
        sort($out);
        return $out;
    }

    /**
     * @return array{0: string, 1: string[]} [kind, 提示]
     */
    private static function detectKind(array $files, string $dir, string $source): array
    {
        $kinds = ['wordpress' => [], 'typecho' => [], 'rss' => [], 'json' => [], 'md' => [], 'db' => []];

        foreach ($files as $rel) {
            $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
            if (in_array($ext, ['xml', 'rss', 'txt'], true)) {
                $head = self::readHead($dir . '/' . $rel);
                if (stripos($head, 'wp:wxr_version') !== false || stripos($head, 'wordpress.org/export/') !== false) {
                    $kinds['wordpress'][] = $rel;
                } elseif (stripos($head, '<typecho') !== false) {
                    $kinds['typecho'][] = $rel;
                } elseif (stripos($head, '<rss') !== false || stripos($head, '<feed') !== false) {
                    $kinds['rss'][] = $rel;
                }
            } elseif ($ext === 'json') {
                $kinds['json'][] = $rel;
            } elseif (in_array($ext, ['md', 'markdown'], true)) {
                $kinds['md'][] = $rel;
            } elseif (in_array($ext, ['db', 'sql'], true)) {
                $kinds['db'][] = $rel;
            }
        }

        $notes = [];
        switch ($source) {
            case 'wordpress':
                if (!$kinds['wordpress']) {
                    throw new RuntimeException('未找到 WordPress 导出文件（.xml）。请在 WordPress 后台「工具 → 导出」下载后上传。');
                }
                return ['wordpress', $notes];

            case 'halo':
                if ($kinds['json']) {
                    return ['halo', $notes];
                }
                if ($kinds['md']) {
                    return ['markdown', $notes];
                }
                throw new RuntimeException('未找到 Halo 导出的 JSON 或 Markdown 文件。Halo 的 .db 数据库备份无法直接读取，请先在 Halo 后台导出文章（Markdown / JSON）。');

            case 'hexo':
                if (!$kinds['md']) {
                    throw new RuntimeException('未找到 Markdown 文件（.md）。请打包 Hexo 的 source/_posts 目录为 zip 后上传。');
                }
                return ['markdown', $notes];

            case 'typecho':
                if ($kinds['typecho']) {
                    return ['typecho', $notes];
                }
                if ($kinds['rss']) {
                    $notes[] = '未找到 Typecho 原生备份，已按 RSS / XML 结构解析。';
                    return ['rss', $notes];
                }
                throw new RuntimeException('未找到 Typecho 备份文件（.xml）。');

            case 'rss':
                if (!$kinds['rss']) {
                    throw new RuntimeException('未找到 RSS / Atom 文件，请上传 .xml 或 .rss 文件。');
                }
                return ['rss', $notes];

            default:
                if ($kinds['wordpress']) {
                    return ['wordpress', $notes];
                }
                if ($kinds['typecho']) {
                    return ['typecho', $notes];
                }
                if ($kinds['json']) {
                    return ['halo', $notes];
                }
                if ($kinds['md']) {
                    return ['markdown', $notes];
                }
                if ($kinds['rss']) {
                    return ['rss', $notes];
                }
                if ($kinds['db']) {
                    throw new RuntimeException('检测到数据库文件（.db / .sql），无法直接读取。请在原博客后台导出 XML / JSON / Markdown，或使用 RSS 地址迁移。');
                }
                throw new RuntimeException('无法识别备份格式。支持 WordPress（WXR）、Halo（JSON / Markdown）、Hexo（Markdown）、Typecho（XML）与 RSS / Atom。');
        }
    }

    /** 按类型挑选第一个匹配的 XML 文件 */
    private static function pickXmlFile(string $dir, array $files, string $kind): string
    {
        foreach ($files as $rel) {
            if (!in_array(strtolower(pathinfo($rel, PATHINFO_EXTENSION)), ['xml', 'rss', 'txt'], true)) {
                continue;
            }
            $head = self::readHead($dir . '/' . $rel);
            if ($kind === 'wordpress' && (stripos($head, 'wp:wxr_version') !== false || stripos($head, 'wordpress.org/export/') !== false)) {
                return $rel;
            }
            if ($kind === 'typecho' && stripos($head, '<typecho') !== false) {
                return $rel;
            }
            if ($kind === 'rss' && (stripos($head, '<rss') !== false || stripos($head, '<feed') !== false)) {
                return $rel;
            }
        }
        throw new RuntimeException('没有找到可解析的 XML 文件。');
    }

    private static function readHead(string $path, int $bytes = 32768): string
    {
        $fp = @fopen($path, 'rb');
        if (!$fp) {
            return '';
        }
        $data = fread($fp, $bytes);
        fclose($fp);
        return (string)$data;
    }

    // ===== 解析入口 =====

    private static function analyze(string $dir, array $files, string $kind): array
    {
        switch ($kind) {
            case 'wordpress':
                $data = self::parseWxr($dir . '/' . self::pickXmlFile($dir, $files, 'wordpress'));
                break;
            case 'typecho':
                $data = self::parseFeedDocument($dir . '/' . self::pickXmlFile($dir, $files, 'typecho'), 'typecho');
                break;
            case 'rss':
                $data = self::parseFeedDocument($dir . '/' . self::pickXmlFile($dir, $files, 'rss'), 'rss');
                break;
            case 'halo':
                $jsonFile = '';
                foreach ($files as $f) {
                    if (strtolower(pathinfo($f, PATHINFO_EXTENSION)) !== 'json') {
                        continue;
                    }
                    if ($jsonFile === '' || stripos(basename($f), 'halo') !== false) {
                        $jsonFile = $f;
                    }
                    if (stripos(basename($f), 'halo') !== false) {
                        break;
                    }
                }
                if ($jsonFile === '') {
                    throw new RuntimeException('未找到 JSON 数据文件。');
                }
                $data = self::parseHaloJson($dir . '/' . $jsonFile);
                break;
            default:
                $data = self::parseMarkdownFiles($dir, $files);
                break;
        }

        $labels = [
            'wordpress' => 'WordPress',
            'typecho'   => 'Typecho',
            'rss'       => 'RSS / Atom',
            'halo'      => 'Halo',
            'markdown'  => 'Markdown（Hexo / Halo）',
        ];
        $data['source'] = $kind;
        $data['source_label'] = $labels[$kind] ?? $kind;
        $data['images'] = self::collectImages($dir, $files);

        foreach ($data['posts'] as &$post) {
            if (empty($post['excerpt'])) {
                $post['excerpt'] = \excerpt((string)$post['content'], 150);
            }
        }
        unset($post);

        return $data;
    }

    private static function newData(): array
    {
        return [
            'posts'      => [],
            'pages'      => [],
            'categories' => [],
            'tags'       => [],
            'images'     => [],
            'warnings'   => [],
        ];
    }

    private static function buildPreview(array $data): array
    {
        $comments = 0;
        $samples = [];
        foreach ($data['posts'] as $post) {
            $comments += count($post['comments'] ?? []);
            if (count($samples) < 8) {
                $samples[] = (string)$post['title'];
            }
        }

        return [
            'token'        => '',
            'source'       => (string)$data['source'],
            'source_label' => (string)$data['source_label'],
            'file_name'    => (string)($data['file_name'] ?? ''),
            'counts'       => [
                'posts'      => count($data['posts']),
                'pages'      => count($data['pages']),
                'categories' => count($data['categories']),
                'tags'       => count($data['tags']),
                'comments'   => $comments,
                'images'     => count($data['images']),
            ],
            'samples'      => $samples,
            'warnings'     => array_values(array_unique($data['warnings'])),
        ];
    }

    // ===== WordPress（WXR） =====

    private static function parseWxr(string $file): array
    {
        $dom = self::loadXml($file);
        if ($dom === null) {
            throw new RuntimeException('WordPress 导出文件 XML 解析失败，文件可能不完整。');
        }
        $xp = new \DOMXPath($dom);
        $items = $xp->query('//*[local-name()="item"]');
        $data = self::newData();
        $ignored = 0;

        foreach ($items as $item) {
            if (!$item instanceof DOMElement) {
                continue;
            }
            $type = self::childText($item, 'post_type');
            if ($type === '') {
                $type = 'post';
            }
            if (!in_array($type, ['post', 'page'], true)) {
                $ignored++;
                continue;
            }

            $title = self::childText($item, 'title');
            $content = self::contentEncoded($item);
            if ($content === '') {
                $content = self::childText($item, 'description');
            }
            $content = self::cleanHtml($content);

            $statusRaw = strtolower(self::childText($item, 'status'));
            $status = in_array($statusRaw, ['publish', 'published'], true) ? 'published' : 'draft';
            $publishedAt = self::normalizeDate(
                self::childText($item, 'post_date') ?: self::childText($item, 'pubDate')
            );
            $slug = rawurldecode(self::childText($item, 'post_name'));
            $excerpt = self::excerptEncoded($item);
            $comments = self::parseWxrComments($item);

            [$categories, $tags] = self::parseFeedCategories($item);

            if ($type === 'page') {
                $data['pages'][] = [
                    'title'        => $title !== '' ? $title : '未命名页面',
                    'slug'         => $slug,
                    'content'      => $content,
                    'status'       => $status,
                    'published_at' => $publishedAt,
                ];
                continue;
            }

            $category = null;
            if ($categories) {
                $category = self::addCategory($data, $categories[0]['name'], $categories[0]['slug']);
            }
            $tagList = [];
            foreach ($tags as $tag) {
                $tagList[] = self::addTag($data, $tag['name'], $tag['slug']);
            }

            $data['posts'][] = [
                'title'        => $title !== '' ? $title : '未命名文章',
                'slug'         => $slug,
                'content'      => $content,
                'excerpt'      => $excerpt,
                'status'       => $status,
                'published_at' => $publishedAt,
                'category'     => $category,
                'category_slug' => $category['slug'] ?? '',
                'tags'         => array_values($tagList),
                'comments'     => $comments,
            ];
        }

        if ($ignored > 0) {
            $data['warnings'][] = '已忽略 ' . $ignored . ' 个非文章条目（附件、菜单、自定义类型等）。';
        }
        return $data;
    }

    private static function parseWxrComments(DOMElement $item): array
    {
        $comments = [];
        foreach (self::children($item, 'comment') as $node) {
            $approved = strtolower(self::childText($node, 'comment_approved'));
            if (!in_array($approved, ['1', 'approved'], true)) {
                continue;
            }
            $content = self::cleanComment(self::childText($node, 'comment_content'));
            if ($content === '') {
                continue;
            }
            $comments[] = [
                'author'     => self::childText($node, 'comment_author'),
                'email'      => self::childText($node, 'comment_author_email'),
                'content'    => $content,
                'created_at' => self::normalizeDate(self::childText($node, 'comment_date')),
            ];
        }
        return $comments;
    }

    // ===== Typecho / RSS / Atom =====

    private static function parseFeedDocument(string $file, string $kind): array
    {
        $dom = self::loadXml($file);
        if ($dom === null) {
            throw new RuntimeException(($kind === 'typecho' ? 'Typecho 备份' : 'RSS') . ' XML 解析失败，文件可能不完整。');
        }
        $xp = new \DOMXPath($dom);
        $items = $xp->query('//*[local-name()="item"]');
        $isAtom = false;
        if ($items->length === 0) {
            $items = $xp->query('//*[local-name()="entry"]');
            $isAtom = true;
        }
        if ($items->length === 0) {
            throw new RuntimeException('XML 中没有找到文章条目（item / entry）。');
        }

        $data = self::newData();
        foreach ($items as $item) {
            if (!$item instanceof DOMElement) {
                continue;
            }
            $title = self::childText($item, 'title');
            $content = self::contentEncoded($item);
            if ($content === '') {
                $content = self::childText($item, 'content');
            }
            if ($content === '') {
                $content = self::childText($item, 'summary');
            }
            if ($content === '') {
                $content = self::childText($item, 'description');
            }
            $content = self::cleanHtml($content);
            if ($content === '' && $title === '') {
                continue;
            }

            $link = self::feedLink($item, $isAtom);
            $slug = self::slugFromLink($link);
            $publishedAt = self::normalizeDate(
                self::childText($item, 'pubDate')
                ?: self::childText($item, 'published')
                ?: self::childText($item, 'updated')
                ?: self::childText($item, 'date')
            );
            $excerpt = self::childText($item, 'excerpt');
            [$categories, $tags] = self::parseFeedCategories($item);

            $category = null;
            if ($categories) {
                $category = self::addCategory($data, $categories[0]['name'], $categories[0]['slug']);
            }
            $tagList = [];
            foreach ($tags as $tag) {
                $tagList[] = self::addTag($data, $tag['name'], $tag['slug']);
            }

            $data['posts'][] = [
                'title'         => $title !== '' ? $title : '未命名文章',
                'slug'          => $slug,
                'content'       => $content,
                'excerpt'       => $excerpt,
                'status'        => 'published',
                'published_at'  => $publishedAt,
                'category'      => $category,
                'category_slug' => $category['slug'] ?? '',
                'tags'          => array_values($tagList),
                'comments'      => [],
            ];
        }
        return $data;
    }

    private static function feedLink(DOMElement $item, bool $isAtom): string
    {
        if ($isAtom) {
            $fallback = '';
            foreach (self::children($item, 'link') as $link) {
                $href = trim($link->getAttribute('href'));
                if ($href === '') {
                    continue;
                }
                $rel = $link->getAttribute('rel');
                if ($rel === '' || $rel === 'alternate') {
                    return $href;
                }
                if ($fallback === '') {
                    $fallback = $href;
                }
            }
            return $fallback;
        }
        $link = self::childText($item, 'link');
        if ($link === '') {
            $link = $item->getAttribute('about');
        }
        return $link;
    }

    private static function slugFromLink(string $link): string
    {
        $path = (string)parse_url($link, PHP_URL_PATH);
        $seg = basename(rtrim($path, '/'));
        $seg = preg_replace('/\.(html?|php|aspx?)$/i', '', $seg) ?? $seg;
        return $seg !== '' ? rawurldecode($seg) : '';
    }

    /**
     * 解析 item 下的 category 元素。
     *
     * @return array{0: array<int, array{name: string, slug: string}>, 1: array<int, array{name: string, slug: string}>}
     */
    private static function parseFeedCategories(DOMElement $item): array
    {
        $categories = [];
        $tags = [];
        foreach (self::children($item, 'category') as $node) {
            $name = trim($node->textContent);
            $term = trim($node->getAttribute('term'));
            if ($name === '') {
                $name = $term;
            }
            if ($name === '') {
                continue;
            }
            $domain = strtolower($node->getAttribute('domain'));
            $slug = $node->getAttribute('nicename') ?: $term;
            if ($domain === 'post_tag' || $domain === 'tag') {
                $tags[] = ['name' => $name, 'slug' => $slug];
            } elseif ($domain === 'category' || $domain === '') {
                // 没有 domain 的 RSS 分类更接近标签
                if ($domain === '') {
                    $tags[] = ['name' => $name, 'slug' => $slug];
                } else {
                    $categories[] = ['name' => $name, 'slug' => $slug];
                }
            }
        }
        return [$categories, $tags];
    }

    // ===== Halo（JSON） =====

    private static function parseHaloJson(string $file): array
    {
        $raw = (string)file_get_contents($file);
        $json = json_decode($raw, true);
        if (!is_array($json)) {
            throw new RuntimeException('JSON 解析失败，文件可能不是有效的 Halo 导出。');
        }

        $postsRaw = $json['posts'] ?? $json['contents'] ?? null;
        if (!is_array($postsRaw) && isset($json['data']) && is_array($json['data'])) {
            $postsRaw = $json['data']['posts'] ?? $json['data']['contents'] ?? $json['data'];
        }
        if (!is_array($postsRaw) && self::isList($json)) {
            $postsRaw = $json;
        }
        if (!is_array($postsRaw)) {
            throw new RuntimeException('JSON 中没有找到文章列表（posts / contents）。');
        }

        $data = self::newData();

        foreach (($json['categories'] ?? []) as $cat) {
            if (is_array($cat) && !empty($cat['name'])) {
                self::addCategory($data, (string)$cat['name'], (string)($cat['slug'] ?? ''));
            }
        }
        foreach (($json['tags'] ?? []) as $tag) {
            if (is_array($tag) && !empty($tag['name'])) {
                self::addTag($data, (string)$tag['name'], (string)($tag['slug'] ?? ''));
            }
        }

        foreach ($postsRaw as $item) {
            if (!is_array($item)) {
                continue;
            }
            $title = trim((string)($item['title'] ?? ($item['spec']['title'] ?? '')));
            $html = (string)($item['content'] ?? $item['html'] ?? ($item['spec']['content'] ?? ''));
            $markdown = (string)($item['contentRaw'] ?? $item['originalContent'] ?? $item['markdown'] ?? ($item['spec']['contentRaw'] ?? ''));
            if ($markdown !== '') {
                $content = Markdown::parse($markdown);
            } else {
                $content = self::cleanHtml($html);
            }
            if ($content === '' && $title === '') {
                continue;
            }

            $slug = (string)($item['slug'] ?? $item['name'] ?? ($item['metadata']['name'] ?? ($item['spec']['slug'] ?? '')));
            $statusRaw = $item['status'] ?? ($item['spec']['status'] ?? '');
            if (is_array($statusRaw)) {
                $statusRaw = $statusRaw['phase'] ?? $statusRaw['value'] ?? '';
            }
            $statusRaw = strtolower((string)$statusRaw);
            $status = in_array($statusRaw, ['draft', 'drafting', 'intend', 'private', 'hidden'], true) ? 'draft' : 'published';

            $date = $item['createTime'] ?? $item['createdAt'] ?? $item['publishTime'] ?? $item['publishedAt']
                ?? ($item['spec']['publishTime'] ?? ($item['spec']['creationTimestamp'] ?? ''));
            $publishedAt = self::normalizeDate(is_scalar($date) ? (string)$date : '');

            $catList = $item['categories'] ?? ($item['spec']['categories'] ?? []);
            $tagList = $item['tags'] ?? ($item['spec']['tags'] ?? []);
            $categories = self::listFromValue($catList);
            $tags = self::listFromValue($tagList);

            $category = null;
            if ($categories) {
                $category = self::addCategory($data, $categories[0]['name'], $categories[0]['slug'] ?? '');
            }
            $postTags = [];
            foreach ($tags as $tag) {
                $postTags[] = self::addTag($data, $tag['name'], $tag['slug'] ?? '');
            }

            $cover = (string)($item['cover'] ?? $item['thumbnail'] ?? ($item['spec']['cover'] ?? ''));
            $excerpt = trim((string)($item['excerpt'] ?? ($item['spec']['excerpt'] ?? '')));

            $data['posts'][] = [
                'title'         => $title !== '' ? $title : '未命名文章',
                'slug'          => $slug,
                'content'       => $content,
                'excerpt'       => $excerpt,
                'status'        => $status,
                'published_at'  => $publishedAt,
                'category'      => $category,
                'category_slug' => $category['slug'] ?? '',
                'tags'          => array_values($postTags),
                'comments'      => [],
                'cover'         => $cover,
            ];
        }

        if (!$data['posts']) {
            throw new RuntimeException('JSON 中没有可导入的文章数据。');
        }
        return $data;
    }

    // ===== Markdown（Hexo / Halo） =====

    private static function parseMarkdownFiles(string $dir, array $files): array
    {
        $data = self::newData();
        $skip = ['/(^|\/)readme\.md$/i', '/(^|\/)node_modules\//i', '/(^|\/)scaffolds\//i', '/(^|\/)themes\//i'];

        foreach ($files as $rel) {
            if (!preg_match('/\.(md|markdown)$/i', $rel)) {
                continue;
            }
            foreach ($skip as $pattern) {
                if (preg_match($pattern, $rel)) {
                    continue 2;
                }
            }

            $text = (string)file_get_contents($dir . '/' . $rel);
            $text = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text;
            [$meta, $body] = self::parseFrontMatter($text);

            $isPage = (bool)preg_match('~(^|/)pages?/~i', $rel);
            $base = pathinfo($rel, PATHINFO_FILENAME);
            $slugOverride = '';
            if (!$isPage && strtolower($base) === 'index' && stripos($rel, '_posts/') === false) {
                $parent = basename(dirname($rel));
                if ($parent !== '.' && $parent !== '' && $parent !== 'source') {
                    $isPage = true;
                    $slugOverride = $parent;
                }
            }
            if ($isPage && $slugOverride === '' && strtolower($base) === 'index') {
                continue;
            }

            $title = trim((string)($meta['title'] ?? ''));
            if ($title === '') {
                $title = $slugOverride !== '' ? $slugOverride : preg_replace('/^\d{4}-\d{2}-\d{2}-/', '', $base);
            }
            $title = $title !== '' ? $title : '未命名文章';

            $slug = trim((string)($meta['slug'] ?? ''));
            if ($slug === '') {
                $slug = $slugOverride !== '' ? $slugOverride : (string)preg_replace('/^\d{4}-\d{2}-\d{2}-/', '', $base);
            }

            $isDraft = in_array(strtolower((string)($meta['draft'] ?? '')), ['true', '1', 'yes'], true)
                || in_array(strtolower((string)($meta['published'] ?? 'true')), ['false', '0', 'no'], true)
                || strtolower((string)($meta['status'] ?? '')) === 'draft'
                || stripos($rel, '/drafts/') !== false;

            $dateValue = $meta['date'] ?? $meta['published_at'] ?? $meta['updated'] ?? '';
            if (is_array($dateValue)) {
                $dateValue = reset($dateValue) ?: '';
            }
            $fileTime = (int)@filemtime($dir . '/' . $rel);
            $publishedAt = self::normalizeDate((string)$dateValue, date('Y-m-d H:i:s', $fileTime > 0 ? $fileTime : time()));

            $content = Markdown::parse($body);
            $excerpt = trim((string)($meta['excerpt'] ?? $meta['description'] ?? ''));
            $cover = trim((string)($meta['cover'] ?? $meta['photo'] ?? $meta['thumbnail'] ?? $meta['banner'] ?? ''));

            if ($isPage) {
                $data['pages'][] = [
                    'title'        => $title,
                    'slug'         => $slug,
                    'content'      => $content,
                    'status'       => $isDraft ? 'draft' : 'published',
                    'published_at' => $publishedAt,
                ];
                continue;
            }

            $category = null;
            $categories = self::listFromValue($meta['categories'] ?? $meta['category'] ?? []);
            if ($categories) {
                $category = self::addCategory($data, $categories[0]['name'], $categories[0]['slug'] ?? '');
            }
            $postTags = [];
            foreach (self::listFromValue($meta['tags'] ?? $meta['tag'] ?? []) as $tag) {
                $postTags[] = self::addTag($data, $tag['name'], $tag['slug'] ?? '');
            }

            $data['posts'][] = [
                'title'         => $title,
                'slug'          => $slug,
                'content'       => $content,
                'excerpt'       => $excerpt,
                'status'        => $isDraft ? 'draft' : 'published',
                'published_at'  => $publishedAt,
                'category'      => $category,
                'category_slug' => $category['slug'] ?? '',
                'tags'          => array_values($postTags),
                'comments'      => [],
                'cover'         => $cover,
            ];
        }

        if (!$data['posts'] && !$data['pages']) {
            throw new RuntimeException('Markdown 文件中没有解析到文章，请确认 front matter（--- 之间）格式正确。');
        }
        return $data;
    }

    /**
     * 解析 Markdown 文件头部 YAML（常用字段子集）。
     *
     * @return array{0: array, 1: string}
     */
    private static function parseFrontMatter(string $text): array
    {
        $meta = ['categories' => [], 'tags' => []];
        if (!preg_match('/^---\s*\n(.*?)\n---\s*(?:\n|$)/s', $text, $m)) {
            return [$meta, $text];
        }
        $lines = preg_split('/\n/', $m[1]) ?: [];
        $currentList = null;

        foreach ($lines as $line) {
            if (preg_match('/^\s*-\s*(.+)$/', $line, $mm) && $currentList !== null) {
                $meta[$currentList][] = ['name' => self::unquote($mm[1])];
                continue;
            }
            if (!preg_match('/^([A-Za-z0-9_\-]+)\s*:\s*(.*)$/', $line, $mm)) {
                continue;
            }
            $key = strtolower($mm[1]);
            $value = trim($mm[2]);
            $currentList = null;

            if (in_array($key, ['tags', 'tag', 'categories', 'category'], true)) {
                $listKey = in_array($key, ['tags', 'tag'], true) ? 'tags' : 'categories';
                $meta[$listKey] = $meta[$listKey] ?? [];
                if ($value === '') {
                    $currentList = $listKey;
                    continue;
                }
                $parts = preg_split('/\s*,\s*/', trim($value, '[]')) ?: [];
                foreach ($parts as $part) {
                    $name = self::unquote(trim($part));
                    if ($name !== '') {
                        $meta[$listKey][] = ['name' => $name];
                    }
                }
                continue;
            }

            $meta[$key] = self::unquote($value);
        }

        $body = ltrim(substr($text, strlen($m[0])));
        return [$meta, $body];
    }

    private static function unquote(string $value): string
    {
        $value = trim($value);
        $len = strlen($value);
        if ($len >= 2) {
            $first = $value[0];
            $last = $value[$len - 1];
            if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                return substr($value, 1, -1);
            }
        }
        return $value;
    }

    // ===== 集合 / 工具 =====

    private static function addCategory(array &$data, string $name, string $slug = ''): array
    {
        $name = trim($name);
        if ($name === '') {
            return ['name' => '', 'slug' => ''];
        }
        $slug = self::slugify($slug !== '' ? $slug : $name);
        if (!isset($data['categories'][$slug])) {
            $data['categories'][$slug] = ['name' => $name, 'slug' => $slug];
        }
        return $data['categories'][$slug];
    }

    private static function addTag(array &$data, string $name, string $slug = ''): array
    {
        $name = trim($name);
        if ($name === '') {
            return ['name' => '', 'slug' => ''];
        }
        $slug = self::slugify($slug !== '' ? $slug : $name);
        if (!isset($data['tags'][$slug])) {
            $data['tags'][$slug] = ['name' => $name, 'slug' => $slug];
        }
        return $data['tags'][$slug];
    }

    /** @return array<int, array{name: string, slug: string}> */
    private static function listFromValue(mixed $value): array
    {
        if (is_string($value)) {
            $parts = preg_split('/\s*,\s*/', $value) ?: [];
            $out = [];
            foreach ($parts as $part) {
                $part = trim($part);
                if ($part !== '') {
                    $out[] = ['name' => $part, 'slug' => ''];
                }
            }
            return $out;
        }
        if (!is_array($value)) {
            return [];
        }
        $out = [];
        foreach ($value as $item) {
            if (is_string($item) || is_numeric($item)) {
                $name = trim((string)$item);
                if ($name !== '') {
                    $out[] = ['name' => $name, 'slug' => ''];
                }
                continue;
            }
            if (is_array($item)) {
                $name = trim((string)($item['name'] ?? $item['displayName'] ?? $item['title'] ?? ($item['metadata']['name'] ?? '')));
                if ($name === '') {
                    continue;
                }
                $slug = (string)($item['slug'] ?? $item['metadata']['name'] ?? '');
                $out[] = ['name' => $name, 'slug' => $slug];
            }
        }
        return $out;
    }

    private static function syncPostTags(int $postId, array $postTags, array $tagIds, array &$result): void
    {
        $ids = [];
        foreach ($postTags as $tag) {
            $slug = (string)($tag['slug'] ?? '');
            $name = (string)($tag['name'] ?? '');
            if ($name === '') {
                continue;
            }
            $slug = self::slugify($slug !== '' ? $slug : $name);
            if (!isset($tagIds[$slug])) {
                $existing = Tag::findBySlug($slug);
                if ($existing) {
                    $tagIds[$slug] = (int)$existing['id'];
                } else {
                    $tagIds[$slug] = Tag::create(['name' => $name, 'slug' => $slug]);
                    $result['tags_created']++;
                }
            }
            $ids[] = $tagIds[$slug];
        }
        Post::syncTags($postId, $ids);
    }

    private static function importImages(array $images, string $filesDir, int $userId, array &$result, array &$copied): array
    {
        $map = [];
        $dir = WP_UPLOADS . '/import/' . date('Y/m');
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            $result['images_failed'] = count($images);
            $result['warnings'][] = '无法创建 uploads/import 目录，图片未导入。';
            return $map;
        }

        $mimes = [
            'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif',
            'webp' => 'image/webp', 'bmp' => 'image/bmp', 'ico' => 'image/x-icon', 'svg' => 'image/svg+xml',
        ];

        foreach ($images as $image) {
            $rel = (string)($image['file'] ?? '');
            $source = $filesDir . '/' . $rel;
            if ($rel === '' || !is_file($source)) {
                continue;
            }
            if ((int)@filesize($source) > self::MAX_IMAGE_BYTES) {
                $result['images_failed']++;
                continue;
            }
            $ext = strtolower(pathinfo($source, PATHINFO_EXTENSION));
            if (!in_array($ext, self::IMAGE_EXT, true)) {
                continue;
            }

            $newName = bin2hex(random_bytes(8)) . '.' . $ext;
            $target = $dir . '/' . $newName;
            if (!@copy($source, $target)) {
                $result['images_failed']++;
                continue;
            }
            $copied[] = $target;

            $relative = 'uploads/import/' . date('Y/m') . '/' . $newName;
            $original = basename($rel);
            Attachment::create([
                'filename' => mb_substr($original, 0, 255),
                'path'     => $relative,
                'mime'     => $mimes[$ext] ?? '',
                'size'     => (int)@filesize($target),
                'user_id'  => $userId,
                'folder_id' => null,
                'tag'      => 'import',
            ]);

            $url = url($relative);
            $map[$original] = $url;
            $encoded = rawurlencode($original);
            if ($encoded !== $original) {
                $map[$encoded] = $url;
            }
            $result['images_imported']++;
        }

        return $map;
    }

    private static function rewriteImageUrls(string $content, array $map): string
    {
        if ($content === '' || !$map) {
            return $content;
        }
        // 长文件名优先，避免 a.jpg 命中 aa.jpg
        uksort($map, fn($a, $b) => strlen((string)$b) <=> strlen((string)$a));

        foreach ($map as $name => $url) {
            $name = (string)$name;
            if ($name === '') {
                continue;
            }
            $quoted = preg_quote($name, '~');
            // 绝对地址
            $content = preg_replace('~https?://[^\s"\'<>()]*' . $quoted . '(?:\?[^\s"\'<>()]*)?~iu', $url, $content) ?? $content;
            // 相对路径 / 根路径
            $content = preg_replace('~(^|[\s"\'=(,;])(?:\.\.?/)?[A-Za-z0-9_\-./\x{4e00}-\x{9fa5}]*' . $quoted . '~iu', '$1' . $url, $content) ?? $content;
        }
        return $content;
    }

    private static function mapCover(string $cover, array $map): string
    {
        $path = (string)parse_url($cover, PHP_URL_PATH);
        $base = rawurldecode(basename($path));
        if ($base !== '' && isset($map[$base])) {
            return $map[$base];
        }
        if (isset($map[$cover])) {
            return $map[$cover];
        }
        foreach ($map as $name => $url) {
            if ($name !== '' && str_contains($cover, (string)$name)) {
                return $url;
            }
        }
        return $cover;
    }

    private static function collectImages(string $dir, array $files): array
    {
        $images = [];
        foreach ($files as $rel) {
            $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
            if (!in_array($ext, self::IMAGE_EXT, true)) {
                continue;
            }
            $size = (int)@filesize($dir . '/' . $rel);
            if ($size > self::MAX_IMAGE_BYTES) {
                continue;
            }
            $images[] = ['file' => $rel, 'name' => basename($rel), 'size' => $size];
            if (count($images) >= self::MAX_IMAGES) {
                break;
            }
        }
        return $images;
    }

    private static function uniqueSlug(string $table, string $base): string
    {
        if (!in_array($table, ['posts', 'pages'], true)) {
            throw new RuntimeException('无效的数据表。');
        }
        $base = self::slugify($base);
        if ($base === '') {
            $base = 'item-' . substr(md5((string)microtime(true)), 0, 6);
        }
        $slug = $base;
        $i = 2;
        while (Database::fetch("SELECT id FROM `$table` WHERE slug = ? LIMIT 1", [$slug]) !== null) {
            $slug = $base . '-' . $i;
            $i++;
            if ($i > 5000) {
                $slug = $base . '-' . bin2hex(random_bytes(3));
                break;
            }
        }
        return $slug;
    }

    private static function slugify(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }
        $text = preg_replace('/[\s_]+/u', '-', $text) ?? $text;
        $text = preg_replace('/[^a-zA-Z0-9\x{4e00}-\x{9fa5}\-]+/u', '-', $text) ?? $text;
        $text = preg_replace('/-+/', '-', $text) ?? $text;
        $text = trim($text, '-');
        if ($text === '') {
            $text = 'item-' . substr(md5((string)microtime(true)), 0, 6);
        }
        return mb_substr($text, 0, 200);
    }

    private static function cleanHtml(string $html): string
    {
        $html = str_replace(["\r\n", "\r"], "\n", $html);
        // 去掉脚本，避免导入源里的脚本在站点执行
        $html = preg_replace('~<script\b[^>]*>.*?</script>~is', '', $html) ?? $html;
        $html = preg_replace('~<script\b[^>]*/?>~i', '', $html) ?? $html;
        return trim($html);
    }

    private static function cleanComment(string $text): string
    {
        $text = preg_replace('~<(script|style)\b[^>]*>.*?</\1>~is', '', $text) ?? $text;
        $text = str_ireplace(['<br>', '<br/>', '<br />', '</p>'], "\n", $text);
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim($text);
    }

    private static function normalizeDate(string $value, ?string $default = null): string
    {
        $value = trim($value);
        $fallback = $default ?: date('Y-m-d H:i:s');
        if ($value === '') {
            return $fallback;
        }
        if (is_numeric($value)) {
            $ts = (float)$value;
            if ($ts > 1000000000000) {
                $ts /= 1000;
            }
            if ($ts > 1000000000) {
                return date('Y-m-d H:i:s', (int)$ts);
            }
        }
        $ts = strtotime($value);
        if ($ts === false) {
            $ts = strtotime(str_replace('/', '-', $value));
        }
        return $ts !== false ? date('Y-m-d H:i:s', $ts) : $fallback;
    }

    private static function loadXml(string $file): ?DOMDocument
    {
        if ((int)@filesize($file) > 104857600) {
            throw new RuntimeException('XML 文件超过 100MB，请拆分后再导入。');
        }
        $raw = (string)file_get_contents($file);
        if ($raw === '') {
            return null;
        }
        $previous = libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $ok = $dom->loadXML($raw, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        return $ok ? $dom : null;
    }

    /** @return DOMElement[] */
    private static function children(DOMElement $parent, string $localName): array
    {
        $out = [];
        foreach ($parent->childNodes as $node) {
            if ($node instanceof DOMElement && $node->localName === $localName) {
                $out[] = $node;
            }
        }
        return $out;
    }

    private static function childText(DOMElement $parent, string $localName): string
    {
        foreach ($parent->childNodes as $node) {
            if ($node instanceof DOMElement && $node->localName === $localName) {
                return trim($node->textContent);
            }
        }
        return '';
    }

    /** content:encoded（排除 excerpt:encoded） */
    private static function contentEncoded(DOMElement $item): string
    {
        foreach ($item->childNodes as $node) {
            if (!$node instanceof DOMElement || $node->localName !== 'encoded') {
                continue;
            }
            if (str_contains((string)$node->namespaceURI, 'excerpt')) {
                continue;
            }
            return trim($node->textContent);
        }
        return '';
    }

    private static function excerptEncoded(DOMElement $item): string
    {
        foreach ($item->childNodes as $node) {
            if ($node instanceof DOMElement && $node->localName === 'encoded' && str_contains((string)$node->namespaceURI, 'excerpt')) {
                return trim($node->textContent);
            }
        }
        return '';
    }

    private static function isList(array $array): bool
    {
        $i = 0;
        foreach ($array as $key => $unused) {
            if ($key !== $i) {
                return false;
            }
            $i++;
        }
        return true;
    }
}
