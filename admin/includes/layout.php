<?php
/**
 * 后台布局（Cloudflare 风格）
 * 左侧菜单分组，右侧内容区
 */

declare(strict_types=1);

require_once __DIR__ . '/icons.php';

// 后台图标（Tabler Icons，内联 SVG）
function admin_icon(string $name): string
{
    $icons = [
        'home'     => 'home',
        'article'  => 'file-text',
        'language' => 'language',
        'folder'   => 'folder',
        'tag'      => 'tag',
        'file'     => 'file',
        'comment'  => 'message-circle',
        'image'    => 'photo',
        'medal'    => 'award',
        'link'     => 'link',
        'palette'  => 'palette',
        'menu'     => 'menu-2',
        'settings' => 'settings',
        'plugin'   => 'puzzle',
        'people'   => 'users',
        'user'     => 'user',
        'database' => 'database',
        'migrate'  => 'arrows-horizontal',
        'logout'   => 'logout',
        'store'    => 'building-store',
        'cart'     => 'shopping-cart',
        'wallet'   => 'wallet',
        'gift'     => 'gift',
        'gear'     => 'settings',
        'send'     => 'send',
        'check'    => 'check',
    ];
    return wp_icon_svg($icons[$name] ?? 'file', 18);
}
?>
<?php if (($_GET['embed'] ?? '') === '1'): ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo e($pageTitle ?? '附件库'); ?></title>
<link rel="stylesheet" href="<?php echo url('admin/assets/css/admin.css'); ?>?v=<?php echo (int)(@filemtime(WP_ADMIN . '/assets/css/admin.css') ?: time()); ?>">
</head>
<body class="media-picker-embed">
<main class="content">
    <div class="media-picker-embed-bar">
        <strong><?php echo e($pageTitle ?? '附件库'); ?></strong>
        <div><?php echo $topbarAction ?? ''; ?></div>
    </div>
    <?php foreach (flash() as $type => $messages): ?>
        <?php foreach ($messages as $msg): ?>
            <div class="alert alert-<?php echo e($type); ?>"><?php echo e($msg); ?></div>
        <?php endforeach; ?>
    <?php endforeach; ?>
    <?php echo $content ?? ''; ?>
</main>
<script src="<?php echo url('admin/assets/js/admin.js'); ?>?v=<?php echo (int)(@filemtime(WP_ADMIN . '/assets/js/admin.js') ?: time()); ?>"></script>
</body>
</html>
<?php return; ?>
<?php endif; ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo e($pageTitle ?? '后台'); ?> - <?php echo e(setting('site_name', 'Wordpowered')); ?></title>
<script>
window.WP_TRANSLOAD_URL = <?php echo json_encode(url('admin/transload.php'), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
<?php
$wpOtpRequired = false;
try {
    $wpOtpRequired = \App\Core\TwoFactor::needsSensitiveVerify((int)\App\Core\Auth::id());
} catch (\Throwable $e) {
    $wpOtpRequired = false;
}
?>
window.WP_OTP_REQUIRED = <?php echo $wpOtpRequired ? 'true' : 'false'; ?>;
// 提前应用主题（日夜 + 色调）与侧栏方位，避免刷新时闪烁
(function () {
    var root = document.documentElement;
    try {
        var raw = localStorage.getItem('wp_admin_theme');
        var t = raw ? (JSON.parse(raw) || {}) : null;
        if (!t) {
            t = { mode: localStorage.getItem('wp_admin_dark') === '1' ? 'dark' : 'light', tone: 'default' };
        }
        var toMin = function (v) {
            var p = String(v || '08:00').split(':');
            return (parseInt(p[0], 10) || 0) * 60 + (parseInt(p[1], 10) || 0);
        };
        var dark = false;
        if (t.mode === 'dark') {
            dark = true;
        } else if (t.mode === 'system') {
            dark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
        } else if (t.mode === 'diy') {
            var s = toMin(t.start || '08:00');
            var e = toMin(t.end || '19:00');
            var now = new Date();
            var n = now.getHours() * 60 + now.getMinutes();
            // 起止之间为白色（白天），之外自动切到暗色
            dark = (s === e) ? false : (s < e ? !(n >= s && n < e) : !(n >= s || n < e));
        }
        if (dark) { root.classList.add('dark-mode'); }
        if (t.tone === 'yellow') { root.classList.add('admin-tone-yellow'); }
        else if (t.tone === 'green') { root.classList.add('admin-tone-green'); }
        var pos = localStorage.getItem('wp_sidebar_pos');
        if (!pos) { pos = localStorage.getItem('wp_sidebar_side') === 'right' ? 'right' : 'left'; }
        if (pos !== 'left') { root.classList.add('sidebar-' + pos); }
    } catch (e) {}
})();
</script>
<link rel="stylesheet" href="<?php echo url('admin/assets/css/admin.css'); ?>?v=<?php echo (int)(@filemtime(WP_ADMIN . '/assets/css/admin.css') ?: time()); ?>">
</head>
<body class="<?php echo !empty($selfMode) ? 'self-mode ' : ''; ?>page-<?php echo e($activePage ?? ''); ?>">
<div class="admin-shell">
    <!-- 侧边栏 -->
    <aside class="sidebar">
        <div class="sidebar-brand">
            <a href="<?php echo url(); ?>" title="返回前台首页">
                <?php if ((string)setting('admin_logo', '') !== ''): ?>
                    <?php $adminLogoSrc = preg_match('#^https?://#i', (string)setting('admin_logo')) ? (string)setting('admin_logo') : url((string)setting('admin_logo')); ?>
                    <img src="<?php echo e($adminLogoSrc); ?>" alt="Logo" class="brand-logo-admin">
                <?php else: ?>
                    <img src="<?php echo url('admin/assets/img/logo.svg') . '?v=' . WP_VERSION; ?>" alt="Wordpowered" class="brand-dot">
                <?php endif; ?>
                <span class="brand-name">Wordpowered</span>
            </a>
        </div>

        <?php $navUser = \App\Core\Auth::user() ?: []; ?>
        <nav class="sidebar-nav"
             data-nav-storage="wp_admin_nav_order:<?php echo e(($navUser['id'] ?? 0) . ':' . ($navUser['role'] ?? '') . (!empty($selfMode) ? ':self' : ':full')); ?>"
             title="拖拽菜单可调整顺序；双击分组名恢复默认顺序">
            <?php
            // 个人中心态：显示「我的」「仪表盘」「文章」「商店」；其他页显示完整菜单
            $renderNav = $nav;
            $isStoreView = (($_GET['view'] ?? '') === 'store');
            if (!empty($selfMode)) {
                $simpleKeys = ['profile', 'dashboard', 'posts', 'comments', 'says'];
                $filtered = [];
                foreach ($nav as $group => $items) {
                    $kept = array_filter($items, fn($k) => in_array($k, $simpleKeys, true), ARRAY_FILTER_USE_KEY);
                    if ($kept) {
                        $filtered[$group] = $kept;
                    }
                }
                // 「内容」分组下方追加「商店」入口（订单 / 优惠券 / 地址 / 售后）
                if (setting('store_enabled', '0') === '1') {
                    $filtered['商店'] = ['profile_store' => ['商店', 'store']];
                }
                $renderNav = $filtered;
            }
            // 更新红点：概述 / 仪表盘顺带刷新检查结果，其余页面只读缓存
            $wpUpd = [];
            try {
                $wpUpd = (!empty($admin) && in_array($activePage, ['overview', 'dashboard'], true))
                    ? \App\Core\Updater::info()
                    : \App\Core\Updater::cached();
            } catch (\Throwable $e) {
                $wpUpd = [];
            }
            $wpUpdDot = !empty($admin) && !empty($wpUpd['update'])
                && setting('update_dismissed', '') !== (string)($wpUpd['version'] ?? '');

            // 各菜单待处理数量（用于一闪一闪的绿色提示点）
            $wpNavDots = [];
            try {
                $wpNavDots['reviews'] = \App\Models\PostReview::pendingCountFor(
                    (int)\App\Core\Auth::id(),
                    !empty($admin)
                );
                $wpNavDots['comments'] = (int)(\App\Core\Database::fetch(
                    "SELECT COUNT(*) AS c FROM comments WHERE status = 'pending'"
                )['c'] ?? 0);
                $wpNavDots['messages'] = (int)(\App\Core\Database::fetch(
                    "SELECT COUNT(*) AS c FROM messages WHERE status = 'pending'"
                )['c'] ?? 0);
                $wpNavDots['links'] = (int)(\App\Core\Database::fetch(
                    "SELECT COUNT(*) AS c FROM links WHERE status = 'pending'"
                )['c'] ?? 0);
                $wpNavDots['store_orders'] = (int)(\App\Core\Database::fetch(
                    "SELECT COUNT(*) AS c FROM store_orders WHERE status IN ('pending','paid')"
                )['c'] ?? 0);
                $wpNavDots['aftersales'] = (int)(\App\Core\Database::fetch(
                    "SELECT COUNT(*) AS c FROM store_aftersales WHERE status = 'pending'"
                )['c'] ?? 0);
                // 追加售后聊天里买家发来的未读消息
                try {
                    $wpNavDots['aftersales'] += \App\Models\StoreAftersale::unreadTotalForAdmin();
                } catch (\Throwable $e) {
                    // 字段未就绪时忽略
                }
            } catch (\Throwable $e) {
                $wpNavDots = [];
            }
            // 虚拟货币：待确认充值提醒（表不存在时忽略，不影响其他红点）
            try {
                $wpNavDots['store_wallets'] = (int)(\App\Core\Database::fetch(
                    "SELECT COUNT(*) AS c FROM store_recharges WHERE status = 'pending'"
                )['c'] ?? 0);
            } catch (\Throwable $e) {
                $wpNavDots['store_wallets'] = 0;
            }
            // 个人中心：售后有新回复 / 订单有新发货时在「商店」入口闪烁
            try {
                $wpNavUserId = (int)\App\Core\Auth::id();
                $wpNavDots['profile_store'] = $wpNavUserId > 0
                    ? \App\Models\StoreAftersale::unreadTotalForUser($wpNavUserId)
                        + \App\Models\StoreOrder::unseenForUser($wpNavUserId)
                    : 0;
            } catch (\Throwable $e) {
                $wpNavDots['profile_store'] = 0;
            }
            ?>
            <?php foreach ($renderNav as $group => $items): ?>
                <div class="nav-section" data-nav-group="<?php echo e($group); ?>">
                    <div class="nav-group" title="双击恢复默认菜单顺序"><?php echo e($group); ?></div>
                    <div class="nav-items">
                <?php foreach ($items as $key => $item): ?>
                    <?php
                    if ($key === 'profile_store') {
                        // 个人中心「商店」视图入口
                        $link = 'admin/index.php?page=profile&view=store';
                        $active = $isStoreView;
                    } else {
                        // 个人中心态下，仪表盘/文章链接加 self=1（只看自己的数据）
                        $link = 'admin/index.php?page=' . $key;
                        if (!empty($selfMode) && in_array($key, ['dashboard', 'posts', 'comments', 'says'], true)) {
                            $link .= '&self=1';
                        }
                        $active = ($activePage === $key);
                    }
                    ?>
                    <a href="<?php echo url($link); ?>"
                       class="nav-item <?php echo $active ? 'active' : ''; ?>"
                       data-nav-key="<?php echo e($key); ?>" draggable="true">
                        <span class="nav-icon"><?php echo admin_icon($item[1]); ?></span>
                        <span><?php echo e($item[0]); ?></span>
                        <?php if ($key === 'overview' && $wpUpdDot): ?><span class="nav-dot" title="有新版本 <?php echo e((string)($wpUpd['version'] ?? '')); ?>" aria-hidden="true"></span><?php endif; ?>
                        <?php if (!empty($wpNavDots[$key])): ?>
                            <span class="nav-dot is-green" title="<?php echo (int)$wpNavDots[$key]; ?> 条待处理" aria-hidden="true"></span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-footer">
            <?php $navAvatar = (string)($navUser['avatar'] ?? ''); ?>
            <div class="sidebar-user">
                <button type="button" class="user-chip" onclick="wp_toggle_user_menu(event)">
                    <span class="avatar-circle<?php echo $navAvatar !== '' ? ' has-image' : ''; ?>">
                        <?php if ($navAvatar !== ''): ?>
                            <img src="<?php echo e(url($navAvatar)); ?>" alt="<?php echo e($navUser['nickname'] ?? ''); ?>">
                        <?php else: ?>
                            <?php echo e(mb_substr($navUser['nickname'] ?? 'U', 0, 1)); ?>
                        <?php endif; ?>
                    </span>
                    <span class="user-info">
                        <span class="user-name"><?php echo e($navUser['nickname'] ?? ''); ?></span>
                        <span class="user-role"><?php echo e($navUser['role'] ?? ''); ?></span>
                    </span>
                </button>
                <button type="button" class="sidebar-dark" id="admin-dark-toggle" onclick="wp_toggle_theme_panel(event)" title="主题与色调">
                    <svg class="icon-moon" viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M12.3 3a9 9 0 0 0 0 18c3.9 0 7.2-2.5 8.5-6a7.5 7.5 0 0 1-8.5-12z"/></svg>
                    <svg class="icon-sun" viewBox="0 0 24 24" width="18" height="18"><circle cx="12" cy="12" r="4" fill="currentColor"/><g stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 2v2M12 20v2M2 12h2M20 12h2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M19.1 4.9l-1.4 1.4M6.3 17.7l-1.4 1.4"/></g></svg>
                </button>
                <button type="button" class="sidebar-toggle sidebar-toggle-footer" onclick="wp_toggle_sidebar()" title="折叠/展开菜单栏">
                    <svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M3 5h18v2H3V5zm0 6h18v2H3v-2zm0 6h18v2H3v-2z"/></svg>
                </button>
                <?php if (!empty($isAdmin)): ?>
                    <?php if (!empty($selfMode)): ?>
                        <a href="<?php echo url('admin/index.php?page=dashboard'); ?>" class="logout-btn" title="进入管理中心"><?php echo admin_icon('gear'); ?></a>
                    <?php else: ?>
                        <a href="<?php echo url('admin/index.php?page=profile'); ?>" class="logout-btn" title="个人中心"><?php echo admin_icon('user'); ?></a>
                    <?php endif; ?>
                <?php endif; ?>
                <button type="button" class="logout-btn btn-plain" onclick="wp_toggle_sidebar_side()" title="移动菜单栏（左/右切换）">
                    <svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M4 7h9V4l6 4.5L13 13v-3H4V7zm16 10h-9v-3l-6 4.5L11 23v-3h9v-3z"/></svg>
                </button>
                <button type="button" class="logout-btn btn-plain" onclick="wp_toggle_sidebar_vertical()" title="移动菜单栏（上/下切换）">
                    <svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M9 2l5 5h-3v6H7V7H4l5-5zm6 20l-5-5h3v-6h4v6h3l-5 5z"/></svg>
                </button>
            </div>
            <div class="user-menu-pop" id="user-menu-pop" style="display:none;">
                <a href="<?php echo url('admin/logout.php'); ?>" class="user-menu-item">退出登录</a>
            </div>
            <div class="theme-pop" id="admin-theme-pop" style="display:none;">
                <div class="theme-pop-section">
                    <div class="theme-pop-label">日夜</div>
                    <div class="theme-pop-modes">
                        <button type="button" class="theme-mode-btn" data-mode="light" onclick="wp_set_admin_mode('light')">白天</button>
                        <button type="button" class="theme-mode-btn" data-mode="dark" onclick="wp_set_admin_mode('dark')">晚上</button>
                        <button type="button" class="theme-mode-btn" data-mode="system" onclick="wp_set_admin_mode('system')">跟随系统</button>
                        <button type="button" class="theme-mode-btn" data-mode="diy" onclick="wp_set_admin_mode('diy')">DIY</button>
                    </div>
                    <div class="theme-pop-range" id="admin-theme-range">
                        <span class="theme-pop-hint">白天时段</span>
                        <input type="time" id="admin-theme-start" value="08:00" onchange="wp_set_admin_range()">
                        <span class="theme-pop-sep">—</span>
                        <input type="time" id="admin-theme-end" value="19:00" onchange="wp_set_admin_range()">
                    </div>
                </div>
                <div class="theme-pop-section">
                    <div class="theme-pop-label">色调</div>
                    <div class="theme-pop-tones">
                        <button type="button" class="theme-tone-btn" data-tone="default" onclick="wp_set_admin_tone('default')">
                            <span class="theme-tone-dot" style="background:#f5f5f5;"></span>白色系
                        </button>
                        <button type="button" class="theme-tone-btn" data-tone="yellow" onclick="wp_set_admin_tone('yellow')">
                            <span class="theme-tone-dot" style="background:#f6ecd4;"></span>黄色系
                        </button>
                        <button type="button" class="theme-tone-btn" data-tone="green" onclick="wp_set_admin_tone('green')">
                            <span class="theme-tone-dot" style="background:#d7ead7;"></span>护眼绿
                        </button>
                    </div>
                </div>
            </div>
        </div>
        <div class="sidebar-resizer" id="sidebar-resizer" title="拖动调整宽度，双击恢复默认" aria-hidden="true"></div>
    </aside>

    <!-- 移动端菜单抽屉遮罩：点击空白处收起 -->
    <div class="mobile-nav-backdrop" onclick="wp_mobile_nav_close()"></div>

    <!-- 主区域 -->
    <div class="main-area">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="mobile-nav-toggle" onclick="wp_mobile_nav_toggle()" title="菜单" aria-label="菜单">
                    <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path fill="currentColor" d="M3 5h18v2H3V5zm0 6h18v2H3v-2zm0 6h18v2H3v-2z"/></svg>
                </button>
                <?php if (($activePage ?? '') === 'post_edit'): ?>
                    <button type="button" class="sidebar-toggle editor-zen-toggle" onclick="wp_toggle_editor_zen()" title="沉浸写作：隐藏/显示菜单栏">
                        <svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M4 4h6v2H6v4H4V4zm10 0h6v6h-2V6h-4V4zM4 14h2v4h4v2H4v-6zm14 0h2v6h-6v-2h4v-4z"/></svg>
                    </button>
                <?php endif; ?>
                <h1 class="page-title"><?php echo e($pageTitle ?? ''); ?></h1>
            </div>
            <div class="topbar-right">
                <?php if (in_array($activePage ?? '', ['store', 'products', 'store_orders', 'store_users', 'store_wallets', 'promotions'], true)): ?>
                    <a href="<?php echo url('store'); ?>" target="_blank" rel="noopener" class="btn btn-sm btn-secondary">访问商店</a>
                <?php endif; ?>
                <?php if (!empty($topbarAction)): ?>
                    <?php echo $topbarAction; ?>
                <?php endif; ?>
                <?php if (!empty($selfMode) && ($activePage ?? '') === 'posts'): ?>
                    <a href="<?php echo url('admin/index.php?page=post_edit&self=1'); ?>" class="mobile-compose-btn" title="写文章" aria-label="写文章"><?php echo wp_icon_svg('send', 20); ?></a>
                <?php elseif (!empty($selfMode) && ($activePage ?? '') === 'says'): ?>
                    <button type="button" class="mobile-compose-btn" onclick="wp_mobile_say_action(this)" title="写说说" aria-label="写说说"><?php echo wp_icon_svg('send', 20); ?></button>
                <?php endif; ?>
            </div>
        </header>

        <main class="content">
            <?php
            // 闪现消息
            $flashes = flash();
            if ($flashes) {
                foreach ($flashes as $type => $messages) {
                    foreach ($messages as $msg) {
                        echo '<div class="alert alert-' . e($type) . '">' . e($msg) . '</div>';
                    }
                }
            }
            ?>
            <?php echo $content ?? ''; ?>
        </main>
    </div>
</div>
<?php if (!empty($selfMode)): ?>
<nav class="mobile-self-nav" aria-label="个人中心导航">
    <?php
    $mobileActivePage = ($activePage ?? '') === 'post_edit' ? 'posts' : ($activePage ?? '');
    $mobileNavItems = [
        'posts' => ['文章', 'article', 'admin/index.php?page=posts&self=1'],
        'says' => ['说说', 'quote', 'admin/index.php?page=says&self=1'],
        'comments' => ['评论', 'comment', 'admin/index.php?page=comments&self=1'],
        'profile' => ['我的', 'user', 'admin/index.php?page=profile'],
    ];
    ?>
    <?php foreach ($mobileNavItems as $key => $item): ?>
        <a href="<?php echo url($item[2]); ?>" class="mobile-self-nav-item<?php echo $mobileActivePage === $key ? ' active' : ''; ?>"<?php echo $mobileActivePage === $key ? ' aria-current="page"' : ''; ?>>
            <span class="mobile-self-nav-icon"><?php echo admin_icon($item[1]); ?></span>
            <span><?php echo e($item[0]); ?></span>
        </a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>
<script src="<?php echo url('admin/assets/js/admin.js'); ?>?v=<?php echo (int)(@filemtime(WP_ADMIN . '/assets/js/admin.js') ?: time()); ?>"></script>
</body>
</html>
