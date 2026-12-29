<?php
/**
 * 前台页头
 */
$currentSiteName = setting('site_name', 'Wordpowered');
$themeSlug = setting('theme', 'default');
$colorHeader = trim((string)setting('theme_' . $themeSlug . '_color_header', '#ffffff'));
if ($colorHeader === '') {
    $colorHeader = '#ffffff';
}
$headerOverlay = false;
$colorFooter = setting('theme_' . $themeSlug . '_color_footer', '#ffffff');
$colorBg = setting('theme_' . $themeSlug . '_color_bg', '#f5f6f7');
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
<link rel="stylesheet" href="<?php echo url('themes/twocol/style.css'); ?>?v=<?php echo (int)(@filemtime(__DIR__ . '/style.css') ?: time()); ?>">
<link rel="stylesheet" href="<?php echo url('themes/blocks.css'); ?>?v=<?php echo (int)(@filemtime(WP_THEMES . '/blocks.css') ?: time()); ?>">
<style>
    :root {
        --header-bg: <?php echo e($colorHeader); ?>;
        --footer-bg: <?php echo e($colorFooter); ?>;
        --bg: <?php echo e($colorBg); ?>;
        --twocol-panel-radius: <?php echo (int)setting('theme_twocol_panel_radius', '4'); ?>px;
    }
    <?php if ($grayMode): ?>
    html { filter: grayscale(100%); -webkit-filter: grayscale(100%); }
    <?php endif; ?>
</style>
</head>
<body<?php echo !empty($headerOverlay) ? ' class="header-overlay"' : ''; ?>>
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
