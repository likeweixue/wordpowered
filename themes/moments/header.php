<?php
/**
 * 前台页头
 */
$currentSiteName = setting('site_name', 'Wordpowered');
$themeSlug = setting('theme', 'default');
$colorHeader = trim((string)setting('theme_' . $themeSlug . '_color_header', '#ffffff00'));
// 清越顶栏默认透明：颜色留空时仍回退为透明，而不是白色
if ($colorHeader === '') {
    $colorHeader = '#ffffff00';
}
// 首页且顶栏为半透明/全透明时，让顶栏覆盖在封面图之上，透出图片而非页面底色
$headerAlpha = function_exists('wp_color_alpha') ? wp_color_alpha($colorHeader) : null;
$headerOverlay = ($headerAlpha !== null && $headerAlpha < 1) && !empty($GLOBALS['wp_suppress_chrome']);
$colorFooter = setting('theme_' . $themeSlug . '_color_footer', '#ffffff');
$colorBg = setting('theme_' . $themeSlug . '_color_bg', '#f7f7f7');
$grayMode = setting('theme_' . $themeSlug . '_gray_mode', '0') === '1';
$noticeBannerEnabled = setting('notice_banner_enabled', '0') === '1';
$noticeBannerContent = trim((string)setting('notice_banner_content', ''));
$noticeBannerBg = (string)setting('notice_banner_bg', '#1c1c1e');
$noticeBannerLink = trim((string)setting('notice_banner_link', ''));
$noticeBannerLink = preg_match('#^(https?://|/)#i', $noticeBannerLink) ? $noticeBannerLink : '';
// 朋友圈专属设置 → CSS 变量
$momentsPanelW = max(480, min(1400, (int)setting('theme_moments_panel_width', '680')));
$momentsShadows = [
    'none'   => 'none',
    'light'  => '0 2px 10px rgba(0,0,0,.05)',
    'medium' => '0 6px 24px rgba(0,0,0,.08)',
    'strong' => '0 10px 36px rgba(0,0,0,.16)',
];
$momentsShadowKey = setting('theme_moments_shadow', 'medium');
$momentsShadow = $momentsShadows[$momentsShadowKey] ?? $momentsShadows['medium'];
$momentsDividerW = setting('theme_moments_divider', '1') === '1' ? '1px' : '0';
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo e($pageTitle ?? $currentSiteName); ?> - <?php echo e($currentSiteName); ?></title>
<meta name="description" content="<?php echo e(setting('site_description', '')); ?>">
<?php if ((string)setting('code_head_global', '') !== ''): ?>
<?php echo setting('code_head_global'); ?>
<?php endif; ?>
<?php if (!empty($isContentPage) && (string)setting('code_head_content', '') !== ''): ?>
<?php echo setting('code_head_content'); ?>
<?php endif; ?>
<link rel="stylesheet" href="<?php echo url('themes/qingyue/style.css'); ?>?v=<?php echo (int)(@filemtime(WP_THEMES . '/qingyue/style.css') ?: time()); ?>">
<link rel="stylesheet" href="<?php echo url('themes/moments/style.css'); ?>?v=<?php echo (int)(@filemtime(__DIR__ . '/style.css') ?: time()); ?>">
<link rel="stylesheet" href="<?php echo url('themes/blocks.css'); ?>?v=<?php echo (int)(@filemtime(WP_THEMES . '/blocks.css') ?: time()); ?>">
<style>
    :root {
        --header-bg: <?php echo e($colorHeader); ?>;
        --footer-bg: <?php echo e($colorFooter); ?>;
        --bg: <?php echo e($colorBg); ?>;
        --moments-panel-w: <?php echo $momentsPanelW; ?>px;
        --moments-shadow: <?php echo $momentsShadow; ?>;
        --moments-divider-w: <?php echo $momentsDividerW; ?>;
    }
    <?php if ($grayMode): ?>
    html { filter: grayscale(100%); -webkit-filter: grayscale(100%); }
    <?php endif; ?>
</style>
</head>
<body class="theme-moments<?php echo !empty($headerOverlay) ? ' header-overlay' : ''; ?>">
<?php if ($noticeBannerEnabled && $noticeBannerContent !== ''): ?>
<div class="site-notice-banner" style="background:<?php echo e($noticeBannerBg); ?>;">
    <div class="container">
        <?php if ($noticeBannerLink !== ''): ?>
            <a href="<?php echo e($noticeBannerLink); ?>"><?php echo e($noticeBannerContent); ?></a>
        <?php else: ?>
            <span><?php echo e($noticeBannerContent); ?></span>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
<?php // 朋友圈主题首页也保留站点导航，浮在背景图之上 ?>
<?php include __DIR__ . '/parts/topbar.php'; ?>
