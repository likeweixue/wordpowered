<?php
/**
 * 商店 - 虚拟货币（充值审核 / 交易流水）
 */

declare(strict_types=1);

use App\Models\StoreRecharge;
use App\Models\Wallet;
use App\Core\Auth;
use App\Core\Csrf;

$pageTitle = '虚拟货币';

StoreRecharge::ensureSchema();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        flash('error', 'CSRF 校验失败。');
    } else {
        $action = $_POST['action'] ?? '';
        $id = (int)($_POST['id'] ?? 0);
        $note = trim((string)($_POST['admin_note'] ?? ''));
        if ($action === 'approve' && $id > 0) {
            $result = StoreRecharge::approve($id, (int)Auth::id(), $note);
            if (!empty($result['ok'])) {
                flash('success', '已确认到账，金额已加到用户虚拟货币余额。');
            } else {
                flash('error', (string)($result['error'] ?? '确认失败。'));
            }
        } elseif ($action === 'reject' && $id > 0) {
            $result = StoreRecharge::reject($id, (int)Auth::id(), $note);
            if (!empty($result['ok'])) {
                flash('success', '已驳回该充值申请。');
            } else {
                flash('error', (string)($result['error'] ?? '操作失败。'));
            }
        }
    }
    redirect('admin/index.php?page=store_wallets&tab=' . rawurlencode((string)($_POST['tab'] ?? 'pending')));
}

$tab = (string)($_GET['tab'] ?? 'pending');
if (!in_array($tab, ['pending', 'all', 'logs'], true)) {
    $tab = 'pending';
}
$tabs = ['pending' => '充值申请', 'all' => '全部申请', 'logs' => '交易流水'];

$search = trim((string)($_GET['search'] ?? ''));
$pageNum = max(1, (int)($_GET['p'] ?? 1));
$perPage = 20;

$counts = StoreRecharge::counts();
$stats = Wallet::stats();

if ($tab === 'logs') {
    $logType = (string)($_GET['type'] ?? '');
    $logResult = Wallet::paginateLogs($pageNum, $perPage, ['search' => $search, 'type' => $logType]);
} else {
    $rechargeResult = StoreRecharge::paginate($pageNum, $perPage, $tab === 'pending' ? 'pending' : 'all', ['search' => $search]);
}
$totalPages = max(1, (int)ceil((($tab === 'logs' ? $logResult : $rechargeResult)['total']) / $perPage));

ob_start();
?>
<div class="card">
    <div class="theme-tabs">
        <a href="<?php echo url('admin/index.php?page=store_wallets&tab=pending'); ?>" class="theme-tab <?php echo $tab === 'pending' ? 'active' : ''; ?>">充值申请<span class="tab-badge"><?php echo (int)$counts['pending']; ?></span></a>
        <a href="<?php echo url('admin/index.php?page=store_wallets&tab=all'); ?>" class="theme-tab <?php echo $tab === 'all' ? 'active' : ''; ?>">全部申请<span class="tab-badge"><?php echo (int)$counts['all']; ?></span></a>
        <a href="<?php echo url('admin/index.php?page=store_wallets&tab=logs'); ?>" class="theme-tab <?php echo $tab === 'logs' ? 'active' : ''; ?>">交易流水</a>
        <?php echo wp_admin_search('store_wallets', ['tab' => $tab, 'type' => $tab === 'logs' ? (string)($_GET['type'] ?? '') : ''], $tab === 'logs' ? '搜索用户 / 备注' : '搜索申请号 / 支付单号 / 用户', $search); ?>
    </div>

    <div class="stat-grid" style="margin-bottom:18px;">
        <div class="stat-card">
            <div class="stat-info">
                <div class="stat-value"><?php echo (int)$counts['pending']; ?></div>
                <div class="stat-label">待确认充值</div>
                <div class="stat-sub">累计申请 <?php echo (int)$counts['all']; ?> 笔</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-info">
                <div class="stat-value">¥<?php echo number_format($stats['total'], 2); ?></div>
                <div class="stat-label">用户余额合计</div>
                <div class="stat-sub">当前所有用户虚拟货币总额</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-info">
                <div class="stat-value">¥<?php echo number_format($stats['recharged'], 2); ?></div>
                <div class="stat-label">累计充值</div>
                <div class="stat-sub">审核通过后自动入账</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-info">
                <div class="stat-value">¥<?php echo number_format($stats['consumed'], 2); ?></div>
                <div class="stat-label">累计消费</div>
                <div class="stat-sub">虚拟货币支付订单</div>
            </div>
        </div>
    </div>

    <?php if ($tab === 'logs'): ?>
        <?php $logs = $logResult['items']; ?>
        <?php if ($logs): ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>时间</th><th>用户</th><th>类型</th><th>变动金额</th><th>变动后余额</th><th>备注</th></tr></thead>
                <tbody>
                <?php foreach ($logs as $log): ?>
                    <tr>
                        <td><?php echo e($log['created_at']); ?></td>
                        <td><?php echo e($log['user_name'] ?: $log['user_username'] ?: ('#' . (int)$log['user_id'])); ?></td>
                        <td><span class="badge <?php echo $log['type'] === 'recharge' ? 'badge-green' : ($log['type'] === 'consume' ? 'badge-orange' : 'badge-gray'); ?>"><?php echo e(Wallet::label((string)$log['type'])); ?></span></td>
                        <td style="font-weight:600; color:<?php echo (float)$log['amount'] >= 0 ? '#1a7f37' : '#c0392b'; ?>;">
                            <?php echo ((float)$log['amount'] >= 0 ? '+' : '−') . '¥' . number_format(abs((float)$log['amount']), 2); ?>
                        </td>
                        <td>¥<?php echo number_format((float)$log['balance_after'], 2); ?></td>
                        <td><?php echo e($log['remark'] ?: '—'); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
            <div class="empty"><p>暂无交易流水。</p></div>
        <?php endif; ?>
    <?php else: ?>
        <?php $recharges = $rechargeResult['items']; ?>
        <?php if ($recharges): ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>申请号</th><th>用户</th><th>充值金额</th><th>支付方式</th><th>支付订单号</th><th>状态</th><th>提交时间</th><th>操作</th></tr></thead>
                <tbody>
                <?php foreach ($recharges as $r): ?>
                    <tr>
                        <td><code><?php echo e($r['recharge_no']); ?></code></td>
                        <td><?php echo e($r['user_name'] ?: $r['user_username'] ?: ('#' . (int)$r['user_id'])); ?></td>
                        <td style="font-weight:600;">¥<?php echo number_format((float)$r['amount'], 2); ?></td>
                        <td><?php echo e(StoreRecharge::methodLabel((string)$r['method'])); ?></td>
                        <td><code style="font-size:11px;"><?php echo e($r['payer_order_no'] ?: '—'); ?></code></td>
                        <td><span class="badge <?php echo StoreRecharge::STATUS_BADGES[$r['status']] ?? 'badge-gray'; ?>"><?php echo e(StoreRecharge::label((string)$r['status'])); ?></span></td>
                        <td><?php echo e($r['created_at']); ?></td>
                        <td>
                            <?php if ($r['status'] === 'pending'): ?>
                            <form method="post" action="" style="display:flex; gap:6px; align-items:center; flex-wrap:wrap; margin:0;">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="approve">
                                <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                                <input type="hidden" name="tab" value="<?php echo e($tab); ?>">
                                <input type="text" name="admin_note" placeholder="备注（可选）" style="width:120px; height:30px;">
                                <button type="submit" class="btn btn-sm btn-primary" onclick="return wp_confirm('确认已收到买家这笔付款，并把 ¥<?php echo number_format((float)$r['amount'], 2); ?> 加到该用户虚拟货币余额？')">确认到账</button>
                            </form>
                            <form method="post" action="" style="margin:6px 0 0;">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="reject">
                                <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                                <input type="hidden" name="tab" value="<?php echo e($tab); ?>">
                                <button type="submit" class="btn btn-sm btn-secondary" onclick="return wp_confirm('驳回后该申请不会加款，确定？')">驳回</button>
                            </form>
                            <?php else: ?>
                                <span class="hint"><?php echo e($r['admin_note'] ?: '已处理'); ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
            <div class="empty"><p>暂无充值申请。用户可在「个人中心 → 虚拟货币」提交充值。</p></div>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($totalPages > 1): ?>
    <div class="pagination">
        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
            <?php if ($i === $pageNum): ?><span class="current"><?php echo $i; ?></span>
            <?php else: ?><a href="<?php echo url('admin/index.php?page=store_wallets&tab=' . $tab . '&p=' . $i . ($search !== '' ? '&search=' . urlencode($search) : '')); ?>"><?php echo $i; ?></a><?php endif; ?>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
admin_render_content($content);
