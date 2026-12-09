<?php
/**
 * 双栏主栏文章列表
 */
use App\Models\Post;

$settings = $module['settings'] ?? [];
$perPage = max(1, min(50, (int)($settings['per_page'] ?? 10)));
$pageNum = max(1, (int)($_GET['p'] ?? 1));
$result = Post::paginate($pageNum, $perPage, 'published');
$posts = $result['items'];
$totalPages = max(1, (int)ceil($result['total'] / $perPage));
$showCover = setting('show_cover', '1') === '1' && (int)($settings['show_cover'] ?? 1) === 1;
?>
<section class="twocol-posts-module">
    <?php if ($posts): ?>
        <?php foreach ($posts as $post): ?>
            <?php
            $hasCover = !empty($post['cover']) && $showCover;
            $coverUrl = $hasCover ? url($post['cover']) : '';
            ?>
            <article class="post-card twocol-post-card<?php echo $hasCover ? ' has-cover' : ''; ?>">
                <?php if ($hasCover): ?>
                    <a href="<?php echo url('article/' . $post['slug']); ?>" class="post-cover">
                        <img src="<?php echo e($coverUrl); ?>" alt="<?php echo e($post['title']); ?>" loading="lazy">
                    </a>
                <?php endif; ?>
                <div class="post-body">
                    <h2 class="post-title">
                        <a href="<?php echo url('article/' . $post['slug']); ?>"><?php echo e($post['title']); ?></a>
                    </h2>
                    <p class="post-excerpt"><?php echo e(excerpt($post['content'], 180)); ?></p>
                    <div class="post-meta">
                        <?php if (!empty($post['category_name'])): ?>
                            <a href="<?php echo url('category/' . $post['category_slug']); ?>" class="meta-cat"><?php echo e($post['category_name']); ?></a>
                        <?php endif; ?>
                        <span class="meta-item"><?php echo e($post['author_name'] ?? '匿名'); ?></span>
                        <time class="meta-item" datetime="<?php echo e($post['created_at']); ?>"><?php echo e(date('Y-m-d', strtotime($post['created_at']))); ?></time>
                        <span class="meta-item"><?php echo (int)$post['views']; ?> 阅读</span>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>

        <?php if ($totalPages > 1): ?>
            <nav class="pagination" aria-label="文章分页">
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <?php if ($i === $pageNum): ?>
                        <span class="current"><?php echo $i; ?></span>
                    <?php else: ?>
                        <a href="<?php echo e(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) . '?p=' . $i); ?>"><?php echo $i; ?></a>
                    <?php endif; ?>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>
    <?php else: ?>
        <div class="empty-state twocol-empty">
            <h2>暂无文章</h2>
            <p>还没有发布任何文章。</p>
        </div>
    <?php endif; ?>
</section>
