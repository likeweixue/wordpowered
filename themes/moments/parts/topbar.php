<?php
/**
 * 顶栏模块（可被首页模块构建器调用，也可被 header.php 默认调用）
 * 可选变量 $module：['settings'=>['menu_id'=>'', 'bg'=>'']]
 */
use App\Models\Menu;
$settings = isset($module) && is_array($module) ? ($module['settings'] ?? []) : [];
$menuId = !empty($settings['menu_id']) ? (int)$settings['menu_id'] : 0;
$customBg = !empty($settings['bg']) ? trim((string)$settings['bg']) : '';
$navItems = $menuId > 0 ? wp_menu_tree($menuId) : Menu::byLocation('primary');
$headerStyle = $customBg !== '' ? 'background:' . e($customBg) . ';' : '';
$currentSiteName = setting('site_name', 'Wordpowered');
?>
<header class="site-header" style="<?php echo $headerStyle; ?>">
    <div class="container header-inner">
        <a href="<?php echo url(); ?>" class="brand">
            <?php if ((string)setting('site_logo', '') !== ''): ?>
                <?php
                // 本地路径需转成绝对地址，否则文章页等子路径页面会 404
                $logoSrc = (string)setting('site_logo');
                if (!preg_match('#^(https?:)?//#i', $logoSrc) && strpos($logoSrc, 'data:') !== 0) {
                    $logoSrc = url($logoSrc);
                }
                ?>
                <img src="<?php echo e($logoSrc); ?>" alt="<?php echo e($currentSiteName); ?>" class="brand-logo">
            <?php else: ?>
                <img src="<?php echo url('themes/qingyue/logo.svg'); ?>" alt="<?php echo e($currentSiteName); ?>" class="brand-mark">
            <?php endif; ?>
            <?php if (setting('site_logo_show_name', '1') === '1'): ?>
            <span class="brand-text"><?php echo e($currentSiteName); ?></span>
            <?php endif; ?>
        </a>
        <nav class="main-nav" id="main-nav">
            <?php if (setting('store_show_nav', '1') === '1'): ?>
                <a href="<?php echo url('store'); ?>">商店</a>
            <?php endif; ?>
            <?php if (setting('links_show_nav', '1') === '1'): ?>
                <a href="<?php echo url('links'); ?>">友情链接</a>
            <?php endif; ?>
            <?php foreach ($navItems as $item): ?>
                <?php if (empty($item['children'])): ?>
                    <a href="<?php echo e($item['url']); ?>" target="<?php echo e($item['target']); ?>"><?php echo e($item['title']); ?></a>
                <?php else: ?>
                    <div class="nav-dropdown">
                        <a href="<?php echo e($item['url']); ?>"><?php echo e($item['title']); ?> ▾</a>
                        <div class="dropdown-menu">
                            <div class="container">
                                <?php foreach ($item['children'] as $child): ?>
                                    <a href="<?php echo e($child['url']); ?>" target="<?php echo e($child['target']); ?>"><?php echo e($child['title']); ?></a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>
        <div class="header-actions">
            <button type="button" class="search-icon-btn" onclick="toggleSearchPanel()" aria-label="搜索">
                <svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M15.5 14h-.79l-.28-.27a6.5 6.5 0 1 0-.7.7l.27.28v.79l5 5 1.5-1.5-5-5zm-6 0A4.5 4.5 0 1 1 14 9.5 4.5 4.5 0 0 1 9.5 14z"/></svg>
            </button>
            <button type="button" class="theme-toggle" onclick="toggleDarkMode()" title="暗色/明亮切换">
                <svg class="icon-moon" viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M21.64 13a1 1 0 0 0-1.05-.14 8.05 8.05 0 0 1-3.37.73 8.15 8.15 0 0 1-8.14-8.1 8.59 8.59 0 0 1 .25-2A1 1 0 0 0 8 2.36a10.14 10.14 0 1 0 14 11.69 1 1 0 0 0-.36-1.05z"/></svg>
                <svg class="icon-sun" viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M12 1.5a1 1 0 0 1 1 1v1.5a1 1 0 1 1-2 0V2.5a1 1 0 0 1 1-1zM5.6 3.2a1 1 0 0 1 1.4 0l1.1 1.1a1 1 0 0 1-1.4 1.4L5.6 4.6a1 1 0 0 1 0-1.4zm12.8 0a1 1 0 0 1 0 1.4l-1.1 1.1a1 1 0 1 1-1.4-1.4l1.1-1.1a1 1 0 0 1 1.4 0zM12 6a6 6 0 1 0 0 12 6 6 0 0 0 0-12zM1.5 11a1 1 0 0 1 1-1H4a1 1 0 1 1 0 2H2.5a1 1 0 0 1-1-1zm17 0a1 1 0 0 1 1-1h1.5a1 1 0 1 1 0 2H19.5a1 1 0 0 1-1-1zM5.6 19.4a1 1 0 0 1 1.4 0l1.1 1.1a1 1 0 0 1-1.4 1.4l-1.1-1.1a1 1 0 0 1 0-1.4zm12.8 0a1 1 0 0 1 0 1.4l-1.1 1.1a1 1 0 0 1-1.4-1.4l1.1-1.1a1 1 0 0 1 1.4 0zM12 20.5a1 1 0 0 1 1 1V23a1 1 0 1 1-2 0v-1.5a1 1 0 0 1 1-1z"/></svg>
            </button>
            <button class="nav-toggle" onclick="document.getElementById('main-nav').classList.toggle('open')">☰</button>
        </div>
    </div>
</header>
