<?php
/**
 * 评论管理
 */

declare(strict_types=1);

use App\Models\Comment;
use App\Core\Csrf;
use App\Core\Auth;

$pageTitle = '评论';

// 个人中心态：非管理员或 self=1 时只看自己的评论
$selfMode = (($_GET['self'] ?? '') === '1') || !Auth::isAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        flash('error', 'CSRF 校验失败。');
    } else {
        $action = $_POST['action'] ?? '';
        $id = (int)($_POST['id'] ?? 0);
        if (!Auth::isAdmin()) {
            // 普通用户只能删除自己的评论
            if ($action === 'delete' && Comment::isOwnedBy($id, (int)Auth::user()['id'])) {
                Comment::delete($id);
                flash('success', '评论已删除。');
            } else {
                flash('error', '无权限操作。');
            }
        } elseif ($action === 'approve') {
            Comment::updateStatus($id, 'approved');
            flash('success', '评论已通过。');
        } elseif ($action === 'pending') {
            Comment::updateStatus($id, 'pending');
            flash('success', '评论已设为待审核。');
        } elseif ($action === 'spam') {
            Comment::updateStatus($id, 'spam');
            flash('success', '评论已标记为垃圾。');
        } elseif ($action === 'delete') {
            Comment::delete($id);
            flash('success', '评论已删除。');
        }
    }
    $redirStatus = urlencode($_POST['status'] ?? 'all');
    $redir = 'admin/index.php?page=comments&status=' . $redirStatus;
    if (!empty($selfMode)) {
        $redir .= '&self=1';
    }
    redirect($redir);
}

$status = $_GET['status'] ?? 'all';
$pageNum = max(1, (int)($_GET['p'] ?? 1));
$filterUserId = $selfMode ? (int)(Auth::user()['id'] ?? 0) : null;
$result = Comment::paginate($pageNum, 20, $status, $filterUserId);
$comments = $result['items'];
$total = $result['total'];
$totalPages = max(1, (int)ceil($total / 20));
$selfQ = !empty($selfMode) ? '&self=1' : '';
$pendingCommentCount = (int)Comment::count('pending');

ob_start();
?>
<div class="card">
    <div class="card-header">
        <div style="display:flex; gap:8px;">
            <a href="<?php echo url('admin/index.php?page=comments' . $selfQ); ?>" class="btn btn-sm <?php echo $status === 'all' ? 'btn-primary' : 'btn-secondary'; ?>">全部</a>
            <a href="<?php echo url('admin/index.php?page=comments&status=pending' . $selfQ); ?>" class="btn btn-sm <?php echo $status === 'pending' ? 'btn-primary' : 'btn-secondary'; ?><?php echo $pendingCommentCount > 0 ? ' has-dot' : ''; ?>">待审核<?php if ($pendingCommentCount > 0): ?><span class="btn-dot" aria-hidden="true"></span><?php endif; ?></a>
            <a href="<?php echo url('admin/index.php?page=comments&status=approved' . $selfQ); ?>" class="btn btn-sm <?php echo $status === 'approved' ? 'btn-primary' : 'btn-secondary'; ?>">已通过</a>
            <a href="<?php echo url('admin/index.php?page=comments&status=spam' . $selfQ); ?>" class="btn btn-sm <?php echo $status === 'spam' ? 'btn-primary' : 'btn-secondary'; ?>">垃圾</a>
        </div>
    </div>

    <?php if ($comments): ?>
    <div class="table-wrap">
        <table class="data-table">
            <thead><tr><th>作者</th><th>内容</th><th>文章</th><th>状态</th><th>时间</th><th>操作</th></tr></thead>
            <tbody>
            <?php foreach ($comments as $cm): ?>
                <tr>
                    <td data-label="作者"><?php echo e($cm['author_name']); ?><br><small style="color:#999;"><?php echo e($cm['email']); ?></small></td>
                    <td data-label="评论内容" style="max-width:320px;"><?php echo e($cm['content']); ?></td>
                    <td data-label="所属文章"><a href="<?php echo url('admin/index.php?page=posts'); ?>" style="color:#666;"><?php echo e($cm['post_title'] ?? '—'); ?></a></td>
                    <td data-label="状态">
                        <?php
                        echo match ($cm['status']) {
                            'approved' => '<span class="badge badge-green">已通过</span>',
                            'pending' => '<span class="badge badge-orange">待审核</span>',
                            default => '<span class="badge badge-red">垃圾</span>',
                        };
                        ?>
                    </td>
                    <td data-label="时间"><?php echo e($cm['created_at']); ?></td>
                    <td class="actions" data-label="操作">
                        <?php if (!$selfMode): ?>
                            <?php if ($cm['status'] !== 'approved'): ?>
                            <form method="post" action="" style="display:inline;">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="approve">
                                <input type="hidden" name="id" value="<?php echo $cm['id']; ?>">
                                <input type="hidden" name="status" value="<?php echo e($status); ?>">
                                <button type="submit" class="btn btn-sm btn-primary">通过</button>
                            </form>
                            <?php endif; ?>
                            <form method="post" action="" style="display:inline;">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="spam">
                                <input type="hidden" name="id" value="<?php echo $cm['id']; ?>">
                                <input type="hidden" name="status" value="<?php echo e($status); ?>">
                                <button type="submit" class="btn btn-sm btn-secondary">垃圾</button>
                            </form>
                        <?php endif; ?>
                        <form method="post" action="" style="display:inline;">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?php echo $cm['id']; ?>">
                            <input type="hidden" name="status" value="<?php echo e($status); ?>">
                            <button type="submit" class="btn btn-sm btn-danger" onclick="return wp_confirm('确定删除这条评论吗？')">删除</button>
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
                <a href="<?php echo url('admin/index.php?page=comments&status=' . urlencode($status) . '&p=' . $i . $selfQ); ?>"><?php echo $i; ?></a>
            <?php endif; ?>
        <?php endfor; ?>
    </div>
    <?php endif; ?>

    <?php else: ?>
        <div class="empty"><p>暂无评论。</p></div>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
admin_render_content($content);
