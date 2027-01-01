<?php
/**
 * 商店 - 促销（全场折扣 / 虚拟货币优惠 / 优惠券）
 */

declare(strict_types=1);

use App\Models\Promotion;
use App\Models\Setting;
use App\Models\StoreCoupon;
use App\Core\Csrf;

$pageTitle = '促销';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        flash('error', 'CSRF 校验失败。');
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'save_global') {
            Setting::save([
                'store_global_discount_enabled' => !empty($_POST['store_global_discount_enabled']) ? '1' : '0',
                // 存「折扣力度」：10 表示 9 折（减 10%）
                'store_global_discount' => max(0, min(99, (float)($_POST['store_global_discount'] ?? 0))),
                'store_global_discount_plan_enabled' => !empty($_POST['plan_enabled']) ? '1' : '0',
                'store_global_discount_plan_start'   => trim((string)($_POST['plan_start'] ?? '')),
                'store_global_discount_plan_end'     => trim((string)($_POST['plan_end'] ?? '')),
            ]);
            flash('success', '全场折扣已保存。');
        } elseif ($action === 'save_wallet') {
            Setting::save([
                'store_wallet_discount_enabled' => !empty($_POST['store_wallet_discount_enabled']) ? '1' : '0',
                'store_wallet_discount' => max(0, min(99, (float)($_POST['store_wallet_discount'] ?? 0))),
                'store_wallet_discount_plan_enabled' => !empty($_POST['plan_enabled']) ? '1' : '0',
                'store_wallet_discount_plan_start'   => trim((string)($_POST['plan_start'] ?? '')),
                'store_wallet_discount_plan_end'     => trim((string)($_POST['plan_end'] ?? '')),
            ]);
            flash('success', '虚拟货币优惠已保存。');
        } elseif ($action === 'save_coupon') {
            $id = (int)($_POST['id'] ?? 0);
            $code = strtoupper(trim((string)($_POST['code'] ?? '')));
            if ($code === '') {
                flash('error', '请填写优惠券码。');
            } else {
                $data = [
                    'code'       => $code,
                    'type'       => ($_POST['type'] ?? 'fixed') === 'percent' ? 'percent' : 'fixed',
                    'value'      => (float)($_POST['value'] ?? 0),
                    'min_amount' => (float)($_POST['min_amount'] ?? 0),
                    'total'      => (int)($_POST['total'] ?? 0),
                    'status'     => !empty($_POST['status']) ? 1 : 0,
                    'expires_at' => trim((string)($_POST['expires_at'] ?? '')) ?: null,
                    // 定时启用 / 停用：到开始时间自动启用，到结束时间自动停用
                    'start_at'   => trim((string)($_POST['start_at'] ?? '')) ?: null,
                    'end_at'     => trim((string)($_POST['end_at'] ?? '')) ?: null,
                ];
                if ($id > 0) {
                    StoreCoupon::update($id, $data);
                    flash('success', '优惠券已更新。');
                } else {
                    StoreCoupon::create($data);
                    flash('success', '优惠券已创建。');
                }
            }
        } elseif ($action === 'delete_coupon') {
            StoreCoupon::delete((int)($_POST['id'] ?? 0));
            flash('success', '优惠券已删除。');
        }
    }
    $backTab = (string)($_POST['tab'] ?? 'discount');
    if (!in_array($backTab, ['discount', 'wallet', 'coupon'], true)) {
        $backTab = 'discount';
    }
    redirect('admin/index.php?page=promotions&tab=' . $backTab);
}

$tab = (string)($_GET['tab'] ?? 'discount');
if (!in_array($tab, ['discount', 'wallet', 'coupon'], true)) {
    $tab = 'discount';
}

$coupons = StoreCoupon::all();
$editing = null;
if (!empty($_GET['id'])) {
    $editing = StoreCoupon::find((int)$_GET['id']);
    $tab = 'coupon';
}

// datetime-local 输入框需要 Y-m-d\TH:i 格式
$dtValue = static function ($value): string {
    $value = trim((string)$value);
    if ($value === '') {
        return '';
    }
    $ts = strtotime($value);
    return $ts === false ? '' : date('Y-m-d\TH:i', $ts);
};

$globalPercent = (float)setting('store_global_discount', '0');
$walletPercent = (float)setting('store_wallet_discount', '0');

ob_start();
?>
<div class="card">
    <div class="card-header">
        <div class="header-actions">
            <a href="<?php echo url('admin/index.php?page=promotions&tab=discount'); ?>" class="btn btn-sm <?php echo $tab === 'discount' ? 'btn-primary' : 'btn-secondary'; ?>">全场折扣</a>
            <a href="<?php echo url('admin/index.php?page=promotions&tab=coupon'); ?>" class="btn btn-sm <?php echo $tab === 'coupon' ? 'btn-primary' : 'btn-secondary'; ?>">优惠券</a>
            <a href="<?php echo url('admin/index.php?page=promotions&tab=wallet'); ?>" class="btn btn-sm <?php echo $tab === 'wallet' ? 'btn-primary' : 'btn-secondary'; ?>">虚拟货币优惠</a>
        </div>
    </div>

    <?php if ($tab === 'discount'): ?>
    <form method="post" action="" style="max-width:560px;">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="save_global">
        <input type="hidden" name="tab" value="discount">
        <div class="form-group">
            <label class="switch-field">
                <span class="switch-field-label">开启全场折扣</span>
                <span class="switch">
                    <input type="checkbox" name="store_global_discount_enabled" value="1" <?php echo setting('store_global_discount_enabled', '0') === '1' ? 'checked' : ''; ?>>
                    <span class="switch-track"></span>
                </span>
            </label>
        </div>
        <div class="form-group">
            <label>折扣力度（%）</label>
            <input type="number" step="0.1" min="0" max="99" name="store_global_discount" value="<?php echo e((string)setting('store_global_discount', '0')); ?>" style="max-width:200px;">
            <div class="hint">例如填 10 表示全场 9 折（优惠 10%），填 20 表示 8 折。</div>
        </div>

        <h3 class="pay-section-title">定时计划</h3>
        <div class="form-group">
            <label class="switch-field">
                <span class="switch-field-label">启用定时开启 / 关闭</span>
                <span class="switch">
                    <input type="checkbox" name="plan_enabled" value="1" <?php echo setting('store_global_discount_plan_enabled', '0') === '1' ? 'checked' : ''; ?>>
                    <span class="switch-track"></span>
                </span>
            </label>
            <div class="hint">开启后按下面的时间自动执行，忽略上面的开关；当前状态：<?php echo e(Promotion::planLabel('store_global_discount')); ?></div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label>开始时间</label>
                <input type="datetime-local" name="plan_start" value="<?php echo e($dtValue(setting('store_global_discount_plan_start', ''))); ?>">
                <div class="hint">留空表示立即生效。</div>
            </div>
            <div class="form-group">
                <label>结束时间</label>
                <input type="datetime-local" name="plan_end" value="<?php echo e($dtValue(setting('store_global_discount_plan_end', ''))); ?>">
                <div class="hint">留空表示一直持续。</div>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">保存折扣</button>
    </form>

    <?php elseif ($tab === 'wallet'): ?>
    <form method="post" action="" style="max-width:560px;">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="save_wallet">
        <input type="hidden" name="tab" value="wallet">
        <div class="form-group">
            <label class="switch-field">
                <span class="switch-field-label">开启虚拟货币支付优惠</span>
                <span class="switch">
                    <input type="checkbox" name="store_wallet_discount_enabled" value="1" <?php echo setting('store_wallet_discount_enabled', '0') === '1' ? 'checked' : ''; ?>>
                    <span class="switch-track"></span>
                </span>
            </label>
            <div class="hint">开启后，用户结算时选择「虚拟货币」支付可享折扣，优惠在优惠券之后计算。</div>
        </div>
        <div class="form-group">
            <label>优惠力度（%）</label>
            <input type="number" step="0.1" min="0" max="99" name="store_wallet_discount" value="<?php echo e((string)setting('store_wallet_discount', '0')); ?>" style="max-width:200px;">
            <div class="hint">例如填 5 表示使用虚拟货币支付享 95 折（优惠 5%）。</div>
        </div>

        <h3 class="pay-section-title">定时计划</h3>
        <div class="form-group">
            <label class="switch-field">
                <span class="switch-field-label">启用定时开启 / 关闭</span>
                <span class="switch">
                    <input type="checkbox" name="plan_enabled" value="1" <?php echo setting('store_wallet_discount_plan_enabled', '0') === '1' ? 'checked' : ''; ?>>
                    <span class="switch-track"></span>
                </span>
            </label>
            <div class="hint">当前状态：<?php echo e(Promotion::planLabel('store_wallet_discount')); ?></div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label>开始时间</label>
                <input type="datetime-local" name="plan_start" value="<?php echo e($dtValue(setting('store_wallet_discount_plan_start', ''))); ?>">
            </div>
            <div class="form-group">
                <label>结束时间</label>
                <input type="datetime-local" name="plan_end" value="<?php echo e($dtValue(setting('store_wallet_discount_plan_end', ''))); ?>">
            </div>
        </div>
        <button type="submit" class="btn btn-primary">保存优惠</button>
    </form>

    <?php else: ?>
    <form method="post" action="" class="inline-form">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="save_coupon">
        <input type="hidden" name="tab" value="coupon">
        <input type="hidden" name="id" value="<?php echo (int)($editing['id'] ?? 0); ?>">
        <input type="text" name="code" placeholder="券码，如 SAVE10" value="<?php echo e($editing['code'] ?? ''); ?>" required>
        <select name="type">
            <option value="fixed" <?php echo ($editing['type'] ?? '') === 'fixed' ? 'selected' : ''; ?>>满减（元）</option>
            <option value="percent" <?php echo ($editing['type'] ?? '') === 'percent' ? 'selected' : ''; ?>>百分比（%）</option>
        </select>
        <input type="number" step="0.01" name="value" placeholder="面值" value="<?php echo e((string)($editing['value'] ?? '')); ?>" style="max-width:110px;">
        <input type="number" step="0.01" name="min_amount" placeholder="最低消费" value="<?php echo e((string)($editing['min_amount'] ?? '0')); ?>" style="max-width:120px;">
        <input type="number" name="total" placeholder="总量(0不限)" value="<?php echo (int)($editing['total'] ?? 0); ?>" style="max-width:120px;">
        <input type="date" name="expires_at" value="<?php echo e(substr((string)($editing['expires_at'] ?? ''), 0, 10)); ?>">
        <input type="datetime-local" name="start_at" value="<?php echo e($dtValue($editing['start_at'] ?? '')); ?>" title="自动启用时间（留空立即生效）">
        <input type="datetime-local" name="end_at" value="<?php echo e($dtValue($editing['end_at'] ?? '')); ?>" title="自动停用时间（留空长期有效）">
        <label class="switch-field"><span class="switch-field-label">启用</span><span class="switch"><input type="checkbox" name="status" value="1" <?php echo !$editing || (int)$editing['status'] === 1 ? 'checked' : ''; ?>><span class="switch-track"></span></span></label>
        <button type="submit" class="btn btn-sm btn-primary"><?php echo $editing ? '保存修改' : '添加优惠券'; ?></button>
        <?php if ($editing): ?><a href="<?php echo url('admin/index.php?page=promotions&tab=coupon'); ?>" class="btn btn-sm btn-secondary">取消</a><?php endif; ?>
    </form>

    <div class="hint" style="margin:0 0 16px;">
        「自动启用 / 停用时间」：到开始时间自动发放（用户可在优惠券列表看到并使用），到结束时间自动下架。
    </div>

    <?php if ($coupons): ?>
    <div class="table-wrap">
        <table class="data-table">
            <thead><tr><th>券码</th><th>类型</th><th>面值</th><th>最低消费</th><th>已用/总量</th><th>生效时间</th><th>到期</th><th>状态</th><th>操作</th></tr></thead>
            <tbody>
            <?php foreach ($coupons as $c): ?>
                <tr>
                    <td><code><?php echo e($c['code']); ?></code></td>
                    <td><?php echo $c['type'] === 'percent' ? '百分比' : '满减'; ?></td>
                    <td><?php echo $c['type'] === 'percent' ? e((string)$c['value']) . '%' : '¥' . number_format((float)$c['value'], 2); ?></td>
                    <td>¥<?php echo number_format((float)$c['min_amount'], 2); ?></td>
                    <td><?php echo (int)$c['used']; ?> / <?php echo (int)$c['total'] === 0 ? '不限' : (int)$c['total']; ?></td>
                    <td>
                        <?php
                        $windowStart = trim((string)($c['start_at'] ?? ''));
                        $windowEnd = trim((string)($c['end_at'] ?? ''));
                        if ($windowStart === '' && $windowEnd === '') {
                            echo '长期';
                        } else {
                            echo e(($windowStart !== '' ? substr($windowStart, 0, 16) : '立即') . ' ~ ' . ($windowEnd !== '' ? substr($windowEnd, 0, 16) : '不限'));
                        }
                        ?>
                    </td>
                    <td><?php echo $c['expires_at'] ? e(substr((string)$c['expires_at'], 0, 10)) : '长期'; ?></td>
                    <td>
                        <?php if (!StoreCoupon::isActive($c)): ?>
                            <span class="badge badge-gray">未生效</span>
                        <?php else: ?>
                            <span class="badge badge-green">生效中</span>
                        <?php endif; ?>
                    </td>
                    <td class="actions">
                        <a href="<?php echo url('admin/index.php?page=promotions&id=' . $c['id']); ?>" class="btn btn-sm btn-secondary">编辑</a>
                        <form method="post" action="" style="display:inline;" onsubmit="return wp_confirm('删除该优惠券？')">
                            <?php echo csrf_field(); ?><input type="hidden" name="action" value="delete_coupon"><input type="hidden" name="tab" value="coupon"><input type="hidden" name="id" value="<?php echo $c['id']; ?>">
                            <button type="submit" class="btn btn-sm btn-danger">删除</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
        <div class="empty"><p>还没有优惠券。</p></div>
    <?php endif; ?>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
admin_render_content($content);
