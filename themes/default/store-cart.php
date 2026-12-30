<?php
/**
 * 商店 - 购物车
 */
?>
<main class="container">
    <div class="cart-head">
        <h1 class="cart-title">购物车（<?php echo count($cartItems); ?>）</h1>
        <a class="cart-back" href="<?php echo url('store'); ?>">继续购物</a>
    </div>

    <?php if (!$cartItems): ?>
        <div class="cart-empty">
            <p>购物车还是空的。</p>
            <a class="btn-buy" href="<?php echo url('store'); ?>">去逛逛</a>
        </div>
    <?php else: ?>
        <div class="cart-list">
            <?php foreach ($cartItems as $item): ?>
                <?php $info = $item['info']; ?>
                <div class="cart-item">
                    <a class="cart-item-cover" href="<?php echo url('store/p/' . rawurlencode($info['slug'])); ?>">
                        <?php if ($info['cover'] !== ''): ?>
                            <img src="<?php echo e(url($info['cover'])); ?>" alt="<?php echo e($info['title']); ?>">
                        <?php else: ?>
                            <span class="cart-item-placeholder"><?php echo e(mb_substr($info['title'], 0, 1)); ?></span>
                        <?php endif; ?>
                    </a>
                    <div class="cart-item-main">
                        <a class="cart-item-title" href="<?php echo url('store/p/' . rawurlencode($info['slug'])); ?>"><?php echo e($info['title']); ?></a>
                        <div class="cart-item-price">单价 ¥<?php echo number_format($info['price'], 2); ?></div>
                    </div>
                    <form method="post" action="<?php echo url('store/cart/update'); ?>" class="cart-qty-form">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="key" value="<?php echo e($item['key']); ?>">
                        <input type="number" name="qty" value="<?php echo (int)$item['qty']; ?>" min="1" class="cart-qty-input" aria-label="数量">
                        <button type="submit" class="cart-mini-btn">更新</button>
                    </form>
                    <div class="cart-item-subtotal">¥<?php echo number_format($item['subtotal'], 2); ?></div>
                    <div class="cart-item-actions">
                        <a class="cart-buy-btn" href="<?php echo url('store/checkout/' . rawurlencode($info['slug']) . ($info['variant'] >= 0 ? '?v=' . (int)$info['variant'] : '')); ?>">去结算</a>
                        <form method="post" action="<?php echo url('store/cart/update'); ?>" onsubmit="return true;">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="key" value="<?php echo e($item['key']); ?>">
                            <input type="hidden" name="action" value="remove">
                            <button type="submit" class="cart-mini-btn cart-remove-btn">移除</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="cart-foot">
            <div class="cart-total">合计：<strong>¥<?php echo number_format($cartTotal, 2); ?></strong></div>
            <div class="cart-hint">每件商品单独下单并填写交易单号，站长核实收款后发货。</div>
        </div>
    <?php endif; ?>
</main>
