<?php
/**
 * 商店 - 订单管理
 */

declare(strict_types=1);

use App\Models\StoreOrder;
use App\Core\Csrf;

$pageTitle = '订单';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        flash('error', 'CSRF 校验失败。');
    } else {
        $action = $_POST['action'] ?? '';
        $id = (int)($_POST['id'] ?? 0);
        $order = $id > 0 ? StoreOrder::find($id) : null;
        if ($order) {
            if ($action === 'verify_pay' && $order['status'] === 'pending') {
                StoreOrder::update($id, ['status' => 'paid', 'paid_at' => date('Y-m-d H:i:s')]);
                flash('success', '已核实收款，订单转为待发货。');
            } elseif ($action === 'ship' && in_array($order['status'], ['paid', 'pending'], true)) {
                StoreOrder::ship(
                    $id,
                    trim((string)($_POST['delivery_text'] ?? '')),
                    trim((string)($_POST['delivery_file'] ?? ''))
                );
                flash('success', '已发货，买家现在可以查看发货内容。');
            } elseif ($action === 'complete' && $order['status'] === 'shipped') {
                StoreOrder::update($id, ['status' => 'completed', 'completed_at' => date('Y-m-d H:i:s')]);
                flash('success', '订单已完成。');
            } elseif ($action === 'cancel' && in_array($order['status'], ['pending', 'paid'], true)) {
                StoreOrder::update($id, ['status' => 'cancelled', 'cancelled_at' => date('Y-m-d H:i:s')]);
                flash('success', '订单已取消。');
            }
        }
    }
    redirect('admin/index.php?page=store_orders&group=' . ($_POST['group'] ?? 'all'));
}

$group = $_GET['group'] ?? 'all';
if (!isset(StoreOrder::GROUPS[$group])) {
    $group = 'all';
}
$search = trim((string)($_GET['search'] ?? ''));
$pageNum = max(1, (int)($_GET['p'] ?? 1));
$result = StoreOrder::paginate($pageNum, 20, $group, ['search' => $search]);
$orders = $result['items'];
$totalPages = max(1, (int)ceil($result['total'] / 20));

$counts = [];
foreach (['all', 'unfinished', 'completed', 'cancelled'] as $g) {
    $counts[$g] = (int)StoreOrder::paginate(1, 1, $g)['total'];
}

// 聚焦查看
$focusOrder = null;
if (!empty($_GET['focus'])) {
    $focusOrder = StoreOrder::find((int)$_GET['focus']);
}

ob_start();
?>
<div class="card">
    <div class="theme-tabs">
        <?php foreach (StoreOrder::GROUPS as $key => $label): ?>
            <a href="<?php echo url('admin/index.php?page=store_orders&group=' . $key); ?>" class="theme-tab <?php echo $group === $key ? 'active' : ''; ?>"><?php echo e($label); ?><span class="tab-badge"><?php echo $counts[$key]; ?></span></a>
        <?php endforeach; ?>
        <?php echo wp_admin_search('store_orders', ['group' => $group], '搜索订单号 / 商品 / 交易单号', $search); ?>
    </div>

    <?php if ($focusOrder): ?>
        <?php $fo = $focusOrder; ?>
        <div class="order-detail">
            <h3 style="margin-bottom:12px; font-size:15px;">订单详情 <code><?php echo e($fo['order_no']); ?></code></h3>
            <table class="data-table">
                <tbody>
                    <tr><td style="width:120px; font-weight:600;">商品</td><td><?php echo e($fo['product_title']); ?> × <?php echo (int)$fo['quantity']; ?></td></tr>
                    <tr><td style="font-weight:600;">金额</td><td>¥<?php echo number_format((float)$fo['amount'], 2); ?><?php if ((float)$fo['discount_amount'] > 0): ?>（已优惠 ¥<?php echo number_format((float)$fo['discount_amount'], 2); ?>）<?php endif; ?></td></tr>
                    <tr><td style="font-weight:600;">买家</td><td><?php echo e($fo['buyer_name'] ?? $fo['buyer_username'] ?? '游客'); ?></td></tr>
                    <tr><td style="font-weight:600;">交易单号</td><td><code><?php echo e($fo['trade_no'] ?: '未填写'); ?></code></td></tr>
                    <tr><td style="font-weight:600;">支付方式</td><td><?php echo e(StoreOrder::payMethodLabel((string)($fo['pay_method'] ?? 'qr'))); ?></td></tr>
                    <tr><td style="font-weight:600;">买家备注</td><td><?php echo e($fo['buyer_note'] ?: '—'); ?></td></tr>
                    <tr><td style="font-weight:600;">收货信息</td><td><?php echo e($fo['address_snapshot'] ?: '—'); ?></td></tr>
                    <tr><td style="font-weight:600;">状态</td><td><span class="badge badge-orange"><?php echo e(StoreOrder::label($fo['status'])); ?></span></td></tr>
                    <tr><td style="font-weight:600;">下单时间</td><td><?php echo e($fo['created_at']); ?></td></tr>
                </tbody>
            </table>
            <?php if ($fo['status'] === 'shipped' || $fo['status'] === 'completed'): ?>
                <div class="form-group" style="margin-top:14px;">
                    <label>已发货内容</label>
                    <div class="hint" style="white-space:pre-wrap;"><?php echo e($fo['delivery_text'] ?: '—'); ?></div>
                    <?php if ($fo['delivery_file']): ?><div class="hint">附件：<a href="<?php echo e(url($fo['delivery_file'])); ?>" target="_blank">下载</a></div><?php endif; ?>
                </div>
            <?php endif; ?>
            <div style="display:flex; gap:8px; flex-wrap:wrap; margin-top:14px;">
                <?php if ($fo['status'] === 'pending'): ?>
                    <form method="post" action="" onsubmit="return wp_confirm('确认已收到买家付款？')">
                        <?php echo csrf_field(); ?><input type="hidden" name="action" value="verify_pay"><input type="hidden" name="id" value="<?php echo $fo['id']; ?>">
                        <button type="submit" class="btn btn-primary">核实收款</button>
                    </form>
                <?php elseif (in_array($fo['status'], ['paid', 'pending'], true)): ?>
                    <form method="post" action="">
                        <?php echo csrf_field(); ?><input type="hidden" name="action" value="ship"><input type="hidden" name="id" value="<?php echo $fo['id']; ?>">
                        <button type="submit" class="btn btn-primary">发货</button>
                    </form>
                <?php elseif ($fo['status'] === 'shipped'): ?>
                    <form method="post" action="">
                        <?php echo csrf_field(); ?><input type="hidden" name="action" value="complete"><input type="hidden" name="id" value="<?php echo $fo['id']; ?>">
                        <button type="submit" class="btn btn-primary">标记完成</button>
                    </form>
                <?php endif; ?>
                <a href="<?php echo url('admin/index.php?page=store_orders&group=' . $group); ?>" class="btn btn-secondary">返回列表</a>
            </div>
        </div>
    <?php else: ?>
        <?php if ($orders): ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>订单号</th><th>商品</th><th>买家</th><th>金额</th><th>交易单号</th><th>状态</th><th>下单时间</th><th>操作</th></tr></thead>
                <tbody>
                <?php foreach ($orders as $o): ?>
                    <tr>
                        <td><a href="<?php echo url('admin/index.php?page=store_orders&focus=' . $o['id'] . '&group=' . $group); ?>"><code><?php echo e($o['order_no']); ?></code></a></td>
                        <td><?php echo e($o['product_title']); ?></td>
                        <td><?php echo e($o['buyer_name'] ?? $o['buyer_username'] ?? '游客'); ?></td>
                        <td>¥<?php echo number_format((float)$o['amount'], 2); ?></td>
                        <td><?php if ($o['trade_no']): ?><code style="font-size:11px;"><?php echo e($o['trade_no']); ?></code><?php else: ?><span class="hint">未填写</span><?php endif; ?></td>
                        <td><span class="badge <?php echo $o['status'] === 'completed' ? 'badge-green' : ($o['status'] === 'cancelled' ? 'badge-gray' : 'badge-orange'); ?>"><?php echo e(StoreOrder::label($o['status'])); ?></span></td>
                        <td><?php echo e($o['created_at']); ?></td>
                        <td class="actions">
                            <a href="<?php echo url('admin/index.php?page=store_orders&focus=' . $o['id'] . '&group=' . $group); ?>" class="btn btn-sm btn-secondary">查看</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($totalPages > 1): ?>
        <div class="pagination">
            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                <?php if ($i === $pageNum): ?><span class="current"><?php echo $i; ?></span>
                <?php else: ?><a href="<?php echo url('admin/index.php?page=store_orders&group=' . $group . '&p=' . $i . ($search ? '&search=' . urlencode($search) : '')); ?>"><?php echo $i; ?></a><?php endif; ?>
            <?php endfor; ?>
        </div>
        <?php endif; ?>
        <?php else: ?>
            <div class="empty"><p>暂无订单。</p></div>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
admin_render_content($content);
