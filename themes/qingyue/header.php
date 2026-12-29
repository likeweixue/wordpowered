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
// 有封面的分类归档也让顶栏覆盖在首屏大图之上
$headerOverlay = !empty($archiveHeaderOverlay) || !empty($articleHeaderOverlay)
    || (($headerAlpha !== null && $headerAlpha < 1) && !empty($GLOBALS['wp_suppress_chrome']));
$colorFooter = setting('theme_' . $themeSlug . '_color_footer', '#ffffff');
$colorBg = setting('theme_' . $themeSlug . '_color_bg', '#edf3ed');
$colorHeaderText = trim((string)setting('theme_' . $themeSlug . '_color_header_text', ''));
$colorFooterText = trim((string)setting('theme_' . $themeSlug . '_color_footer_text', ''));
$colorPostTitle = trim((string)setting('theme_' . $themeSlug . '_color_post_title', ''));
$grayMode = setting('theme_' . $themeSlug . '_gray_mode', '0') === '1';
$noticeBannerEnabled = setting('notice_banner_enabled', '0') === '1';
$noticeBannerContent = trim((string)setting('notice_banner_content', ''));
$noticeBannerBg = (string)setting('notice_banner_bg', '#1c1c1e');
$noticeBannerLink = trim((string)setting('notice_banner_link', ''));
$noticeBannerLink = preg_match('#^(https?://|/)#i', $noticeBannerLink) ? $noticeBannerLink : '';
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
<link rel="stylesheet" href="<?php echo url('themes/qingyue/style.css'); ?>?v=<?php echo (int)(@filemtime(__DIR__ . '/style.css') ?: time()); ?>">
<link rel="stylesheet" href="<?php echo url('themes/blocks.css'); ?>?v=<?php echo (int)(@filemtime(WP_THEMES . '/blocks.css') ?: time()); ?>">
<style>
    :root {
        --header-bg: <?php echo e($colorHeader); ?>;
        --footer-bg: <?php echo e($colorFooter); ?>;
        --bg: <?php echo e($colorBg); ?>;
        <?php if ($colorHeaderText !== ''): ?>--header-text: <?php echo e($colorHeaderText); ?>;<?php endif; ?>
        <?php if ($colorFooterText !== ''): ?>--footer-text: <?php echo e($colorFooterText); ?>;<?php endif; ?>
        <?php if ($colorPostTitle !== ''): ?>--post-title-color: <?php echo e($colorPostTitle); ?>;<?php endif; ?>
    }
    <?php if ($grayMode): ?>
    html { filter: grayscale(100%); -webkit-filter: grayscale(100%); }
    <?php endif; ?>
</style>
</head>
<body<?php echo !empty($headerOverlay) ? ' class="header-overlay"' : ''; ?>>
<?php
// 蒙版模块：全站生效，由「界面 → 模块」中的蒙版配置控制
$veilModule = null;
foreach (wp_home_modules($themeSlug, false) as $veilCandidate) {
    if (($veilCandidate['type'] ?? '') === 'veil') {
        $veilModule = $veilCandidate;
        break;
    }
}
if ($veilModule) {
    include __DIR__ . '/parts/veil.php';
}
?>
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
<?php if (empty($GLOBALS['wp_suppress_chrome'])): ?>
<?php include __DIR__ . '/parts/topbar.php'; ?>
<?php endif; ?>
