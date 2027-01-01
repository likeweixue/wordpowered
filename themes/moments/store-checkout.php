<?php
/**
 * 商店 - 确认下单
 */
?>
<main class="container">
    <div class="store-checkout">
        <h1 class="store-checkout-title">确认下单</h1>
        <?php if (!empty($error)): ?><div class="alert alert-error"><?php echo e($error); ?></div><?php endif; ?>

        <div class="store-checkout-card">
            <div class="store-checkout-product">
                <?php if (!empty($product['cover'])): ?>
                    <img src="<?php echo e(url($product['cover'])); ?>" alt="">
                <?php endif; ?>
                <div>
                    <div class="store-checkout-name"><?php echo e($product['title']); ?></div>
                    <div class="store-checkout-price">¥<?php echo number_format($priceInfo['price'], 2); ?>
                        <?php if ($priceInfo['original'] > 0): ?><span class="store-price-original">¥<?php echo number_format($priceInfo['original'], 2); ?></span><?php endif; ?>
                    </div>
                </div>
            </div>

            <form method="post" action="">
                <?php echo csrf_field(); ?>
                <div class="form-group">
                    <label>购买数量</label>
                    <input type="number" name="quantity" value="1" min="1" max="<?php echo (int)$product['stock'] >= 0 ? (int)$product['stock'] : 999; ?>" style="max-width:160px;">
                </div>
                <div class="form-group">
                    <label>优惠券码（可选）</label>
                    <input type="text" name="coupon_code" placeholder="输入优惠券码">
                </div>
                <?php if (!empty($addresses)): ?>
                <div class="form-group">
                    <label>收货地址（可选，虚拟商品可不填）</label>
                    <select name="address_id">
                        <option value="0">不填写</option>
                        <?php foreach ($addresses as $a): ?>
                            <option value="<?php echo $a['id']; ?>"><?php echo e(trim($a['name'] . ' ' . $a['phone'] . ' ' . $a['region'] . ' ' . $a['detail'])); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div class="form-group">
                    <label>买家备注（可选）</label>
                    <input type="text" name="buyer_note" placeholder="给站长留言">
                </div>
                <?php
                $walletEnabled = setting('store_wallet_enabled', '1') === '1';
                $walletBalance = \App\Models\Wallet::balance((int)\App\Core\Auth::id());
                $walletPercent = \App\Models\Promotion::walletDiscountPercent();
                ?>
                <?php if ($walletEnabled): ?>
                <div class="form-group">
                    <label>支付方式</label>
                    <select name="pay_method">
                        <option value="qr">收款码转账（提交订单号，站长确认后发货）</option>
                        <option value="wallet">虚拟货币余额（自动发货，当前余额 <?php echo e(\App\Models\Wallet::format($walletBalance)); ?><?php echo $walletPercent > 0 ? '，支付立减 ' . e(rtrim(rtrim(number_format($walletPercent, 2, '.', ''), '0'), '.')) . '%' : ''; ?>）</option>
                    </select>
                    <p class="store-hint" style="margin-top:6px;">余额不足时请先去「个人中心 → 虚拟货币」充值。</p>
                </div>
                <?php endif; ?>
                <button type="submit" class="btn-buy">提交订单</button>
            </form>
        </div>
    </div>
</main>
