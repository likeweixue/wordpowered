<?php
/**
 * 瀑布流模块
 * 仅展示有封面的文章，封面比例 4:3，鼠标悬停时封面放大。
 * 参考 WordPress 的 Hestia 主题：https://themeisle.com/themes/hestia/
 * 变量 $module：['settings'=>['count']]
 */
use App\Models\Post;
$settings = $module['settings'] ?? [];
$count = max(1, (int)($settings['count'] ?? 9));
// 多取一些再过滤有封面的，保证数量
$result = Post::paginate(1, max($count * 3, 30), 'published');
$posts = [];
foreach ($result['items'] as $p) {
    if (!empty($p['cover'])) {
        $posts[] = $p;
        if (count($posts) >= $count) {
            break;
        }
    }
}
if (!$posts) {
    return;
}
?>
<section class="home-module">
    <div class="container">
        <div class="waterfall-grid">
            <?php foreach ($posts as $post): ?>
                <?php $coverUrl = preg_match('#^https?://#i', $post['cover']) ? $post['cover'] : url($post['cover']); ?>
                <a href="<?php echo url('article/' . $post['slug']); ?>" class="waterfall-card">
                    <div class="waterfall-thumb">
                        <img src="<?php echo e($coverUrl); ?>" alt="<?php echo e($post['title']); ?>" loading="lazy">
                    </div>
                    <div class="waterfall-caption"><?php echo e($post['title']); ?></div>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>
