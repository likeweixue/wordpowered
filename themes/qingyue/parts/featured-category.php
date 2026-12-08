<?php
/**
 * 精选分类模块（可创建多个实例）
 * 变量 $module：['settings'=>['title','category_id','count','columns','show_avatar','show_excerpt']]
 * 展示形式：分类面板 + 文章头像 / 标题 / 摘要，每行列数可调。
 */
use App\Models\Post;
use App\Models\Category;

$settings = $module['settings'] ?? [];
$catId = (int)($settings['category_id'] ?? 0);
if ($catId <= 0) {
    return; // 未选择分类则不渲染
}
$category = Category::find($catId);
if (!$category) {
    return;
}
$heading = !empty($settings['title']) ? (string)$settings['title'] : $category['name'];
$count = max(1, min(30, (int)($settings['count'] ?? 6)));
$columns = max(1, min(6, (int)($settings['columns'] ?? 3)));
$showAvatar = (int)($settings['show_avatar'] ?? 1) === 1;
$showExcerpt = (int)($settings['show_excerpt'] ?? 1) === 1;
$result = Post::paginate(1, $count, 'published', $catId);
$posts = $result['items'];
if (!$posts) {
    return;
}
?>
<section class="home-module featured-module">
    <div class="container">
        <div class="featured-panel">
            <div class="featured-head">
                <h2 class="featured-title"><?php echo e($heading); ?></h2>
                <a href="<?php echo url('category/' . $category['slug']); ?>" class="featured-more">查看分类</a>
            </div>
            <div class="featured-grid" style="grid-template-columns:repeat(<?php echo $columns; ?>,minmax(0,1fr));">
                <?php foreach ($posts as $post): ?>
                    <a href="<?php echo url('article/' . $post['slug']); ?>" class="featured-item">
                        <?php if ($showAvatar): ?>
                            <?php
                            $avatar = (string)($post['author_avatar'] ?? '');
                            $avatarUrl = $avatar !== '' ? (preg_match('#^https?://#i', $avatar) ? $avatar : url($avatar)) : '';
                            ?>
                            <span class="featured-avatar">
                                <?php if ($avatarUrl !== ''): ?>
                                    <img src="<?php echo e($avatarUrl); ?>" alt="<?php echo e($post['author_name'] ?? '作者'); ?>" loading="lazy">
                                <?php else: ?>
                                    <?php echo e(mb_substr((string)($post['author_name'] ?? '匿'), 0, 1)); ?>
                                <?php endif; ?>
                            </span>
                        <?php endif; ?>
                        <span class="featured-body">
                            <span class="featured-item-title"><?php echo e($post['title']); ?></span>
                            <span class="featured-item-meta">
                                <svg viewBox="0 0 24 24" width="13" height="13" aria-hidden="true"><path fill="currentColor" d="M12 4a8 8 0 1 0 0 16 8 8 0 0 0 0-16zm-.9 4h1.8v4.6l3.4 2-0.9 1.5-4.3-2.5V8z"/></svg>
                                <span><?php echo e(time_ago($post['created_at'])); ?><?php echo $showExcerpt ? ' · ' . e(excerpt($post['content'], 46)) : ''; ?></span>
                            </span>
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</section>
