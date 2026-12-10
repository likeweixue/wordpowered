<?php
/**
 * 背景模块（朋友圈主题）
 * 顶部背景图 + 右下角头像，下方按时间倒序显示全部文章
 */
use App\Models\Post;

$settings = $module['settings'] ?? [];

$bg = trim((string)($settings['bg'] ?? ''));
$bgUrl = $bg === '' ? '' : (preg_match('#^https?://#i', $bg) ? $bg : url($bg));

$avatar = trim((string)($settings['avatar'] ?? ''));
$avatarUrl = $avatar === '' ? '' : (preg_match('#^https?://#i', $avatar) ? $avatar : url($avatar));

$nickname = trim((string)($settings['nickname'] ?? ''));
if ($nickname === '') {
    $nickname = (string)setting('site_name', 'Wordpowered');
}
$signature = trim((string)($settings['signature'] ?? ''));
if ($signature === '') {
    $signature = (string)setting('site_description', '');
}

$height = max(160, min(800, (int)($settings['height'] ?? 320)));
$perPage = max(1, min(50, (int)($settings['per_page'] ?? 10)));
$showCover = setting('theme_moments_show_cover', '1') === '1';
$showAuthor = setting('theme_moments_show_author', '1') === '1';
$showHero = (int)($settings['show_hero'] ?? 1) === 1;
$pageNum = max(1, (int)($_GET['p'] ?? 1));
$result = Post::paginate($pageNum, $perPage, 'published');
$posts = $result['items'] ?? [];
$totalPages = (int)($result['totalPages'] ?? 1);
$initial = mb_substr($nickname, 0, 1, 'UTF-8');
?>
<main class="moments-main">
<div class="moments-panel">
<?php if ($showHero): ?>
<header class="moments-hero" style="--moments-hero-h:<?php echo $height; ?>px;">
    <?php if ($bgUrl !== ''): ?>
        <div class="moments-hero-bg" style="background-image:url('<?php echo e($bgUrl); ?>');"></div>
    <?php endif; ?>
    <div class="moments-hero-inner">
        <div class="moments-user">
            <div class="moments-user-name"><?php echo e($nickname); ?></div>
            <?php if ($signature !== ''): ?>
                <div class="moments-user-sign"><?php echo e($signature); ?></div>
            <?php endif; ?>
        </div>
        <div class="moments-avatar">
            <?php if ($avatarUrl !== ''): ?>
                <img src="<?php echo e($avatarUrl); ?>" alt="<?php echo e($nickname); ?>">
            <?php else: ?>
                <span class="moments-avatar-text"><?php echo e($initial); ?></span>
            <?php endif; ?>
        </div>
    </div>
</header>
<?php endif; ?>
    <div class="moments-feed">
        <?php if ($posts): ?>
            <?php foreach ($posts as $post): ?>
                <?php
                $hasCover = !empty($post['cover']);
                $coverUrl = $hasCover ? (preg_match('#^https?://#i', $post['cover']) ? $post['cover'] : url($post['cover'])) : '';
                $authorName = $post['author_name'] ?? '匿名';
                $authorAvatar = trim((string)($post['author_avatar'] ?? ''));
                $authorAvatarUrl = $authorAvatar === '' ? '' : (preg_match('#^https?://#i', $authorAvatar) ? $authorAvatar : url($authorAvatar));
                ?>
                <article class="moments-item">
                    <?php if ($showAuthor): ?>
                        <a class="moments-item-avatar" href="<?php echo url('article/' . $post['slug']); ?>" aria-hidden="true">
                            <?php if ($authorAvatarUrl !== ''): ?>
                                <img src="<?php echo e($authorAvatarUrl); ?>" alt="">
                            <?php else: ?>
                                <span><?php echo e(mb_substr($authorName, 0, 1, 'UTF-8')); ?></span>
                            <?php endif; ?>
                        </a>
                    <?php endif; ?>
                    <div class="moments-item-body">
                        <?php if ($showAuthor): ?>
                            <a class="moments-item-author" href="<?php echo url('article/' . $post['slug']); ?>"><?php echo e($authorName); ?></a>
                        <?php endif; ?>
                        <a class="moments-item-title" href="<?php echo url('article/' . $post['slug']); ?>"><?php echo e($post['title']); ?></a>
                        <p class="moments-item-text"><?php echo e(excerpt($post['content'], 120)); ?></p>
                        <?php if ($hasCover && $showCover): ?>
                            <a class="moments-item-cover" href="<?php echo url('article/' . $post['slug']); ?>">
                                <img src="<?php echo e($coverUrl); ?>" alt="<?php echo e($post['title']); ?>" loading="lazy">
                            </a>
                        <?php endif; ?>
                        <div class="moments-item-meta">
                            <time><?php echo e(time_ago($post['created_at'])); ?></time>
                            <?php if (!empty($post['category_name'])): ?>
                                <a href="<?php echo url('category/' . $post['category_slug']); ?>"><?php echo e($post['category_name']); ?></a>
                            <?php endif; ?>
                            <span><?php echo (int)$post['views']; ?> 阅读</span>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>

            <?php if ($totalPages > 1): ?>
                <div class="pagination">
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <?php if ($i === $pageNum): ?>
                            <span class="current"><?php echo $i; ?></span>
                        <?php else: ?>
                            <a href="<?php echo e(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) . '?p=' . $i); ?>"><?php echo $i; ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <div class="moments-empty">
                <p>还没有发布任何文章。</p>
            </div>
        <?php endif; ?>
    </div>
    <?php
    // 首页底栏显示开关：开启时直接塞进 moments-panel 底部，与文章面板共用一个盒子
    $showHomeFooter = setting('theme_moments_show_footer', '1') === '1';
    if ($showHomeFooter):
        $module = null;
        include __DIR__ . '/footer.php';
        $GLOBALS['wp_suppress_theme_footer'] = true;
    endif;
    ?>
</div>
</main>
