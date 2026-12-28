<?php
/**
 * 主题管理（含安装、详情设置）
 */

declare(strict_types=1);

use App\Models\Setting;
use App\Models\Menu;
use App\Models\Category;
use App\Models\Tag;
use App\Core\Csrf;

$pageTitle = '主题';

// 扫描主题目录
function scan_themes(): array
{
    $themes = [];
    foreach (glob(WP_THEMES . '/*') as $dir) {
        if (!is_dir($dir)) continue;
        $name = basename($dir);
        $infoFile = $dir . '/theme.json';
        $info = is_file($infoFile) ? json_decode(file_get_contents($infoFile), true) : [];
        $screenshotFile = $dir . '/screenshot.png';
        $themes[] = [
            'slug' => $name,
            'name' => $info['name'] ?? $name,
            'description' => $info['description'] ?? '',
            'author' => $info['author'] ?? '',
            'version' => $info['version'] ?? '1.0.0',
            'website' => $info['website'] ?? '',
            'license' => $info['license'] ?? '',
            'repo' => $info['repo'] ?? '',
            'screenshot' => is_file($screenshotFile) ? url('themes/' . $name . '/screenshot.png') . '?v=' . filemtime($screenshotFile) : '',
            'color_defaults' => is_array($info['color_defaults'] ?? null) ? $info['color_defaults'] : [],
        ];
    }
    return $themes;
}

$themes = scan_themes();
$activeTheme = setting('theme', 'default');

// 处理 POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        flash('error', 'CSRF 校验失败。');
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'activate') {
            Setting::save(['theme' => $_POST['theme'] ?? 'default']);
            flash('success', '主题已切换。');
            redirect('admin/index.php?page=theme');
        }

        if ($action === 'save_ui') {
            $slug = $_POST['theme'] ?? 'default';
            $modules = json_decode((string)($_POST['home_modules'] ?? ''), true);
            if (!is_array($modules)) {
                $modules = [];
            }
            // 清洗：过滤封面图 base64 预览数据，补齐字段
            $clean = [];
            $cleanModuleUrl = static function ($value): string {
                $value = trim((string)$value);
                if ($value === '') {
                    return '';
                }
                if (preg_match('#^https?://#i', $value)
                    || (str_starts_with($value, '/') && !str_starts_with($value, '//'))
                    || preg_match('#^[a-zA-Z0-9_./-]+$#', $value)) {
                    return $value;
                }
                return '';
            };
            foreach ($modules as $m) {
                if (!is_array($m) || empty($m['type'])) {
                    continue;
                }
                $type = (string)$m['type'];
                $settings = isset($m['settings']) && is_array($m['settings']) ? $m['settings'] : [];
                // background 模块的 bg 字段是图片地址，veil 有独立默认色，均不参与通用颜色规范化
                if ($type !== 'background' && $type !== 'veil') {
                    $colorDefaults = ['bg' => '', 'text_color' => '#ffffff', 'color' => '#0f9d76'];
                    foreach ($colorDefaults as $colorKey => $colorDefault) {
                        if (array_key_exists($colorKey, $settings)) {
                            $settings[$colorKey] = normalize_hex_color($settings[$colorKey], $colorDefault);
                        }
                    }
                }
                if ($type === 'cover' && isset($settings['images']) && is_array($settings['images'])) {
                    $imgs = [];
                    foreach ($settings['images'] as $img) {
                        if (is_array($img) && !empty($img['url']) && !str_starts_with((string)$img['url'], 'data:')) {
                            $imgs[] = [
                                'url'      => (string)$img['url'],
                                'title'    => (string)($img['title'] ?? ''),
                                'subtitle' => (string)($img['subtitle'] ?? ''),
                            ];
                        }
                    }
                    $settings['images'] = $imgs;
                }
                if ($type === 'timeline' && isset($settings['items']) && is_array($settings['items'])) {
                    $allowedDirs = ['vertical-down', 'vertical-up', 'horizontal-left', 'horizontal-right'];
                    if (!in_array($settings['direction'] ?? '', $allowedDirs, true)) {
                        $settings['direction'] = 'vertical-down';
                    }
                    $items = [];
                    foreach ($settings['items'] as $item) {
                        if (!is_array($item)) {
                            continue;
                        }
                        $date = trim((string)($item['date'] ?? ''));
                        $title = trim((string)($item['title'] ?? ''));
                        $content = trim((string)($item['content'] ?? ''));
                        if ($date === '' && $title === '' && $content === '') {
                            continue;
                        }
                        $items[] = ['date' => $date, 'title' => $title, 'content' => $content];
                    }
                    $settings['items'] = $items;
                }
                if (in_array($type, ['promise', 'elapsed'], true)) {
                    $dateFields = $type === 'elapsed'
                        ? ['start_date' => '2020-05-31']
                        : ['start_date' => '2020-05-31', 'end_date' => '2030-05-31'];
                    foreach ($dateFields as $dateKey => $dateDefault) {
                        $dateValue = (string)($settings[$dateKey] ?? '');
                        $settings[$dateKey] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateValue) && strtotime($dateValue) !== false ? $dateValue : $dateDefault;
                    }
                    $settings['color'] = normalize_hex_color((string)($settings['color'] ?? ''), '#334537');
                }
                if ($type === 'veil') {
                    $settings['text'] = trim((string)($settings['text'] ?? ''));
                    $settings['color'] = normalize_hex_color((string)($settings['color'] ?? ''), '#c3dfd4');
                    $settings['text_color'] = normalize_hex_color((string)($settings['text_color'] ?? ''), '#334537');
                    $settings['opacity'] = max(0, min(100, (int)($settings['opacity'] ?? 22)));
                    $settings['font_size'] = max(12, min(72, (int)($settings['font_size'] ?? 26)));
                    $settings['align'] = in_array(($settings['align'] ?? 'center'), ['left', 'center', 'right'], true)
                        ? $settings['align']
                        : 'center';
                }
                if ($type === 'about') {
                    $settings['title'] = trim((string)($settings['title'] ?? ''));
                    $settings['links_title'] = trim((string)($settings['links_title'] ?? ''));
                    $settings['image'] = $cleanModuleUrl($settings['image'] ?? '');
                    $settings['article_id'] = max(0, (int)($settings['article_id'] ?? 0));
                    $settings['link_source'] = ($settings['link_source'] ?? 'system') === 'custom' ? 'custom' : 'system';
                    $aboutLinks = [];
                    foreach (($settings['links'] ?? []) as $aboutLink) {
                        if (!is_array($aboutLink)) {
                            continue;
                        }
                        $aboutLinkUrl = $cleanModuleUrl($aboutLink['url'] ?? '');
                        $aboutLinkName = trim((string)($aboutLink['name'] ?? ''));
                        if ($aboutLinkName === '' || $aboutLinkUrl === '') {
                            continue;
                        }
                        $aboutLinks[] = [
                            'name' => $aboutLinkName,
                            'url' => $aboutLinkUrl,
                            'description' => trim((string)($aboutLink['description'] ?? '')),
                        ];
                    }
                    $settings['links'] = $aboutLinks;
                }
                if ($type === 'github-profile') {
                    $settings['avatar'] = $cleanModuleUrl($settings['avatar'] ?? '');
                    $settings['profile_url'] = $cleanModuleUrl($settings['profile_url'] ?? '');
                    $websites = [];
                    foreach (($settings['websites'] ?? []) as $website) {
                        if (!is_array($website)) {
                            continue;
                        }
                        $websiteUrl = $cleanModuleUrl($website['url'] ?? '');
                        if ($websiteUrl === '') {
                            continue;
                        }
                        $websites[] = ['title' => trim((string)($website['title'] ?? '')), 'url' => $websiteUrl];
                    }
                    $settings['websites'] = $websites;
                    $repositories = [];
                    foreach (($settings['repositories'] ?? []) as $repository) {
                        if (!is_array($repository)) {
                            continue;
                        }
                        $repositories[] = [
                            'name' => trim((string)($repository['name'] ?? '')),
                            'url' => $cleanModuleUrl($repository['url'] ?? ''),
                            'description' => trim((string)($repository['description'] ?? '')),
                            'language' => trim((string)($repository['language'] ?? '')),
                            'stars' => max(0, (int)($repository['stars'] ?? 0)),
                            'forks' => max(0, (int)($repository['forks'] ?? 0)),
                        ];
                    }
                    $settings['repositories'] = $repositories;
                }
                if ($type === 'seasons') {
                    $settings['auto_seasons'] = !empty($settings['auto_seasons']) ? 1 : 0;
                    $settings['columns'] = max(1, min(3, (int)($settings['columns'] ?? 3)));
                    $settings['radius'] = max(0, min(40, (int)($settings['radius'] ?? 18)));
                    foreach (['spring' => '春', 'summer' => '夏', 'autumn' => '秋', 'winter' => '冬'] as $seasonKey => $seasonLabel) {
                        $settings[$seasonKey . '_label'] = trim((string)($settings[$seasonKey . '_label'] ?? '')) ?: $seasonLabel;
                        $settings[$seasonKey . '_image'] = $cleanModuleUrl($settings[$seasonKey . '_image'] ?? '');
                        $settings[$seasonKey . '_category'] = max(0, (int)($settings[$seasonKey . '_category'] ?? 0));
                    }
                }
                if ($type === 'letter-comments') {
                    $commentIds = array_values(array_unique(array_filter(array_map('intval', (array)($settings['comment_ids'] ?? [])))));
                    $settings['comment_ids'] = $commentIds;
                }
                if ($type === 'calendar') {
                    $settings['title'] = trim((string)($settings['title'] ?? ''));
                    $settings['show_post_dots'] = !isset($settings['show_post_dots']) || !empty($settings['show_post_dots']) ? 1 : 0;
                }
                if ($type === 'sticky-posts') {
                    $settings['title'] = trim((string)($settings['title'] ?? ''));
                    $settings['post_ids'] = array_values(array_unique(array_filter(array_map('intval', (array)($settings['post_ids'] ?? [])))));
                    $settings['count'] = max(1, min(20, (int)($settings['count'] ?? 5)));
                }
                if ($type === 'friend-links') {
                    $settings['title'] = trim((string)($settings['title'] ?? ''));
                    $settings['source'] = ($settings['source'] ?? 'system') === 'custom' ? 'custom' : 'system';
                    $settings['count'] = max(1, min(30, (int)($settings['count'] ?? 8)));
                    $customLinks = [];
                    foreach (($settings['links'] ?? []) as $cl) {
                        if (!is_array($cl)) continue;
                        $clName = trim((string)($cl['name'] ?? ''));
                        $clUrl = $cleanModuleUrl($cl['url'] ?? '');
                        if ($clName === '' || $clUrl === '') continue;
                        $customLinks[] = [
                            'name' => $clName,
                            'url' => $clUrl,
                            'avatar' => $cleanModuleUrl($cl['avatar'] ?? ''),
                        ];
                    }
                    $settings['links'] = $customLinks;
                }
                if ($type === 'comment-scroll') {
                    $settings['title'] = trim((string)($settings['title'] ?? ''));
                    $settings['comment_ids'] = array_values(array_unique(array_filter(array_map('intval', (array)($settings['comment_ids'] ?? [])))));
                    $settings['direction'] = (($settings['direction'] ?? 'ltr') === 'rtl') ? 'rtl' : 'ltr';
                    $settings['speed'] = max(10, min(300, (int)($settings['speed'] ?? 65)));
                    $settings['font_size'] = max(12, min(40, (int)($settings['font_size'] ?? 18)));
                    $scrollCustom = str_replace(["\r\n", "\r"], "\n", (string)($settings['custom_text'] ?? ''));
                    $scrollLines = [];
                    foreach (explode("\n", $scrollCustom) as $scrollLine) {
                        $scrollLine = trim($scrollLine);
                        if ($scrollLine === '') {
                            continue;
                        }
                        $scrollLines[] = mb_substr($scrollLine, 0, 120);
                        if (count($scrollLines) >= 80) {
                            break;
                        }
                    }
                    $settings['custom_text'] = implode("\n", $scrollLines);
                }
                $clean[] = [
                    'id'       => !empty($m['id']) ? (string)$m['id'] : ($type . '-' . substr(md5(uniqid('', true)), 0, 6)),
                    'type'     => $type,
                    'hidden'   => !empty($m['hidden']) ? 1 : 0,
                    'settings' => $settings,
                ];
            }
            Setting::save([
                'theme_' . $slug . '_home_modules' => json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
            flash('success', '首页模块已保存。');
            redirect('admin/index.php?page=theme&theme=' . urlencode($slug) . '&tab=ui');
        }

        if ($action === 'save_color') {
            $slug = $_POST['theme'] ?? 'default';
            $colorSettings = [
                'theme_' . $slug . '_color_header' => normalize_hex_color($_POST['color_header'] ?? '', '#ffffff'),
                'theme_' . $slug . '_color_footer' => normalize_hex_color($_POST['color_footer'] ?? '', '#ffffff'),
                'theme_' . $slug . '_color_bg' => normalize_hex_color($_POST['color_bg'] ?? '', '#f7f8fa'),
                'theme_' . $slug . '_gray_mode' => isset($_POST['gray_mode']) ? '1' : '0',
            ];
            if ($slug === 'qingyue') {
                $colorSettings['theme_qingyue_color_header_text'] = normalize_hex_color($_POST['color_header_text'] ?? '', '#506555');
                $colorSettings['theme_qingyue_color_footer_text'] = normalize_hex_color($_POST['color_footer_text'] ?? '', '#506555');
                $colorSettings['theme_qingyue_color_post_title'] = normalize_hex_color($_POST['color_post_title'] ?? '', '#232f27');
            }
            Setting::save($colorSettings);
            flash('success', '颜色设置已保存。');
            redirect('admin/index.php?page=theme&theme=' . urlencode($slug) . '&tab=color');
        }

        // 双栏主题专属设置
        if ($action === 'save_twocol_settings') {
            $position = ($_POST['sidebar_position'] ?? 'right') === 'left' ? 'left' : 'right';
            $panelRadius = max(0, min(30, (int)($_POST['panel_radius'] ?? 4)));
            Setting::save([
                'theme_twocol_sidebar_position' => $position,
                'theme_twocol_panel_radius' => (string)$panelRadius,
            ]);
            flash('success', '双栏设置已保存。');
            redirect('admin/index.php?page=theme&theme=twocol&tab=settings');
        }

        // 朋友圈主题专属设置
        if ($action === 'save_moments_settings') {
            $slug = $_POST['theme'] ?? 'moments';
            $width = (int)($_POST['panel_width'] ?? 680);
            if ($width < 480) { $width = 480; }
            if ($width > 1400) { $width = 1400; }
            $shadow = $_POST['shadow'] ?? 'medium';
            if (!in_array($shadow, ['none', 'light', 'medium', 'strong'], true)) {
                $shadow = 'medium';
            }
            Setting::save([
                'theme_' . $slug . '_show_cover'   => isset($_POST['show_cover']) ? '1' : '0',
                'theme_' . $slug . '_show_author'  => isset($_POST['show_author']) ? '1' : '0',
                'theme_' . $slug . '_divider'      => isset($_POST['divider']) ? '1' : '0',
                'theme_' . $slug . '_show_footer'  => isset($_POST['show_footer']) ? '1' : '0',
                'theme_' . $slug . '_panel_width'  => (string)$width,
                'theme_' . $slug . '_shadow'       => $shadow,
            ]);
            flash('success', '朋友圈设置已保存。');
            redirect('admin/index.php?page=theme&theme=' . urlencode($slug) . '&tab=settings');
        }

        if ($action === 'install' && !empty($_FILES['theme_zip'])) {
            $file = $_FILES['theme_zip'];
            try {
                if ($file['error'] !== UPLOAD_ERR_OK || !str_ends_with(strtolower($file['name']), '.zip')) {
                    throw new RuntimeException('请上传有效的 .zip 主题压缩包。');
                }
                install_theme_zip($file['tmp_name']);
            } catch (RuntimeException $e) {
                flash('error', $e->getMessage());
            }
            redirect('admin/index.php?page=theme');
        }

        if ($action === 'install_github') {
            $tmpZip = null;
            try {
                $tmpZip = download_github_theme(trim((string)($_POST['theme_github'] ?? '')));
                install_theme_zip($tmpZip);
            } catch (RuntimeException $e) {
                flash('error', $e->getMessage());
            } finally {
                if ($tmpZip !== null && is_file($tmpZip)) {
                    @unlink($tmpZip);
                }
            }
            redirect('admin/index.php?page=theme');
        }
    }
    redirect('admin/index.php?page=theme');
}

function find_theme_root(string $dir): ?string
{
    // 当前目录就有 theme.json
    if (is_file($dir . '/theme.json')) {
        return $dir;
    }
    // 递归查找子目录（最多 3 层）
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($iterator as $file) {
        if ($file->getFilename() === 'theme.json') {
            return dirname($file->getPathname());
        }
    }
    return null;
}

/** 从 ZIP 文件安装主题，本地与 GitHub 安装共用 */
function install_theme_zip(string $zipPath): void
{
    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) {
        throw new RuntimeException('无法解压 zip 文件。');
    }
    $tmpDir = sys_get_temp_dir() . '/wp_theme_' . uniqid();
    if (!mkdir($tmpDir, 0755, true) && !is_dir($tmpDir)) {
        $zip->close();
        throw new RuntimeException('无法创建主题临时目录。');
    }

    try {
        if (!$zip->extractTo($tmpDir)) {
            $zip->close();
            throw new RuntimeException('无法解压 zip 文件。');
        }
        $zip->close();

        $themeRoot = find_theme_root($tmpDir);
        if ($themeRoot === null) {
            throw new RuntimeException('压缩包内未找到 theme.json，请确认是有效的主题包。');
        }
        $slug = basename($themeRoot);
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $slug)) {
            throw new RuntimeException('主题目录名称无效，仅支持字母、数字、下划线与短横线。');
        }
        $dest = WP_THEMES . '/' . $slug;
        if (is_dir($dest)) {
            throw new RuntimeException('主题「' . $slug . '」已存在。');
        }
        if (!rename($themeRoot, $dest)) {
            throw new RuntimeException('主题安装失败，请检查 themes 目录写入权限。');
        }
        flash('success', '主题安装成功：' . $slug);
    } finally {
        remove_theme_temp_dir($tmpDir);
    }
}

function remove_theme_temp_dir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $item) {
        $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    @rmdir($dir);
}

/** 下载 GitHub 仓库默认分支的 ZIP，返回临时文件路径 */
function download_github_theme(string $repoUrl): string
{
    $parts = parse_url($repoUrl);
    $host = strtolower((string)($parts['host'] ?? ''));
    $segments = array_values(array_filter(explode('/', (string)($parts['path'] ?? '')), 'strlen'));
    if (($parts['scheme'] ?? '') !== 'https' || !in_array($host, ['github.com', 'www.github.com'], true) || count($segments) !== 2) {
        throw new RuntimeException('请输入有效的 GitHub 仓库地址，例如 https://github.com/owner/theme');
    }
    $owner = rawurldecode($segments[0]);
    $repo = preg_replace('/\.git$/i', '', rawurldecode($segments[1]));
    if (!preg_match('/^[A-Za-z0-9_.-]+$/', $owner) || !preg_match('/^[A-Za-z0-9_.-]+$/', $repo)) {
        throw new RuntimeException('GitHub 仓库地址无效。');
    }

    // 优先读取仓库默认分支；API 不可用时回退尝试 main / master
    $defaultBranch = '';
    try {
        $api = theme_http_get('https://api.github.com/repos/' . rawurlencode($owner) . '/' . rawurlencode($repo));
        if ($api['status'] === 200) {
            $info = json_decode($api['body'], true);
            $candidate = (string)($info['default_branch'] ?? '');
            if (preg_match('#^[A-Za-z0-9._/-]+$#', $candidate) && !str_contains($candidate, '..')) {
                $defaultBranch = $candidate;
            }
        }
    } catch (RuntimeException $e) {
        $defaultBranch = '';
    }

    foreach (array_unique(array_filter([$defaultBranch, 'main', 'master'])) as $branch) {
        $branchPath = implode('/', array_map('rawurlencode', explode('/', $branch)));
        $zipUrl = 'https://codeload.github.com/' . rawurlencode($owner) . '/' . rawurlencode($repo) . '/zip/refs/heads/' . $branchPath;
        $tmpZip = tempnam(sys_get_temp_dir(), 'wp_github_');
        if ($tmpZip === false) {
            throw new RuntimeException('无法创建下载临时文件。');
        }
        $response = theme_http_get($zipUrl, $tmpZip);
        $size = is_file($tmpZip) ? filesize($tmpZip) : 0;
        if ($response['status'] === 200 && $size > 0 && $size <= 50 * 1024 * 1024) {
            return $tmpZip;
        }
        @unlink($tmpZip);
        if ($size > 50 * 1024 * 1024) {
            throw new RuntimeException('主题压缩包不能超过 50MB。');
        }
    }
    throw new RuntimeException('GitHub 主题下载失败，请检查仓库地址、网络连接或仓库访问权限。');
}

/** 请求固定 GitHub / codeload 地址，可写入文件或返回正文 */
function theme_http_get(string $url, ?string $destination = null): array
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('服务器未启用 cURL，无法从 GitHub 安装主题。');
    }
    $handle = curl_init($url);
    $file = null;
    $options = [
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_USERAGENT => 'Wordpowered-Theme-Installer',
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ];
    if ($destination !== null) {
        $file = fopen($destination, 'wb');
        if ($file === false) {
            curl_close($handle);
            throw new RuntimeException('无法写入下载临时文件。');
        }
        $options[CURLOPT_FILE] = $file;
    } else {
        $options[CURLOPT_RETURNTRANSFER] = true;
    }
    curl_setopt_array($handle, $options);
    $result = curl_exec($handle);
    $status = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    $failed = $result === false;
    curl_close($handle);
    if (is_resource($file)) {
        fclose($file);
    }
    if ($failed) {
        throw new RuntimeException('连接 GitHub 失败，请检查服务器网络。');
    }
    return ['status' => $status, 'body' => $destination === null ? (string)$result : ''];
}

// 主题详情页
$currentThemeSlug = $_GET['theme'] ?? '';
$currentTheme = null;
if ($currentThemeSlug !== '') {
    foreach ($themes as $t) {
        if ($t['slug'] === $currentThemeSlug) {
            $currentTheme = $t;
            break;
        }
    }
}

// 顶栏按钮
$topbarAction = '<button type="button" class="btn btn-sm btn-primary" onclick="wp_open_install_theme()">安装主题</button>';

ob_start();

// ============ 主题详情页 ============
if ($currentTheme):
    $tab = $_GET['tab'] ?? 'about';
?>
<div class="card">
    <div class="theme-tabs">
        <a href="<?php echo url('admin/index.php?page=theme&theme=' . $currentTheme['slug'] . '&tab=about'); ?>" class="theme-tab <?php echo $tab === 'about' ? 'active' : ''; ?>">关于</a>
        <a href="<?php echo url('admin/index.php?page=theme&theme=' . $currentTheme['slug'] . '&tab=ui'); ?>" class="theme-tab <?php echo $tab === 'ui' ? 'active' : ''; ?>">界面</a>
        <a href="<?php echo url('admin/index.php?page=theme&theme=' . $currentTheme['slug'] . '&tab=color'); ?>" class="theme-tab <?php echo $tab === 'color' ? 'active' : ''; ?>">颜色</a>
        <?php if (in_array($currentTheme['slug'], ['moments', 'twocol'], true)): ?>
        <a href="<?php echo url('admin/index.php?page=theme&theme=' . $currentTheme['slug'] . '&tab=settings'); ?>" class="theme-tab <?php echo $tab === 'settings' ? 'active' : ''; ?>">设置</a>
        <?php endif; ?>
    </div>

    <?php if ($tab === 'about'): ?>
    <!-- 主题信息面板（仅在「关于」标签页显示） -->
    <div class="theme-detail-head" style="margin-bottom:20px;">
        <div class="theme-detail-info">
            <div class="theme-detail-name"><?php echo e($currentTheme['name']); ?> <span class="badge badge-gray">v<?php echo e($currentTheme['version']); ?></span>
                <?php if ($activeTheme === $currentTheme['slug']): ?><span class="badge badge-green">已启用</span><?php endif; ?>
            </div>
            <div style="display:flex; gap:8px; margin-top:8px;">
                <a href="<?php echo url('?theme_gallery=1&theme_preview=' . rawurlencode((string)$currentTheme['slug'])); ?>" target="_blank" class="btn btn-sm btn-secondary">预览</a>
                <?php if ($activeTheme !== $currentTheme['slug']): ?>
                <form method="post" action="" style="display:inline;">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="activate">
                    <input type="hidden" name="theme" value="<?php echo e($currentTheme['slug']); ?>">
                    <button type="submit" class="btn btn-sm btn-primary">启用主题</button>
                </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="theme-about">
        <table class="data-table">
            <tbody>
                <tr><td style="width:120px; font-weight:600;">主题名称</td><td><?php echo e($currentTheme['name']); ?></td></tr>
                <tr><td style="font-weight:600;">ID</td><td><code><?php echo e($currentTheme['slug']); ?></code></td></tr>
                <tr><td style="font-weight:600;">描述</td><td><?php echo e($currentTheme['description'] ?: '暂无描述'); ?></td></tr>
                <tr><td style="font-weight:600;">作者</td><td><?php echo e($currentTheme['author'] ?: '未知'); ?></td></tr>
                <tr><td style="font-weight:600;">版本</td><td><?php echo e($currentTheme['version']); ?></td></tr>
                <tr><td style="font-weight:600;">开源协议</td><td><?php echo e($currentTheme['license'] ?: '未指定'); ?></td></tr>
                <tr><td style="font-weight:600;">官网</td><td><?php echo $currentTheme['website'] ? '<a href="' . e($currentTheme['website']) . '" target="_blank">' . e($currentTheme['website']) . '</a>' : '—'; ?></td></tr>
                <tr><td style="font-weight:600;">开源地址</td><td><?php echo $currentTheme['repo'] ? '<a href="' . e($currentTheme['repo']) . '" target="_blank">' . e($currentTheme['repo']) . '</a>' : '—'; ?></td></tr>
                <tr><td style="font-weight:600;">存储位置</td><td><code>themes/<?php echo e($currentTheme['slug']); ?>/</code></td></tr>
            </tbody>
        </table>
    </div>
    <?php elseif ($tab === 'color'): ?>
    <!-- 颜色设置 -->
    <form method="post" action="" class="theme-ui-form">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="save_color">
        <input type="hidden" name="theme" value="<?php echo e($currentTheme['slug']); ?>">

        <div class="form-row">
            <?php
            // 主题可通过 theme.json 的 color_defaults 声明真实默认色
            $allowedColorDefaults = ['header' => 1, 'footer' => 1, 'bg' => 1];
            if ($currentTheme['slug'] === 'qingyue') {
                $allowedColorDefaults += ['header_text' => 1, 'footer_text' => 1, 'post_title' => 1];
            }
            $themeColorDefaults = array_merge(
                ['header' => '#ffffff', 'footer' => '#ffffff', 'bg' => '#f7f8fa', 'header_text' => '#5c7168', 'footer_text' => '#5c7168', 'post_title' => '#16241f'],
                array_intersect_key($currentTheme['color_defaults'] ?? [], $allowedColorDefaults)
            );
            $colorFields = [
                'color_header' => ['顶栏背景色', 'header'],
                'color_footer' => ['底栏背景色', 'footer'],
                'color_bg' => ['页面背景色', 'bg'],
            ];
            foreach ($colorFields as $fieldName => $fieldMeta):
                $default = $themeColorDefaults[$fieldMeta[1]];
                $current = setting('theme_' . $currentTheme['slug'] . '_' . $fieldName, $default);
                ?>
            <div class="form-group">
                <label><?php echo e($fieldMeta[0]); ?></label>
                <input type="color" name="<?php echo e($fieldName); ?>" data-color-default="<?php echo e($default); ?>" value="<?php echo e($current); ?>">
            </div>
            <?php endforeach; ?>
        </div>
        <?php if ($currentTheme['slug'] === 'qingyue'): ?>
        <div class="form-row">
            <?php
            $qingyueTextColors = [
                'color_header_text' => ['顶栏菜单字体颜色', 'header_text'],
                'color_footer_text' => ['底栏菜单字体颜色', 'footer_text'],
                'color_post_title' => ['文章标题颜色', 'post_title'],
            ];
            foreach ($qingyueTextColors as $fieldName => $fieldMeta):
                $default = $themeColorDefaults[$fieldMeta[1]];
                $current = setting('theme_qingyue_' . $fieldName, $default);
            ?>
            <div class="form-group">
                <label><?php echo e($fieldMeta[0]); ?></label>
                <input type="color" name="<?php echo e($fieldName); ?>" data-color-default="<?php echo e($default); ?>" value="<?php echo e($current); ?>">
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <div class="form-group">
            <label>全局灰色（纪念模式）</label>
            <label class="switch-field" style="margin-top:8px;">
                <span class="switch-field-label">开启后全站变灰（用于纪念等场景）</span>
                <span class="switch">
                    <input type="checkbox" name="gray_mode" value="1" <?php echo setting('theme_' . $currentTheme['slug'] . '_gray_mode', '0') === '1' ? 'checked' : ''; ?>>
                    <span class="switch-track"></span>
                </span>
            </label>
        </div>
        <p class="hint">默认顶栏/底栏为白色，页面背景为浅灰。设置后前台自动生效。</p>
        <button type="submit" class="btn btn-primary">保存颜色</button>
    </form>
    <?php elseif ($tab === 'settings' && $currentTheme['slug'] === 'twocol'): ?>
    <!-- 双栏主题设置 -->
    <form method="post" action="" class="theme-ui-form">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="save_twocol_settings">
        <?php $sidebarPosition = setting('theme_twocol_sidebar_position', 'right'); ?>
        <div class="form-group">
            <label for="twocol-sidebar-position">侧边栏位置</label>
            <select id="twocol-sidebar-position" name="sidebar_position">
                <option value="right" <?php echo $sidebarPosition === 'right' ? 'selected' : ''; ?>>右侧（默认）</option>
                <option value="left" <?php echo $sidebarPosition === 'left' ? 'selected' : ''; ?>>左侧</option>
            </select>
            <p class="hint">设置双栏首页的侧边栏位置；移动端始终显示在文章列表下方。</p>
        </div>
        <div class="form-group">
            <label for="twocol-panel-radius">面板 R 角</label>
            <div class="form-row" style="align-items:center;gap:12px;">
                <input type="range" id="twocol-panel-radius" name="panel_radius" min="0" max="30" step="1"
                       value="<?php echo (int)setting('theme_twocol_panel_radius', '4'); ?>"
                       oninput="document.getElementById('twocol-radius-value').textContent=this.value+'px'"
                       style="flex:1;">
                <span id="twocol-radius-value" style="min-width:36px;text-align:right;font-size:14px;color:var(--cf-text-muted);"><?php echo (int)setting('theme_twocol_panel_radius', '4'); ?>px</span>
            </div>
            <p class="hint">控制文章卡片、侧边栏模块、文章页等白色面板的圆角大小；0 为直角。</p>
        </div>
        <button type="submit" class="btn btn-primary">保存设置</button>
    </form>
    <?php elseif ($tab === 'settings'): ?>
    <!-- 朋友圈主题设置 -->
    <?php $ms = 'theme_' . $currentTheme['slug'] . '_'; ?>
    <form method="post" action="" class="theme-ui-form">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="save_moments_settings">
        <input type="hidden" name="theme" value="<?php echo e($currentTheme['slug']); ?>">

        <div class="form-group">
            <label>文章封面</label>
            <label class="switch-field" style="margin-top:8px;">
                <span class="switch-field-label">在首页文章流和文章页显示封面图</span>
                <span class="switch">
                    <input type="checkbox" name="show_cover" value="1" <?php echo setting($ms . 'show_cover', '1') === '1' ? 'checked' : ''; ?>>
                    <span class="switch-track"></span>
                </span>
            </label>
        </div>
        <div class="form-group">
            <label>作者信息</label>
            <label class="switch-field" style="margin-top:8px;">
                <span class="switch-field-label">前台显示头像用户名</span>
                <span class="switch">
                    <input type="checkbox" name="show_author" value="1" <?php echo setting($ms . 'show_author', '1') === '1' ? 'checked' : ''; ?>>
                    <span class="switch-track"></span>
                </span>
            </label>
        </div>
        <div class="form-group">
            <label>底栏显示</label>
            <label class="switch-field" style="margin-top:8px;">
                <span class="switch-field-label">在首页文章列表底部显示站点底栏</span>
                <span class="switch">
                    <input type="checkbox" name="show_footer" value="1" <?php echo setting($ms . 'show_footer', '1') === '1' ? 'checked' : ''; ?>>
                    <span class="switch-track"></span>
                </span>
            </label>
        </div>
        <div class="form-group">
            <label>文章分割线</label>
            <label class="switch-field" style="margin-top:8px;">
                <span class="switch-field-label">在首页文章之间显示分割线</span>
                <span class="switch">
                    <input type="checkbox" name="divider" value="1" <?php echo setting($ms . 'divider', '1') === '1' ? 'checked' : ''; ?>>
                    <span class="switch-track"></span>
                </span>
            </label>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label>单栏面板宽度（px）</label>
                <input type="number" name="panel_width" min="480" max="1400" step="10" value="<?php echo e(setting($ms . 'panel_width', '680')); ?>">
            </div>
            <div class="form-group">
                <label>面板阴影强度</label>
                <select name="shadow">
                    <?php foreach (['none' => '无', 'light' => '轻微', 'medium' => '适中', 'strong' => '明显'] as $sk => $sv): ?>
                    <option value="<?php echo $sk; ?>" <?php echo setting($ms . 'shadow', 'medium') === $sk ? 'selected' : ''; ?>><?php echo $sv; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <p class="hint">仅作用于朋友圈主题，保存后前台自动生效。</p>
        <button type="submit" class="btn btn-primary">保存设置</button>
    </form>
    <?php else: ?>
    <?php
    $modules = wp_home_modules($currentTheme['slug'], true);
    $allMenus = Menu::all();
    $allCategories = Category::all();
    $allTags = Tag::all();
    $menusJson = json_encode(array_map(fn($m) => ['id' => (int)$m['id'], 'name' => $m['name']], $allMenus), JSON_UNESCAPED_UNICODE);
    $catsJson = json_encode(array_map(fn($c) => ['id' => (int)$c['id'], 'name' => $c['name']], $allCategories), JSON_UNESCAPED_UNICODE);
    $tagsJson = json_encode(array_map(fn($t) => ['id' => (int)$t['id'], 'name' => $t['name']], $allTags), JSON_UNESCAPED_UNICODE);
    $postsJson = json_encode(array_map(
        fn($p) => ['id' => (int)$p['id'], 'title' => $p['title']],
        \App\Core\Database::fetchAll("SELECT id, title FROM posts WHERE status = 'published' ORDER BY created_at DESC LIMIT 300")
    ), JSON_UNESCAPED_UNICODE);
    $commentOptions = \App\Core\Database::fetchAll(
        "SELECT c.id, c.content, COALESCE(NULLIF(u.nickname, ''), c.author_name) AS author_name, p.title AS post_title
         FROM comments c
         JOIN posts p ON p.id = c.post_id AND p.status = 'published'
         LEFT JOIN users u ON u.id = c.user_id
         WHERE c.status = 'approved'
         ORDER BY c.created_at DESC LIMIT 300"
    );
    $commentsJson = json_encode(array_map(
        fn($c) => [
            'id' => (int)$c['id'],
            'author_name' => $c['author_name'] ?: '匿名',
            'post_title' => $c['post_title'],
            'content' => excerpt((string)$c['content'], 60),
        ],
        $commentOptions
    ), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    $modulesJson = json_encode($modules, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    // 仅列出当前主题真正支持（存在对应 partial）的模块
    $typesJson = json_encode(wp_theme_module_types($currentTheme['slug']), JSON_UNESCAPED_UNICODE);
    ?>
    <!-- 界面设置：首页模块构建器 -->
    <form method="post" action="" class="theme-ui-form" id="module-builder-form">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="save_ui">
        <input type="hidden" name="theme" value="<?php echo e($currentTheme['slug']); ?>">
        <input type="hidden" name="home_modules" id="home-modules-input" value="<?php echo e($modulesJson); ?>">

        <div class="module-builder">
            <div class="module-builder-head">
                <h3>首页模块</h3>
                <button type="button" class="btn btn-sm btn-secondary" onclick="wp_open_module_picker()">+ 添加模块</button>
            </div>
            <div class="module-list" id="module-list"></div>
            <p class="hint" style="margin:10px 0;">拖拽模块时，发光提示线会标明松手后的插入位置；添加面板右上角的绿点表示该类型已添加。点击模块名称或「设置」编辑；点击眼睛可隐藏模块并保留配置。所有修改保存后生效。</p>
            <button type="submit" class="btn btn-primary">保存设置</button>
        </div>
    </form>

    <!-- 模块设置面板 -->
    <div class="modal-overlay" id="module-settings-modal" style="display:none;">
        <div class="modal" style="width:560px;">
            <div class="modal-header">
                <span class="card-title" id="module-settings-title">模块设置</span>
                <button type="button" class="modal-close" onclick="wp_cancel_module_settings()">×</button>
            </div>
            <div class="modal-body" id="module-settings-body"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="wp_cancel_module_settings()">取消</button>
                <button type="button" class="btn btn-primary" onclick="wp_apply_module_settings()">完成</button>
            </div>
        </div>
    </div>

    <!-- 添加模块选择 -->
    <div class="modal-overlay" id="module-picker-modal" style="display:none;">
        <div class="modal" style="width:420px;">
            <div class="modal-header">
                <span class="card-title">添加模块</span>
                <button type="button" class="modal-close" onclick="wp_close_module_picker()">×</button>
            </div>
            <div class="modal-body" id="module-picker-body"></div>
        </div>
    </div>

    <script>
    var WP_HOME_MODULES = <?php echo $modulesJson; ?>;
    var WP_MODULE_TYPES = <?php echo $typesJson; ?>;
    var WP_MODULE_MENUS = <?php echo $menusJson; ?>;
    var WP_MODULE_CATEGORIES = <?php echo $catsJson; ?>;
    var WP_MODULE_TAGS = <?php echo $tagsJson; ?>;
    var WP_MODULE_POSTS = <?php echo $postsJson; ?>;
    var WP_MODULE_COMMENTS = <?php echo $commentsJson; ?>;
    document.addEventListener('DOMContentLoaded', function () {
        if (window.wp_init_module_builder) { wp_init_module_builder(); }
    });
    </script>
    <?php endif; ?>
</div>
<?php
else:
?>
<!-- 主题列表 -->
<div class="card theme-list-card">
    <div class="card-header"><span class="card-title">已安装的主题</span></div>
    <div class="theme-list">
        <?php foreach ($themes as $t): ?>
            <div class="theme-row" onclick="location.href='<?php echo url('admin/index.php?page=theme&theme=' . $t['slug']); ?>'">
                <div class="theme-thumb<?php echo $t['screenshot'] !== '' ? ' has-image' : ''; ?>">
                    <?php if ($t['screenshot'] !== ''): ?>
                        <img src="<?php echo e($t['screenshot']); ?>" alt="<?php echo e($t['name']); ?>主题首页封面" loading="lazy">
                    <?php else: ?>
                        <?php echo e($t['name']); ?>
                    <?php endif; ?>
                </div>
                <?php if ($t['screenshot'] !== ''): ?>
                    <div class="theme-cover-preview" aria-hidden="true">
                        <img src="<?php echo e($t['screenshot']); ?>" alt="" loading="lazy">
                    </div>
                <?php endif; ?>
                <div class="theme-row-info">
                    <div class="theme-row-name"><?php echo e($t['name']); ?></div>
                    <div class="theme-row-desc"><?php echo e($t['description'] ?: '暂无描述'); ?></div>
                    <div class="theme-row-meta">
                        <?php echo $t['author'] ? '作者：' . e($t['author']) . ' · ' : ''; ?>v<?php echo e($t['version']); ?>
                    </div>
                </div>
                <div class="theme-row-action">
                    <?php if ($activeTheme === $t['slug']): ?>
                        <span class="badge badge-green">当前主题</span>
                    <?php else: ?>
                        <form method="post" action="" onclick="event.stopPropagation();">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="activate">
                            <input type="hidden" name="theme" value="<?php echo e($t['slug']); ?>">
                            <button type="submit" class="btn btn-primary btn-sm">启用</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- 安装主题弹窗 -->
<div class="modal-overlay" id="install-theme-modal" style="display:none;">
    <div class="modal" style="width:440px;">
        <div class="modal-header">
            <span class="card-title">安装主题</span>
            <button type="button" class="modal-close" onclick="wp_close_install_theme()">×</button>
        </div>
        <form method="post" action="" enctype="multipart/form-data">
            <div class="modal-body">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="install">
                <div class="form-group">
                    <label>本地 ZIP 安装</label>
                    <input type="file" name="theme_zip" accept=".zip" required>
                </div>
                <p class="hint">主题包需包含 <code>theme.json</code> 配置文件。</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="wp_close_install_theme()">取消</button>
                <button type="submit" class="btn btn-primary">上传并安装</button>
            </div>
        </form>
        <form method="post" action="">
            <div class="modal-body" style="border-top:1px solid var(--cf-border);">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="install_github">
                <div class="form-group">
                    <label>GitHub 仓库安装</label>
                    <input type="url" name="theme_github" placeholder="https://github.com/owner/theme" required>
                </div>
                <p class="hint">自动下载仓库默认分支的 ZIP 压缩包，仓库内需包含主题及 <code>theme.json</code>。</p>
                <button type="submit" class="btn btn-primary">从 GitHub 安装</button>
            </div>
        </form>
    </div>
</div>
<?php
$content = ob_get_clean();
admin_render_content($content);
