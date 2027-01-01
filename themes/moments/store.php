<?php
/**
 * 商店首页 / 商品列表（按后台「商店 → 模块」顺序渲染）
 */
$activeCat = $opts['category']['slug'] ?? '';
$activeTag = $opts['tag']['slug'] ?? '';
$storeLayoutMode = $storeLayoutMode ?? 'grid';
$storeGridCols = $storeGridCols ?? 4;
$storeModules = $storeModules ?? [];
$storeCats = $storeCategories ?? [];

/** 渲染单个商品卡片 */
$storeRenderCard = static function (array $p): void {
    $pi = store_price_info($p);
    $link = url('store/p/' . rawurlencode((string)$p['slug']));
    ?>
    <article class="store-card">
        <a href="<?php echo $link; ?>" class="store-card-cover">
            <?php if (!empty($p['cover'])): ?>
                <img src="<?php echo e(url($p['cover'])); ?>" alt="<?php echo e($p['title']); ?>" loading="lazy">
            <?php else: ?>
                <span class="store-card-placeholder"><?php echo e(mb_substr($p['title'], 0, 1)); ?></span>
            <?php endif; ?>
            <?php if ($pi['discount']): ?><span class="store-badge">折扣中</span><?php endif; ?>
        </a>
        <div class="store-card-body">
            <h2 class="store-card-title"><a href="<?php echo $link; ?>"><?php echo e($p['title']); ?></a></h2>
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
    <?php
};
?>
<main class="container">
    <div class="store-page">

        <?php foreach ($storeModules as $mod): ?>
            <?php
            $ms = $mod['settings'] ?? [];
            $modType = (string)$mod['type'];
            $modId = 'store-mod-' . preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$mod['id']);
            ?>

            <?php if ($modType === 'carousel'): ?>
                <?php $modSlides = (array)($ms['images'] ?? []); ?>
                <?php if ($modSlides): ?>
                <div class="store-carousel" id="<?php echo e($modId); ?>" data-interval="<?php echo (int)($ms['interval'] ?? 5); ?>">
                    <div class="store-carousel-track">
                        <?php foreach ($modSlides as $si => $slide): ?>
                            <?php $slideUrl = trim((string)($slide['url'] ?? '')); ?>
                            <?php if ($slideUrl !== ''): ?><a class="store-carousel-slide<?php echo $si === 0 ? ' active' : ''; ?>" href="<?php echo e(url($slideUrl)); ?>">
                            <?php else: ?><div class="store-carousel-slide<?php echo $si === 0 ? ' active' : ''; ?>">
                            <?php endif; ?>
                                <img src="<?php echo e(url((string)$slide['img'])); ?>" alt="<?php echo e((string)($slide['title'] ?? '')); ?>">
                                <?php if (trim((string)($slide['title'] ?? '')) !== ''): ?><span class="store-carousel-title"><?php echo e((string)$slide['title']); ?></span><?php endif; ?>
                            <?php echo $slideUrl !== '' ? '</a>' : '</div>'; ?>
                        <?php endforeach; ?>
                    </div>
                    <?php if (count($modSlides) > 1): ?>
                    <div class="store-carousel-dots">
                        <?php foreach ($modSlides as $si => $slide): ?>
                            <button type="button" class="store-carousel-dot<?php echo $si === 0 ? ' active' : ''; ?>" onclick="wp_store_carousel_goto('<?php echo e($modId); ?>', <?php echo (int)$si; ?>)"></button>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

            <?php elseif ($modType === 'categories'): ?>
                <?php if ($storeCats): ?>
                <section class="store-module">
                    <?php if (trim((string)($ms['title'] ?? '')) !== ''): ?>
                        <h2 class="store-module-title"><?php echo e((string)$ms['title']); ?></h2>
                    <?php endif; ?>
                    <div class="store-cats-row">
                        <a class="store-cat-chip<?php echo $activeCat === '' ? ' active' : ''; ?>" href="<?php echo url('store'); ?>">全部</a>
                        <?php foreach ($storeCats as $cat): ?>
                            <a class="store-cat-chip<?php echo $activeCat === (string)$cat['slug'] ? ' active' : ''; ?>" href="<?php echo url('store/c/' . rawurlencode((string)$cat['slug'])); ?>">
                                <?php echo e((string)$cat['name']); ?>
                                <span class="store-cat-count"><?php echo (int)$cat['product_count']; ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>
                <?php endif; ?>

            <?php else: ?>
                <?php
                $modProducts = (array)($mod['products'] ?? []);
                $isPaged = !empty($mod['paged']);
                $modCols = (int)($ms['cols'] ?? $storeGridCols);
                if ($modCols < 2 || $modCols > 5) {
                    $modCols = $storeGridCols;
                }
                $modLayout = $modType === 'list' ? 'list' : 'grid';
                if ($isPaged && $storeLayoutMode === 'list') {
                    $modLayout = 'list';
                }
                ?>
                <section class="store-module">
                    <?php if ($isPaged): ?>
                    <div class="store-toolbar">
                        <div class="store-toolbar-title">
                            <h1 class="store-page-title"><?php echo e(trim((string)($ms['title'] ?? '')) !== '' ? (string)$ms['title'] : '精选商品'); ?></h1>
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
                    <?php else: ?>
                        <?php if (trim((string)($ms['title'] ?? '')) !== ''): ?>
                            <h2 class="store-module-title"><?php echo e((string)$ms['title']); ?></h2>
                        <?php endif; ?>
                    <?php endif; ?>

                    <?php if ($modProducts): ?>
                    <div class="store-grid store-grid-<?php echo (int)$modCols; ?><?php echo $modLayout === 'list' ? ' store-grid-list' : ''; ?>">
                        <?php foreach ($modProducts as $p): ?>
                            <?php $storeRenderCard($p); ?>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($isPaged && $totalPages > 1): ?>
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
                    <?php elseif ($isPaged): ?>
                        <div class="empty-state"><p>暂无商品。</p></div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        <?php endforeach; ?>

        <?php if (!$storeModules): ?>
            <div class="empty-state"><p>还没有配置商店模块，请到后台「商店 → 模块」添加。</p></div>
        <?php endif; ?>
    </div>
</main>
<script>
(function () {
    var timers = {};
    function slidesOf(box) { return box.querySelectorAll('.store-carousel-slide'); }
    function dotsOf(box) { return box.querySelectorAll('.store-carousel-dot'); }
    function gotoSlide(box, index) {
        var slides = slidesOf(box);
        var dots = dotsOf(box);
        if (!slides.length) { return; }
        var current = parseInt(box.getAttribute('data-current'), 10) || 0;
        if (slides[current]) { slides[current].classList.remove('active'); }
        if (dots[current]) { dots[current].classList.remove('active'); }
        current = (index + slides.length) % slides.length;
        box.setAttribute('data-current', current);
        slides[current].classList.add('active');
        if (dots[current]) { dots[current].classList.add('active'); }
    }
    function restart(box) {
        var id = box.id;
        if (timers[id]) { clearTimeout(timers[id]); }
        var interval = Math.max(2, parseInt(box.getAttribute('data-interval'), 10) || 5) * 1000;
        timers[id] = setTimeout(function () {
            var current = parseInt(box.getAttribute('data-current'), 10) || 0;
            gotoSlide(box, current + 1);
            restart(box);
        }, interval);
    }
    window.wp_store_carousel_goto = function (id, index) {
        var box = document.getElementById(id);
        if (!box) { return; }
        gotoSlide(box, index);
        restart(box);
    };
    document.querySelectorAll('.store-carousel').forEach(function (box) {
        box.setAttribute('data-current', '0');
        if (slidesOf(box).length > 1) { restart(box); }
    });
})();
</script>
