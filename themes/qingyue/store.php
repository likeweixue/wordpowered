<?php
/**
 * 商店首页 / 商品列表
 */
$activeCat = $opts['category']['slug'] ?? '';
$activeTag = $opts['tag']['slug'] ?? '';
$storeLayoutMode = $storeLayoutMode ?? 'grid';
$storeGridCols = $storeGridCols ?? 4;
$storeCarousel = $storeCarousel ?? [];
$storeCarouselInterval = $storeCarouselInterval ?? 5;
?>
<main class="container">
    <div class="store-page">

        <?php if ($storeCarousel && $pageNum === 1 && $activeCat === '' && $activeTag === ''): ?>
        <div class="store-carousel" id="store-carousel" data-interval="<?php echo (int)$storeCarouselInterval; ?>">
            <div class="store-carousel-track">
                <?php foreach ($storeCarousel as $si => $slide): ?>
                    <?php $slideUrl = $slide['url'] !== '' ? $slide['url'] : ($slide['link'] !== '' ? $slide['link'] : ''); ?>
                    <?php if ($slideUrl !== ''): ?><a class="store-carousel-slide<?php echo $si === 0 ? ' active' : ''; ?>" href="<?php echo e($slideUrl); ?>">
                    <?php else: ?><div class="store-carousel-slide<?php echo $si === 0 ? ' active' : ''; ?>">
                    <?php endif; ?>
                        <img src="<?php echo e(url($slide['img'])); ?>" alt="<?php echo e($slide['title']); ?>">
                        <?php if ($slide['title'] !== ''): ?><span class="store-carousel-title"><?php echo e($slide['title']); ?></span><?php endif; ?>
                    <?php echo $slideUrl !== '' ? '</a>' : '</div>'; ?>
                <?php endforeach; ?>
            </div>
            <?php if (count($storeCarousel) > 1): ?>
            <div class="store-carousel-dots">
                <?php foreach ($storeCarousel as $si => $slide): ?>
                    <button type="button" class="store-carousel-dot<?php echo $si === 0 ? ' active' : ''; ?>" onclick="wp_store_slide(<?php echo (int)$si; ?>)"></button>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <script>
        (function () {
            var box = document.getElementById('store-carousel');
            if (!box) { return; }
            var slides = box.querySelectorAll('.store-carousel-slide');
            var dots = box.querySelectorAll('.store-carousel-dot');
            if (slides.length < 2) { return; }
            var current = 0;
            var timer = null;
            window.wp_store_slide = function (index) {
                slides[current].classList.remove('active');
                if (dots[current]) { dots[current].classList.remove('active'); }
                current = (index + slides.length) % slides.length;
                slides[current].classList.add('active');
                if (dots[current]) { dots[current].classList.add('active'); }
                restart();
            };
            function next() { window.wp_store_slide(current + 1); }
            function restart() {
                if (timer) { clearInterval(timer); }
                timer = setInterval(next, Math.max(2, parseInt(box.getAttribute('data-interval'), 10) || 5) * 1000);
            }
            restart();
        })();
        </script>
        <?php endif; ?>

        <div class="store-toolbar">
            <div class="store-toolbar-title">
                <h1 class="store-page-title"><?php echo e($storeLayoutMode === 'list' ? '商品列表' : '精选商品'); ?></h1>
                <?php if ($search !== ''): ?><span class="store-search-tag">搜索：<?php echo e($search); ?></span><?php endif; ?>
            </div>
            <div class="store-layout-switch">
                <a class="<?php echo $storeLayoutMode === 'grid' ? 'active' : ''; ?>" href="<?php echo url('store') . '?layout=grid'; ?>" title="卡片布局">
                    <svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M4 4h7v7H4V4zm9 0h7v7h-7V4zM4 13h7v7H4v-7zm9 0h7v7h-7v-7z"/></svg>
                </a>
                <a class="<?php echo $storeLayoutMode === 'list' ? 'active' : ''; ?>" href="<?php echo url('store') . '?layout=list'; ?>" title="列表布局">
                    <svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M3 5h18v4H3V5zm0 6h18v4H3v-4zm0 6h18v4H3v-4z"/></svg>
                </a>
            </div>
        </div>

        <?php if ($products): ?>
        <div class="store-grid store-grid-<?php echo (int)$storeGridCols; ?><?php echo $storeLayoutMode === 'list' ? ' store-grid-list' : ''; ?>">
            <?php foreach ($products as $p): ?>
                <?php $pi = store_price_info($p); ?>
                <article class="store-card">
                    <a href="<?php echo url('store/p/' . rawurlencode($p['slug'])); ?>" class="store-card-cover">
                        <?php if (!empty($p['cover'])): ?>
                            <img src="<?php echo e(url($p['cover'])); ?>" alt="<?php echo e($p['title']); ?>" loading="lazy">
                        <?php else: ?>
                            <span class="store-card-placeholder"><?php echo e(mb_substr($p['title'], 0, 1)); ?></span>
                        <?php endif; ?>
                        <?php if ($pi['discount']): ?><span class="store-badge">折扣中</span><?php endif; ?>
                    </a>
                    <div class="store-card-body">
                        <h2 class="store-card-title">
                            <a href="<?php echo url('store/p/' . rawurlencode($p['slug'])); ?>"><?php echo e($p['title']); ?></a>
                        </h2>
                        <?php if (!empty($p['description'])): ?>
                            <p class="store-card-desc"><?php echo e($p['description']); ?></p>
                        <?php endif; ?>
                        <div class="store-card-foot">
                            <?php if ((int)$pi['off_percent'] > 0): ?><span class="store-off">-<?php echo (int)$pi['off_percent']; ?>%</span><?php endif; ?>
                            <span class="store-price">¥<?php echo number_format($pi['price'], 2); ?></span>
                            <?php if ($pi['original'] > 0): ?>
                                <span class="store-price-original">¥<?php echo number_format($pi['original'], 2); ?></span>
                            <?php endif; ?>
                            <span class="store-sales">已售 <?php echo (int)$p['sales']; ?></span>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <?php if ($totalPages > 1): ?>
        <div class="pagination">
            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                <?php if ($i === $pageNum): ?>
                    <span class="current"><?php echo $i; ?></span>
                <?php else: ?>
                    <a href="<?php echo url('store') . '?p=' . $i . (($search ?? '') !== '' ? '&q=' . urlencode($search) : ''); ?>"><?php echo $i; ?></a>
                <?php endif; ?>
            <?php endfor; ?>
        </div>
        <?php endif; ?>

        <?php else: ?>
            <div class="empty-state"><p>暂无商品。</p></div>
        <?php endif; ?>
    </div>
</main>
