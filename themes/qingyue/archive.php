<?php
/**
 * 归档模板（分类/标签/搜索共用）
 */
$isPeriodArchive = isset($archiveYear);
$archiveTitle = $category['name'] ?? ($tag['name'] ?? ($q ?? '归档'));
if ($isPeriodArchive) {
    $archiveTitle = $archiveYear . ' 年' . ($archiveMonth > 0 ? ' ' . $archiveMonth . ' 月' : '') . '归档';
}
if (isset($category)) {
    $archiveSub = $category['description'] ?? '该分类下的所有文章';
} elseif (isset($tag)) {
    $archiveSub = '标签「' . $tag['name'] . '」下的所有文章';
} elseif ($isPeriodArchive) {
    $archiveSub = '按年份和月份浏览站内全部文章';
} else {
    $archiveSub = '搜索结果';
}
$archiveCover = $category['cover'] ?? '';
if ($archiveCover !== '') {
    $archiveCover = preg_match('#^https?://#i', $archiveCover) ? $archiveCover : url($archiveCover);
}
?>
<header class="archive-hero<?php echo $archiveCover !== '' ? ' has-cover' : ''; ?>"<?php if ($archiveCover !== ''): ?> style="background-image:url('<?php echo e($archiveCover); ?>');--cover-veil:26%;"<?php endif; ?>>
    <?php if ($archiveCover !== ''): ?>
        <span class="slide-veil" aria-hidden="true"></span>
        <span class="slide-fade" aria-hidden="true"></span>
    <?php endif; ?>
    <div class="archive-hero-inner">
        <h1><?php echo e($archiveTitle); ?></h1>
        <p><?php echo e($archiveSub); ?></p>
    </div>
</header>

<?php if ($isPeriodArchive): ?>
<nav class="archive-category-nav">
    <div class="container archive-category-scroll">
        <span class="archive-period-label">年份</span>
        <?php foreach ($archiveYears as $yearRow): ?>
            <a href="<?php echo url('archive?year=' . (int)$yearRow['y']); ?>" class="<?php echo $archiveYear === (int)$yearRow['y'] ? 'active' : ''; ?>">
                <?php echo (int)$yearRow['y']; ?>
            </a>
        <?php endforeach; ?>
    </div>
    <div class="container archive-category-scroll">
        <span class="archive-period-label">月份</span>
        <a href="<?php echo url('archive?year=' . $archiveYear); ?>" class="<?php echo $archiveMonth === 0 ? 'active' : ''; ?>">全部</a>
        <?php foreach ($archiveMonths as $monthRow): ?>
            <a href="<?php echo url('archive?year=' . $archiveYear . '&month=' . (int)$monthRow['m']); ?>" class="<?php echo $archiveMonth === (int)$monthRow['m'] ? 'active' : ''; ?>">
                <?php echo (int)$monthRow['m']; ?> 月
            </a>
        <?php endforeach; ?>
    </div>
</nav>
<?php elseif (!empty($archiveCategories)): ?>
<nav class="archive-category-nav">
    <div class="container archive-category-scroll">
        <a href="<?php echo url(); ?>">全部</a>
        <?php foreach ($archiveCategories as $navCategory): ?>
            <a href="<?php echo url('category/' . rawurlencode($navCategory['slug'])); ?>" class="<?php echo isset($category) && (int)$category['id'] === (int)$navCategory['id'] ? 'active' : ''; ?>">
                <?php echo e($navCategory['name']); ?>
            </a>
        <?php endforeach; ?>
    </div>
</nav>
<?php endif; ?>

<main class="container archive-content">
    <div class="post-grid">
        <div class="post-list">
            <?php if ($posts): ?>
                <?php foreach ($posts as $post): ?>
                    <article class="post-card">
                        <?php if ($post['cover'] && setting('show_cover', '1') === '1'): ?>
                            <?php $postCoverUrl = preg_match('#^https?://#i', $post['cover']) ? $post['cover'] : url($post['cover']); ?>
                            <a href="<?php echo url('article/' . $post['slug']); ?>" class="post-cover">
                                <img src="<?php echo e($postCoverUrl); ?>" alt="<?php echo e($post['title']); ?>">
                            </a>
                        <?php endif; ?>
                        <div class="post-body">
                            <h2 class="post-title">
                                <a href="<?php echo url('article/' . $post['slug']); ?>"><?php echo e($post['title']); ?></a>
                            </h2>
                            <div class="post-meta">
                                <span class="meta-item"><?php echo e($post['author_name'] ?? '匿名'); ?></span>
                                <span class="meta-item"><?php echo time_ago($post['created_at']); ?></span>
                                <span class="meta-item"><?php echo $post['views']; ?> 阅读</span>
                            </div>
                            <p class="post-excerpt"><?php echo e(excerpt($post['content'], 160)); ?></p>
                        </div>
                    </article>
                <?php endforeach; ?>

                <?php if ($totalPages > 1): ?>
                    <?php
                    // 归档页翻页要带上年份 / 月份参数
                    $pagerBase = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
                    if ($isPeriodArchive) {
                        $pagerBase = url('archive?year=' . $archiveYear . ($archiveMonth > 0 ? '&month=' . $archiveMonth : ''));
                    }
                    $pagerJoin = str_contains($pagerBase, '?') ? '&' : '?';
                    ?>
                    <div class="pagination">
                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <?php if ($i === $pageNum): ?>
                                <span class="current"><?php echo $i; ?></span>
                            <?php else: ?>
                                <a href="<?php echo e($pagerBase . $pagerJoin . 'p=' . $i); ?>"><?php echo $i; ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <div class="empty-state">
                    <h2>暂无内容</h2>
                    <p>这里还没有文章。</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</main>
