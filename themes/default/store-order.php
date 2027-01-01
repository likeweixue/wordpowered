<?php
/**
 * 商店 - 订单详情（付款 / 发货内容）
 */
use App\Models\StoreOrder;

$statusLabel = StoreOrder::label($order['status']);
$alipayQr = (string)setting('store_alipay_qr', '');
$wechatQr = (string)setting('store_wechat_qr', '');
$payNote = (string)setting('store_pay_note', '');
$orderType = $orderType ?? StoreOrder::typeOf($order);
$justPaid = $justPaid ?? false;
$justSubmitted = $justSubmitted ?? false;
$hasLogistics = trim((string)($order['carrier'] ?? '') . (string)($order['tracking_no'] ?? '')) !== '';
?>
<main class="container">
    <div class="store-order">
        <div class="store-order-head">
            <h1>订单详情</h1>
            <span class="store-order-status status-<?php echo e($order['status']); ?>"><?php echo e($statusLabel); ?></span>
        </div>

        <div class="store-checkout-card">
            <table class="store-order-table">
                <tbody>
                    <tr><td>订单号</td><td><code><?php echo e($order['order_no']); ?></code></td></tr>
                    <tr><td>商品</td><td><?php echo e($order['product_title']); ?> × <?php echo (int)$order['quantity']; ?></td></tr>
                    <tr><td>应付金额</td><td class="store-price">¥<?php echo number_format((float)$order['amount'], 2); ?>
                        <?php if ((float)$order['discount_amount'] > 0): ?><span class="store-price-original">已优惠 ¥<?php echo number_format((float)$order['discount_amount'], 2); ?></span><?php endif; ?>
                    </td></tr>
                    <tr><td>下单时间</td><td><?php echo e($order['created_at']); ?></td></tr>
                    <tr><td>支付方式</td><td><?php echo e(StoreOrder::payMethodLabel((string)($order['pay_method'] ?? 'qr'))); ?></td></tr>
                    <?php if (!empty($order['address_snapshot'])): ?>
                        <tr><td>收货信息</td><td><?php echo e($order['address_snapshot']); ?></td></tr>
                    <?php endif; ?>
                    <?php if (!empty($order['expires_at'])): ?>
                        <tr><td>订阅有效期</td><td><?php echo e((string)$order['expires_at']); ?><?php echo !empty($order['auto_renew']) ? '（已开启自动续费）' : ''; ?></td></tr>
                    <?php endif; ?>
                    <?php if (trim((string)($order['carrier'] ?? '') . (string)($order['tracking_no'] ?? '')) !== ''): ?>
                        <tr><td>物流</td><td><?php echo e((string)($order['carrier'] ?? '')); ?> · <code><?php echo e((string)($order['tracking_no'] ?? '')); ?></code></td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($order['status'] === 'pending'): ?>
            <?php
            $walletEnabled = setting('store_wallet_enabled', '1') === '1';
            $walletBalance = \App\Models\Wallet::balance((int)\App\Core\Auth::id());
            $orderAmount = (float)$order['amount'];
            ?>
            <?php if ($walletEnabled): ?>
            <div class="store-pay-box">
                <h2>虚拟货币支付</h2>
                <?php if ($walletBalance >= $orderAmount): ?>
                    <p class="store-hint">当前余额 ¥<?php echo number_format($walletBalance, 2); ?>，支付后立即自动发货。</p>
                    <form method="post" action="" onsubmit="return confirm('使用虚拟货币余额支付 ¥<?php echo number_format($orderAmount, 2); ?>？支付成功后立即自动发货。')">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="pay_wallet">
                        <button type="submit" class="btn-buy">使用虚拟货币支付 ¥<?php echo number_format($orderAmount, 2); ?></button>
                    </form>
                <?php else: ?>
                    <p class="store-hint">当前余额 ¥<?php echo number_format($walletBalance, 2); ?>，不足支付本单 ¥<?php echo number_format($orderAmount, 2); ?>。
                        <a href="<?php echo url('admin/index.php?page=profile&view=store&panel=panel-wallet'); ?>">去充值</a>
                    </p>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <div class="store-pay-box">
                <h2>扫码付款</h2>
                <?php if ($payNote !== ''): ?><p class="store-hint"><?php echo e($payNote); ?></p><?php endif; ?>
                <div class="store-qr-wrap">
                    <?php if ($alipayQr !== ''): ?>
                        <figure><img src="<?php echo e(url($alipayQr)); ?>" alt="支付宝收款码"><figcaption>支付宝</figcaption></figure>
                    <?php endif; ?>
                    <?php if ($wechatQr !== ''): ?>
                        <figure><img src="<?php echo e(url($wechatQr)); ?>" alt="微信收款码"><figcaption>微信</figcaption></figure>
                    <?php endif; ?>
                    <?php if ($alipayQr === '' && $wechatQr === ''): ?>
                        <p class="store-hint">站长还没有配置收款码，请直接联系站长付款。</p>
                    <?php endif; ?>
                </div>
                <form method="post" action="" class="store-trade-form">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="trade_no">
                    <label>填写交易单号</label>
                    <div style="display:flex; gap:8px;">
                        <input type="text" name="trade_no" value="<?php echo e($order['trade_no']); ?>" placeholder="例如 4500000655202612048933258964" required>
                        <button type="submit" class="btn-buy">提交</button>
                    </div>
                    <?php if (!empty($order['trade_no'])): ?>
                        <p class="store-hint">已提交交易单号，等待站长核实收款。</p>
                    <?php endif; ?>
                </form>
                <form method="post" action="" onsubmit="return confirm('确定取消该订单？')">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="cancel">
                    <button type="submit" class="store-cancel">取消订单</button>
                </form>
            </div>

        <?php elseif ($order['status'] === 'paid'): ?>
            <div class="store-pay-box">
                <h2>等待发货</h2>
                <p class="store-hint"><?php echo $orderType === 'physical' ? '站长已收到你的付款，正在打包并通过物流发货，请稍候。' : '站长已收到你的付款，正在准备发货，请稍候。'; ?></p>
                <p class="store-hint">交易单号：<code><?php echo e($order['trade_no'] ?: '—'); ?></code></p>
            </div>

        <?php elseif (in_array($order['status'], ['shipped', 'completed'], true)): ?>
            <div class="store-pay-box">
                <h2>已发货</h2>
                <?php if ($hasLogistics): ?>
                    <p class="store-hint">物流公司：<?php echo e((string)$order['carrier']); ?><br>快递单号：<code><?php echo e((string)$order['tracking_no']); ?></code><?php echo !empty($order['shipped_at']) ? '<br>发货时间：' . e((string)$order['shipped_at']) : ''; ?></p>
                    <?php if ((string)$order['tracking_no'] !== ''): ?>
                        <p><a class="btn-cart" target="_blank" rel="noopener" href="https://www.kuaidi100.com/chaxun?com=&amp;nu=<?php echo rawurlencode((string)$order['tracking_no']); ?>">查看物流轨迹</a></p>
                    <?php endif; ?>
                <?php endif; ?>
                <p class="store-hint">站长已发货，请前往「个人中心 → 订单 → 发货内容」查看发货信息与附件。</p>
            </div>

        <?php elseif ($order['status'] === 'cancelled'): ?>
            <div class="store-pay-box">
                <h2>订单已取消</h2>
                <p class="store-hint">该订单已取消，如需购买请重新下单。</p>
                <?php if (!empty($order['cancel_reason'])): ?><p class="store-hint">取消原因：<?php echo e((string)$order['cancel_reason']); ?></p><?php endif; ?>
            </div>
        <?php endif; ?>

        <p style="margin-top:20px;"><a href="<?php echo url('store'); ?>">← 返回商店</a></p>
    </div>
</main>

<?php if ($justPaid || $justSubmitted): ?>
<?php
$ordersUrl = url('admin/index.php?page=profile&view=store&panel=panel-orders');
$doneTitle = $justPaid ? '支付成功' : '交易单号已提交';
if ($justPaid) {
    $doneDesc = $orderType === 'physical'
        ? '谢谢你的购买，我们将尽快通过物流发货！'
        : ($orderType === 'subscription' ? '谢谢你的购买，订阅已开通，可在「我的订单」查看有效期。' : '谢谢你的购买，发货内容已生成，可在「我的订单」查看。');
} else {
    $doneDesc = '谢谢你的购买，我们将尽快处理您的订单！';
}
?>
<div class="store-done-overlay" id="store-done-overlay">
    <div class="store-done-card">
        <div class="store-done-check" aria-hidden="true">
            <svg viewBox="0 0 52 52">
                <circle class="store-done-circle" cx="26" cy="26" r="23" fill="none" stroke-width="2.5"></circle>
                <path class="store-done-mark" fill="none" stroke-width="3.6" stroke-linecap="round" stroke-linejoin="round" d="M15 27l7.4 7.4L37 20.5"></path>
            </svg>
        </div>
        <h2 class="store-done-title"><?php echo e($doneTitle); ?></h2>
        <p class="store-done-desc"><?php echo e($doneDesc); ?></p>
        <p class="store-done-count">将在 <strong id="store-done-count">10</strong> 秒后自动前往「我的订单」</p>
        <div class="store-done-actions">
            <a class="btn-cart" href="<?php echo url('store'); ?>">继续逛商店</a>
            <a class="btn-buy" href="<?php echo $ordersUrl; ?>">查看我的订单</a>
        </div>
    </div>
</div>
<script>
(function () {
    var target = <?php echo json_encode($ordersUrl, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    var left = 10;
    var el = document.getElementById('store-done-count');
    var timer = setInterval(function () {
        left--;
        if (el) { el.textContent = String(left > 0 ? left : 0); }
        if (left <= 0) {
            clearInterval(timer);
            window.location.href = target;
        }
    }, 1000);
})();
</script>
<?php endif; ?>
