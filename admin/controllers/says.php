<?php
/**
 * 说说管理（管理员可筛选全站用户，普通用户仅管理自己的）
 */

declare(strict_types=1);

use App\Models\Say;
use App\Core\Auth;
use App\Core\Csrf;

$pageTitle = '说说';
$selfOnly = !empty($_GET['self']);
$isAdminUser = Auth::isAdmin() && !$selfOnly;
$currentUserId = (int)Auth::id();
$selfSuffix = $selfOnly ? '&self=1' : '';

$topbarAction = '<button type="button" class="btn btn-sm btn-primary" onclick="wp_toggle_panel(\'say-compose\')">+ 写说说</button>';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        flash('error', 'CSRF 校验失败。');
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'create') {
            $content = trim($_POST['content'] ?? '');
            if ($content !== '') {
                Say::create(['content' => $content, 'author_id' => $currentUserId]);
                flash('success', '说说已发布。');
            }
        } elseif ($action === 'delete' && !empty($_POST['id'])) {
            $sayId = (int)$_POST['id'];
            $own = \App\Core\Database::fetch('SELECT author_id FROM says WHERE id = ? LIMIT 1', [$sayId]);
            if ($own && ($isAdminUser || (int)$own['author_id'] === $currentUserId)) {
                Say::delete($sayId);
                flash('success', '说说已删除。');
            } else {
                flash('error', '无权删除该说说。');
            }
        }
    }
    redirect('admin/index.php?page=says' . $selfSuffix . '&user=' . urlencode((string)($_POST['filter_user'] ?? '')));
}

$pageNum = max(1, (int)($_GET['p'] ?? 1));
$filterUsername = trim((string)($_GET['user'] ?? ''));

$filters = [];
if ($isAdminUser) {
    if ($filterUsername !== '') {
        $filters['username'] = $filterUsername;
    }
} else {
    $filters['author_id'] = $currentUserId;
}

$result = Say::paginate($pageNum, 20, $filters);
$says = $result['items'];
$total = $result['total'];
$totalPages = max(1, (int)ceil($total / 20));
$sayAuthors = $isAdminUser ? Say::authors() : [];

ob_start();
?>
<div class="card" id="say-compose" style="display:none;">
    <div class="card-header"><span class="card-title">发布说说</span></div>
    <form method="post" action="">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="create">
        <input type="hidden" name="filter_user" value="<?php echo e($filterUsername); ?>">
        <div class="form-group">
            <textarea name="content" rows="3" placeholder="分享新鲜事..." required></textarea>
        </div>
        <button type="submit" class="btn btn-primary">发布</button>
    </form>
</div>

<div class="card" id="say-list-panel">
    <div class="card-header">
        <span class="card-title"><?php echo $isAdminUser ? '全站说说' : '我的说说'; ?>（<?php echo $total; ?>）</span>
        <?php if ($isAdminUser): ?>
        <form method="get" action="<?php echo url('admin/index.php'); ?>" style="display:flex; gap:6px; align-items:center;">
            <input type="hidden" name="page" value="says">
            <select name="user" class="search-input-sm" onchange="this.form.submit()">
                <option value="">全部用户</option>
                <?php foreach ($sayAuthors as $a): ?>
                    <option value="<?php echo e($a['username']); ?>" <?php echo $filterUsername === $a['username'] ? 'selected' : ''; ?>><?php echo e($a['nickname'] ?: $a['username']); ?>（<?php echo (int)$a['say_count']; ?>）</option>
                <?php endforeach; ?>
            </select>
        </form>
        <?php endif; ?>
    </div>
    <?php if ($says): ?>
    <div class="say-list">
        <?php foreach ($says as $s): ?>
            <div class="say-item">
                <div class="say-main">
                    <div class="say-content"><?php echo nl2br(e($s['content'])); ?></div>
                    <div class="say-meta">
                        <span><?php echo e($s['author_name'] ?? '匿名'); ?><?php if (!empty($s['author_username'])): ?> <span class="hint">@<?php echo e($s['author_username']); ?></span><?php endif; ?></span>
                        <span><?php echo e($s['created_at']); ?></span>
                    </div>
                </div>
                <div class="say-actions">
                    <?php if (!empty($s['author_username'])): ?>
                        <a href="<?php echo url('says/' . rawurlencode($s['author_username'])); ?>" target="_blank" class="btn btn-sm btn-secondary">前台查看</a>
                    <?php endif; ?>
                    <form method="post" action="" style="margin:0;" onsubmit="return wp_confirm('确定删除这条说说吗？')">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?php echo $s['id']; ?>">
                        <input type="hidden" name="filter_user" value="<?php echo e($filterUsername); ?>">
                        <button type="submit" class="btn btn-sm btn-danger">删除</button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <?php if ($totalPages > 1): ?>
    <div class="pagination">
        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
            <?php if ($i === $pageNum): ?>
                <span class="current"><?php echo $i; ?></span>
            <?php else: ?>
                <a href="<?php echo url('admin/index.php?page=says&p=' . $i . $selfSuffix . ($filterUsername ? '&user=' . urlencode($filterUsername) : '')); ?>"><?php echo $i; ?></a>
            <?php endif; ?>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
    <?php else: ?>
        <div class="empty"><p>还没有说说。</p></div>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
admin_render_content($content);
