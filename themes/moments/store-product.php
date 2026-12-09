<?php
/**
 * 商店 - 商品详情
 */
?>
<main class="container">
    <div class="store-product">
        <div class="store-product-media">
            <?php if (!empty($product['cover'])): ?>
                <img src="<?php echo e(url($product['cover'])); ?>" alt="<?php echo e($product['title']); ?>">
            <?php else: ?>
                <div class="store-card-placeholder store-product-placeholder"><?php echo e(mb_substr($product['title'], 0, 1)); ?></div>
            <?php endif; ?>
        </div>
        <div class="store-product-info">
            <h1 class="store-product-title"><?php echo e($product['title']); ?></h1>
            <?php if (!empty($product['description'])): ?>
                <p class="store-product-desc"><?php echo e($product['description']); ?></p>
            <?php endif; ?>
            <div class="store-product-price">
                <span class="store-price store-price-lg">¥<?php echo number_format($priceInfo['price'], 2); ?></span>
                <?php if ($priceInfo['original'] > 0): ?>
                    <span class="store-price-original">¥<?php echo number_format($priceInfo['original'], 2); ?></span>
                <?php endif; ?>
                <?php if ($priceInfo['discount']): ?><span class="store-badge store-badge-inline">全场折扣中</span><?php endif; ?>
            </div>
            <div class="store-product-meta">
                <span>已售 <?php echo (int)$product['sales']; ?></span>
                <?php if ((int)$product['stock'] >= 0): ?><span>库存 <?php echo (int)$product['stock']; ?></span><?php else: ?><span>库存不限</span><?php endif; ?>
                <?php if (!empty($product['category_name'])): ?>
                    <a href="<?php echo url('store/c/' . rawurlencode($product['category_slug'])); ?>"><?php echo e($product['category_name']); ?></a>
                <?php endif; ?>
            </div>
            <?php if ($productTags): ?>
            <div class="store-product-tags">
                <?php foreach ($productTags as $t): ?>
                    <a href="<?php echo url('store/t/' . rawurlencode($t['slug'])); ?>" class="single-tag"># <?php echo e($t['name']); ?></a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <a href="<?php echo url('store/checkout/' . rawurlencode($product['slug'])); ?>" class="btn-buy">立即购买</a>
            <p class="store-hint">下单后请按提示填写交易单号，站长核实收款后发货。</p>
        </div>
    </div>

    <?php if (!empty($product['content'])): ?>
    <div class="store-product-content single-content">
        <?php echo render_content((string)$product['content'], 'html'); ?>
    </div>
    <?php endif; ?>
</main>
