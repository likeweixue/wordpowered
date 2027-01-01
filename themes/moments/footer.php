<?php
/**
 * 前台页脚
 * 首页：底栏已在 moments-panel 内部输出（parts/background.php），此处跳过。
 * 内容页（single/page/archive...）：底栏由各模板自行决定是否嵌入 panel 内；
 *     若模板设置了 wp_suppress_theme_footer，则此处不再重复输出。
 */
$themeSlug = setting('theme', 'default');
$footerShow = setting('theme_' . $themeSlug . '_footer_show', '1') === '1';
?>
<?php if (empty($GLOBALS['wp_suppress_chrome']) && $footerShow && empty($GLOBALS['wp_suppress_theme_footer'])): ?>
<?php include __DIR__ . '/parts/footer.php'; ?>
<?php endif; ?>

<!-- 搜索模态框 -->
<div class="search-modal-overlay" id="search-modal" style="display:none;">
    <div class="search-modal" role="dialog" aria-label="搜索">
        <div class="search-modal-header">
            <h3 class="search-modal-title">搜索</h3>
            <button type="button" class="search-modal-close" onclick="toggleSearchPanel()" aria-label="关闭">×</button>
        </div>
        <div class="search-modal-body">
            <?php $wpStoreSearch = wp_is_store_path(); ?>
            <form action="<?php echo url($wpStoreSearch ? 'store' : 'search'); ?>" method="get" class="search-modal-form">
                <div class="search-modal-input-wrap">
                    <svg viewBox="0 0 24 24" width="16" height="16" class="search-modal-prefix"><path fill="currentColor" d="M15.5 14h-.79l-.28-.27a6.5 6.5 0 1 0-.7.7l.27.28v.79l5 5 1.5-1.5-5-5zm-6 0A4.5 4.5 0 1 1 14 9.5 4.5 4.5 0 0 1 9.5 14z"/></svg>
                    <input type="text" name="q" placeholder="<?php echo $wpStoreSearch ? '搜索商品...' : '搜索...'; ?>" value="<?php echo e($_GET['q'] ?? ''); ?>" autocomplete="off">
                </div>
            </form>
            <div class="search-modal-section">
                <div class="search-modal-section-title">搜索建议</div>
                <a href="<?php echo url('search'); ?>?q=" class="search-modal-item">搜索全部文章</a>
                <a href="<?php echo url('says'); ?>" class="search-modal-item">浏览说说</a>
                <a href="<?php echo url('category'); ?>" class="search-modal-item">按分类浏览</a>
            </div>
            <div class="search-modal-section">
                <div class="search-modal-section-title">搜索预览</div>
                <div class="search-modal-empty">
                    <svg viewBox="0 0 24 24" width="20" height="20"><path fill="currentColor" d="M15.5 14h-.79l-.28-.27a6.5 6.5 0 1 0-.7.7l.27.28v.79l5 5 1.5-1.5-5-5zm-6 0A4.5 4.5 0 1 1 14 9.5 4.5 4.5 0 0 1 9.5 14z"/></svg>
                    <span>输入关键词开始搜索</span>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if ((string)setting('code_footer', '') !== ''): ?>
<?php echo setting('code_footer'); ?>
<?php endif; ?>
<script src="<?php echo url('themes/qingyue/script.js'); ?>?v=<?php echo (int)(@filemtime(__DIR__ . '/script.js') ?: time()); ?>"></script>
</body>
</html>
