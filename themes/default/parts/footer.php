<?php
/**
 * 底栏模块（可被首页模块构建器调用，也可被 footer.php 默认调用）
 * 可选变量 $module：['settings'=>['menu_id'=>'', 'bg'=>'', 'desc'=>'', 'copyright'=>'']]
 * 模块字段为空时回退到全局主题设置。
 */
$themeSlug = setting('theme', 'default');
$currentSiteName = setting('site_name', 'Wordpowered');
$settings = isset($module) && is_array($module) ? ($module['settings'] ?? []) : [];

$menuId = isset($settings['menu_id']) && $settings['menu_id'] !== '' ? (string)$settings['menu_id'] : (string)setting('theme_' . $themeSlug . '_footer_menu', '');
$desc = isset($settings['desc']) && $settings['desc'] !== '' ? (string)$settings['desc'] : (string)setting('theme_' . $themeSlug . '_footer_desc', '');
$copyright = isset($settings['copyright']) && $settings['copyright'] !== '' ? (string)$settings['copyright'] : (string)setting('theme_' . $themeSlug . '_footer_copyright', '');
$customBg = !empty($settings['bg']) ? trim((string)$settings['bg']) : '';

$footerMenuItems = [];
if ($menuId !== '' && (int)$menuId > 0) {
    try {
        $all = \App\Models\Menu::items((int)$menuId);
        foreach ($all as $it) {
            if ((int)($it['parent_id'] ?? 0) === 0) {
                $footerMenuItems[] = $it;
            }
        }
    } catch (\Throwable $e) {
        $footerMenuItems = [];
    }
}
$footerStyle = $customBg !== '' ? 'background:' . e($customBg) . ';' : '';
?>
<footer class="site-footer" style="<?php echo $footerStyle; ?>">
    <div class="container">
        <div class="footer-inner">
            <div class="footer-brand">
                <img src="<?php echo url('themes/default/logo.svg') . '?v=' . WP_VERSION; ?>" alt="<?php echo e($currentSiteName ?? 'Wordpowered'); ?>" class="brand-mark">
                <span><?php echo e($currentSiteName); ?></span>
            </div>
            <p class="footer-desc"><?php echo e($desc ?: setting('site_description', '')); ?></p>
            <?php if ($footerMenuItems): ?>
            <nav class="footer-menu">
                <?php foreach ($footerMenuItems as $mi): ?>
                    <a href="<?php echo e($mi['url']); ?>" target="<?php echo e($mi['target'] ?? '_self'); ?>"><?php echo e($mi['title']); ?></a>
                <?php endforeach; ?>
            </nav>
            <?php endif; ?>
            <p class="copyright">
                <?php if ($copyright !== ''): ?>
                    <?php echo $copyright; ?>
                <?php else: ?>
                    © <?php echo date('Y'); ?> <?php echo e($currentSiteName); ?> · 由 <a href="https://chatbbs.cn" target="_blank">Wordpowered</a> 强力驱动
                <?php endif; ?>
            </p>
        </div>
    </div>
</footer>
