<?php
/**
 * 商店 - 商品详情
 */
?>
<main class="container">
    <div class="store-product">
        <?php
        // 图集轮播：封面作为第一张，其后为图集图片（去重、去空）
        $storeGallery = array_values(array_filter(\App\Models\Product::gallery($product), fn($v) => trim((string)$v) !== ''));
        $storeMediaList = [];
        if (!empty($product['cover'])) {
            $storeMediaList[] = (string)$product['cover'];
        }
        foreach ($storeGallery as $gImg) {
            if (!in_array($gImg, $storeMediaList, true)) {
                $storeMediaList[] = $gImg;
            }
        }
        ?>
        <div class="store-product-media" id="store-media" data-count="<?php echo count($storeMediaList); ?>">
            <div class="store-media-stage">
                <?php if ($storeMediaList): ?>
                    <img class="store-product-cover" id="store-media-cover" src="<?php echo e(url($storeMediaList[0])); ?>" alt="<?php echo e($product['title']); ?>">
                    <?php if (count($storeMediaList) > 1): ?>
                        <button type="button" class="store-media-arrow store-media-prev" onclick="wp_store_media_step(-1)" aria-label="上一张">‹</button>
                        <button type="button" class="store-media-arrow store-media-next" onclick="wp_store_media_step(1)" aria-label="下一张">›</button>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="store-card-placeholder store-product-placeholder"><?php echo e(mb_substr($product['title'], 0, 1)); ?></div>
                <?php endif; ?>
            </div>
            <?php if (count($storeMediaList) > 1): ?>
            <div class="store-product-thumbs" id="store-media-thumbs">
                <?php foreach ($storeMediaList as $gIdx => $gImg): ?>
                    <img src="<?php echo e(url($gImg)); ?>" alt="" data-index="<?php echo (int)$gIdx; ?>" class="store-product-thumb<?php echo $gIdx === 0 ? ' active' : ''; ?>" onclick="wp_store_media_goto(<?php echo (int)$gIdx; ?>)">
                <?php endforeach; ?>
            </div>
            <script>
            (function () {
                var box = document.getElementById('store-media');
                if (!box) { return; }
                var cover = document.getElementById('store-media-cover');
                var thumbs = Array.prototype.slice.call(box.querySelectorAll('.store-product-thumb'));
                if (!cover || thumbs.length < 2) { return; }
                var current = 0;
                window.wp_store_media_goto = function (index) {
                    current = (index + thumbs.length) % thumbs.length;
                    cover.src = thumbs[current].getAttribute('src');
                    thumbs.forEach(function (t, i) { t.classList.toggle('active', i === current); });
                    if (thumbs[current].scrollIntoView) {
                        thumbs[current].scrollIntoView({ block: 'nearest', inline: 'center' });
                    }
                };
                window.wp_store_media_step = function (delta) { window.wp_store_media_goto(current + delta); };
            })();
            </script>
            <?php endif; ?>
        </div>
        <div class="store-product-info">
            <h1 class="store-product-title"><?php echo e($product['title']); ?></h1>
            <?php if (!empty($product['description'])): ?>
                <p class="store-product-desc"><?php echo e($product['description']); ?></p>
            <?php endif; ?>
            <?php
            $storeVariantList = \App\Models\Product::variants($product);
            $baseUnitPrice = $storeVariantList ? (float)$storeVariantList[0]['price'] : (float)$priceInfo['price'];
            $productType = \App\Models\Product::normalizeType($product['type'] ?? 'virtual');
            ?>
            <div class="store-product-price">
                <?php if ((int)($priceInfo['off_percent'] ?? 0) > 0): ?><span class="store-off store-off-lg">-<?php echo (int)$priceInfo['off_percent']; ?>%</span><?php endif; ?>
                <span class="store-price store-price-lg" data-base-price="<?php echo number_format($baseUnitPrice, 2, '.', ''); ?>">¥<?php echo number_format($priceInfo['price'], 2); ?></span>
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
            <?php $storeVariants = $storeVariantList; ?>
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
            <?php
            $monthOptions = $productType === 'subscription' ? \App\Models\Product::monthOptions($product) : [];
            $allowAutoRenew = $productType === 'subscription' && (int)($product['sub_auto_renew'] ?? 1) === 1;
            ?>
            <?php if ($monthOptions): ?>
            <div class="store-sub-row">
                <label class="store-sub-label" for="store-sub-months">购买时长</label>
                <select id="store-sub-months" class="store-sub-select" onchange="wp_store_buy_sync()">
                    <?php foreach ($monthOptions as $m): ?>
                        <option value="<?php echo (int)$m; ?>"><?php echo (int)$m; ?> 个月（¥<?php echo number_format($priceInfo['price'] * (int)$m, 2); ?>）</option>
                    <?php endforeach; ?>
                </select>
                <?php if ($allowAutoRenew): ?>
                    <label class="store-sub-auto"><input type="checkbox" id="store-sub-auto" onchange="wp_store_buy_sync()"> 到期自动续费（虚拟货币扣费）</label>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <script>
            (function () {
                var cartVariant = document.getElementById('store-cart-variant');
                if (cartVariant) {
                    document.querySelectorAll('.store-variant-option input[type="radio"]').forEach(function (radio) {
                        radio.addEventListener('change', function () { cartVariant.value = radio.value; });
                    });
                    var checked = document.querySelector('.store-variant-option input:checked');
                    if (checked) { cartVariant.value = checked.value; }
                }
                window.wp_store_buy_sync = function () {
                    var btn = document.getElementById('store-buy-btn');
                    var priceEl = document.querySelector('.store-product-price .store-price');
                    if (!btn) { return; }
                    var base = btn.getAttribute('data-base');
                    var params = [];
                    var unit = priceEl ? parseFloat(priceEl.getAttribute('data-base-price') || '0') : 0;
                    var picked = document.querySelector('.store-variant-option input:checked');
                    if (picked) {
                        params.push('v=' + picked.value);
                        var vp = parseFloat(picked.getAttribute('data-price') || '0');
                        if (!isNaN(vp)) { unit = vp; }
                    }
                    var monthsEl = document.getElementById('store-sub-months');
                    var months = monthsEl ? parseInt(monthsEl.value, 10) || 1 : 0;
                    if (monthsEl) { params.push('m=' + months); }
                    var autoEl = document.getElementById('store-sub-auto');
                    if (autoEl && autoEl.checked) { params.push('ar=1'); }
                    btn.href = base + (params.length ? '?' + params.join('&') : '');
                    if (priceEl && unit > 0) {
                        var total = months > 0 ? unit * months : unit;
                        priceEl.textContent = '¥' + total.toFixed(2);
                    }
                };
                window.wp_store_pick_variant = function (input) {
                    if (input && cartVariant) { cartVariant.value = input.value; }
                    window.wp_store_buy_sync();
                };
                window.wp_store_buy_sync();
            })();
            </script>
            <p class="store-hint"><?php echo $productType === 'physical' ? '下单后请按提示填写交易单号，站长核实收款后通过物流发货。' : ($productType === 'subscription' ? '下单后请按提示填写交易单号，站长核实收款后开通订阅。' : '下单后请按提示填写交易单号，站长核实收款后自动发货。'); ?></p>
        </div>
    </div>

    <?php if (!empty($product['content'])): ?>
    <?php $contentType = (string)($product['content_type'] ?? 'html'); ?>
    <div class="store-product-content single-content">
        <?php echo render_content((string)$product['content'], in_array($contentType, ['html', 'markdown', 'bbcode', 'yitext'], true) ? $contentType : 'html'); ?>
    </div>
    <?php endif; ?>

    <?php
    $reviewSummary = $reviewSummary ?? ['good' => 0, 'bad' => 0, 'total' => 0, 'label' => '暂无评价'];
    $reviewList = $reviewList ?? [];
    $reviewFilter = $reviewFilter ?? 'all';
    $reviewBase = url('store/p/' . rawurlencode($product['slug']));
    ?>
    <section class="store-reviews" id="reviews">
        <div class="store-reviews-head">
            <div class="store-reviews-title">
                <h2>商品评价</h2>
                <span class="store-review-badge"><?php echo e($reviewSummary['label']); ?></span>
            </div>
            <div class="store-review-filter">
                <a href="<?php echo $reviewBase; ?>#reviews" class="<?php echo $reviewFilter === 'all' ? 'active' : ''; ?>">全部 <?php echo (int)$reviewSummary['total']; ?></a>
                <a href="<?php echo $reviewBase; ?>?review=good#reviews" class="<?php echo $reviewFilter === 'good' ? 'active' : ''; ?>">好评 <?php echo (int)$reviewSummary['good']; ?></a>
                <a href="<?php echo $reviewBase; ?>?review=bad#reviews" class="<?php echo $reviewFilter === 'bad' ? 'active' : ''; ?>">差评 <?php echo (int)$reviewSummary['bad']; ?></a>
            </div>
        </div>
        <?php if ($reviewList): ?>
            <div class="store-review-list">
                <?php foreach ($reviewList as $rv): ?>
                    <article class="store-review">
                        <div class="store-review-side">
                            <span class="store-review-avatar"><?php echo e(mb_substr((string)($rv['user_nickname'] ?: ($rv['user_name'] ?: '匿')), 0, 1)); ?></span>
                            <span class="store-review-name"><?php echo e((string)($rv['user_nickname'] ?: ($rv['user_name'] ?: '匿名用户'))); ?></span>
                        </div>
                        <div class="store-review-main">
                            <div class="store-review-meta">
                                <span class="store-review-rating <?php echo $rv['rating'] === 'bad' ? 'is-bad' : 'is-good'; ?>"><?php echo $rv['rating'] === 'bad' ? '差评' : '好评'; ?></span>
                                <span class="store-review-date"><?php echo e(substr((string)$rv['created_at'], 0, 16)); ?></span>
                            </div>
                            <div class="store-review-text">
                                <?php echo render_content((string)($rv['content'] ?? ''), in_array((string)$rv['content_type'], ['html', 'markdown', 'bbcode', 'yitext'], true) ? (string)$rv['content_type'] : 'html'); ?>
                            </div>
                            <?php if (!empty($rv['reply'])): ?>
                                <div class="store-review-reply">
                                    <strong>店家回复：</strong>
                                    <div><?php echo nl2br(e((string)$rv['reply'])); ?></div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="store-hint">还没有评价，购买后可在「个人中心 → 商店 → 订单」里评价。</p>
        <?php endif; ?>
    </section>
</main>
