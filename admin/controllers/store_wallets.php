<?php
/**
 * 商店 - 虚拟货币（充值审核 / 退款审核 / 交易流水 / 设置）
 */

declare(strict_types=1);

use App\Models\StoreRecharge;
use App\Models\StoreRefund;
use App\Models\Wallet;
use App\Models\Setting;
use App\Core\Auth;
use App\Core\Csrf;

$pageTitle = '虚拟货币';

StoreRecharge::ensureSchema();
StoreRefund::ensureSchema();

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
        } elseif ($action === 'refund_approve' && $id > 0) {
            $result = StoreRefund::approve($id, (int)Auth::id(), $note);
            if (!empty($result['ok'])) {
                flash('success', '退款已完成：已从用户余额扣减，请按实退金额线下打款。');
            } else {
                flash('error', (string)($result['error'] ?? '退款失败。'));
            }
        } elseif ($action === 'refund_reject' && $id > 0) {
            $result = StoreRefund::reject($id, (int)Auth::id(), $note);
            if (!empty($result['ok'])) {
                flash('success', '已驳回该退款申请。');
            } else {
                flash('error', (string)($result['error'] ?? '操作失败。'));
            }
        } elseif ($action === 'save_settings') {
            $currency = (string)($_POST['store_wallet_currency'] ?? 'CNY');
            if (!isset(Wallet::CURRENCIES[$currency])) {
                $currency = 'CNY';
            }
            $format = (string)($_POST['store_wallet_agreement_format'] ?? 'markdown');
            if (!isset(Wallet::AGREEMENT_FORMATS[$format])) {
                $format = 'markdown';
            }
            $freq = (string)($_POST['store_wallet_agreement_freq'] ?? 'always');
            if (!isset(Wallet::AGREEMENT_FREQS[$freq])) {
                $freq = 'always';
            }
            Setting::save([
                'store_wallet_currency'            => $currency,
                'store_wallet_currency_rate'       => (string)max(0.0001, (float)($_POST['store_wallet_currency_rate'] ?? 1)),
                'store_wallet_agreement'           => trim((string)($_POST['store_wallet_agreement'] ?? '')),
                'store_wallet_agreement_format'    => $format,
                'store_wallet_agreement_freq'      => $freq,
                'store_wallet_refund_enabled'      => !empty($_POST['store_wallet_refund_enabled']) ? '1' : '0',
                'store_wallet_refund_fee_enabled'  => !empty($_POST['store_wallet_refund_fee_enabled']) ? '1' : '0',
                'store_wallet_refund_fee_rate'     => (string)max(0, min(100, (float)($_POST['store_wallet_refund_fee_rate'] ?? 0))),
            ]);
            flash('success', '虚拟货币设置已保存。');
        } elseif ($action === 'reset_agreement') {
            Setting::save(['store_wallet_agreement' => '']);
            flash('success', '已恢复默认协议内容。');
        }
    }
    redirect('admin/index.php?page=store_wallets&tab=' . rawurlencode((string)($_POST['tab'] ?? 'pending')));
}

$tab = (string)($_GET['tab'] ?? 'pending');
if (!in_array($tab, ['pending', 'refunds', 'all', 'logs', 'settings'], true)) {
    $tab = 'pending';
}

$search = trim((string)($_GET['search'] ?? ''));
$pageNum = max(1, (int)($_GET['p'] ?? 1));
$perPage = 20;

$counts = StoreRecharge::counts();
$refundCounts = StoreRefund::counts();
$stats = Wallet::stats();

$logResult = ['total' => 0, 'items' => []];
$rechargeResult = ['total' => 0, 'items' => []];
$refundResult = ['total' => 0, 'items' => []];
if ($tab === 'logs') {
    $logType = (string)($_GET['type'] ?? '');
    $logResult = Wallet::paginateLogs($pageNum, $perPage, ['search' => $search, 'type' => $logType]);
} elseif ($tab === 'refunds') {
    $refundResult = StoreRefund::paginate($pageNum, $perPage, 'all', ['search' => $search]);
} elseif ($tab !== 'settings') {
    $rechargeResult = StoreRecharge::paginate($pageNum, $perPage, $tab === 'pending' ? 'pending' : 'all', ['search' => $search]);
}
$totalPages = 1;
if ($tab === 'logs') {
    $totalPages = max(1, (int)ceil($logResult['total'] / $perPage));
} elseif ($tab === 'refunds') {
    $totalPages = max(1, (int)ceil($refundResult['total'] / $perPage));
} elseif ($tab !== 'settings') {
    $totalPages = max(1, (int)ceil($rechargeResult['total'] / $perPage));
}

$walletCurrency = Wallet::currency();
$walletAgreement = Wallet::agreement();
$walletFee = Wallet::refundFee();

ob_start();
?>
<div class="card">
    <div class="theme-tabs">
        <a href="<?php echo url('admin/index.php?page=store_wallets&tab=pending'); ?>" class="theme-tab <?php echo $tab === 'pending' ? 'active' : ''; ?>">充值申请<span class="tab-badge"><?php echo (int)$counts['pending']; ?></span></a>
        <a href="<?php echo url('admin/index.php?page=store_wallets&tab=refunds'); ?>" class="theme-tab <?php echo $tab === 'refunds' ? 'active' : ''; ?>">退款申请<span class="tab-badge"><?php echo (int)$refundCounts['pending']; ?></span></a>
        <a href="<?php echo url('admin/index.php?page=store_wallets&tab=all'); ?>" class="theme-tab <?php echo $tab === 'all' ? 'active' : ''; ?>">全部申请<span class="tab-badge"><?php echo (int)$counts['all']; ?></span></a>
        <a href="<?php echo url('admin/index.php?page=store_wallets&tab=logs'); ?>" class="theme-tab <?php echo $tab === 'logs' ? 'active' : ''; ?>">交易流水</a>
        <a href="<?php echo url('admin/index.php?page=store_wallets&tab=settings'); ?>" class="theme-tab <?php echo $tab === 'settings' ? 'active' : ''; ?>">设置</a>
        <?php if ($tab !== 'settings'): ?>
            <?php echo wp_admin_search('store_wallets', ['tab' => $tab, 'type' => $tab === 'logs' ? (string)($_GET['type'] ?? '') : ''], $tab === 'logs' ? '搜索用户 / 备注' : '搜索申请号 / 支付单号 / 用户', $search); ?>
        <?php endif; ?>
    </div>

    <?php if ($tab !== 'settings'): ?>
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
                <div class="stat-value"><?php echo (int)$refundCounts['pending']; ?></div>
                <div class="stat-label">待处理退款</div>
                <div class="stat-sub">累计申请 <?php echo (int)$refundCounts['all']; ?> 笔</div>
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
    <?php endif; ?>

    <?php if ($tab === 'settings'): ?>
    <div class="wallet-settings">
        <form method="post" action="">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="save_settings">
            <input type="hidden" name="tab" value="settings">

            <h3 class="pay-section-title">币种与汇率</h3>
            <div class="form-row">
                <div class="form-group">
                    <label>计价币种</label>
                    <div class="wp-select"><select name="store_wallet_currency">
                        <?php foreach (Wallet::CURRENCIES as $code => $item): ?>
                            <option value="<?php echo e($code); ?>" <?php echo $walletCurrency['code'] === $code ? 'selected' : ''; ?>><?php echo e($item['name'] . '（' . $item['symbol'] . ' / ' . $code . '）'); ?></option>
                        <?php endforeach; ?>
                    </select></div>
                    <div class="hint">默认人民币。站内金额仍以人民币记账，币种只影响用户端展示。</div>
                </div>
                <div class="form-group">
                    <label>汇率（1 元人民币 = ? 所选币种）</label>
                    <input type="number" name="store_wallet_currency_rate" min="0.0001" step="0.0001" value="<?php echo e((string)$walletCurrency['rate']); ?>" style="max-width:200px;">
                    <div class="hint">例如选择美元并填 0.14，则余额 100 元显示为 $14.00。人民币请填 1。</div>
                </div>
            </div>

            <h3 class="pay-section-title">虚拟货币协议</h3>
            <div class="form-row">
                <div class="form-group">
                    <label>内容格式</label>
                    <div class="wp-select"><select name="store_wallet_agreement_format">
                        <?php foreach (Wallet::AGREEMENT_FORMATS as $formatKey => $formatLabel): ?>
                            <option value="<?php echo e($formatKey); ?>" <?php echo $walletAgreement['format'] === $formatKey ? 'selected' : ''; ?>><?php echo e($formatLabel); ?></option>
                        <?php endforeach; ?>
                    </select></div>
                </div>
                <div class="form-group">
                    <label>显示频率</label>
                    <div class="wp-select"><select name="store_wallet_agreement_freq">
                        <?php foreach (Wallet::AGREEMENT_FREQS as $freqKey => $freqLabel): ?>
                            <option value="<?php echo e($freqKey); ?>" <?php echo $walletAgreement['freq'] === $freqKey ? 'selected' : ''; ?>><?php echo e($freqLabel); ?></option>
                        <?php endforeach; ?>
                    </select></div>
                    <div class="hint">用户点击「充值」时弹出铺满屏幕的协议面板，点击「我已知晓」后才继续充值。</div>
                </div>
            </div>
            <div class="form-group">
                <label>协议内容</label>
                <textarea name="store_wallet_agreement" rows="10" placeholder="留空则使用默认协议"><?php echo e($walletAgreement['text']); ?></textarea>
                <div class="hint">支持 Markdown / 富文本 HTML / BBCode / 易文本，保存后可在下方预览。</div>
            </div>
            <details class="wallet-agreement-preview">
                <summary>预览协议效果</summary>
                <div class="wallet-agreement-body"><?php echo $walletAgreement['html']; ?></div>
            </details>

            <h3 class="pay-section-title">退款设置</h3>
            <div class="form-group">
                <label class="switch-field">
                    <span class="switch-field-label">开启退款功能</span>
                    <span class="switch">
                        <input type="checkbox" name="store_wallet_refund_enabled" value="1" <?php echo Wallet::refundEnabled() ? 'checked' : ''; ?>>
                        <span class="switch-track"></span>
                    </span>
                </label>
                <div class="hint">关闭后用户端不再显示「退款」按钮，已有的退款申请仍可在「退款申请」中处理。</div>
            </div>
            <div class="form-group">
                <label class="switch-field">
                    <span class="switch-field-label">收取退款手续费</span>
                    <span class="switch">
                        <input type="checkbox" name="store_wallet_refund_fee_enabled" value="1" <?php echo $walletFee['enabled'] ? 'checked' : ''; ?>>
                        <span class="switch-track"></span>
                    </span>
                </label>
            </div>
            <div class="form-group">
                <label>手续费比例（%）</label>
                <input type="number" name="store_wallet_refund_fee_rate" min="0" max="100" step="0.01" value="<?php echo e((string)$walletFee['rate']); ?>" style="max-width:200px;">
                <div class="hint">例如填 0.1，用户退款 100 元将收取 0.1 元手续费，实退 99.90 元。</div>
            </div>

            <button type="submit" class="btn btn-primary">保存设置</button>
        </form>
        <form method="post" action="" style="margin-top:10px;" onsubmit="return wp_confirm('恢复为默认协议内容？当前已保存的协议会被清空。')">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="reset_agreement">
            <input type="hidden" name="tab" value="settings">
            <button type="submit" class="btn btn-secondary">恢复默认协议</button>
        </form>
    </div>

    <?php elseif ($tab === 'logs'): ?>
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

    <?php elseif ($tab === 'refunds'): ?>
        <?php $refunds = $refundResult['items']; ?>
        <?php if ($refunds): ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>申请号</th><th>用户</th><th>退款金额</th><th>手续费</th><th>实退</th><th>收款方式 / 账号</th><th>状态</th><th>提交时间</th><th>操作</th></tr></thead>
                <tbody>
                <?php foreach ($refunds as $rf): ?>
                    <tr>
                        <td><code><?php echo e($rf['refund_no']); ?></code></td>
                        <td><?php echo e($rf['user_name'] ?: $rf['user_username'] ?: ('#' . (int)$rf['user_id'])); ?></td>
                        <td style="font-weight:600;">¥<?php echo number_format((float)$rf['amount'], 2); ?></td>
                        <td>¥<?php echo number_format((float)$rf['fee'], 2); ?></td>
                        <td style="font-weight:600;">¥<?php echo number_format((float)$rf['net_amount'], 2); ?></td>
                        <td><?php echo e(StoreRefund::methodLabel((string)$rf['method'])); ?><br><code style="font-size:11px;"><?php echo e($rf['account'] ?: '—'); ?></code></td>
                        <td><span class="badge <?php echo StoreRefund::STATUS_BADGES[$rf['status']] ?? 'badge-gray'; ?>"><?php echo e(StoreRefund::label((string)$rf['status'])); ?></span></td>
                        <td><?php echo e($rf['created_at']); ?></td>
                        <td>
                            <?php if ($rf['status'] === 'pending'): ?>
                            <form method="post" action="" style="display:flex; gap:6px; align-items:center; flex-wrap:wrap; margin:0;">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="refund_approve">
                                <input type="hidden" name="id" value="<?php echo (int)$rf['id']; ?>">
                                <input type="hidden" name="tab" value="refunds">
                                <input type="text" name="admin_note" placeholder="备注（可选）" style="width:120px; height:30px;">
                                <button type="submit" class="btn btn-sm btn-primary" onclick="return wp_confirm('确认已向用户退回 ¥<?php echo number_format((float)$rf['net_amount'], 2); ?>（已扣手续费 ¥<?php echo number_format((float)$rf['fee'], 2); ?>）？确认后会从用户余额扣减 ¥<?php echo number_format((float)$rf['amount'], 2); ?>。')">确认退款</button>
                            </form>
                            <form method="post" action="" style="margin:6px 0 0;">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="refund_reject">
                                <input type="hidden" name="id" value="<?php echo (int)$rf['id']; ?>">
                                <input type="hidden" name="tab" value="refunds">
                                <button type="submit" class="btn btn-sm btn-secondary" onclick="return wp_confirm('驳回后不会扣减用户余额，确定？')">驳回</button>
                            </form>
                            <?php else: ?>
                                <span class="hint"><?php echo e($rf['admin_note'] ?: '已处理'); ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
            <div class="empty"><p>暂无退款申请。用户可在「个人中心 → 虚拟货币 → 退款」提交。</p></div>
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
