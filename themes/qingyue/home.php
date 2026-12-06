<?php
/**
 * 首页模板
 * 顶部菜单栏 → 轮播图 → 文章列表
 */
$themeSlug = setting('theme', 'default');
$carouselShow = setting('theme_' . $themeSlug . '_carousel', '1') === '1';
// 判断是否为完整 URL（外链）
$isFullUrl = function ($u) { return (bool)preg_match('#^https?://#i', $u); };
?>
<?php if ($slides && $carouselShow): ?>
<div class="carousel" id="carousel" style="height:<?php echo (int)$carouselHeight; ?>px;">
    <?php foreach ($slides as $i => $slide): ?>
        <?php
        $hasCover = !empty($slide['cover']);
        $coverUrl = $hasCover ? ($isFullUrl($slide['cover']) ? $slide['cover'] : url($slide['cover'])) : '';
        $isCustom = !empty($slide['is_custom']);
        $isPlain = !empty($slide['is_plain']);
        $slideStyle = $hasCover ? "background-image:url('" . e($coverUrl) . "'); background-size:" . e($carouselFit ?? 'cover') . ";" : '';
        ?>
        <div class="slide <?php echo $i === 0 ? 'active ' : ''; ?><?php echo $isPlain ? 'slide-plain' : ''; ?>" style="<?php echo $slideStyle; ?>"> 
            <div class="slide-overlay">
                <div class="container">
                    <div class="slide-content" style="text-align:<?php echo e($carouselTextAlign); ?>;">
                        <?php if ($isCustom): ?>
                            <?php if (!empty($slide['title'])): ?>
                                <h2 style="font-size:<?php echo (int)$carouselTitleSize; ?>px; color:<?php echo e($carouselTextColor); ?>; margin:0;"><?php echo e($slide['title']); ?></h2>
                            <?php endif; ?>
                            <?php if (!empty($slide['subtitle'])): ?>
                                <p class="slide-subtitle" style="font-size:<?php echo (int)$carouselSubtitleSize; ?>px; color:<?php echo e($carouselTextColor); ?>; margin-top:8px;"><?php echo e($slide['subtitle']); ?></p>
                            <?php endif; ?>
                        <?php else: ?>
                            <?php if (!empty($slide['category_name'])): ?>
                                <span class="slide-category"><?php echo e($slide['category_name']); ?></span>
                            <?php endif; ?>
                            <h2><a href="<?php echo url('article/' . $slide['slug']); ?>"><?php echo e($slide['title']); ?></a></h2>
                            <p><?php echo e(excerpt($slide['content'], 100)); ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
    <?php if (count($slides) > 1): ?>
        <button class="carousel-btn prev" onclick="carouselMove(-1)">‹</button>
        <button class="carousel-btn next" onclick="carouselMove(1)">›</button>
        <div class="carousel-dots">
            <?php foreach ($slides as $i => $s): ?>
                <span class="dot <?php echo $i === 0 ? 'active' : ''; ?>" onclick="carouselGo(<?php echo $i; ?>)"></span>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<main class="container">
    <div class="post-grid">
        <div class="post-list post-list-cols-<?php echo (int)(setting('theme_' . ($themeSlug ?? 'default') . '_posts_per_row', '1')); ?>">
            <?php if ($posts): ?>
                <?php foreach ($posts as $post): ?>
                    <?php $hasCover = ($post['cover'] && setting('show_cover', '1') === '1'); ?>
                    <article class="post-card<?php echo $hasCover ? ' has-cover' : ''; ?>">
                        <?php if ($hasCover): ?>
                            <?php $coverUrl = preg_match('#^https?://#i', $post['cover']) ? $post['cover'] : url($post['cover']); ?>
                            <a href="<?php echo url('article/' . $post['slug']); ?>" class="post-cover">
                                <img src="<?php echo e($coverUrl); ?>" alt="<?php echo e($post['title']); ?>">
                            </a>
                        <?php endif; ?>
                        <div class="post-body">
                            <h2 class="post-title">
                                <a href="<?php echo url('article/' . $post['slug']); ?>"><?php echo e($post['title']); ?></a>
                            </h2>
                            <div class="post-meta">
                                <?php if ($post['category_name']): ?>
                                    <a href="<?php echo url('category/' . $post['category_slug']); ?>" class="meta-cat"><?php echo e($post['category_name']); ?></a>
                                <?php endif; ?>
                                <span class="meta-item"><?php echo e($post['author_name'] ?? '匿名'); ?></span>
                                <span class="meta-item"><?php echo time_ago($post['created_at']); ?></span>
                                <span class="meta-item"><?php echo $post['views']; ?> 阅读</span>
                            </div>
                            <p class="post-excerpt"><?php echo e(excerpt($post['content'], 160)); ?></p>
                            <a href="<?php echo url('article/' . $post['slug']); ?>" class="read-more">阅读全文 →</a>
                        </div>
                    </article>
                <?php endforeach; ?>

                <?php if ($totalPages > 1): ?>
                    <div class="pagination">
                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <?php if ($i === $pageNum): ?>
                                <span class="current"><?php echo $i; ?></span>
                            <?php else: ?>
                                <a href="<?php echo e(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) . '?p=' . $i); ?>"><?php echo $i; ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <div class="empty-state">
                    <h2>暂无文章</h2>
                    <p>还没有发布任何文章。</p>
                </div>
            <?php endif; ?>
        </div>

    </div>
</main>
