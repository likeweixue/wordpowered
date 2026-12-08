<?php
/**
 * 友情链接页（清越）
 * 变量：$linkCategories, $activeLinkCategory, $isRssView, $links, $rssItems, $linksApplyOpen, $linksIntro
 */
$activeLinkSlug = $activeLinkCategory['slug'] ?? '';
?>
<header class="archive-hero">
    <div class="archive-hero-inner">
        <h1>友情链接</h1>
        <p><?php echo $linksIntro !== '' ? e($linksIntro) : '与这些站点一起记录和分享。'; ?></p>
    </div>
</header>

<nav class="archive-category-nav">
    <div class="container archive-category-scroll">
        <a href="<?php echo url('links'); ?>" class="<?php echo $activeLinkCategory === null ? 'active' : ''; ?>">全部</a>
        <?php foreach ($linkCategories as $linkCategoryItem): ?>
            <a href="<?php echo url('links?cat=' . rawurlencode($linkCategoryItem['slug'])); ?>" class="<?php echo $activeLinkSlug === $linkCategoryItem['slug'] ? 'active' : ''; ?>">
                <?php echo e($linkCategoryItem['name']); ?>
            </a>
        <?php endforeach; ?>
        <?php if ($linksApplyOpen): ?>
            <button type="button" class="links-apply-btn" onclick="wp_links_toggle_apply()">申请</button>
        <?php endif; ?>
    </div>
</nav>

<main class="container links-main">
    <?php if ($linksApplyOpen): ?>
    <div class="links-apply-panel" id="links-apply-panel" style="display:none;">
        <h2 class="links-apply-title">申请友情链接</h2>
        <p class="links-apply-tip">请先添加本站链接，再填写下方信息，审核通过后会展示在列表中。</p>
        <form method="post" action="<?php echo e(url('links' . ($activeLinkSlug !== '' ? '?cat=' . rawurlencode($activeLinkSlug) : ''))); ?>">
            <?php echo csrf_field(); ?>
            <div class="links-form-row">
                <div class="links-form-group">
                    <label>网站名称</label>
                    <input type="text" name="name" maxlength="60" required placeholder="例如：堆叶小站">
                </div>
                <div class="links-form-group">
                    <label>网站地址</label>
                    <input type="url" name="url" required placeholder="https://example.com">
                </div>
            </div>
            <div class="links-form-row">
                <div class="links-form-group">
                    <label>网站介绍</label>
                    <input type="text" name="description" maxlength="200" placeholder="一句话介绍你的网站">
                </div>
                <div class="links-form-group">
                    <label>头像地址（可选）</label>
                    <input type="url" name="avatar" placeholder="https://example.com/logo.png">
                </div>
                <div class="links-form-group">
                    <label>RSS 地址（可选）</label>
                    <input type="url" name="rss" placeholder="https://example.com/feed">
                </div>
            </div>
            <div class="links-form-actions">
                <button type="submit" class="links-submit">提交申请</button>
                <button type="button" class="links-cancel" onclick="wp_links_toggle_apply()">取消</button>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <?php if ($isRssView): ?>
        <div class="links-rss">
            <?php if ($rssItems): ?>
                <?php foreach ($rssItems as $rssItem): ?>
                    <article class="links-rss-item">
                        <a href="<?php echo e($rssItem['link']); ?>" target="_blank" rel="noopener nofollow" class="links-rss-title"><?php echo e($rssItem['title']); ?></a>
                        <div class="links-rss-meta">
                            <a href="<?php echo e($rssItem['site_url']); ?>" target="_blank" rel="noopener nofollow"><?php echo e($rssItem['site']); ?></a>
                            <span>·</span>
                            <span><?php echo date('Y-m-d', (int)$rssItem['date']); ?></span>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-state"><h2>暂无动态</h2><p>已添加 RSS 的友链暂时没有可显示的内容。</p></div>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <?php if ($links): ?>
            <div class="links-grid">
                <?php foreach ($links as $linkItem): ?>
                    <?php $linkAvatar = wp_link_avatar_url($linkItem); ?>
                    <a href="<?php echo e($linkItem['url']); ?>" target="_blank" rel="noopener nofollow" class="links-card">
                        <span class="links-card-head">
                            <span class="links-card-logo<?php echo $linkAvatar === '' ? ' is-empty' : ''; ?>">
                                <?php if ($linkAvatar !== ''): ?>
                                    <img src="<?php echo e($linkAvatar); ?>" alt="" loading="lazy" onerror="this.parentNode.classList.add('is-empty');this.remove();">
                                <?php endif; ?>
                                <span class="links-card-logo-fallback"><?php echo e(mb_substr($linkItem['name'], 0, 1)); ?></span>
                            </span>
                            <span class="links-card-name"><?php echo e($linkItem['name']); ?></span>
                            <?php if (!empty($linkItem['rss'])): ?><span class="links-card-rss" title="支持 RSS">RSS</span><?php endif; ?>
                        </span>
                        <span class="links-card-desc"><?php echo e($linkItem['description'] !== '' ? $linkItem['description'] : parse_url($linkItem['url'], PHP_URL_HOST)); ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state"><h2>暂无友链</h2><p>这个分类下还没有通过审核的链接。</p></div>
        <?php endif; ?>
    <?php endif; ?>
</main>

<script>
function wp_links_toggle_apply() {
    var panel = document.getElementById('links-apply-panel');
    if (!panel) { return; }
    var open = panel.style.display === 'none';
    panel.style.display = open ? '' : 'none';
    if (open) {
        panel.scrollIntoView({ behavior: 'smooth', block: 'center' });
        var input = panel.querySelector('input[name="name"]');
        if (input) { input.focus(); }
    }
}
</script>
