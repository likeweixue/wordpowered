<?php
/**
 * 关于模块：标题/图片、自选文章、随机阅读与友情链接。
 */
use App\Core\Database;
use App\Models\Link;
use App\Models\Post;

$aboutSettings = $module['settings'] ?? [];
$aboutTitle = trim((string)($aboutSettings['title'] ?? '')) ?: '清越';
$aboutImage = trim((string)($aboutSettings['image'] ?? ''));
$aboutImageUrl = $aboutImage !== '' ? (preg_match('#^https?://#i', $aboutImage) ? $aboutImage : url($aboutImage)) : '';
$aboutBg = normalize_hex_color((string)($aboutSettings['bg'] ?? ''), '#f2f6fc');
$aboutHex = ltrim($aboutBg, '#');
$aboutLuminance = (0.2126 * hexdec(substr($aboutHex, 0, 2)) + 0.7152 * hexdec(substr($aboutHex, 2, 2)) + 0.0722 * hexdec(substr($aboutHex, 4, 2))) / 255;
$aboutText = $aboutLuminance > 0.55 ? '#16241f' : '#f1f7f4';
$aboutMuted = $aboutLuminance > 0.55 ? '#5c7168' : '#c2d3cc';
$aboutArticleId = (int)($aboutSettings['article_id'] ?? 0);
$aboutArticles = $aboutArticleId > 0 ? Post::byIds([$aboutArticleId]) : [];
$aboutArticle = $aboutArticles[0] ?? null;
$aboutLinksTitle = trim((string)($aboutSettings['links_title'] ?? '')) ?: '莫愁前路无知己';
$aboutLinkSource = ($aboutSettings['link_source'] ?? 'system') === 'custom' ? 'custom' : 'system';
if ($aboutLinkSource === 'custom') {
    $aboutLinks = array_values(array_filter($aboutSettings['links'] ?? [], static function ($link) {
        return is_array($link) && trim((string)($link['name'] ?? '')) !== '' && trim((string)($link['url'] ?? '')) !== '';
    }));
} else {
    $aboutLinks = Link::approved();
}
$aboutRandom = Database::fetch("SELECT id, title, slug FROM posts WHERE status = 'published' ORDER BY RAND() LIMIT 1");
?>
<section class="home-module about-module" style="--about-bg:<?php echo e($aboutBg); ?>;--about-text:<?php echo $aboutText; ?>;--about-muted:<?php echo $aboutMuted; ?>;">
    <div class="container">
        <div class="about-layout">
            <div class="about-intro">
                <?php if ($aboutImageUrl !== ''): ?>
                    <img class="about-title-image" src="<?php echo e($aboutImageUrl); ?>" alt="<?php echo e($aboutTitle); ?>">
                <?php else: ?>
                    <h2 class="about-title"><?php echo e($aboutTitle); ?></h2>
                <?php endif; ?>
                <?php if ($aboutArticle): ?>
                    <article class="about-article">
                        <span>自选文章</span>
                        <h3><a href="<?php echo url('article/' . $aboutArticle['slug']); ?>"><?php echo e($aboutArticle['title']); ?></a></h3>
                        <p><?php echo e(excerpt((string)($aboutArticle['excerpt'] ?: $aboutArticle['content']), 180)); ?></p>
                    </article>
                <?php else: ?>
                    <p class="about-site-desc"><?php echo e(setting('description', '记录生活，分享所见。')); ?></p>
                <?php endif; ?>
                <?php if ($aboutRandom): ?>
                    <a class="about-random" href="<?php echo url('article/' . $aboutRandom['slug']); ?>">
                        随机阅读一篇文章
                        <svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path fill="currentColor" d="M5 11h11.17l-4.58-4.59L13 5l7 7-7 7-1.41-1.41L16.17 13H5v-2z"/></svg>
                    </a>
                <?php endif; ?>
            </div>
            <div class="about-links">
                <h3><?php echo e($aboutLinksTitle); ?></h3>
                <?php if ($aboutLinks): ?>
                    <div class="about-links-grid">
                        <?php foreach ($aboutLinks as $aboutLink): ?>
                            <a href="<?php echo url((string)$aboutLink['url']); ?>" target="_blank" rel="noopener noreferrer" class="about-link-item">
                                <strong><?php echo e((string)$aboutLink['name']); ?></strong>
                                <?php if (!empty($aboutLink['description'])): ?>
                                    <span><?php echo e((string)$aboutLink['description']); ?></span>
                                <?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="about-links-empty">暂无友情链接。</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>
