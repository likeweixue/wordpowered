<?php
/**
 * 分类文章模块（可创建多个实例）
 * 变量 $module：['settings'=>['title','category_id','count','columns']]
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
$count = max(1, (int)($settings['count'] ?? 5));
$columns = max(1, min(6, (int)($settings['columns'] ?? 1)));
$result = Post::paginate(1, $count, 'published', $catId);
$posts = $result['items'];
$showCover = setting('show_cover', '1') === '1';
?>
<section class="home-module">
    <div class="container">
        <h2 class="module-heading"><a href="<?php echo url('category/' . $category['slug']); ?>"><?php echo e($heading); ?></a></h2>
        <div class="post-grid">
            <div class="post-list post-list-cols-<?php echo $columns; ?>">
                <?php if ($posts): ?>
                    <?php foreach ($posts as $post): ?>
                        <?php
                        $hasCover = ($post['cover'] && $showCover);
                        $coverUrl = $hasCover ? (preg_match('#^https?://#i', $post['cover']) ? $post['cover'] : url($post['cover'])) : '';
                        ?>
                        <article class="post-card<?php echo $hasCover ? ' has-cover' : ''; ?>">
                            <?php if ($hasCover): ?>
                                <a href="<?php echo url('article/' . $post['slug']); ?>" class="post-cover"><img src="<?php echo e($coverUrl); ?>" alt="<?php echo e($post['title']); ?>" loading="lazy"></a>
                            <?php endif; ?>
                            <div class="post-body">
                                <h2 class="post-title"><a href="<?php echo url('article/' . $post['slug']); ?>"><?php echo e($post['title']); ?></a></h2>
                                <div class="post-meta">
                                    <?php if (!empty($post['category_name'])): ?>
                                        <a href="<?php echo url('category/' . $post['category_slug']); ?>" class="meta-cat"><?php echo e($post['category_name']); ?></a>
                                    <?php endif; ?>
                                    <span class="meta-item"><?php echo e($post['author_name'] ?? '匿名'); ?></span>
                                    <span class="meta-item"><?php echo e(time_ago($post['created_at'])); ?></span>
                                    <span class="meta-item"><?php echo (int)$post['views']; ?> 阅读</span>
                                </div>
                                <p class="post-excerpt"><?php echo e(excerpt($post['content'], 160)); ?></p>
                                <a href="<?php echo url('article/' . $post['slug']); ?>" class="read-more">阅读全文 →</a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-state"><h2>暂无文章</h2><p>该分类下还没有文章。</p></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>
