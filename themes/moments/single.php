<?php
/**
 * 文章详情模板
 */
use App\Core\Markdown;

// 渲染正文（朋友圈主题为单栏布局，不生成目录）
$renderedContent = render_content($post['content'], $post['content_type'] ?? 'html');
// 阅读权限：整篇受限时显示解锁面板，未受限时处理正文中的区域权限
$postAccess = \App\Models\PostAccess::check($post);
$postLocked = empty($postAccess['ok']);
if ($postLocked) {
    $renderedContent = \App\Models\PostAccess::lockedHtml($post, $postAccess);
} else {
    $renderedContent = \App\Models\PostAccess::renderGates($renderedContent, $post);
}

?>
<?php
// 全宽封面 banner（页面最顶部，高度与首页轮播图一致）
$coverUrl = null;
// 「不显示封面」设置同时作用于文章页顶部封面
if ($post['cover'] && setting('show_cover', '1') === '1' && setting('theme_moments_show_cover', '1') === '1') {
    $coverUrl = url($post['cover']);
}
$heroHeight = (int)setting('theme_' . setting('theme', 'default') . '_carousel_height', '400');
?>
<main class="container moments-single">
    <div class="moments-single-panel">
        <?php if ($coverUrl): ?>
        <div class="single-hero-cover" style="height:<?php echo $heroHeight; ?>px;">
            <img src="<?php echo e($coverUrl); ?>" alt="<?php echo e($post['title']); ?>">
        </div>
        <?php endif; ?>
        <div class="moments-single-body">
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
                    <button type="submit" class="btn-submit">发表评论</button>
                </form>
                <?php endif; ?>
            </section>
            <?php endif; ?>
        </div>
        <?php
        // 底栏与首页同样嵌进面板内部，共用一个盒子
        $showFooter = setting('theme_moments_show_footer', '1') === '1';
        if ($showFooter):
            $module = null;
            include __DIR__ . '/parts/footer.php';
        endif;
        // 内容页底栏只在面板内输出，避免关闭开关后从面板外再输出一条通栏底栏
        $GLOBALS['wp_suppress_theme_footer'] = true;
        ?>
    </div>
</main>
