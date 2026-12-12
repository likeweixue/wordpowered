<?php
/**
 * 云中锦书：将指定评论展示为悬线古风信笺。
 */
use App\Models\Comment;

$letterSettings = $module['settings'] ?? [];
$letterTitle = trim((string)($letterSettings['title'] ?? '')) ?: '云中锦书';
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
            <span>WORDS ON THE WIND</span>
            <h2><?php echo e($letterTitle); ?></h2>
            <p>挑一封随风而来的信，读一段留下的文字。</p>
        </div>
        <div class="letter-clothesline">
            <?php foreach ($letterComments as $letterIndex => $letterComment): ?>
                <div class="letter-hanger" style="--letter-order:<?php echo (int)$letterIndex; ?>;">
                    <span class="letter-string" aria-hidden="true"><i></i></span>
                    <article class="letter-paper">
                        <span class="letter-seal" aria-hidden="true">信</span>
                        <p class="letter-content"><?php echo e(excerpt((string)$letterComment['content'], 180)); ?></p>
                        <div class="letter-meta">
                            <strong><?php echo e($letterComment['author_name'] ?: '匿名'); ?></strong>
                            <time datetime="<?php echo e(date('Y-m-d', strtotime((string)$letterComment['created_at']))); ?>"><?php echo e(date('Y.m.d', strtotime((string)$letterComment['created_at']))); ?></time>
                        </div>
                        <a class="letter-post" href="<?php echo url('article/' . $letterComment['post_slug']); ?>#comments">寄自《<?php echo e($letterComment['post_title']); ?>》</a>
                    </article>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
