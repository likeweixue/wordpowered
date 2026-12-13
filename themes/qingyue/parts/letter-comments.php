<?php
/**
 * 许愿贴：将指定评论展示为彩色便签。
 */
use App\Models\Comment;

$letterSettings = $module['settings'] ?? [];
$letterTitle = trim((string)($letterSettings['title'] ?? '')) ?: '许愿贴';
$letterCommentIds = $letterSettings['comment_ids'] ?? [];
if (!is_array($letterCommentIds) || !$letterCommentIds) {
    return;
}
$letterComments = Comment::byIds($letterCommentIds);
if (!$letterComments) {
    return;
}
?>
<section class="home-module letter-comments-module">
    <div class="container">
        <div class="letter-comments-head">
            <span>WISHING NOTES</span>
            <h2><?php echo e($letterTitle); ?></h2>
            <p>贴一张心愿便签，留住此刻想说的话。</p>
        </div>
        <div class="letter-clothesline">
            <?php foreach ($letterComments as $letterIndex => $letterComment): ?>
                <div class="letter-hanger" style="--letter-order:<?php echo (int)$letterIndex; ?>;">
                    <article class="letter-paper wish-note">
                        <span class="letter-cord" aria-hidden="true"></span>
                        <p class="letter-content"><?php echo e(excerpt((string)$letterComment['content'], 32)); ?></p>
                        <div class="letter-meta">
                            <strong><?php echo e($letterComment['author_name'] ?: '匿名'); ?></strong>
                            <time datetime="<?php echo e(date('Y-m-d', strtotime((string)$letterComment['created_at']))); ?>"><?php echo e(date('Y.m.d', strtotime((string)$letterComment['created_at']))); ?></time>
                        </div>
                        <a class="letter-post" href="<?php echo url('article/' . $letterComment['post_slug']); ?>#comments">心愿来自《<?php echo e($letterComment['post_title']); ?>》</a>
                        <span class="letter-tassel" aria-hidden="true"></span>
                    </article>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
