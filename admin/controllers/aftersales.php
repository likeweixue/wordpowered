<?php
/**
 * 商店 - 售后服务（工单）
 */

declare(strict_types=1);

use App\Models\StoreAftersale;
use App\Core\Auth;
use App\Core\Csrf;

$pageTitle = '售后服务';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        flash('error', 'CSRF 校验失败。');
    } else {
        $id = (int)($_POST['id'] ?? 0);
        $action = (string)($_POST['action'] ?? '');
        $ticket = $id > 0 ? StoreAftersale::find($id) : null;
        if ($ticket) {
            if ($action === 'set_status') {
                $status = (string)($_POST['status'] ?? '');
                if (StoreAftersale::updateStatus($id, $status) > 0) {
                    StoreAftersale::addLog($id, [
                        'author_id' => Auth::id(),
                        'role'      => 'admin',
                        'type'      => 'progress',
                        'content'   => '工单状态更新为「' . StoreAftersale::label($status) . '」',
                    ]);
                    flash('success', '工单状态已更新为「' . StoreAftersale::label($status) . '」。');
                }
            } elseif ($action === 'add_reply') {
                $content = trim((string)($_POST['content'] ?? ''));
                if ($content !== '') {
                    StoreAftersale::addLog($id, [
                        'author_id' => Auth::id(),
                        'role'      => 'admin',
                        'type'      => 'message',
                        'content'   => mb_substr($content, 0, 1000),
                    ]);
                    flash('success', '回复已发送。');
                }
            } elseif ($action === 'add_progress') {
                $content = trim((string)($_POST['content'] ?? ''));
                if ($content !== '') {
                    StoreAftersale::addLog($id, [
                        'author_id' => Auth::id(),
                        'role'      => 'admin',
                        'type'      => 'progress',
                        'content'   => mb_substr($content, 0, 500),
                    ]);
                    flash('success', '进度节点已添加。');
                }
            }
        }
    }
    $back = 'admin/index.php?page=aftersales&status=' . urlencode((string)($_POST['tab'] ?? 'all'));
    if (!empty($_POST['open'])) {
        $back .= '&open=' . (int)$_POST['open'];
    }
    redirect($back);
}

$tab = (string)($_GET['status'] ?? 'all');
if ($tab !== 'all' && !isset(StoreAftersale::STATUS_LABELS[$tab])) {
    $tab = 'all';
}
$search = trim((string)($_GET['search'] ?? ''));
$pageNum = max(1, (int)($_GET['p'] ?? 1));
$result = StoreAftersale::paginate($pageNum, 20, $tab, ['search' => $search]);
$tickets = $result['items'];
$totalPages = max(1, (int)ceil($result['total'] / 20));
$counts = StoreAftersale::counts();

StoreAftersale::ensureSchema();
$unreadMap = StoreAftersale::unreadMapForAdmin();

$openId = (int)($_GET['open'] ?? 0);
$openTicket = $openId > 0 ? StoreAftersale::find($openId) : null;
$openLogs = $openTicket ? StoreAftersale::logs($openId) : [];
// 打开详情即视为已读（先记下未读数用于「聊天」按钮提示）
$openUnread = (int)($unreadMap[$openId] ?? 0);
if ($openTicket) {
    StoreAftersale::markRead($openId, 'admin');
}
$chatLogs = array_values(array_filter($openLogs, fn($l) => ($l['type'] ?? 'message') !== 'progress'));
$progressLogs = array_values(array_filter($openLogs, fn($l) => ($l['type'] ?? '') === 'progress'));

ob_start();
?>
<div class="card">
    <div class="theme-tabs">
        <a href="<?php echo url('admin/index.php?page=aftersales&status=all'); ?>" class="theme-tab <?php echo $tab === 'all' ? 'active' : ''; ?>">全部<?php if ((int)$counts['all'] > 0): ?><span class="tab-badge"><?php echo (int)$counts['all']; ?></span><?php endif; ?></a>
        <?php foreach (StoreAftersale::STATUS_LABELS as $key => $label): ?>
            <a href="<?php echo url('admin/index.php?page=aftersales&status=' . $key); ?>" class="theme-tab <?php echo $tab === $key ? 'active' : ''; ?>"><?php echo e($label); ?><?php if ((int)($counts[$key] ?? 0) > 0): ?><span class="tab-badge"><?php echo (int)$counts[$key]; ?></span><?php endif; ?></a>
        <?php endforeach; ?>
        <?php echo wp_admin_search('aftersales', ['status' => $tab], '搜索订单号 / 商品 / 问题描述', $search); ?>
    </div>

    <?php if ($tickets): ?>
    <div class="table-wrap">
        <table class="data-table">
            <thead><tr><th>订单号</th><th>商品</th><th>用户</th><th>问题描述</th><th>状态</th><th>提交时间</th><th>操作</th></tr></thead>
            <tbody>
            <?php foreach ($tickets as $t): ?>
                <?php $unread = (int)($unreadMap[(int)$t['id']] ?? 0); ?>
                <tr>
                    <td><a href="<?php echo url('admin/index.php?page=aftersales&status=' . $tab . '&open=' . $t['id']); ?>"><code><?php echo e($t['order_no']); ?></code></a></td>
                    <td><?php echo e($t['product_title'] ?: '—'); ?></td>
                    <td><?php echo e($t['user_name'] ?? $t['user_username'] ?? '游客'); ?></td>
                    <td style="max-width:320px; white-space:pre-wrap;"><?php echo e($t['content']); ?></td>
                    <td><span class="badge <?php echo StoreAftersale::STATUS_BADGES[$t['status']] ?? 'badge-gray'; ?>"><?php echo e(StoreAftersale::label($t['status'])); ?></span></td>
                    <td><?php echo e($t['created_at']); ?></td>
                    <td class="actions">
                        <a href="<?php echo url('admin/index.php?page=aftersales&status=' . $tab . '&open=' . $t['id']); ?>" class="btn btn-sm btn-secondary<?php echo $unread > 0 ? ' has-dot' : ''; ?>">详情<?php if ($unread > 0): ?><span class="btn-dot" title="<?php echo $unread; ?> 条未读消息"></span><?php endif; ?></a>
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
            <?php else: ?><a href="<?php echo url('admin/index.php?page=aftersales&status=' . $tab . '&p=' . $i . ($search ? '&search=' . urlencode($search) : '')); ?>"><?php echo $i; ?></a><?php endif; ?>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
    <?php else: ?>
        <div class="empty"><p>暂无售后工单。</p></div>
    <?php endif; ?>
</div>

<?php if ($openTicket): ?>
<div class="wp-detail-overlay" onclick="if(event.target===this){location.href='<?php echo url('admin/index.php?page=aftersales&status=' . $tab); ?>'}">
    <div class="wp-detail-panel">
        <div class="wp-detail-head">
            <div class="wp-detail-title">
                售后详情
                <code><?php echo e($openTicket['order_no']); ?></code>
                <span class="badge <?php echo StoreAftersale::STATUS_BADGES[$openTicket['status']] ?? 'badge-gray'; ?>"><?php echo e(StoreAftersale::label($openTicket['status'])); ?></span>
            </div>
            <div class="wp-detail-head-actions">
                <button type="button" class="btn btn-sm btn-secondary" onclick="wp_as_tab('chat')">
                    聊天<?php if ($openUnread > 0): ?><span class="btn-dot" title="<?php echo $openUnread; ?> 条未读"></span><?php endif; ?>
                </button>
                <a href="<?php echo url('admin/index.php?page=aftersales&status=' . $tab); ?>" class="modal-close" aria-label="关闭">×</a>
            </div>
        </div>
        <div class="wp-detail-body">
            <aside class="wp-detail-side">
                <table class="data-table">
                    <tbody>
                        <tr><td style="width:84px; font-weight:600;">用户</td><td><?php echo e($openTicket['user_name'] ?? $openTicket['user_username'] ?? '游客'); ?><?php if (!empty($openTicket['user_username'])): ?> <span class="hint">@<?php echo e($openTicket['user_username']); ?></span><?php endif; ?></td></tr>
                        <tr><td style="font-weight:600;">订单号</td><td><code><?php echo e($openTicket['order_no']); ?></code></td></tr>
                        <tr><td style="font-weight:600;">商品</td><td><?php echo e($openTicket['product_title'] ?: '—'); ?></td></tr>
                        <tr><td style="font-weight:600;">提交时间</td><td><?php echo e($openTicket['created_at']); ?></td></tr>
                        <tr><td style="font-weight:600;">问题描述</td><td style="white-space:pre-wrap;"><?php echo e($openTicket['content']); ?></td></tr>
                    </tbody>
                </table>

                <div class="as-side-actions">
                    <?php foreach (StoreAftersale::STATUS_LABELS as $st => $sl): ?>
                        <?php if ($st !== $openTicket['status']): ?>
                            <form method="post" action="">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="set_status">
                                <input type="hidden" name="id" value="<?php echo $openTicket['id']; ?>">
                                <input type="hidden" name="status" value="<?php echo $st; ?>">
                                <input type="hidden" name="tab" value="<?php echo e($tab); ?>">
                                <input type="hidden" name="open" value="<?php echo $openTicket['id']; ?>">
                                <button type="submit" class="btn btn-sm btn-secondary">标记<?php echo e($sl); ?></button>
                            </form>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </aside>

            <section class="wp-detail-main">
                <div class="wp-detail-tabs">
                    <button type="button" class="wp-detail-tab active" data-as-pane="progress" onclick="wp_as_tab('progress')">进度时间线</button>
                    <button type="button" class="wp-detail-tab" data-as-pane="chat" onclick="wp_as_tab('chat')">聊天<?php if ($openUnread > 0): ?><span class="tab-badge"><?php echo $openUnread; ?></span><?php endif; ?></button>
                </div>

                <div class="wp-detail-pane" id="as-pane-progress">
                    <?php if ($progressLogs): ?>
                    <div class="as-timeline">
                        <?php foreach ($progressLogs as $log): ?>
                            <div class="as-timeline-item is-progress">
                                <span class="as-dot"></span>
                                <div class="as-log-head">
                                    <span class="as-log-author"><?php echo $log['role'] === 'admin' ? '管理员' : e($log['author_name'] ?? '用户'); ?></span>
                                    <span class="badge badge-blue">进度</span>
                                    <span class="as-log-time"><?php echo e($log['created_at']); ?></span>
                                </div>
                                <div class="as-log-content"><?php echo nl2br(e($log['content'])); ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                        <div class="hint" style="margin-bottom:14px;">还没有进度节点，可在下方添加。</div>
                    <?php endif; ?>

                    <form method="post" action="" class="as-form">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="add_progress">
                        <input type="hidden" name="id" value="<?php echo $openTicket['id']; ?>">
                        <input type="hidden" name="tab" value="<?php echo e($tab); ?>">
                        <input type="hidden" name="open" value="<?php echo $openTicket['id']; ?>">
                        <div class="form-group">
                            <label>添加进度节点</label>
                            <input type="text" name="content" placeholder="例如：已联系技术核实 / 已补发附件" required>
                        </div>
                        <button type="submit" class="btn btn-secondary btn-sm">添加进度</button>
                    </form>
                </div>

                <div class="wp-detail-pane" id="as-pane-chat" style="display:none;">
                    <div class="as-chat-list">
                        <?php if ($chatLogs): ?>
                            <?php foreach ($chatLogs as $log): ?>
                                <div class="as-chat-row <?php echo $log['role'] === 'admin' ? 'is-admin' : 'is-user'; ?>">
                                    <div class="as-chat-bubble">
                                        <div class="as-chat-meta">
                                            <?php echo $log['role'] === 'admin' ? '店家' : e($log['author_name'] ?? '买家'); ?>
                                            <span><?php echo e($log['created_at']); ?></span>
                                        </div>
                                        <div class="as-chat-text"><?php echo nl2br(e($log['content'])); ?></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="hint">还没有聊天消息，发一条试试。</div>
                        <?php endif; ?>
                    </div>

                    <form method="post" action="" class="as-form as-chat-form">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="add_reply">
                        <input type="hidden" name="id" value="<?php echo $openTicket['id']; ?>">
                        <input type="hidden" name="tab" value="<?php echo e($tab); ?>">
                        <input type="hidden" name="open" value="<?php echo $openTicket['id']; ?>">
                        <input type="text" name="content" placeholder="输入消息，买家会在个人中心「售后」看到" required>
                        <button type="submit" class="btn btn-primary btn-sm">发送</button>
                    </form>
                </div>
            </section>
        </div>
    </div>
</div>
<?php endif; ?>
<?php
$content = ob_get_clean();
admin_render_content($content);
