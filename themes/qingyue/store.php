<?php
/**
 * 商店首页 / 商品列表
 */
$activeCat = $opts['category']['slug'] ?? '';
$activeTag = $opts['tag']['slug'] ?? '';
?>
<main class="container">
    <div class="store-page">
        <div class="store-navrow">
            <nav class="store-mainnav">
                <?php
                $storeMenu = \App\Models\Menu::byLocation('store');
                if ($storeMenu):
                    foreach ($storeMenu as $mi):
                        $miUrl = (string)($mi['url'] ?? '');
                        $miHref = preg_match('#^https?://#i', $miUrl) ? $miUrl : url($miUrl);
                        $isCur = $miHref !== '' && rtrim($miHref, '/') === rtrim(url('store'), '/');
                        ?>
                        <a href="<?php echo e($miHref); ?>" class="store-cat<?php echo $isCur ? ' active' : ''; ?>"><?php echo e($mi['title'] ?? ''); ?></a>
                        <?php
                    endforeach;
                else:
                    ?>
                    <a href="<?php echo url('store'); ?>" class="store-cat active">商店</a>
                    <a href="<?php echo url('store/cart'); ?>" class="store-cat">购物车</a>
                    <?php
                endif;
                ?>
            </nav>
            <form method="get" action="<?php echo url('store'); ?>" class="store-search">
                <input type="text" name="q" value="<?php echo e($search ?? ''); ?>" placeholder="搜索商品...">
                <button type="submit">搜索</button>
            </form>
        </div>

        <?php if (!empty($storeCategories)): ?>
        <nav class="store-cats">
            <a href="<?php echo url('store'); ?>" class="store-cat <?php echo $activeCat === '' ? 'active' : ''; ?>">全部</a>
            <?php foreach ($storeCategories as $c): ?>
                <a href="<?php echo url('store/c/' . rawurlencode($c['slug'])); ?>" class="store-cat <?php echo $activeCat === $c['slug'] ? 'active' : ''; ?>"><?php echo e($c['name']); ?></a>
            <?php endforeach; ?>
        </nav>
        <?php endif; ?>

        <?php if ($products): ?>
        <div class="store-grid">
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
