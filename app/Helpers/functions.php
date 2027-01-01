<?php
/**
 * 全局辅助函数
 */

declare(strict_types=1);

if (!function_exists('config')) {
    function config(?string $key = null, mixed $default = null): mixed
    {
        $cfg = $GLOBALS['wp_config'] ?? [];
        if ($key === null) {
            return $cfg;
        }
        $keys = explode('.', $key);
        $value = $cfg;
        foreach ($keys as $k) {
            if (is_array($value) && array_key_exists($k, $value)) {
                $value = $value[$k];
            } else {
                return $default;
            }
        }
        return $value;
    }
}

if (!function_exists('e')) {
    /** HTML 转义，防止 XSS */
    function e(mixed $value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('normalize_hex_color')) {
    /** 规范化十六进制颜色，支持透明度和留空默认值 */
    function normalize_hex_color(mixed $value, string $default = ''): string
    {
        $color = trim((string)$value);
        if ($color === '') {
            return $default;
        }
        if (strcasecmp($color, 'transparent') === 0) {
            return '#00000000';
        }
        if (!preg_match('/^#?([0-9a-fA-F]{3}|[0-9a-fA-F]{4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/', $color, $matches)) {
            return $default;
        }
        $hex = strtolower($matches[1]);
        if (strlen($hex) === 3 || strlen($hex) === 4) {
            $expanded = '';
            foreach (str_split($hex) as $char) {
                $expanded .= $char . $char;
            }
            $hex = $expanded;
        }
        return '#' . $hex;
    }
}

if (!function_exists('url')) {
    /** 生成站点内绝对 URL */
    function url(string $path = ''): string
    {
        // 完整外链 / 协议相对地址 / data URI 原样返回，不再拼接站点域名
        if (preg_match('#^(https?:)?//#i', $path) || str_starts_with($path, 'data:')) {
            return $path;
        }
        $base = config('app.url', '');
        if ($base === '') {
            $base = detect_base_url();
        } else {
            // 反代 / SSL 终止场景下，用当前请求的协议与主机覆盖配置值，
            // 避免配置里写死 http:// 导致 CSS/JS 被当作混合内容拦截、或跳转错误。
            $base = normalize_base_url($base);
        }
        return rtrim($base, '/') . '/' . ltrim($path, '/');
    }
}

if (!function_exists('normalize_base_url')) {
    /** 用运行时探测到的协议+主机替换配置 base 的协议+主机，保留子路径 */
    function normalize_base_url(string $base): string
    {
        $runtime = detect_base_url(); // scheme://host
        $parts = parse_url($base);
        $path = $parts['path'] ?? '';
        return rtrim($runtime, '/') . '/' . ltrim($path, '/');
    }
}

if (!function_exists('detect_base_url')) {
    function detect_base_url(): string
    {
        $scheme = 'http';
        if (
            (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
            || (($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '') === 'on')
            || (string)($_SERVER['SERVER_PORT'] ?? '') === '443'
        ) {
            $scheme = 'https';
        }
        $host = $_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? 'localhost';
        // 站点根目录（项目根），不包含 public/ 子路径
        return $scheme . '://' . $host;
    }
}

if (!function_exists('redirect')) {
    function redirect(string $path): never
    {
        header('Location: ' . url($path));
        exit;
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        $token = \App\Core\Csrf::token();
        return '<input type="hidden" name="_token" value="' . e($token) . '">';
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return \App\Core\Csrf::token();
    }
}

if (!function_exists('old')) {
    /** 获取上一次表单提交的值 */
    function old(string $key, mixed $default = ''): mixed
    {
        return $_SESSION['_old'][$key] ?? $default;
    }
}

if (!function_exists('flash')) {
    function flash(?string $type = null, ?string $message = null): mixed
    {
        if ($type === null && $message === null) {
            $messages = $_SESSION['_flash'] ?? [];
            unset($_SESSION['_flash']);
            return $messages;
        }
        $_SESSION['_flash'][$type][] = $message;
        return null;
    }
}

if (!function_exists('auth_user')) {
    function auth_user(): ?array
    {
        return $_SESSION['user'] ?? null;
    }
}

if (!function_exists('is_logged_in')) {
    function is_logged_in(): bool
    {
        return isset($_SESSION['user']);
    }
}

if (!function_exists('format_bytes')) {
    function format_bytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        $size = (float)$bytes;
        while ($size >= 1024 && $i < count($units) - 1) {
            $size /= 1024;
            $i++;
        }
        return round($size, 1) . ' ' . $units[$i];
    }
}

if (!function_exists('excerpt')) {
    /** 生成文章摘要 */
    function excerpt(string $content, int $length = 200): string
    {
        $text = strip_tags($content);
        // 简单清理常见 Markdown 标记
        $text = preg_replace('/^#{1,6}\s+/m', '', $text);
        $text = preg_replace('/[*_~`>#]/', '', $text);
        $text = preg_replace('/\[([^\]]*)\]\([^)]*\)/', '$1', $text);
        $text = preg_replace('/\s+/', ' ', $text);
        $text = trim($text);
        if (mb_strlen($text, 'UTF-8') <= $length) {
            return $text;
        }
        return mb_substr($text, 0, $length, 'UTF-8') . '…';
    }
}

if (!function_exists('time_ago')) {
    function time_ago(string $datetime): string
    {
        $time = strtotime($datetime);
        $diff = time() - $time;
        if ($diff < 60) {
            return '刚刚';
        } elseif ($diff < 3600) {
            return floor($diff / 60) . ' 分钟前';
        } elseif ($diff < 86400) {
            return floor($diff / 3600) . ' 小时前';
        } elseif ($diff < 2592000) {
            return floor($diff / 86400) . ' 天前';
        }
        return date('Y-m-d', $time);
    }
}

if (!function_exists('is_installed')) {
    function is_installed(): bool
    {
        static $installed = null;
        if ($installed === null) {
            $cfg = config();
            $installed = !empty($cfg['db']['database']) && !empty($cfg['db']['username']);
        }
        return $installed;
    }
}

if (!function_exists('setting')) {
    /** 读取站点设置（带缓存） */
    function setting(string $key, mixed $default = null): mixed
    {
        if ($key === 'theme' && !empty($GLOBALS['wp_theme_preview'])) {
            return (string)$GLOBALS['wp_theme_preview'];
        }
        static $cache = null;
        // 同一次请求中保存过设置后立即失效，避免读到旧值
        if (!empty($GLOBALS['wp_settings_dirty'])) {
            $cache = null;
            $GLOBALS['wp_settings_dirty'] = false;
        }
        if ($cache === null) {
            $cache = [];
            try {
                $db = \App\Core\Database::getInstance();
                $rows = $db->query('SELECT `key`, `value` FROM settings')->fetchAll();
                foreach ($rows as $row) {
                    $cache[$row['key']] = $row['value'];
                }
            } catch (\Throwable $e) {
                return $default;
            }
        }
        return $cache[$key] ?? $default;
    }
}

if (!function_exists('can_upload_attachments')) {
    /**
     * 当前用户等级是否允许上传附件
     * 权限在「系统设置 → 权限 → 附件权限」中配置，管理员始终允许
     */
    function can_upload_attachments(?string $role = null): bool
    {
        $role = $role ?? (string)(\App\Core\Auth::user()['role'] ?? '');
        if ($role === '' || $role === 'admin') {
            return true;
        }
        $raw = (string)setting('upload_roles', '');
        $roles = $raw === '' ? ['admin', 'editor', 'author'] : json_decode($raw, true);
        if (!is_array($roles)) {
            $roles = ['admin', 'editor', 'author'];
        }
        return in_array($role, $roles, true);
    }
}

if (!function_exists('render_post_languages')) {
    /**
     * 文章语言切换：原文（简体中文）+ 已有译文
     *
     * @param array  $translations PostTranslation::available() 的结果
     * @param string $currentCode  当前语言代码，空字符串表示中文原文
     * @param string $slug         文章 slug
     */
    function render_post_languages(array $translations, string $currentCode, string $slug): string
    {
        if (count($translations) === 0) {
            return '';
        }
        $base = url('article/' . rawurlencode($slug));
        $items = ['<a class="wp-lang-pill' . ($currentCode === '' ? ' is-active' : '') . '" href="' . e($base) . '">简体中文</a>'];
        foreach ($translations as $translation) {
            $code = (string)($translation['language_code'] ?? '');
            if ($code === '') {
                continue;
            }
            $active = strcasecmp($code, $currentCode) === 0;
            $items[] = '<a class="wp-lang-pill' . ($active ? ' is-active' : '') . '" href="' . e($base . '?lang=' . rawurlencode($code)) . '">'
                . e((string)($translation['language_name'] ?? $code)) . '</a>';
        }
        return '<div class="wp-lang-switch">' . implode('', $items) . '</div>';
    }
}

if (!function_exists('render_content')) {
    /** 根据内容类型渲染正文 */
    function render_content(string $content, string $type = 'html'): string
    {
        return match ($type) {
            'markdown' => \App\Core\Markdown::parse($content),
            'bbcode'   => \App\Core\Bbcode::parse($content),
            'yitext'   => \App\Core\YiText::parse($content),
            // html 直接输出；编辑器控件（音频三点按钮等）属于后台交互元素，先剔除
            default    => preg_replace(
                [
                    '~<button[^>]*class="[^"]*\bwp-audio-dots\b[^"]*"[^>]*>.*?</button>~is',
                    '~\s(?:data-audio-dots|contenteditable)="[^"]*"~i',
                ],
                '',
                $content
            ),
        };
    }
}

if (!function_exists('wp_media_field')) {
    /** 通用媒体选择器（隐藏字段 id 约定为 {$name}-input） */
    function wp_media_field(string $name, string $value, string $text = '选择图片'): string
    {
        $previewId = 'media-preview-' . $name;
        $has = $value !== '';
        ob_start();
        ?>
        <div class="media-field" data-name="<?php echo e($name); ?>">
            <div class="upload-zone" id="media-zone-<?php echo e($name); ?>" onclick="wp_toggle_upload_panel('<?php echo e($name); ?>')" style="<?php echo $has ? 'display:none;' : ''; ?>">
                <span class="upload-zone-plus">+</span>
                <span class="upload-zone-text"><?php echo e($text); ?></span>
            </div>
            <div class="upload-panel" id="upload-panel-<?php echo e($name); ?>" style="display:none;">
                <label for="media-file-<?php echo e($name); ?>" class="upload-option" style="cursor:pointer;">上传</label>
                <button type="button" class="upload-option" onclick="wp_open_attachment_library('<?php echo e($name); ?>')">附件库</button>
                <button type="button" class="upload-option" onclick="wp_show_link_input('<?php echo e($name); ?>')">链接</button>
            </div>
            <input type="file" name="<?php echo e($name); ?>_file" id="media-file-<?php echo e($name); ?>" accept="image/*" style="display:none;"
                   onchange="wp_media_file_change('<?php echo e($name); ?>', '<?php echo e($name); ?>-input', '<?php echo $previewId; ?>')">
            <div class="hint" id="media-name-<?php echo e($name); ?>" style="margin-left:0;"></div>
            <div class="media-preview-wrap" id="media-wrap-<?php echo e($name); ?>" style="<?php echo $has ? '' : 'display:none;'; ?>">
                <img id="<?php echo $previewId; ?>" src="<?php echo e($value); ?>" style="max-height:56px; border-radius:2px; border:1px solid #e5e5e5; display:block;">
                <button type="button" class="media-dots-btn" onclick="wp_toggle_media_menu(event, '<?php echo e($name); ?>')" title="更多操作" aria-label="更多操作">
                    <svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M5 10a2 2 0 1 1 0 4 2 2 0 0 1 0-4zm7 0a2 2 0 1 1 0 4 2 2 0 0 1 0-4zm7 0a2 2 0 1 1 0 4 2 2 0 0 1 0-4z"></path></svg>
                </button>
                <div class="media-dots-menu" id="media-menu-<?php echo e($name); ?>" style="display:none;">
                    <button type="button" onclick="wp_media_upload('<?php echo e($name); ?>')">上传</button>
                    <button type="button" onclick="wp_open_attachment_library('<?php echo e($name); ?>')">从附件库选择</button>
                    <button type="button" onclick="wp_media_link('<?php echo e($name); ?>')">图床链接</button>
                    <button type="button" class="danger" onclick="wp_media_delete('<?php echo e($name); ?>')">删除</button>
                </div>
            </div>
            <div class="upload-link-row" id="upload-link-row-<?php echo e($name); ?>" style="display:none;">
                <input type="text" placeholder="粘贴图片链接 (https://...)"><button type="button" class="btn btn-sm btn-primary" onclick="wp_apply_media_url('<?php echo e($name); ?>', '<?php echo e($name); ?>-input', '<?php echo $previewId; ?>')">确定</button>
            </div>
        </div>
        <?php
        return (string)ob_get_clean();
    }
}

if (!function_exists('wp_media_value')) {
    /** 保存时处理上传文件，返回最终地址 */
    function wp_media_value(string $name, string $current, string $folder = 'brand'): string
    {
        if (!empty($_FILES[$name . '_file']['name']) && ($_FILES[$name . '_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $up = \App\Core\Upload::file($_FILES[$name . '_file'], $folder);
            if ($up['success']) {
                return $up['path'];
            }
            flash('error', $up['error']);
        }
        return trim($_POST[$name] ?? $current);
    }
}

if (!function_exists('wp_admin_search')) {
    /**
     * 后台搜索框：默认收起为放大镜图标，点击展开为输入框
     *
     * @param string $page        当前后台页面 key（如 posts）
     * @param array  $hidden      需要随表单提交的隐藏字段
     * @param string $placeholder 输入框占位文字
     * @param string $value       当前搜索关键词（有值时默认展开）
     */
    function wp_admin_search(string $page, array $hidden = [], string $placeholder = '搜索…', string $value = ''): string
    {
        ob_start();
        ?>
        <form class="wp-search<?php echo $value !== '' ? ' open' : ''; ?>" method="get" action="<?php echo url('admin/index.php'); ?>">
            <input type="hidden" name="page" value="<?php echo e($page); ?>">
            <?php foreach ($hidden as $key => $val): ?>
                <input type="hidden" name="<?php echo e((string)$key); ?>" value="<?php echo e((string)$val); ?>">
            <?php endforeach; ?>
            <button type="button" class="wp-search-toggle" onclick="wp_toggle_search(this)" title="搜索" aria-label="搜索">
                <svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M15.5 14h-.79l-.28-.27a6.5 6.5 0 1 0-.7.7l.27.28v.79l5 5 1.5-1.5-5-5zm-6 0A4.5 4.5 0 1 1 14 9.5 4.5 4.5 0 0 1 9.5 14z"/></svg>
            </button>
            <input type="text" name="search" class="wp-search-input" placeholder="<?php echo e($placeholder); ?>" value="<?php echo e($value); ?>" autocomplete="off"
                   onkeydown="if(event.key==='Escape'){this.closest('.wp-search').classList.remove('open');this.blur();}">
        </form>
        <?php
        return (string)ob_get_clean();
    }
}

// ===== 颜色工具 =====

if (!function_exists('wp_color_alpha')) {
    /**
     * 解析颜色的透明度，返回 0~1（含）；不透明或无法解析返回 null。
     * 支持 #rgb / #rgba / #rrggbb / #rrggbbaa / rgb() / rgba() / transparent
     */
    function wp_color_alpha(string $color): ?float
    {
        $c = trim($color);
        if ($c === '' || stripos($c, 'transparent') !== false) {
            return 0.0;
        }
        if (preg_match('/^#([0-9a-f]{8})$/i', $c, $m)) {
            return hexdec(substr($m[1], 6, 2)) / 255;
        }
        if (preg_match('/^#([0-9a-f]{4})$/i', $c, $m)) {
            return hexdec(substr($m[1], 3, 1)) / 15;
        }
        if (preg_match('/rgba?\s*\(([^)]+)\)/i', $c, $m)) {
            $parts = array_map('trim', explode(',', $m[1]));
            if (count($parts) >= 4) {
                return max(0.0, min(1.0, (float)$parts[3]));
            }
            return null; // rgb() 无 alpha 通道 → 不透明
        }
        return null; // #rgb / #rrggbb → 不透明
    }
}

// ===== 首页模块化（首页模块构建器） =====

if (!function_exists('wp_home_module_types')) {
    /** 首页可用模块类型（顺序即默认顺序）：type => 中文名 */
    function wp_home_module_types(): array
    {
        return [
            'topbar'    => '顶栏',
            'cover'     => '封面图 / 轮播图',
            'heatmap'   => '热力图',
            'latest'    => '最新文章',
            'category'  => '分类文章',
            'featured-category' => '精选分类',
            'featured-tag'      => '精选标签',
            'pinned'    => '置顶精选',
            'waterfall' => '瀑布流',
            'comments'  => '显示评论',
            'tags'      => '标签滚动',
            'timeline'  => '时间线',
            'promise'   => '约定',
            'elapsed'   => '已过',
            'github-profile' => 'GitHub 主页',
            'seasons'   => '四季',
            'letter-comments' => '许愿贴（评论）',
            'comment-scroll' => '竖排书法评论',
            'veil'      => '蒙版 / 纱罩',
            'about'     => '关于',
            'html'      => 'HTML 自定义',
            'background' => '背景',
            'posts'      => '文章列表（双栏）',
            'author-card' => '管理员卡片',
            'categories' => '分类列表',
            'tags-cloud' => '标签云',
            'calendar'   => '日历',
            'sticky-posts' => '置顶文章',
            'friend-links' => '友情链接',
            'footer'    => '底栏',
        ];
    }
}

if (!function_exists('wp_home_module_label')) {
    function wp_home_module_label(string $type): string
    {
        return wp_home_module_types()[$type] ?? $type;
    }
}

if (!function_exists('wp_theme_module_types')) {
    /** 指定主题实际支持的模块（存在对应 parts/{type}.php 才可用） */
    function wp_theme_module_types(string $slug): array
    {
        $dir = WP_THEMES . '/' . $slug . '/parts';
        $out = [];
        foreach (wp_home_module_types() as $type => $label) {
            if (is_file($dir . '/' . $type . '.php')) {
                $out[$type] = $label;
            }
        }
        return $out;
    }
}

if (!function_exists('wp_menu_tree')) {
    /** 根据菜单 ID 构建带 children 的层级树（顶栏 / 底栏模块选择具体菜单时使用） */
    function wp_menu_tree(int $menuId, bool $includeSystem = false): array
    {
        if ($includeSystem) {
            \App\Models\MenuItem::ensureSystemItems($menuId);
        }
        $items = \App\Models\MenuItem::filterVisible(\App\Models\Menu::items($menuId));
        $build = function (array $items, int $parentId) use (&$build): array {
            $tree = [];
            foreach ($items as $it) {
                if ((int)($it['parent_id'] ?? 0) === $parentId) {
                    $children = $build($items, (int)$it['id']);
                    if ($children) {
                        $it['children'] = $children;
                    }
                    $tree[] = $it;
                }
            }
            return $tree;
        };
        return $build($items, 0);
    }
}

if (!function_exists('wp_home_module_defaults')) {
    /**
     * 生成首页模块默认配置。
     * 首次使用（未保存过模块）时，从旧版主题设置迁移数据，避免丢配置。
     */
    function wp_home_module_defaults(string $slug): array
    {
        // 主题可在 theme.json 中声明首页默认模块（如朋友圈主题只有「背景」模块）
        $themeJson = WP_THEMES . '/' . $slug . '/theme.json';
        if (is_file($themeJson)) {
            $meta = json_decode((string)@file_get_contents($themeJson), true);
            if (is_array($meta) && !empty($meta['home_modules']) && is_array($meta['home_modules'])) {
                $declared = [];
                foreach ($meta['home_modules'] as $i => $m) {
                    $type = (string)($m['type'] ?? '');
                    if ($type === '') {
                        continue;
                    }
                    $declared[] = [
                        'id'       => $type . '-' . ($i + 1),
                        'type'     => $type,
                        'settings' => is_array($m['settings'] ?? null) ? $m['settings'] : [],
                    ];
                }
                if ($declared) {
                    return $declared;
                }
            }
        }

        $key = 'theme_' . $slug . '_';
        $images = json_decode((string)setting($key . 'carousel_images', '[]'), true) ?: [];
        $coverImages = [];
        foreach ($images as $img) {
            if (!empty($img['url']) && !str_starts_with((string)$img['url'], 'data:')) {
                $coverImages[] = [
                    'url'      => $img['url'],
                    'title'    => $img['title'] ?? '',
                    'subtitle' => $img['subtitle'] ?? '',
                ];
            }
        }
        // 兼容旧版「显示开关」：若用户原先关闭了轮播图/底栏，则默认不包含对应模块
        $showCarousel = setting($key . 'carousel', '1') === '1';
        $showFooter = setting($key . 'footer_show', '1') === '1';

        // 默认「分类文章」模块指向第一个分类，保证前台默认有内容展示
        $allCats = \App\Models\Category::all();
        $firstCatId = !empty($allCats) ? (int)$allCats[0]['id'] : 0;

        $modules = [
            ['id' => 'topbar', 'type' => 'topbar', 'settings' => [
                'menu_id' => '',
                'bg'      => '',
            ]],
        ];
        if ($showCarousel) {
            $modules[] = ['id' => 'cover', 'type' => 'cover', 'settings' => [
                'bg'            => '',
                'images'        => $coverImages,
                'height'        => (int)setting($key . 'carousel_height', 400),
                'fit'           => (string)setting($key . 'carousel_fit', 'cover'),
                'align'         => (string)setting($key . 'carousel_align', 'left'),
                'title'         => (string)setting($key . 'carousel_title', ''),
                'subtitle'      => (string)setting($key . 'carousel_subtitle', ''),
                'title_size'    => (int)setting($key . 'carousel_title_size', 75),
                'subtitle_size' => (int)setting($key . 'carousel_subtitle_size', 40),
                'text_color'    => (string)setting($key . 'carousel_text_color', '#ffffff'),
            ]];
        }
        // 支持热力图的主题（如「清越」）默认在封面下方放置热力图
        if ($showCarousel && is_file(WP_THEMES . '/' . $slug . '/parts/heatmap.php')) {
            $modules[] = ['id' => 'heatmap-1', 'type' => 'heatmap', 'settings' => [
                'title'  => '写作热力图',
                'days'   => 365,
                'height' => 110,
                'color'  => '#0f9d76',
            ]];
        }
        $modules[] = ['id' => 'latest', 'type' => 'latest', 'settings' => [
            'count'   => 5,
            'columns' => (int)setting($key . 'posts_per_row', 1),
        ]];
        $modules[] = ['id' => 'category-1', 'type' => 'category', 'settings' => [
            'title'       => '',
            'category_id' => $firstCatId,
            'count'       => 5,
            'columns'     => 1,
        ]];
        $modules[] = ['id' => 'waterfall-1', 'type' => 'waterfall', 'settings' => [
            'count' => 9,
        ]];
        $modules[] = ['id' => 'comments-1', 'type' => 'comments', 'settings' => [
            'count'    => 8,
            'show_all' => 0,
        ]];
        $modules[] = ['id' => 'tags-1', 'type' => 'tags', 'settings' => []];
        $modules[] = ['id' => 'timeline-1', 'type' => 'timeline', 'settings' => [
            'title'     => '时间线',
            'direction' => 'vertical-down',
            'items'     => [],
        ]];
        if ($showFooter) {
            $modules[] = ['id' => 'footer', 'type' => 'footer', 'settings' => [
                'menu_id'   => (string)setting($key . 'footer_menu', ''),
                'bg'        => '',
                'desc'      => (string)setting($key . 'footer_desc', ''),
                'copyright' => (string)setting($key . 'footer_copyright', ''),
            ]];
        }
        return $modules;
    }
}

if (!function_exists('wp_home_modules')) {
    /** 读取当前首页模块配置；未保存则返回默认（迁移后的）配置 */
    function wp_home_modules(string $slug, bool $includeHidden = false): array
    {
        $raw = (string)setting('theme_' . $slug . '_home_modules', '');
        if ($raw !== '') {
            $data = json_decode($raw, true);
            if (is_array($data)) {
                foreach ($data as &$m) {
                    if (!isset($m['settings']) || !is_array($m['settings'])) {
                        $m['settings'] = [];
                    }
                    if (empty($m['id'])) {
                        $m['id'] = ($m['type'] ?? 'm') . '-' . substr(md5(uniqid('', true)), 0, 6);
                    }
                }
                unset($m);
                if (!$includeHidden) {
                    $data = array_values(array_filter($data, fn($m) => empty($m['hidden'])));
                }
                return $data;
            }
        }
        return wp_home_module_defaults($slug);
    }
}

// ===== 商店首页模块 =====

if (!function_exists('store_module_types')) {
    /** 商店首页可用模块：type => 名称 */
    function store_module_types(): array
    {
        return [
            'carousel'   => '轮播图',
            'grid'       => '商品卡片',
            'list'       => '商品列表',
            'categories' => '商品分类',
        ];
    }
}

if (!function_exists('store_module_default_settings')) {
    /** 模块默认配置 */
    function store_module_default_settings(string $type): array
    {
        switch ($type) {
            case 'carousel':
                return ['interval' => 5, 'images' => []];
            case 'grid':
                return ['title' => '精选商品', 'cols' => 4, 'limit' => 8, 'source' => 'all', 'category_id' => 0];
            case 'list':
                return ['title' => '全部商品', 'limit' => 12, 'source' => 'all', 'category_id' => 0];
            case 'categories':
                return ['title' => '商品分类'];
            default:
                return [];
        }
    }
}

if (!function_exists('store_module_clean')) {
    /** 清洗模块数组（保存与读取共用） */
    function store_module_clean(array $modules): array
    {
        $types = store_module_types();
        $clean = [];
        foreach ($modules as $module) {
            if (!is_array($module) || empty($module['type']) || !isset($types[(string)$module['type']])) {
                continue;
            }
            $type = (string)$module['type'];
            $settings = isset($module['settings']) && is_array($module['settings']) ? $module['settings'] : [];
            $settings = array_merge(store_module_default_settings($type), $settings);
            if ($type === 'carousel') {
                $interval = (int)($settings['interval'] ?? 5);
                $settings['interval'] = max(2, min(30, $interval));
                $images = [];
                foreach ((array)($settings['images'] ?? []) as $image) {
                    if (!is_array($image)) {
                        continue;
                    }
                    $img = trim((string)($image['img'] ?? ''));
                    if ($img === '') {
                        continue;
                    }
                    $images[] = [
                        'img'   => $img,
                        'title' => trim((string)($image['title'] ?? '')),
                        'url'   => trim((string)($image['url'] ?? '')),
                    ];
                }
                $settings['images'] = $images;
            } elseif ($type === 'grid' || $type === 'list') {
                $settings['title'] = trim((string)($settings['title'] ?? ''));
                $settings['source'] = ($settings['source'] ?? 'all') === 'category' ? 'category' : 'all';
                $settings['category_id'] = max(0, (int)($settings['category_id'] ?? 0));
                $settings['limit'] = max(1, min(60, (int)($settings['limit'] ?? 8)));
                $cols = (int)($settings['cols'] ?? 4);
                $settings['cols'] = ($cols >= 2 && $cols <= 5) ? $cols : 4;
            } elseif ($type === 'categories') {
                $settings['title'] = trim((string)($settings['title'] ?? ''));
            }
            $id = trim((string)($module['id'] ?? ''));
            if ($id === '') {
                $id = $type . '-' . substr(md5(uniqid('', true)), 0, 6);
            }
            $clean[] = [
                'id'       => $id,
                'type'     => $type,
                'hidden'   => !empty($module['hidden']) ? 1 : 0,
                'settings' => $settings,
            ];
        }
        return $clean;
    }
}

if (!function_exists('store_module_defaults')) {
    /** 未保存模块配置时，按旧的布局设置生成默认模块 */
    function store_module_defaults(): array
    {
        $modules = [];
        if (setting('store_carousel_enabled', '0') === '1') {
            $slides = json_decode((string)setting('store_carousel_items', '[]'), true);
            $images = [];
            foreach ((array)$slides as $slide) {
                if (!is_array($slide)) {
                    continue;
                }
                $img = trim((string)($slide['img'] ?? ''));
                if ($img === '') {
                    continue;
                }
                $images[] = [
                    'img'   => $img,
                    'title' => (string)($slide['title'] ?? ''),
                    'url'   => (string)($slide['url'] ?? ''),
                ];
            }
            if ($images) {
                $modules[] = [
                    'id'       => 'carousel-default',
                    'type'     => 'carousel',
                    'hidden'   => 0,
                    'settings' => [
                        'interval' => max(2, min(30, (int)setting('store_carousel_interval', '5'))),
                        'images'   => $images,
                    ],
                ];
            }
        }
        $cols = (int)setting('store_grid_cols', '4');
        $cols = ($cols >= 2 && $cols <= 5) ? $cols : 4;
        if (setting('store_layout_mode', 'grid') === 'list') {
            $modules[] = [
                'id'       => 'list-default',
                'type'     => 'list',
                'hidden'   => 0,
                'settings' => ['title' => '商品列表', 'limit' => 12, 'source' => 'all', 'category_id' => 0],
            ];
        } else {
            $modules[] = [
                'id'       => 'grid-default',
                'type'     => 'grid',
                'hidden'   => 0,
                'settings' => ['title' => '精选商品', 'cols' => $cols, 'limit' => 12, 'source' => 'all', 'category_id' => 0],
            ];
        }
        return $modules;
    }
}

if (!function_exists('store_modules')) {
    /** 读取商店首页模块配置；未保存则返回默认模块 */
    function store_modules(bool $includeHidden = false): array
    {
        $raw = (string)setting('store_modules', '');
        if ($raw !== '') {
            $data = json_decode($raw, true);
            if (is_array($data)) {
                $data = store_module_clean($data);
                if (!$includeHidden) {
                    $data = array_values(array_filter($data, fn($m) => empty($m['hidden'])));
                }
                return $data;
            }
        }
        return store_module_defaults();
    }
}

// ===== 勋章 =====

if (!function_exists('wp_builtin_medals')) {
    /** 内置勋章：认证用户（蓝）与管理员（绿） */
    function wp_builtin_medals(): array
    {
        return [
            [
                'id'      => 'certified',
                'name'    => '认证用户',
                'icon'    => url('public/assets/medals/certified.svg'),
                'color'   => '#2f80ed',
                'builtin' => true,
            ],
            [
                'id'      => 'admin',
                'name'    => '管理员',
                'icon'    => url('public/assets/medals/admin.svg'),
                'color'   => '#10a37f',
                'builtin' => true,
            ],
        ];
    }
}

if (!function_exists('wp_custom_medals')) {
    /** 后台自定义勋章（设置项 medals，JSON 数组） */
    function wp_custom_medals(): array
    {
        $raw = json_decode((string)setting('medals', '[]'), true);
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $m) {
            if (!is_array($m)) {
                continue;
            }
            $name = trim((string)($m['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $out[] = [
                'id'      => (string)($m['id'] ?? ('medal-' . substr(md5($name), 0, 6))),
                'name'    => $name,
                'icon'    => (string)($m['icon'] ?? ''),
                'color'   => (string)($m['color'] ?? '#0f9d76'),
                'builtin' => false,
            ];
        }
        return $out;
    }
}

if (!function_exists('wp_all_medals')) {
    /** 内置 + 自定义勋章 */
    function wp_all_medals(): array
    {
        return array_merge(wp_builtin_medals(), wp_custom_medals());
    }
}

if (!function_exists('wp_user_medals')) {
    /** 读取用户拥有的勋章（users.medals 存勋章 ID 列表） */
    function wp_user_medals(?int $userId): array
    {
        if (!$userId) {
            return [];
        }
        $row = \App\Core\Database::fetch('SELECT medals FROM users WHERE id = ? LIMIT 1', [$userId]);
        $ids = json_decode((string)($row['medals'] ?? ''), true);
        if (!is_array($ids)) {
            return [];
        }
        $ids = array_map('strval', $ids);
        $out = [];
        foreach (wp_all_medals() as $medal) {
            if (in_array($medal['id'], $ids, true)) {
                $out[] = $medal;
            }
        }
        return $out;
    }
}

if (!function_exists('wp_medal_icon_url')) {
    /** 勋章图标地址：空则使用默认勋章图 */
    function wp_medal_icon_url(array $medal): string
    {
        $icon = (string)($medal['icon'] ?? '');
        if ($icon === '') {
            return url('public/assets/medals/custom.svg');
        }
        return preg_match('#^https?://#i', $icon) ? $icon : url($icon);
    }
}

if (!function_exists('wp_medal_html')) {
    /** 输出勋章图标（img），可指定尺寸 */
    function wp_medal_html(array $medal, int $size = 16): string
    {
        return '<img class="wp-medal" src="' . e(wp_medal_icon_url($medal)) . '" alt="' . e($medal['name']) . '"'
            . ' title="' . e($medal['name']) . '" style="width:' . $size . 'px;height:' . $size . 'px;" loading="lazy">';
    }
}

// ===== 友情链接 =====

if (!function_exists('wp_link_url_safe')) {
    /** 校验外链地址：仅允许 http/https，并拒绝内网地址 */
    function wp_link_url_safe(string $url): string
    {
        $url = trim($url);
        if (!preg_match('#^https?://#i', $url)) {
            return '';
        }
        $host = strtolower((string)parse_url($url, PHP_URL_HOST));
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.local')) {
            return '';
        }
        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            $public = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
            if ($public === false) {
                return '';
            }
        }
        return $url;
    }
}

if (!function_exists('wp_links_fetch_rss')) {
    /** 抓取并解析单个 RSS / Atom 源 */
    function wp_links_fetch_rss(string $url, int $limit = 8): array
    {
        $url = wp_link_url_safe($url);
        if ($url === '' || !function_exists('curl_init')) {
            return [];
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_TIMEOUT        => 6,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_USERAGENT      => 'Wordpowered-Links/1.0',
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (!is_string($body) || $body === '' || $code >= 400) {
            return [];
        }
        $body = substr($body, 0, 800000);
        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($body, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
        if ($xml === false) {
            return [];
        }
        $items = [];
        if (isset($xml->channel->item)) {
            foreach ($xml->channel->item as $item) {
                $title = trim((string)$item->title);
                $link = trim((string)$item->link);
                if ($title === '' || $link === '') {
                    continue;
                }
                $items[] = ['title' => $title, 'link' => $link, 'date' => strtotime((string)$item->pubDate) ?: time()];
                if (count($items) >= $limit) {
                    break;
                }
            }
        } elseif (isset($xml->entry)) {
            foreach ($xml->entry as $entry) {
                $link = '';
                foreach ($entry->link as $l) {
                    $href = trim((string)$l['href']);
                    if ($href !== '') {
                        $link = $href;
                        break;
                    }
                }
                $title = trim((string)$entry->title);
                if ($title === '' || $link === '') {
                    continue;
                }
                $items[] = ['title' => $title, 'link' => $link, 'date' => strtotime((string)$entry->updated) ?: time()];
                if (count($items) >= $limit) {
                    break;
                }
            }
        }
        return $items;
    }
}

if (!function_exists('wp_links_rss_items')) {
    /** 聚合所有已审核链接的 RSS，带 30 分钟缓存 */
    function wp_links_rss_items(array $links, int $limit = 30, int $ttl = 1800): array
    {
        $cache = json_decode((string)setting('links_rss_cache', ''), true);
        if (is_array($cache) && isset($cache['t'], $cache['items']) && (time() - (int)$cache['t']) < $ttl) {
            return array_slice((array)$cache['items'], 0, $limit);
        }
        $items = [];
        foreach ($links as $link) {
            $rss = trim((string)($link['rss'] ?? ''));
            if ($rss === '') {
                continue;
            }
            foreach (wp_links_fetch_rss($rss, 8) as $item) {
                $item['site'] = (string)$link['name'];
                $item['site_url'] = (string)$link['url'];
                $items[] = $item;
            }
        }
        usort($items, fn($a, $b) => ($b['date'] ?? 0) <=> ($a['date'] ?? 0));
        $items = array_slice($items, 0, 30);
        \App\Models\Setting::save([
            'links_rss_cache' => json_encode(['t' => time(), 'items' => $items], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
        return array_slice($items, 0, $limit);
    }
}

if (!function_exists('wp_link_avatar_url')) {
    /** 友链头像：优先使用自定义头像，否则自动取网站 favicon */
    function wp_link_avatar_url(array $link): string
    {
        $avatar = trim((string)($link['avatar'] ?? ''));
        if ($avatar !== '') {
            return preg_match('#^https?://#i', $avatar) ? $avatar : url($avatar);
        }
        $siteUrl = (string)($link['url'] ?? '');
        $host = (string)parse_url($siteUrl, PHP_URL_HOST);
        if ($host === '') {
            return '';
        }
        $scheme = (string)parse_url($siteUrl, PHP_URL_SCHEME) ?: 'https';
        return $scheme . '://' . $host . '/favicon.ico';
    }
}

if (!function_exists('wp_is_store_path')) {
    /** 当前请求是否处于商店相关页面 */
    function wp_is_store_path(): bool
    {
        $path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $base = (string)parse_url(url('store'), PHP_URL_PATH);
        $base = rtrim($base !== '' ? $base : '/store', '/');
        if ($base === '') {
            $base = '/store';
        }
        return $path === $base || strpos($path . '/', $base . '/') === 0;
    }
}

if (!function_exists('wp_store_nav_categories')) {
    /** 商店导航用的分类（失败时返回空数组） */
    function wp_store_nav_categories(int $limit = 8): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        try {
            $cache = \App\Core\Database::fetchAll(
                'SELECT name, slug FROM product_categories ORDER BY name ASC LIMIT ' . max(1, $limit)
            );
        } catch (\Throwable $e) {
            $cache = [];
        }
        return $cache;
    }
}
