<?php
/**
 * 置顶精选模块（清越）
 * 变量 $module：['settings'=>['title','post_ids','columns','show_avatar','show_excerpt']]
 * 手动挑选文章，展示样式与精选分类一致。
 */
use App\Models\Post;

$settings = $module['settings'] ?? [];
$postIds = $settings['post_ids'] ?? [];
if (!is_array($postIds) || !$postIds) {
    return; // 未选择文章则不渲染
}
$heading = !empty($settings['title']) ? (string)$settings['title'] : '置顶精选';
$columns = max(1, min(6, (int)($settings['columns'] ?? 3)));
$showAvatar = (int)($settings['show_avatar'] ?? 1) === 1;
$showExcerpt = (int)($settings['show_excerpt'] ?? 1) === 1;
$posts = Post::byIds($postIds);
if (!$posts) {
    return;
}
?>
<section class="home-module featured-module">
    <div class="container">
        <div class="featured-panel">
            <div class="featured-head">
                <h2 class="featured-title"><?php echo e($heading); ?></h2>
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
