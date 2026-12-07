<?php
/**
 * 留言板管理
 */

declare(strict_types=1);

use App\Models\Message;
use App\Core\Csrf;
use App\Core\Auth;

$pageTitle = '留言板';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        flash('error', 'CSRF 校验失败。');
    } else {
        $action = $_POST['action'] ?? '';
        $id = (int)($_POST['id'] ?? 0);
        if ($action === 'reply') {
            $parent = Message::find($id);
            $replyContent = trim((string)($_POST['content'] ?? ''));
            if (!$parent || !empty($parent['parent_id'])) {
                flash('error', '原留言不存在，无法回复。');
            } elseif ($replyContent === '') {
                flash('error', '回复内容不能为空。');
            } elseif (mb_strlen($replyContent) > 2000) {
                flash('error', '回复内容过长（最多 2000 字）。');
            } else {
                $admin = Auth::user();
                $nickname = trim((string)($admin['nickname'] ?? '')) ?: (string)($admin['username'] ?? '管理员');
                Message::create([
                    'parent_id'  => $id,
                    'user_id'    => Auth::id(),
                    'nickname'   => $nickname,
                    'email'      => '',
                    'content'    => mb_substr($replyContent, 0, 2000),
                    'status'     => 'approved',
                    'visibility' => $parent['visibility'],
                    'ip'         => mb_substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
                ]);
                flash('success', '回复已发布。');
            }
        } elseif ($action === 'approve') {
            Message::updateStatus($id, 'approved');
            flash('success', '留言已通过。');
        } elseif ($action === 'pending') {
            Message::updateStatus($id, 'pending');
            flash('success', '留言已设为待审核。');
        } elseif ($action === 'spam') {
            Message::updateStatus($id, 'spam');
            flash('success', '留言已标记为垃圾。');
        } elseif ($action === 'public') {
            Message::setVisibility($id, 'public');
            flash('success', '留言已设为公开。');
        } elseif ($action === 'private') {
            Message::setVisibility($id, 'private');
            flash('success', '留言已设为仅管理员可见。');
        } elseif ($action === 'delete') {
            Message::delete($id);
            flash('success', '留言已删除。');
        }
    }
    redirect('admin/index.php?page=messages&status=' . urlencode($_POST['status'] ?? 'all'));
}

$status = $_GET['status'] ?? 'all';
$pageNum = max(1, (int)($_GET['p'] ?? 1));
$result = Message::paginate($pageNum, 20, $status);
$messages = $result['items'];
$total = $result['total'];
$totalPages = max(1, (int)ceil($total / 20));
$countPending = Message::count('pending');

ob_start();
?>
<div class="card">
    <div class="card-header">
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <a href="<?php echo url('admin/index.php?page=messages'); ?>" class="btn btn-sm <?php echo $status === 'all' ? 'btn-primary' : 'btn-secondary'; ?>">全部</a>
            <a href="<?php echo url('admin/index.php?page=messages&status=pending'); ?>" class="btn btn-sm <?php echo $status === 'pending' ? 'btn-primary' : 'btn-secondary'; ?>">待审核<?php echo $countPending > 0 ? '（' . $countPending . '）' : ''; ?></a>
            <a href="<?php echo url('admin/index.php?page=messages&status=approved'); ?>" class="btn btn-sm <?php echo $status === 'approved' ? 'btn-primary' : 'btn-secondary'; ?>">已通过</a>
            <a href="<?php echo url('admin/index.php?page=messages&status=spam'); ?>" class="btn btn-sm <?php echo $status === 'spam' ? 'btn-primary' : 'btn-secondary'; ?>">垃圾</a>
        </div>
        <a href="<?php echo url('messages'); ?>" target="_blank" class="btn btn-sm btn-secondary">前台查看</a>
    </div>

    <?php if ($messages): ?>
    <div class="table-wrap">
        <table class="data-table">
            <thead><tr><th>昵称</th><th>内容</th><th>可见性</th><th>状态</th><th>时间</th><th>操作</th></tr></thead>
            <tbody>
            <?php foreach ($messages as $msg): ?>
                <tr>
                    <td>
                        <?php echo e($msg['nickname']); ?>
                        <?php if (!empty($msg['user_username'])): ?><br><small style="color:#999;">@<?php echo e($msg['user_username']); ?></small><?php endif; ?>
                        <?php if (!empty($msg['email'])): ?><br><small style="color:#999;"><?php echo e($msg['email']); ?></small><?php endif; ?>
                        <?php if (!empty($msg['website'])): ?><br><small><a href="<?php echo e($msg['website']); ?>" target="_blank" rel="noopener noreferrer nofollow"><?php echo e($msg['website']); ?></a></small><?php endif; ?>
                    </td>
                    <td style="max-width:360px;">
                        <?php echo nl2br(e($msg['content'])); ?>
                        <?php if (!empty($msg['replies'])): ?>
                        <div class="admin-message-replies">
                            <?php foreach ($msg['replies'] as $reply): ?>
                            <div class="admin-message-reply">
                                <strong><?php echo e($reply['nickname']); ?></strong> 回复
                                <time><?php echo e($reply['created_at']); ?></time><br>
                                <?php echo nl2br(e($reply['content'])); ?>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php echo $msg['visibility'] === 'public'
                            ? '<span class="badge badge-green">公开</span>'
                            : '<span class="badge badge-orange">仅管理员</span>'; ?>
                    </td>
                    <td>
                        <?php
                        echo match ($msg['status']) {
                            'approved' => '<span class="badge badge-green">已通过</span>',
                            'pending'  => '<span class="badge badge-orange">待审核</span>',
                            default    => '<span class="badge badge-red">垃圾</span>',
                        };
                        ?>
                    </td>
                    <td><?php echo e($msg['created_at']); ?><br><small style="color:#bbb;"><?php echo e($msg['ip']); ?></small></td>
                    <td class="actions">
                        <button type="button" class="btn btn-sm btn-secondary" data-nickname="<?php echo e($msg['nickname']); ?>" onclick="wp_open_message_reply(<?php echo $msg['id']; ?>, this.dataset.nickname)">回复</button>
                        <?php if ($msg['status'] !== 'approved'): ?>
                        <form method="post" action="" style="display:inline;">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="approve">
                            <input type="hidden" name="id" value="<?php echo $msg['id']; ?>">
                            <input type="hidden" name="status" value="<?php echo e($status); ?>">
                            <button type="submit" class="btn btn-sm btn-primary">通过</button>
                        </form>
                        <?php else: ?>
                        <form method="post" action="" style="display:inline;">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="pending">
                            <input type="hidden" name="id" value="<?php echo $msg['id']; ?>">
                            <input type="hidden" name="status" value="<?php echo e($status); ?>">
                            <button type="submit" class="btn btn-sm btn-secondary">撤回</button>
                        </form>
                        <?php endif; ?>
                        <?php if ($msg['visibility'] === 'public'): ?>
                        <form method="post" action="" style="display:inline;">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="private">
                            <input type="hidden" name="id" value="<?php echo $msg['id']; ?>">
                            <input type="hidden" name="status" value="<?php echo e($status); ?>">
                            <button type="submit" class="btn btn-sm btn-secondary">隐藏</button>
                        </form>
                        <?php else: ?>
                        <form method="post" action="" style="display:inline;">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="public">
                            <input type="hidden" name="id" value="<?php echo $msg['id']; ?>">
                            <input type="hidden" name="status" value="<?php echo e($status); ?>">
                            <button type="submit" class="btn btn-sm btn-secondary">公开</button>
                        </form>
                        <?php endif; ?>
                        <form method="post" action="" style="display:inline;">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="spam">
                            <input type="hidden" name="id" value="<?php echo $msg['id']; ?>">
                            <input type="hidden" name="status" value="<?php echo e($status); ?>">
                            <button type="submit" class="btn btn-sm btn-secondary">垃圾</button>
                        </form>
                        <form method="post" action="" style="display:inline;">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?php echo $msg['id']; ?>">
                            <input type="hidden" name="status" value="<?php echo e($status); ?>">
                            <button type="submit" class="btn btn-sm btn-danger" onclick="return wp_confirm('确定删除这条留言及其回复吗？')">删除</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
    <div class="pagination">
        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
            <?php if ($i === $pageNum): ?>
                <span class="current"><?php echo $i; ?></span>
            <?php else: ?>
                <a href="<?php echo url('admin/index.php?page=messages&status=' . urlencode($status) . '&p=' . $i); ?>"><?php echo $i; ?></a>
            <?php endif; ?>
        <?php endfor; ?>
    </div>
    <?php endif; ?>

    <?php else: ?>
        <div class="empty"><p>暂无留言。</p></div>
    <?php endif; ?>
</div>

<div class="modal-overlay" id="message-reply-modal" style="display:none;" onclick="if(event.target===this)wp_close_message_reply()">
    <div class="modal">
        <form method="post" action="">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="reply">
            <input type="hidden" name="id" id="message-reply-id" value="0">
            <input type="hidden" name="status" value="<?php echo e($status); ?>">
            <div class="modal-header">
                <strong id="message-reply-title">回复留言</strong>
                <button type="button" class="modal-close" onclick="wp_close_message_reply()" aria-label="关闭">×</button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label>回复内容</label>
                    <textarea name="content" id="message-reply-content" rows="5" maxlength="2000" required placeholder="输入回复内容..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="wp_close_message_reply()">取消</button>
                <button type="submit" class="btn btn-primary">发布回复</button>
            </div>
        </form>
    </div>
</div>
<script>
function wp_open_message_reply(id, nickname) {
    document.getElementById('message-reply-id').value = id;
    document.getElementById('message-reply-title').textContent = '回复 ' + nickname;
    document.getElementById('message-reply-content').value = '';
    document.getElementById('message-reply-modal').style.display = 'flex';
    document.getElementById('message-reply-content').focus();
}
function wp_close_message_reply() {
    document.getElementById('message-reply-modal').style.display = 'none';
}
</script>
<?php
$content = ob_get_clean();
admin_render_content($content);
