<?php
/**
 * 后台仪表盘
 */

declare(strict_types=1);

use App\Models\Post;
use App\Models\Comment;
use App\Models\User;
use App\Models\Category;
use App\Models\Tag;
use App\Models\Attachment;
use App\Core\Auth;

$isAdmin = Auth::isAdmin();
$uid = Auth::id();
// 个人中心态：管理员也只显示自己的数据
$selfMode = (($_GET['self'] ?? '') === '1');

if ($isAdmin && !$selfMode) {
    $postCount = Post::count('all');
    $publishedCount = Post::count('published');
    $draftCount = Post::count('draft');
    $userCount = User::count();
    $commentCount = Comment::count('all');
    $pendingComments = Comment::count('pending');
    $categoryCount = Category::count();
    $tagCount = Tag::count();
    $attachmentCount = Attachment::count();
    $totalViews = \App\Core\Database::fetch('SELECT COALESCE(SUM(views),0) AS v FROM posts')['v'];
    $recentPosts = \App\Core\Database::fetchAll(
        'SELECT p.*, c.name AS category_name FROM posts p LEFT JOIN categories c ON p.category_id = c.id ORDER BY p.created_at DESC LIMIT 5'
    );
    $recentComments = \App\Core\Database::fetchAll(
        'SELECT cm.*, p.title AS post_title FROM comments cm LEFT JOIN posts p ON cm.post_id = p.id ORDER BY cm.created_at DESC LIMIT 5'
    );
} else {
    // 普通用户只看自己的数据
    $postCount = (int)\App\Core\Database::fetch('SELECT COUNT(*) AS c FROM posts WHERE author_id = ?', [$uid])['c'];
    $publishedCount = (int)\App\Core\Database::fetch('SELECT COUNT(*) AS c FROM posts WHERE author_id = ? AND status = ?', [$uid, 'published'])['c'];
    $draftCount = (int)\App\Core\Database::fetch('SELECT COUNT(*) AS c FROM posts WHERE author_id = ? AND status = ?', [$uid, 'draft'])['c'];
    $userCount = User::count();
    $commentCount = (int)\App\Core\Database::fetch('SELECT COUNT(*) AS c FROM comments WHERE post_id IN (SELECT id FROM posts WHERE author_id = ?)', [$uid])['c'];
    $pendingComments = 0;
    $categoryCount = Category::count();
    $tagCount = Tag::count();
    $attachmentCount = (int)\App\Core\Database::fetch('SELECT COUNT(*) AS c FROM attachments WHERE user_id = ?', [$uid])['c'];
    $totalViews = \App\Core\Database::fetch('SELECT COALESCE(SUM(views),0) AS v FROM posts WHERE author_id = ?', [$uid])['v'];
    $recentPosts = \App\Core\Database::fetchAll(
        'SELECT p.*, c.name AS category_name FROM posts p LEFT JOIN categories c ON p.category_id = c.id WHERE p.author_id = ? ORDER BY p.created_at DESC LIMIT 5', [$uid]
    );
    $recentComments = \App\Core\Database::fetchAll(
        'SELECT cm.*, p.title AS post_title FROM comments cm LEFT JOIN posts p ON cm.post_id = p.id WHERE p.author_id = ? ORDER BY cm.created_at DESC LIMIT 5', [$uid]
    );
}

$pageTitle = '仪表盘';

// 待审核文章（管理员看全部，其他用户只看轮到自己的）
$pendingReviews = 0;
try {
    $pendingReviews = \App\Models\PostReview::pendingCountFor($uid, $isAdmin && !$selfMode);
} catch (\Throwable $e) {
    $pendingReviews = 0;
}

ob_start();
?>
<div class="card">
    <div class="card-header"><span class="card-title">统计</span></div>
    <div class="stat-grid">
        <div class="stat-card">
            <div class="stat-info"><div class="stat-value"><?php echo $postCount; ?></div><div class="stat-label">文章总数</div></div>
        </div>
        <?php if ($isAdmin && !$selfMode): ?>
        <div class="stat-card">
            <div class="stat-info"><div class="stat-value"><?php echo $userCount; ?></div><div class="stat-label">用户数</div></div>
        </div>
        <?php endif; ?>
        <div class="stat-card">
            <div class="stat-info"><div class="stat-value"><?php echo $commentCount; ?></div><div class="stat-label">评论数</div></div>
        </div>
        <div class="stat-card">
            <div class="stat-info"><div class="stat-value"><?php echo number_format((int)$totalViews); ?></div><div class="stat-label">总浏览量</div></div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <span class="card-title">站点概况</span>
        <a href="<?php echo url('admin/index.php?page=posts'); ?>" class="btn btn-sm btn-secondary">写文章</a>
    </div>
    <div class="stat-grid" style="margin-bottom:0;">
        <div class="stat-card">
            <div class="stat-info"><div class="stat-value"><?php echo $publishedCount; ?></div><div class="stat-label">已发布</div></div>
        </div>
        <div class="stat-card">
            <div class="stat-info"><div class="stat-value"><?php echo $draftCount; ?></div><div class="stat-label">草稿</div></div>
        </div>
        <div class="stat-card">
            <div class="stat-info"><div class="stat-value"><?php echo $pendingComments; ?></div><div class="stat-label">待审核评论</div></div>
        </div>
        <?php if ($pendingReviews > 0 || \App\Models\PostReview::config()['enabled']): ?>
        <div class="stat-card">
            <div class="stat-info">
                <div class="stat-value"><a href="<?php echo url('admin/index.php?page=reviews'); ?>" style="color:inherit; text-decoration:none;"><?php echo $pendingReviews; ?></a></div>
                <div class="stat-label">待审核文章</div>
            </div>
        </div>
        <?php endif; ?>
        <div class="stat-card">
            <div class="stat-info"><div class="stat-value"><?php echo $categoryCount; ?></div><div class="stat-label">分类</div></div>
        </div>
        <div class="stat-card">
            <div class="stat-info"><div class="stat-value"><?php echo $tagCount; ?></div><div class="stat-label">标签</div></div>
        </div>
        <div class="stat-card">
            <div class="stat-info"><div class="stat-value"><?php echo $attachmentCount; ?></div><div class="stat-label">附件</div></div>
        </div>
    </div>
</div>

<?php if ($isAdmin && !$selfMode): ?>
<div class="card">
    <div class="card-header"><span class="card-title">快速操作</span></div>
    <div class="quick-actions">
        <a href="<?php echo url('admin/index.php?page=post_edit'); ?>" class="btn btn-sm btn-secondary">写文章</a>
        <a href="<?php echo url('admin/index.php?page=reviews'); ?>" class="btn btn-sm btn-secondary">审核文章<?php echo $pendingReviews > 0 ? '（' . $pendingReviews . '）' : ''; ?></a>
        <a href="<?php echo url('admin/index.php?page=page_edit'); ?>" class="btn btn-sm btn-secondary">创建页面</a>
        <a href="<?php echo url('admin/index.php?page=users&new=1'); ?>" class="btn btn-sm btn-secondary">创建用户</a>
        <a href="<?php echo url('admin/index.php?page=categories'); ?>" class="btn btn-sm btn-secondary">创建分类</a>
        <a href="<?php echo url('admin/index.php?page=tags'); ?>" class="btn btn-sm btn-secondary">创建标签</a>
        <a href="<?php echo url('admin/index.php?page=profile'); ?>" class="btn btn-sm btn-secondary">个人中心</a>
        <a href="<?php echo url('admin/index.php?page=theme'); ?>" class="btn btn-sm btn-secondary">主题管理</a>
        <a href="<?php echo url('admin/index.php?page=media'); ?>" class="btn btn-sm btn-secondary">附件管理</a>
        <?php if (setting('store_enabled', '0') === '1'): ?>
            <a href="<?php echo url('admin/index.php?page=products&tab=list&new=1'); ?>" class="btn btn-sm btn-secondary">创建商品</a>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header"><span class="card-title">最近文章</span></div>
    <?php if ($recentPosts): ?>
    <div class="table-wrap">
        <table class="data-table">
            <thead><tr><th>标题</th><th>分类</th><th>状态</th><th>浏览量</th><th>发布时间</th></tr></thead>
            <tbody>
            <?php foreach ($recentPosts as $p): ?>
                <tr>
                    <td><a href="<?php echo url('admin/index.php?page=post_edit&id=' . $p['id']); ?>"><?php echo e($p['title']); ?></a></td>
                    <td><?php echo e($p['category_name'] ?? '—'); ?></td>
                    <td><?php echo $p['status'] === 'published' ? '<span class="badge badge-green">已发布</span>' : '<span class="badge badge-gray">草稿</span>'; ?></td>
                    <td><?php echo $p['views']; ?></td>
                    <td><?php echo e($p['created_at']); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
        <div class="empty"><p>还没有文章，点击「写文章」开始创作吧。</p></div>
    <?php endif; ?>
</div>

<div class="card">
    <div class="card-header"><span class="card-title">最近评论</span></div>
    <?php if ($recentComments): ?>
    <div class="table-wrap">
        <table class="data-table">
            <thead><tr><th>作者</th><th>内容</th><th>文章</th><th>状态</th><th>时间</th></tr></thead>
            <tbody>
            <?php foreach ($recentComments as $cm): ?>
                <tr>
                    <td><?php echo e($cm['author_name']); ?></td>
                    <td style="max-width:280px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;"><?php echo e($cm['content']); ?></td>
                    <td><?php echo e($cm['post_title'] ?? '—'); ?></td>
                    <td>
                        <?php
                        echo match ($cm['status']) {
                            'approved' => '<span class="badge badge-green">已通过</span>',
                            'pending' => '<span class="badge badge-orange">待审核</span>',
                            default => '<span class="badge badge-red">垃圾</span>',
                        };
                        ?>
                    </td>
                    <td><?php echo e($cm['created_at']); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
        <div class="empty"><p>还没有评论。</p></div>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
admin_render_content($content);
