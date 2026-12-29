<?php
/**
 * 页面管理（独立页面）
 */

declare(strict_types=1);

use App\Models\Page;
use App\Core\Auth;
use App\Core\Csrf;

$pageTitle = '页面';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        flash('error', 'CSRF 校验失败。');
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'delete') {
            // 敏感操作：删除页面前按需二次验证
            \App\Core\TwoFactor::requireSensitive(Auth::id(), 'admin/index.php?page=pages');
            Page::delete((int)($_POST['id'] ?? 0));
            flash('success', '页面已删除。');
        }
    }
    redirect('admin/index.php?page=pages');
}

$pages = Page::all('all');

// 顶栏主操作按钮
$topbarAction = '<a href="' . url('admin/index.php?page=page_edit') . '" class="btn btn-sm btn-primary">+ 新建页面</a>';

ob_start();
?>
<div class="card">
    <div class="card-header">
        <span class="card-title">全部页面</span>
    </div>
    <?php if ($pages): ?>
    <div class="table-wrap">
        <table class="data-table">
            <thead><tr><th>标题</th><th>别名</th><th>状态</th><th>更新时间</th><th>操作</th></tr></thead>
            <tbody>
            <?php foreach ($pages as $p): ?>
                <tr>
                    <td><a href="<?php echo url('admin/index.php?page=page_edit&id=' . $p['id']); ?>"><?php echo e($p['title']); ?></a>
                        <?php if ($p['status'] === 'published'): ?>
                            <a href="<?php echo url('page/' . e($p['slug'])); ?>" target="_blank" class="title-arrow" title="查看前台页面">
                                <svg viewBox="0 0 24 24" width="14" height="14"><path fill="currentColor" d="M14 4h6v6h-2V7.4l-8.3 8.3-1.4-1.4L16.6 6H14V4zM4 20h16v-2H4v2z"/></svg>
                            </a>
                        <?php endif; ?>
                    </td>
                    <td><code><?php echo e($p['slug']); ?></code></td>
                    <td><?php echo $p['status'] === 'published' ? '<span class="badge badge-green">已发布</span>' : '<span class="badge badge-gray">草稿</span>'; ?></td>
                    <td><?php echo e($p['updated_at']); ?></td>
                    <td class="actions">
                        <div class="dropdown">
                            <button type="button" class="icon-btn dots-btn" onclick="wp_toggle_dropdown(this)" title="更多操作">
                                <svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M12 8a2 2 0 1 0 0-4 2 2 0 0 0 0 4zm0 2a2 2 0 1 0 0 4 2 2 0 0 0 0-4zm0 6a2 2 0 1 0 0 4 2 2 0 0 0 0-4z"/></svg>
                            </button>
                            <div class="dropdown-menu">
                                <a href="<?php echo url('page/' . e($p['slug'])); ?>" target="_blank" class="dropdown-item">查看</a>
                                <a href="<?php echo url('admin/index.php?page=page_edit&id=' . $p['id']); ?>" class="dropdown-item">编辑</a>
                                <form method="post" action="" data-otp>
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo $p['id']; ?>">
                                    <button type="submit" class="dropdown-item danger" onclick="return wp_confirm('确定删除这个页面吗？')">删除</button>
                                </form>
                            </div>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
        <div class="empty"><p>还没有页面。</p></div>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
admin_render_content($content);
