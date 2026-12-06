<?php
/**
 * 侧边栏部件
 */
use App\Models\Category;
use App\Models\Tag;
use App\Models\Post;
use App\Models\Menu;

$sideCategories = Category::all();
$sideTags = Tag::all();
$sideRecent = \App\Core\Database::fetchAll(
    "SELECT id, title, slug, cover, created_at FROM posts WHERE status = 'published' ORDER BY created_at DESC LIMIT 5"
);
?>
<div class="widget">
    <h3 class="widget-title">分类</h3>
    <ul class="widget-list">
        <?php foreach ($sideCategories as $c): ?>
            <li><a href="<?php echo url('category/' . $c['slug']); ?>"><?php echo e($c['name']); ?> <span>(<?php echo $c['post_count']; ?>)</span></a></li>
        <?php endforeach; ?>
    </ul>
</div>

<?php if ($sideRecent): ?>
<div class="widget">
    <h3 class="widget-title">最新文章</h3>
    <ul class="widget-list">
        <?php foreach ($sideRecent as $r): ?>
            <li><a href="<?php echo url('article/' . $r['slug']); ?>"><?php echo e($r['title']); ?></a></li>
        <?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>

<?php if ($sideTags): ?>
<div class="widget">
    <h3 class="widget-title">标签云</h3>
    <div class="tag-cloud">
        <?php foreach ($sideTags as $t): ?>
            <a href="<?php echo url('tag/' . $t['slug']); ?>" class="tag-chip"><?php echo e($t['name']); ?></a>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>
