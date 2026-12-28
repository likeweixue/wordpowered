<?php
/**
 * 侧边栏置顶文章模块：显示手动挑选的置顶文章列表
 * 变量 $module：['settings'=>['title','post_ids','count']]
 */
use App\Models\Post;

$settings = $module['settings'] ?? [];
$title = trim((string)($settings['title'] ?? '')) ?: '置顶文章';
$postIds = $settings['post_ids'] ?? [];
if (!is_array($postIds) || !$postIds) {
    return;
}
$count = max(1, min(20, (int)($settings['count'] ?? 5)));
$posts = array_slice(Post::byIds($postIds), 0, $count);
if (!$posts) {
    return;
}
?>
<section class="widget twocol-widget twocol-sticky-widget">
    <h3 class="widget-title twocol-widget-title"><?php echo e($title); ?></h3>
    <ul class="twocol-sticky-list">
        <?php foreach ($posts as $p): ?>
            <li>
                <a href="<?php echo url('article/' . $p['slug']); ?>" class="twocol-sticky-link">
                    <span class="twocol-sticky-badge">置顶</span>
                    <span class="twocol-sticky-title"><?php echo e($p['title']); ?></span>
                </a>
                <span class="twocol-sticky-meta"><?php echo e($p['author_name'] ?? '匿名'); ?> · <?php echo e(time_ago($p['created_at'])); ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
