<?php
/**
 * 说说列表模板（轻量动态流，支持按用户查看）
 */
?>
<main class="container">
    <div class="say-page">
        <?php if (!empty($sayAuthor)): ?>
            <div class="say-author-head">
                <span class="say-avatar say-avatar-lg"><?php echo e(mb_substr($sayAuthor['nickname'] ?: $sayAuthor['username'], 0, 1)); ?></span>
                <div>
                    <h1 class="say-page-title"><?php echo e($sayAuthor['nickname'] ?: $sayAuthor['username']); ?> 的说说</h1>
                    <div class="say-author-handle">@<?php echo e($sayAuthor['username']); ?></div>
                </div>
            </div>
        <?php else: ?>
            <h1 class="say-page-title">说说</h1>
        <?php endif; ?>

        <?php if ($says): ?>
            <div class="say-feed">
                <?php foreach ($says as $s): ?>
                    <article class="say-feed-item">
                        <div class="say-feed-head">
                            <span class="say-avatar"><?php echo e(mb_substr($s['author_name'] ?? '匿', 0, 1)); ?></span>
                            <?php if (!empty($s['author_username'])): ?>
                                <a href="<?php echo url('says/' . rawurlencode($s['author_username'])); ?>" class="say-author"><?php echo e($s['author_name'] ?? '匿名'); ?></a>
                            <?php else: ?>
                                <span class="say-author"><?php echo e($s['author_name'] ?? '匿名'); ?></span>
                            <?php endif; ?>
                            <span class="say-time"><?php echo e(date('Y-m-d H:i', strtotime($s['created_at']))); ?></span>
                        </div>
                        <div class="say-feed-content"><?php echo nl2br(e($s['content'])); ?></div>
                    </article>
                <?php endforeach; ?>
            </div>

            <?php if ($totalPages > 1): ?>
            <div class="pagination">
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <?php if ($i === $pageNum): ?>
                        <span class="current"><?php echo $i; ?></span>
                    <?php else: ?>
                        <a href="<?php echo !empty($sayAuthor) ? url('says/' . rawurlencode($sayAuthor['username'])) : url('says'); ?><?php echo '?p=' . $i; ?>"><?php echo $i; ?></a>
                    <?php endif; ?>
                <?php endfor; ?>
            </div>
            <?php endif; ?>
        <?php else: ?>
            <div class="empty-state"><p>还没有说说。</p></div>
        <?php endif; ?>
    </div>
</main>
