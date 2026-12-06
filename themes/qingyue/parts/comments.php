<?php
/**
 * 显示评论模块
 * 变量 $module：['settings'=>['count','show_all']]
 * 评论在模块内纵向滚动展示。
 */
use App\Models\Comment;
$settings = $module['settings'] ?? [];
$showAll = !empty($settings['show_all']);
$count = $showAll ? 500 : max(1, (int)($settings['count'] ?? 8));
$result = Comment::paginate(1, $count, 'approved');
$comments = $result['items'];
if (!$comments) {
    return;
}
?>
<section class="home-module comments-module">
    <div class="container">
        <div class="comments-scroll-wrap">
            <div class="comments-scroll-track">
                <?php foreach (array_merge($comments, $comments) as $c): // 复制一份实现无缝滚动 ?>
                    <div class="comment-item">
                        <div class="comment-item-head">
                            <strong class="comment-item-author"><?php echo e($c['author_name'] ?? '匿名'); ?></strong>
                            <?php if (!empty($c['post_title'])): ?>
                                <span class="comment-item-post">评论于 <a href="<?php echo url('article/' . $c['post_slug']); ?>"><?php echo e($c['post_title']); ?></a></span>
                            <?php endif; ?>
                        </div>
                        <p class="comment-item-body"><?php echo e(excerpt($c['content'], 140)); ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</section>
