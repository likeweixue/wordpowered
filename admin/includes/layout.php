<?php
/**
 * 后台布局（Cloudflare 风格）
 * 左侧菜单分组，右侧内容区
 */

declare(strict_types=1);

// 齿轮图标（8 齿 + 中心圆孔）
function admin_gear_svg(string $size = '18'): string
{
    return '<svg viewBox="0 0 24 24" width="' . $size . '" height="' . $size . '"><path fill="currentColor" d="M19.14 12.94c.04-.3.06-.61.06-.94 0-.32-.02-.64-.07-.94l2.03-1.58a.5.5 0 0 0 .12-.61l-1.92-3.32a.5.5 0 0 0-.59-.22l-2.39.96c-.5-.38-1.03-.7-1.62-.94l-.36-2.54a.48.48 0 0 0-.48-.41h-3.84c-.24 0-.43.17-.47.41l-.36 2.54c-.59.24-1.13.57-1.62.94l-2.39-.96a.5.5 0 0 0-.59.22L2.74 8.87c-.12.21-.08.47.12.61l2.03 1.58c-.05.3-.09.63-.09.94s.02.64.07.94l-2.03 1.58a.5.5 0 0 0-.12.61l1.92 3.32c.12.22.37.29.59.22l2.39-.96c.5.38 1.03.7 1.62.94l.36 2.54c.05.24.24.41.48.41h3.84c.24 0 .44-.17.47-.41l.36-2.54c.59-.24 1.13-.56 1.62-.94l2.39.96c.22.08.47 0 .59-.22l1.92-3.32c.12-.22.07-.47-.12-.61l-2.01-1.58zM12 15.6c-1.98 0-3.6-1.62-3.6-3.6s1.62-3.6 3.6-3.6 3.6 1.62 3.6 3.6-1.62 3.6-3.6 3.6z"/></svg>';
}

// 图标函数（复古 SVG）
function admin_icon(string $name): string
{
    $icons = [
        'home'     => '<svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M12 3l9 8h-3v9h-5v-6h-2v6H6v-9H3z"/></svg>',
        'article'  => '<svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M4 4h16v4H4V4zm0 6h16v4H4v-4zm0 6h10v4H4v-4z"/></svg>',
        'folder'   => '<svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M3 5a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5z"/></svg>',
        'tag'      => '<svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M20 4h-9.6L3 11.4 12.6 21 20 13.6V4zm-4 4a1.5 1.5 0 1 1 0-3 1.5 1.5 0 0 1 0 3z"/></svg>',
        'file'     => '<svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M6 2h9l5 5v15H6V2zm8 1.5V7h3.5L14 3.5z"/></svg>',
        'comment'  => '<svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M3 4h18v12H7l-4 4V4z"/></svg>',
        'image'    => '<svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M3 4h18v16H3V4zm2 2v10l4-4 3 3 3-3 4 4V6H5z"/></svg>',
        'palette'  => '<svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M12 2a10 10 0 1 0 0 20c1 0 1.5-.8 1.5-1.5 0-.4-.1-.7-.3-1-.2-.3-.3-.6-.3-.9 0-.8.7-1.5 1.5-1.5H16a6 6 0 0 0 6-6c0-5-4.5-9.1-10-9.1z"/></svg>',
        'menu'     => '<svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M3 5h18v2H3V5zm0 6h18v2H3v-2zm0 6h18v2H3v-2z"/></svg>',
        'settings' => admin_gear_svg(),
        'plugin'   => '<svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M20.5 11H19V7a2 2 0 0 0-2-2h-4V3.5a2.5 2.5 0 0 0-5 0V5H4a2 2 0 0 0-2 2v4h1.5a2.5 2.5 0 0 1 0 5H2v4a2 2 0 0 0 2 2h4v-1.5a2.5 2.5 0 0 1 5 0V22h4a2 2 0 0 0 2-2v-4h1.5a2.5 2.5 0 0 0 0-5z"/></svg>',
        'people'   => '<svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zm0 2c-3 0-6 1.5-6 4.5V19h12v-1.5C15 14.5 12 13 9 13zm7-2a3 3 0 1 0 0-6 3 3 0 0 0 0 6zm0 2c.5 0 1 .1 1.5.2 1 .3 1.8.8 2.5 1.4.3-.5.5-1.1.5-1.6 0-2.6-2.5-4-5.5-4 .6 0 1 .4 1 1s-.4 1-1 1c.3 0 .6.1.9.2.2.4.3.8.3 1.3.1.3.2.5.2.8.2-.1.4-.3.6-.3z"/></svg>',
        'user'     => '<svg viewBox="0 0 24 24" width="18" height="18"><circle cx="12" cy="8" r="4" fill="currentColor"/><path fill="currentColor" d="M4 20a8 8 0 0 1 16 0z"/></svg>',
        'database' => '<svg viewBox="0 0 24 24" width="18" height="18"><ellipse fill="currentColor" cx="12" cy="5" rx="8" ry="3"/><path fill="currentColor" d="M4 5v7c0 1.7 3.6 3 8 3s8-1.3 8-3V5c0 1.7-3.6 3-8 3s-8-1.3-8-3zm0 9v7c0 1.7 3.6 3 8 3s8-1.3 8-3v-7c0 1.7-3.6 3-8 3s-8-1.3-8-3z"/></svg>',
        'logout'   => '<svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M5 3h9v2H5v14h9v2H5V3zm12 5l-1.4 1.4L18.2 12H9v2h9.2l-2.6 2.6L17 18l5-5-5-5z"/></svg>',
        'store'    => '<svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M4 4h16l1.5 5a3 3 0 0 1-2.9 3.8c-.9 0-1.7-.4-2.3-1a3 3 0 0 1-4.3 0 3 3 0 0 1-4.3 0 3 3 0 0 1-2.3 1A3 3 0 0 1 2.5 9L4 4zm1 9.7V20h14v-6.3a4.9 4.9 0 0 1-3-.9 4.9 4.9 0 0 1-6 0 4.9 4.9 0 0 1-3 .9z"/></svg>',
        'cart'     => '<svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M7 18a2 2 0 1 0 0 4 2 2 0 0 0 0-4zm10 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM3 3h3l2.7 10.4a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.5L22 6H7.4L6.8 3.8A2 2 0 0 0 4.9 2H3v1z"/></svg>',
        'gift'     => '<svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M20 8h-3.2a2.8 2.8 0 0 0-4.8-2 2.8 2.8 0 0 0-4.8 2H4v4h2v8h12v-8h2V8zm-7-2a1 1 0 1 1 0 2h-2a1 1 0 1 1 0-2h2zM8 6a1 1 0 1 1 2 0H8zm3 14h-3v-6h3v6zm5 0h-3v-6h3v6z"/></svg>',
        'gear'     => admin_gear_svg(),
    ];
    return $icons[$name] ?? $icons['file'];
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
// 提前应用暗色与侧栏方位，避免刷新时闪烁
(function () {
    var root = document.documentElement;
    try {
        if (localStorage.getItem('wp_admin_dark') === '1') { root.classList.add('dark-mode'); }
        if (localStorage.getItem('wp_sidebar_side') === 'right') { root.classList.add('sidebar-right'); }
    } catch (e) {}
})();
</script>
<link rel="stylesheet" href="<?php echo url('admin/assets/css/admin.css'); ?>?v=<?php echo (int)(@filemtime(WP_ADMIN . '/assets/css/admin.css') ?: time()); ?>">
</head>
<body>
<div class="admin-shell">
    <!-- 侧边栏 -->
    <aside class="sidebar">
        <div class="sidebar-brand">
            <a href="<?php echo url(); ?>" title="返回前台首页">
                <?php if ((string)setting('admin_logo', '') !== ''): ?>
                    <?php $adminLogoSrc = preg_match('#^https?://#i', (string)setting('admin_logo')) ? (string)setting('admin_logo') : url((string)setting('admin_logo')); ?>
                    <img src="<?php echo e($adminLogoSrc); ?>" alt="Logo" class="brand-logo-admin">
                <?php else: ?>
                    <img src="<?php echo url('admin/assets/img/logo.svg'); ?>" alt="Wordpowered" class="brand-dot">
                <?php endif; ?>
                <span class="brand-name">Wordpowered</span>
            </a>
        </div>

        <nav class="sidebar-nav">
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
                $filtered['商店'] = ['profile_store' => ['商店', 'store']];
                $renderNav = $filtered;
            }
            foreach ($renderNav as $group => $items): ?>
                <div class="nav-group"><?php echo e($group); ?></div>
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
                       class="nav-item <?php echo $active ? 'active' : ''; ?>">
                        <span class="nav-icon"><?php echo admin_icon($item[1]); ?></span>
                        <span><?php echo e($item[0]); ?></span>
                    </a>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-footer">
            <?php
            $navUser = \App\Core\Auth::user() ?: [];
            $navAvatar = (string)($navUser['avatar'] ?? '');
            ?>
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
                <button type="button" class="sidebar-dark" id="admin-dark-toggle" onclick="wp_toggle_admin_dark()" title="切换暗色模式">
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
            </div>
            <div class="user-menu-pop" id="user-menu-pop" style="display:none;">
                <a href="<?php echo url('admin/logout.php'); ?>" class="user-menu-item">退出登录</a>
            </div>
        </div>
    </aside>

    <!-- 主区域 -->
    <div class="main-area">
        <header class="topbar">
            <div class="topbar-left">
                <?php if (($activePage ?? '') === 'post_edit'): ?>
                    <button type="button" class="sidebar-toggle editor-zen-toggle" onclick="wp_toggle_editor_zen()" title="沉浸写作：隐藏/显示菜单栏">
                        <svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M4 4h6v2H6v4H4V4zm10 0h6v6h-2V6h-4V4zM4 14h2v4h4v2H4v-6zm14 0h2v6h-6v-2h4v-4z"/></svg>
                    </button>
                <?php endif; ?>
                <h1 class="page-title"><?php echo e($pageTitle ?? ''); ?></h1>
            </div>
            <div class="topbar-right">
                <?php if (!empty($topbarAction)): ?>
                    <?php echo $topbarAction; ?>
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
<script src="<?php echo url('admin/assets/js/admin.js'); ?>?v=<?php echo (int)(@filemtime(WP_ADMIN . '/assets/js/admin.js') ?: time()); ?>"></script>
</body>
</html>
