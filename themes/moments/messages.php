<?php
/**
 * 留言板模板
 * 变量：$messages, $pageNum, $totalPages, $boardEnabled, $loginRequired, $allowUserChoose, $messageFilter, $composeMode
 */
$isLogged = \App\Core\Auth::check();
$me = $isLogged ? \App\Core\Auth::user() : null;
$messageFilter = $messageFilter ?? 'all';
$composeMode = !empty($composeMode);
$messageNickname = $me ? (trim((string)($me['nickname'] ?? '')) ?: (string)($me['username'] ?? '')) : '';
$messageEmail = (string)($me['email'] ?? '');
$emptyText = $messageFilter === 'replied' ? '暂时没有已回复的留言。' : ($messageFilter === 'unreplied' ? '暂时没有未回复的留言。' : '还没有留言，来抢沙发吧～');
?>
<header class="archive-hero">
    <div class="archive-hero-inner">
        <h1>留言板</h1>
        <p>留下你的想法，也可以回来看看有没有收到回复</p>
    </div>
</header>

<nav class="archive-category-nav">
    <div class="container archive-category-scroll">
        <a href="<?php echo url('messages'); ?>" class="<?php echo !$composeMode && $messageFilter === 'all' ? 'active' : ''; ?>">全部</a>
        <a href="<?php echo url('messages'); ?>?filter=unreplied" class="<?php echo !$composeMode && $messageFilter === 'unreplied' ? 'active' : ''; ?>">未回复</a>
        <a href="<?php echo url('messages'); ?>?filter=replied" class="<?php echo !$composeMode && $messageFilter === 'replied' ? 'active' : ''; ?>">已回复</a>
        <?php if ($boardEnabled): ?>
            <a href="<?php echo url('messages'); ?>?compose=1" class="messages-compose-link <?php echo $composeMode ? 'active' : ''; ?>">留言</a>
        <?php endif; ?>
    </div>
</nav>

<main class="container archive-content">
    <div class="messages-board">
        <?php
        $flashes = flash();
        if ($flashes) {
            foreach ($flashes as $type => $msgs) {
                foreach ($msgs as $msg) {
                    echo '<div class="alert alert-' . e($type) . '">' . e($msg) . '</div>';
                }
            }
        }
        ?>

        <?php if (!$boardEnabled): ?>
            <div class="empty-state"><p>留言板暂未开启。</p></div>
        <?php elseif ($composeMode): ?>
        <form method="post" action="<?php echo url('messages'); ?>" class="messages-form">
            <?php echo csrf_field(); ?>
            <?php if ($loginRequired && !$isLogged): ?>
                <p class="messages-hint">请先<a href="<?php echo url('admin/login.php?redirect=' . rawurlencode('messages?compose=1')); ?>">登录</a>后再留言。</p>
            <?php else: ?>
                <div class="form-row">
                    <input type="text" name="nickname" maxlength="60" required value="<?php echo e($messageNickname); ?>" placeholder="名字 *">
                    <input type="url" name="website" maxlength="255" placeholder="网站（https://...）">
                    <input type="email" name="email" maxlength="120" value="<?php echo e($messageEmail); ?>" placeholder="邮箱（选填，不公开）">
                </div>
                <textarea name="content" rows="4" maxlength="2000" required placeholder="说点什么吧..."></textarea>
                <?php if ($allowUserChoose): ?>
                <label class="messages-check">
                    <input type="checkbox" name="is_public" value="1" checked>
                    <span>公开显示（不勾选则仅管理员可见）</span>
                </label>
                <?php endif; ?>
                <button type="submit" class="messages-submit">提交留言</button>
            <?php endif; ?>
        </form>
        <?php else: ?>
        <?php if ($messages): ?>
        <div class="messages-list">
            <?php foreach ($messages as $msg): ?>
                <article class="say-feed-item">
                    <div class="say-feed-head">
                        <span class="say-avatar"><?php echo e(mb_substr($msg['nickname'] ?? '匿', 0, 1)); ?></span>
                        <?php if (!empty($msg['website'])): ?>
                            <a href="<?php echo e($msg['website']); ?>" class="say-author" target="_blank" rel="noopener noreferrer nofollow"><?php echo e($msg['nickname']); ?></a>
                        <?php else: ?>
                            <span class="say-author"><?php echo e($msg['nickname']); ?></span>
                        <?php endif; ?>
                        <span class="say-time"><?php echo e(date('Y-m-d H:i', strtotime($msg['created_at']))); ?></span>
                    </div>
                    <div class="say-feed-content">
                        <?php echo nl2br(e($msg['content'])); ?>
                        <?php if (!empty($msg['replies'])): ?>
                        <div class="message-replies">
                            <?php foreach ($msg['replies'] as $reply): ?>
                            <div class="message-reply">
                                <div class="message-reply-head">
                                    <strong><?php echo e($reply['nickname']); ?></strong>
                                    <span class="message-reply-badge">管理员回复</span>
                                    <time><?php echo e(date('Y-m-d H:i', strtotime($reply['created_at']))); ?></time>
                                </div>
                                <div class="message-reply-content"><?php echo nl2br(e($reply['content'])); ?></div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <?php if ($totalPages > 1): ?>
        <div class="pagination">
            <?php $filterQuery = $messageFilter !== 'all' ? '&filter=' . rawurlencode($messageFilter) : ''; ?>
            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                <?php if ($i === $pageNum): ?>
                    <span class="current"><?php echo $i; ?></span>
                <?php else: ?>
                    <a href="<?php echo url('messages'); ?>?p=<?php echo $i . $filterQuery; ?>"><?php echo $i; ?></a>
                <?php endif; ?>
            <?php endfor; ?>
        </div>
        <?php endif; ?>
        <?php else: ?>
            <div class="empty-state"><p><?php echo e($emptyText); ?></p></div>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</main>
