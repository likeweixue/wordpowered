<?php
/**
 * 商店 - 商品详情
 */
?>
<main class="container">
    <div class="store-product">
        <div class="store-product-media">
            <?php if (!empty($product['cover'])): ?>
                <img class="store-product-cover" src="<?php echo e(url($product['cover'])); ?>" alt="<?php echo e($product['title']); ?>">
            <?php else: ?>
                <div class="store-card-placeholder store-product-placeholder"><?php echo e(mb_substr($product['title'], 0, 1)); ?></div>
            <?php endif; ?>
            <?php $galleryImages = \App\Models\Product::gallery($product); ?>
            <?php if ($galleryImages): ?>
            <div class="store-product-thumbs">
                <?php foreach ($galleryImages as $gIdx => $gImg): ?>
                    <img src="<?php echo e(url($gImg)); ?>" alt="" class="store-product-thumb<?php echo $gIdx === 0 ? ' active' : ''; ?>"
                         onclick="var media=this.closest('.store-product-media');var cover=media.querySelector('.store-product-cover');if(cover){cover.src=this.src;}this.parentNode.querySelectorAll('.store-product-thumb').forEach(function(el){el.classList.remove('active');});this.classList.add('active');">
                <?php endforeach; ?>
            </div>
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
            <?php $storeVariants = \App\Models\Product::variants($product); ?>
            <?php if ($storeVariants): ?>
            <div class="store-variants">
                <div class="store-variants-label">选择套餐</div>
                <div class="store-variant-options">
                    <?php foreach ($storeVariants as $vi => $variant): ?>
                        <label class="store-variant-option">
                            <input type="radio" name="variant" value="<?php echo (int)$vi; ?>"
                                   data-price="<?php echo number_format((float)$variant['price'], 2, '.', ''); ?>"
                                   <?php echo $vi === 0 ? 'checked' : ''; ?>
                                   onchange="wp_store_pick_variant(this)">
                            <span class="store-variant-name"><?php echo e($variant['name']); ?></span>
                            <span class="store-variant-price">¥<?php echo number_format((float)$variant['price'], 2); ?></span>
                            <?php if ((float)$variant['original_price'] > (float)$variant['price']): ?>
                                <span class="store-price-original">¥<?php echo number_format((float)$variant['original_price'], 2); ?></span>
                            <?php endif; ?>
                            <?php if ((int)$variant['stock'] === 0): ?><span class="store-variant-out">已售罄</span><?php endif; ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
            <div class="store-buy-row">
                <a href="<?php echo url('store/checkout/' . rawurlencode($product['slug']) . ($storeVariants ? '?v=0' : '')); ?>"
                   class="btn-buy" id="store-buy-btn"
                   data-base="<?php echo url('store/checkout/' . rawurlencode($product['slug'])); ?>">立即购买</a>
                <form method="post" action="<?php echo url('store/cart/add'); ?>" class="store-cart-form">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="product_id" value="<?php echo (int)$product['id']; ?>">
                    <input type="hidden" name="variant" id="store-cart-variant" value="<?php echo $storeVariants ? 0 : -1; ?>">
                    <input type="number" name="quantity" value="1" min="1" class="store-cart-qty" aria-label="数量">
                    <button type="submit" class="btn-cart">加入购物车</button>
                </form>
                <a href="<?php echo url('store/cart'); ?>" class="cart-back">查看购物车</a>
            </div>
            <script>
            (function () {
                var sel = document.getElementById && document.getElementById('store-cart-variant');
                if (!sel) { return; }
                document.querySelectorAll('.store-variant-option input[type="radio"]').forEach(function (radio) {
                    radio.addEventListener('change', function () { sel.value = radio.value; });
                });
                var checked = document.querySelector('.store-variant-option input:checked');
                if (checked) { sel.value = checked.value; }
            })();
            </script>
            <?php if ($storeVariants): ?>
            <script>
            window.wp_store_pick_variant = function (input) {
                var priceEl = document.querySelector('.store-product-price .store-price');
                if (priceEl) { priceEl.textContent = '¥' + input.getAttribute('data-price'); }
                var btn = document.getElementById('store-buy-btn');
                if (btn) { btn.href = btn.getAttribute('data-base') + '?v=' + input.value; }
            };
            (function () {
                var first = document.querySelector('.store-variant-option input:checked');
                if (first) { window.wp_store_pick_variant(first); }
            })();
            </script>
            <?php endif; ?>
            <p class="store-hint">下单后请按提示填写交易单号，站长核实收款后发货。</p>
        </div>
    </div>

    <?php if (!empty($product['content'])): ?>
    <div class="store-product-content single-content">
        <?php echo render_content((string)$product['content'], 'html'); ?>
    </div>
    <?php endif; ?>
</main>
