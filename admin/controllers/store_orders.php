<?php
/**
 * 商店 - 订单管理
 */

declare(strict_types=1);

use App\Models\StoreOrder;
use App\Models\Product;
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
                    trim((string)($_POST['delivery_file'] ?? '')),
                    trim((string)($_POST['carrier'] ?? '')),
                    trim((string)($_POST['tracking_no'] ?? ''))
                );
                flash('success', '已发货，买家现在可以查看发货内容。');
            } elseif ($action === 'complete' && $order['status'] === 'shipped') {
                StoreOrder::update($id, ['status' => 'completed', 'completed_at' => date('Y-m-d H:i:s')]);
                flash('success', '订单已完成。');
            } elseif ($action === 'reply_review') {
                $reviewId = (int)($_POST['review_id'] ?? 0);
                if ($reviewId > 0) {
                    \App\Models\StoreReview::reply($reviewId, trim((string)($_POST['reply'] ?? '')));
                    flash('success', '评价回复已保存。');
                }
            } elseif (in_array($action, ['cancel', 'cancel_order'], true) && in_array($order['status'], ['pending', 'paid'], true)) {
                $reason = trim((string)($_POST['cancel_reason'] ?? ''));
                $cancelResult = StoreOrder::cancel($id, $reason);
                flash(!empty($cancelResult['ok']) ? 'success' : 'error', (string)($cancelResult['message'] ?? '操作失败。'));
            } elseif ($action === 'archive') {
                StoreOrder::archive($id);
                flash('success', '订单已归档，可在「归档」中查看。');
            } elseif ($action === 'unarchive') {
                StoreOrder::unarchive($id);
                flash('success', '订单已取消归档。');
            } elseif ($action === 'trash') {
                // 保护买家权益：管理员只能删除自己名下的订单
                if ((int)$order['user_id'] === (int)\App\Core\Auth::id()) {
                    StoreOrder::trash($id, (int)\App\Core\Auth::id());
                    flash('success', '订单已移入回收站，可在「回收站」恢复。');
                } else {
                    flash('error', '为了保障买家权益，只能删除自己名下的订单（买家订单不可由管理员删除）。');
                }
            } elseif ($action === 'restore') {
                StoreOrder::restore($id);
                flash('success', '订单已从回收站恢复。');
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
foreach (array_keys(StoreOrder::GROUPS) as $g) {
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
            <a href="<?php echo url('admin/index.php?page=store_orders&group=' . $key); ?>" class="theme-tab <?php echo $group === $key ? 'active' : ''; ?>"><?php echo e($label); ?><?php if ((int)($counts[$key] ?? 0) > 0): ?><span class="tab-badge"><?php echo (int)$counts[$key]; ?></span><?php endif; ?></a>
        <?php endforeach; ?>
        <?php echo wp_admin_search('store_orders', ['group' => $group], '搜索订单号 / 商品 / 交易单号', $search); ?>
    </div>

    <?php if ($focusOrder): ?>
        <?php
        $fo = $focusOrder;
        $backUrl = url('admin/index.php?page=store_orders&group=' . $group);
        $foProduct = Product::find((int)$fo['product_id']);
        $foType = StoreOrder::typeOf($fo);
        $foCarrier = (string)($fo['carrier'] ?? '');
        $foReview = \App\Models\StoreReview::findByOrder((int)$fo['id']);
        $foTracking = (string)($fo['tracking_no'] ?? '');
        $foExpires = (string)($fo['expires_at'] ?? '');
        ?>
        <div class="wp-detail-overlay" onclick="if(event.target===this){location.href='<?php echo $backUrl; ?>'}">
            <div class="wp-detail-panel">
                <div class="wp-detail-head">
                    <div class="wp-detail-title">
                        订单详情
                        <code><?php echo e($fo['order_no']); ?></code>
                        <span class="badge <?php echo $fo['status'] === 'completed' ? 'badge-green' : ($fo['status'] === 'cancelled' ? 'badge-gray' : 'badge-orange'); ?>"><?php echo e(StoreOrder::label($fo['status'])); ?></span>
                        <?php if (!empty($fo['archived_at'])): ?><span class="badge badge-blue">已归档</span><?php endif; ?>
                        <?php if (!empty($fo['deleted_at'])): ?><span class="badge badge-red">回收站</span><?php endif; ?>
                    </div>
                    <div class="wp-detail-head-actions">
                        <a href="<?php echo $backUrl; ?>" class="modal-close" aria-label="关闭">×</a>
                    </div>
                </div>
                <div class="wp-detail-body">
                    <aside class="wp-detail-side">
                        <table class="data-table">
                            <tbody>
                                <tr><td style="width:96px; font-weight:600;">商品</td><td><?php echo e($fo['product_title']); ?> × <?php echo (int)$fo['quantity']; ?> <span class="badge badge-blue"><?php echo e(Product::typeLabel($foType)); ?></span></td></tr>
                                <tr><td style="font-weight:600;">金额</td><td>¥<?php echo number_format((float)$fo['amount'], 2); ?><?php if ((float)$fo['discount_amount'] > 0): ?> <span class="hint">（已优惠 ¥<?php echo number_format((float)$fo['discount_amount'], 2); ?>）</span><?php endif; ?></td></tr>
                                <tr><td style="font-weight:600;">买家</td><td><?php echo e($fo['buyer_name'] ?? $fo['buyer_username'] ?? '游客'); ?></td></tr>
                                <tr><td style="font-weight:600;">交易单号</td><td><code><?php echo e($fo['trade_no'] ?: '未填写'); ?></code></td></tr>
                                <tr><td style="font-weight:600;">支付方式</td><td><?php echo e(StoreOrder::payMethodLabel((string)($fo['pay_method'] ?? 'qr'))); ?></td></tr>
                                <tr><td style="font-weight:600;">买家备注</td><td><?php echo e($fo['buyer_note'] ?: '—'); ?></td></tr>
                                <tr>
                                    <td style="font-weight:600;">物流</td>
                                    <td>
                                        <?php if ($foCarrier !== '' || $foTracking !== ''): ?>
                                            <?php echo e($foCarrier !== '' ? $foCarrier : '物流'); ?> ·
                                            <a href="javascript:void(0)" onclick="wp_show_logistics()" title="点击查看物流详情"><code><?php echo e($foTracking !== '' ? $foTracking : '查看详情'); ?></code></a>
                                        <?php elseif ($foType === 'physical'): ?>
                                            <span class="hint">待发货（实体商品需填写物流）</span>
                                        <?php else: ?>
                                            <span class="hint">无需物流</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php if ($foType === 'subscription'): ?>
                                <tr><td style="font-weight:600;">订阅</td><td>
                                    <?php echo (int)($fo['months'] ?? 0); ?> 个月 ·
                                    <?php echo !empty($fo['auto_renew']) ? '<span class="badge badge-green">自动续费</span>' : '<span class="badge badge-gray">不自动续费</span>'; ?>
                                    <?php if ($foExpires !== ''): ?>· 有效期至 <?php echo e($foExpires); ?><?php endif; ?>
                                </td></tr>
                                <?php endif; ?>
                                <tr><td style="font-weight:600;">收货信息</td><td><?php echo e($fo['address_snapshot'] ?: '—'); ?></td></tr>
                                <tr><td style="font-weight:600;">下单时间</td><td><?php echo e($fo['created_at']); ?></td></tr>
                                <tr><td style="font-weight:600;">评价</td><td>
                                    <?php if ($foReview !== null): ?>
                                        <a href="javascript:void(0)" onclick="wp_show_review_block()" title="点击查看评价内容">
                                            <span class="badge <?php echo $foReview['rating'] === 'bad' ? 'badge-orange' : 'badge-green'; ?>"><?php echo $foReview['rating'] === 'bad' ? '差评' : '好评'; ?></span>
                                            查看评价
                                        </a>
                                    <?php else: ?>
                                        <span class="hint">买家暂未评价</span>
                                    <?php endif; ?>
                                </td></tr>
                                <?php if (!empty($fo['archived_at'])): ?><tr><td style="font-weight:600;">归档时间</td><td><?php echo e($fo['archived_at']); ?></td></tr><?php endif; ?>
                                <?php if (!empty($fo['cancel_reason'])): ?><tr><td style="font-weight:600;">取消原因</td><td><?php echo e($fo['cancel_reason']); ?></td></tr><?php endif; ?>
                                <?php if (!empty($fo['deleted_at'])): ?><tr><td style="font-weight:600;">删除时间</td><td><?php echo e($fo['deleted_at']); ?></td></tr><?php endif; ?>
                            </tbody>
                        </table>
                        <div class="as-side-actions" style="margin-top:4px;">
                            <?php if ($fo['status'] === 'pending' && empty($fo['deleted_at'])): ?>
                                <form method="post" action="" onsubmit="return wp_confirm('确认已收到买家付款？')">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="verify_pay"><input type="hidden" name="id" value="<?php echo $fo['id']; ?>"><input type="hidden" name="group" value="<?php echo e($group); ?>">
                                    <button type="submit" class="btn btn-primary">核实收款</button>
                                </form>
                            <?php endif; ?>
                            <?php if (in_array($fo['status'], ['paid', 'pending'], true) && empty($fo['deleted_at'])): ?>
                                <button type="button" class="btn btn-primary" onclick="wp_open_ship_panel()">发货</button>
                            <?php endif; ?>
                            <?php if (in_array($fo['status'], ['pending', 'paid'], true) && empty($fo['deleted_at'])): ?>
                                <button type="button" class="btn btn-secondary" onclick="wp_open_cancel_order_panel()">取消订单</button>
                            <?php endif; ?>
                            <?php if ($fo['status'] === 'shipped' && empty($fo['deleted_at'])): ?>
                                <form method="post" action="">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="complete"><input type="hidden" name="id" value="<?php echo $fo['id']; ?>"><input type="hidden" name="group" value="<?php echo e($group); ?>">
                                    <button type="submit" class="btn btn-primary">标记完成</button>
                                </form>
                            <?php endif; ?>

                            <?php if (empty($fo['deleted_at'])): ?>
                                <?php if (empty($fo['archived_at'])): ?>
                                    <form method="post" action="">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="archive"><input type="hidden" name="id" value="<?php echo $fo['id']; ?>"><input type="hidden" name="group" value="<?php echo e($group); ?>">
                                        <button type="submit" class="btn btn-secondary">归档</button>
                                    </form>
                                <?php else: ?>
                                    <form method="post" action="">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="unarchive"><input type="hidden" name="id" value="<?php echo $fo['id']; ?>"><input type="hidden" name="group" value="<?php echo e($group); ?>">
                                        <button type="submit" class="btn btn-secondary">取消归档</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ((int)($fo['user_id'] ?? 0) === (int)\App\Core\Auth::id()): ?>
                                    <form method="post" action="" onsubmit="return wp_confirm('删除后订单进入回收站，可在回收站恢复，确定删除？')">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="trash"><input type="hidden" name="id" value="<?php echo $fo['id']; ?>"><input type="hidden" name="group" value="<?php echo e($group); ?>">
                                        <button type="submit" class="btn btn-danger">删除</button>
                                    </form>
                                <?php else: ?>
                                    <span class="hint" style="align-self:center;">买家订单受保护，不可删除</span>
                                <?php endif; ?>
                            <?php else: ?>
                                <form method="post" action="">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="restore"><input type="hidden" name="id" value="<?php echo $fo['id']; ?>"><input type="hidden" name="group" value="trash">
                                    <button type="submit" class="btn btn-primary">恢复订单</button>
                                </form>
                            <?php endif; ?>

                        </div>
                    </aside>

                    <section class="wp-detail-main">
                        <div id="order-delivery-block">
                            <?php if ($fo['status'] === 'shipped' || $fo['status'] === 'completed'): ?>
                                <div class="form-group">
                                    <label>已发货内容</label>
                                    <div class="hint" style="white-space:pre-wrap;"><?php echo e($fo['delivery_text'] ?: '—'); ?></div>
                                    <?php if ($fo['delivery_file']): ?><div class="hint">附件：<a href="<?php echo e(url($fo['delivery_file'])); ?>" target="_blank">下载</a></div><?php endif; ?>
                                </div>
                            <?php else: ?>
                                <div class="hint">尚未发货。点左侧「发货」填写发货内容<?php echo $foType === 'physical' ? '与物流信息' : ''; ?>。</div>
                            <?php endif; ?>
                        </div>
                        <div id="order-logistics-block" style="display:none;">
                            <div class="wp-detail-head" style="padding:0 0 12px; border-bottom:1px solid #eef0f2; margin-bottom:14px;">
                                <div class="wp-detail-title">物流详情</div>
                                <button type="button" class="btn btn-sm btn-secondary" onclick="wp_show_delivery_block()">返回发货内容</button>
                            </div>
                            <table class="data-table">
                                <tbody>
                                    <tr><td style="width:110px; font-weight:600;">物流公司</td><td><?php echo e($foCarrier !== '' ? $foCarrier : '—'); ?></td></tr>
                                    <tr><td style="font-weight:600;">快递单号</td><td><code><?php echo e($foTracking !== '' ? $foTracking : '—'); ?></code></td></tr>
                                    <tr><td style="font-weight:600;">发货时间</td><td><?php echo e($fo['shipped_at'] ?: '—'); ?></td></tr>
                                    <tr><td style="font-weight:600;">订单状态</td><td><?php echo e(StoreOrder::label($fo['status'])); ?></td></tr>
                                    <tr><td style="font-weight:600;">买家</td><td><?php echo e($fo['buyer_name'] ?? $fo['buyer_username'] ?? '游客'); ?></td></tr>
                                </tbody>
                            </table>
                            <p class="hint" style="margin-top:12px;">如需查看物流轨迹，请复制快递单号到快递公司官网或第三方查询平台查询。</p>
                        </div>
                        <div id="order-review-block" style="display:none;">
                            <div class="wp-detail-head" style="padding:0 0 12px; border-bottom:1px solid #eef0f2; margin-bottom:14px;">
                                <div class="wp-detail-title">买家评价</div>
                                <button type="button" class="btn btn-sm btn-secondary" onclick="wp_show_delivery_block()">返回发货内容</button>
                            </div>
                            <?php if ($foReview !== null): ?>
                                <p class="hint" style="margin-bottom:10px;">
                                    <span class="badge <?php echo $foReview['rating'] === 'bad' ? 'badge-orange' : 'badge-green'; ?>"><?php echo $foReview['rating'] === 'bad' ? '差评' : '好评'; ?></span>
                                    <?php echo e(substr((string)$foReview['created_at'], 0, 16)); ?>
                                </p>
                                <div class="single-content" style="margin-bottom:16px;">
                                    <?php echo render_content((string)($foReview['content'] ?? ''), in_array((string)$foReview['content_type'], ['html', 'markdown', 'bbcode', 'yitext'], true) ? (string)$foReview['content_type'] : 'html'); ?>
                                </div>
                                <?php if (!empty($foReview['reply'])): ?>
                                    <div class="hint" style="padding:10px 12px; background:#f6f8fa; border-left:3px solid #2563eb; margin-bottom:14px;">
                                        <strong>已回复：</strong><br><?php echo nl2br(e((string)$foReview['reply'])); ?>
                                    </div>
                                <?php endif; ?>
                                <form method="post" action="">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="reply_review">
                                    <input type="hidden" name="id" value="<?php echo (int)$fo['id']; ?>">
                                    <input type="hidden" name="review_id" value="<?php echo (int)$foReview['id']; ?>">
                                    <input type="hidden" name="group" value="<?php echo e($group); ?>">
                                    <div class="form-group">
                                        <label>回复评价</label>
                                        <textarea name="reply" rows="4" placeholder="回复会显示在商品评价下方"><?php echo e((string)($foReview['reply'] ?? '')); ?></textarea>
                                    </div>
                                    <div style="display:flex; gap:8px; align-items:center;">
                                        <button type="submit" class="btn btn-primary">保存回复</button>
                                        <span class="hint" style="margin:0;">留空保存即清除回复。</span>
                                    </div>
                                </form>
                            <?php else: ?>
                                <div class="hint">买家还没有评价该订单。</div>
                            <?php endif; ?>
                        </div>
                    </section>
                </div>
            </div>
        </div>

        <div class="modal-overlay" id="ship-modal" style="display:none;">
            <div class="modal" style="width:540px;">
                <div class="modal-header">
                    <span class="card-title">发货<?php echo $foType === 'physical' ? '（实体商品）' : ''; ?></span>
                    <button type="button" class="modal-close" onclick="wp_close_modal('ship-modal')">×</button>
                </div>
                <form method="post" action="">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="ship">
                    <input type="hidden" name="id" value="<?php echo (int)$fo['id']; ?>">
                    <input type="hidden" name="group" value="<?php echo e($group); ?>">
                    <div class="modal-body">
                        <div class="hint" style="margin-bottom:12px;">订单 <?php echo e($fo['order_no']); ?> · <?php echo e($fo['product_title']); ?> <span class="badge badge-blue"><?php echo e(Product::typeLabel($foType)); ?></span></div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>物流公司<?php echo $foType === 'physical' ? '' : '（可选）'; ?></label>
                                <input type="text" name="carrier" value="<?php echo e($foCarrier); ?>" placeholder="例如：顺丰速运" <?php echo $foType === 'physical' ? 'required' : ''; ?>>
                            </div>
                            <div class="form-group">
                                <label>快递单号<?php echo $foType === 'physical' ? '' : '（可选）'; ?></label>
                                <input type="text" name="tracking_no" value="<?php echo e($foTracking); ?>" placeholder="例如：SF1234567890" <?php echo $foType === 'physical' ? 'required' : ''; ?>>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>发货内容<?php echo $foType === 'physical' ? '（可选，发货备注）' : ''; ?></label>
                            <textarea name="delivery_text" rows="6" placeholder="<?php echo $foType === 'physical' ? '例如：已发出，预计 3 天到达' : '例如：激活码、下载提取码、说明文字'; ?>"><?php echo e($fo['delivery_text'] ?? ''); ?></textarea>
                        </div>
                        <div class="form-group">
                            <label>发货附件地址（可选）</label>
                            <input type="text" name="delivery_file" value="<?php echo e((string)($fo['delivery_file'] ?? '')); ?>" placeholder="https://... 或附件库地址">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" onclick="wp_close_modal('ship-modal')">取消</button>
                        <button type="submit" class="btn btn-primary">确认发货</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="modal-overlay" id="cancel-order-modal" style="display:none;">
            <div class="modal" style="width:480px;">
                <div class="modal-header">
                    <span class="card-title">取消订单</span>
                    <button type="button" class="modal-close" onclick="wp_close_modal('cancel-order-modal')">×</button>
                </div>
                <form method="post" action="">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="cancel_order">
                    <input type="hidden" name="id" value="<?php echo (int)$fo['id']; ?>">
                    <input type="hidden" name="group" value="<?php echo e($group); ?>">
                    <div class="modal-body">
                        <div class="hint" style="margin-bottom:12px;">订单 <?php echo e($fo['order_no']); ?> · <?php echo e($fo['product_title']); ?> · ¥<?php echo number_format((float)$fo['amount'], 2); ?></div>
                        <div class="form-group">
                            <label>取消原因（买家可见）</label>
                            <textarea name="cancel_reason" rows="3" placeholder="例如：超时未付款 / 商品缺货 / 买家要求取消"></textarea>
                        </div>
                        <?php if ((string)($fo['pay_method'] ?? '') === 'wallet' && !empty($fo['paid_at'])): ?>
                            <p class="hint">该订单使用虚拟货币支付，取消后 ¥<?php echo number_format((float)$fo['amount'], 2); ?> 将自动退回买家余额。</p>
                        <?php endif; ?>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" onclick="wp_close_modal('cancel-order-modal')">再想想</button>
                        <button type="submit" class="btn btn-danger">确认取消订单</button>
                    </div>
                </form>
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
                            <?php if ($group === 'trash'): ?>
                                <form method="post" action="" style="display:inline;">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="restore"><input type="hidden" name="id" value="<?php echo $o['id']; ?>"><input type="hidden" name="group" value="trash">
                                    <button type="submit" class="btn btn-sm btn-primary">恢复</button>
                                </form>
                            <?php endif; ?>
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
