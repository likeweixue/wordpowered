<?php
/**
 * 文章详情模板
 */
use App\Core\Markdown;

// 渲染正文，用于生成目录
$renderedContent = render_content($post['content'], $post['content_type'] ?? 'html');
// 阅读权限：整篇受限时显示解锁面板，未受限时处理正文中的区域权限
$postAccess = \App\Models\PostAccess::check($post);
$postLocked = empty($postAccess['ok']);
if ($postLocked) {
    $renderedContent = \App\Models\PostAccess::lockedHtml($post, $postAccess);
} else {
    $renderedContent = \App\Models\PostAccess::renderGates($renderedContent, $post);
}


// 从正文提取标题生成目录（受限内容不生成目录）
$toc = [];
if (!$postLocked && preg_match_all('/<h([1-4])[^>]*>(.*?)<\/h\1>/is', $renderedContent, $matches, PREG_SET_ORDER)) {
    $index = 0;
    foreach ($matches as $m) {
        $text = trim(strip_tags($m[2]));
        if ($text === '') continue;
        $id = 'section-' . $index;
        $renderedContent = preg_replace('/<h' . $m[1] . '[^>]*>/', '<h' . $m[1] . ' id="' . $id . '">', $renderedContent, 1);
        $toc[] = ['level' => (int)$m[1], 'text' => $text, 'id' => $id];
        $index++;
    }
}
?>
<?php
// 全宽封面 banner（页面最顶部，高度与首页轮播图一致）
$coverUrl = null;
// 清越文章页首屏独立使用文章封面；文章列表的显示开关不影响这里
if ($post['cover']) {
    $coverUrl = url($post['cover']);
}
$heroHeight = (int)setting('theme_' . setting('theme', 'default') . '_carousel_height', '400');
?>
<?php if ($coverUrl): ?>
<div class="single-hero-cover" style="height:<?php echo $heroHeight; ?>px;--cover-veil:26%;">
    <img src="<?php echo e($coverUrl); ?>" alt="<?php echo e($post['title']); ?>" fetchpriority="high">
    <span class="slide-veil" aria-hidden="true"></span>
    <span class="slide-fade" aria-hidden="true"></span>
</div>
<?php endif; ?>
<main class="container">
    <div class="post-grid">
        <div class="post-list">
            <article class="single-post">
                <h1 class="single-title"><?php echo e($post['title']); ?></h1>
                <?php echo $langSwitcher ?? ''; ?>
                <div class="single-meta">
                    <?php if ($post['category_name']): ?>
                        <a href="<?php echo url('category/' . $post['category_slug']); ?>" class="meta-cat"><?php echo e($post['category_name']); ?></a>
                    <?php endif; ?>
                    <span class="meta-item"><?php echo e($post['author_name'] ?? '匿名'); ?></span>
                    <span class="meta-item"><?php echo e(date('Y-m-d', strtotime($post['created_at']))); ?></span>
                    <span class="meta-item"><?php echo $post['views']; ?> 阅读</span>
                </div>

                <?php if ($tags): ?>
                    <div class="single-tags">
                        <?php foreach ($tags as $t): ?>
                            <a href="<?php echo url('tag/' . $t['slug']); ?>" class="tag-chip"># <?php echo e($t['name']); ?></a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="single-content">
                    <?php echo $renderedContent; ?>
                </div>
            </article>

            <?php $commentOpen = $post['comment_status'] === 'open' && setting('comment_enabled', '1') === '1'; ?>
            <?php if ($commentOpen): ?>
            <section class="comments" id="comments">
                <h3 class="comments-title">评论（<?php echo count($comments); ?>）</h3>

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

                <?php if ($comments): ?>
                    <ul class="comment-list">
                        <?php foreach ($comments as $cm): ?>
                            <li class="comment-item">
                                <div class="comment-avatar"><?php echo e(mb_substr($cm['author_name'], 0, 1)); ?></div>
                                <div class="comment-body">
                                    <div class="comment-head">
                                        <strong><?php echo e($cm['author_name']); ?></strong>
                                        <span><?php echo e($cm['created_at']); ?></span>
                                    </div>
                                    <p><?php echo nl2br(e($cm['content'])); ?></p>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p class="no-comment">还没有评论，来抢沙发吧。</p>
                <?php endif; ?>

                <?php if (setting('comment_login_required', '0') === '1' && !\App\Core\Auth::check()): ?>
                    <p class="no-comment">请先登录后再发表评论。</p>
                <?php else: ?>
                <form method="post" action="" class="comment-form">
                    <?php echo csrf_field(); ?>
                    <div class="form-row">
                        <input type="text" name="author_name" placeholder="昵称 *" required value="<?php echo e(\App\Core\Auth::user()['nickname'] ?? ''); ?>">
                        <input type="email" name="email" placeholder="邮箱（选填）" value="<?php echo e(\App\Core\Auth::user()['email'] ?? ''); ?>">
                    </div>
                    <textarea name="content" rows="4" placeholder="写下你的评论..." required></textarea>
                    <div class="comment-emoji-row" aria-label="插入表情">
                        <span>表情</span>
                        <div class="comment-emoji-list">
                            <button type="button" data-comment-emoji="😀" aria-label="插入微笑">😀</button>
                            <button type="button" data-comment-emoji="😄" aria-label="插入开心">😄</button>
                            <button type="button" data-comment-emoji="😂" aria-label="插入笑哭">😂</button>
                            <button type="button" data-comment-emoji="😊" aria-label="插入害羞">😊</button>
                            <button type="button" data-comment-emoji="😍" aria-label="插入喜爱">😍</button>
                            <button type="button" data-comment-emoji="🤔" aria-label="插入思考">🤔</button>
                            <button type="button" data-comment-emoji="👍" aria-label="插入点赞">👍</button>
                            <button type="button" data-comment-emoji="❤️" aria-label="插入爱心">❤️</button>
                            <button type="button" data-comment-emoji="🎉" aria-label="插入庆祝">🎉</button>
                            <button type="button" data-comment-emoji="🌿" aria-label="插入草木">🌿</button>
                            <button type="button" data-comment-emoji="🍵" aria-label="插入清茶">🍵</button>
                        </div>
                    </div>
                    <button type="submit" class="btn-submit">发表评论</button>
                </form>
                <?php endif; ?>
            </section>
            <?php endif; ?>
        </div>

        <?php if ($toc): ?>
        <?php
        $authorName = trim((string)($post['author_name'] ?? '')) ?: '匿名';
        $authorAvatar = (string)($post['author_avatar'] ?? '');
        $authorAvatarUrl = $authorAvatar !== '' ? (preg_match('#^https?://#i', $authorAvatar) ? $authorAvatar : url($authorAvatar)) : '';
        $authorMedals = wp_user_medals((int)($post['author_id'] ?? 0));
        ?>
        <aside class="sidebar toc-sidebar">
            <div class="toc-author">
                <span class="toc-author-avatar">
                    <?php if ($authorAvatarUrl !== ''): ?>
                        <img src="<?php echo e($authorAvatarUrl); ?>" alt="<?php echo e($authorName); ?>" loading="lazy">
                    <?php else: ?>
                        <?php echo e(mb_substr($authorName, 0, 1)); ?>
                    <?php endif; ?>
                </span>
                <span class="toc-author-text">
                    <span class="toc-author-name">
                        <?php echo e($authorName); ?>
                        <?php foreach ($authorMedals as $medal): ?>
                            <?php echo wp_medal_html($medal, 16); ?>
                        <?php endforeach; ?>
                    </span>
                    <span class="toc-author-role">本文作者</span>
                </span>
            </div>
            <div class="widget">
                <div class="toc-head">
                    <h3 class="widget-title">文章目录</h3>
                    <button type="button" class="toc-side-toggle" onclick="wp_toggle_toc_side()" title="切换目录左右位置" aria-label="切换目录左右位置">
                        <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M8 7h9l-2.5-2.5L16 3l5 5-5 5-1.5-1.5L17 9H8V7zm8 10H7l2.5 2.5L8 21l-5-5 5-5 1.5 1.5L7 15h9v2z"/></svg>
                    </button>
                </div>
                <ul class="widget-list toc-list">
                    <?php foreach ($toc as $item): ?>
                        <li class="toc-lv<?php echo $item['level']; ?>">
                            <a href="#<?php echo $item['id']; ?>"><?php echo e($item['text']); ?></a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </aside>
        <?php endif; ?>
    </div>
</main>
