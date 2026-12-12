<?php
/**
 * GitHub 个人主页风格模块。
 */
$githubSettings = $module['settings'] ?? [];
$githubName = trim((string)($githubSettings['name'] ?? '')) ?: setting('site_name', 'Wordpowered');
$githubUsername = trim((string)($githubSettings['username'] ?? ''));
$githubBio = trim((string)($githubSettings['bio'] ?? '')) ?: setting('site_description', '');
$githubProfileUrl = trim((string)($githubSettings['profile_url'] ?? ''));
$githubAvatar = trim((string)($githubSettings['avatar'] ?? ''));
if ($githubAvatar !== '' && !preg_match('#^https?://#i', $githubAvatar)) {
    $githubAvatar = url($githubAvatar);
}
if ($githubAvatar === '') {
    $githubAvatar = url('themes/qingyue/logo.svg');
}
$githubTitle = trim((string)($githubSettings['title'] ?? '')) ?: '开源与作品';
$githubWebsites = [];
foreach (($githubSettings['websites'] ?? []) as $githubSite) {
    if (!is_array($githubSite)) {
        continue;
    }
    $githubSiteUrl = trim((string)($githubSite['url'] ?? ''));
    if ($githubSiteUrl === '') {
        continue;
    }
    $githubSiteTitle = trim((string)($githubSite['title'] ?? ''));
    if ($githubSiteTitle === '') {
        $githubSiteTitle = parse_url($githubSiteUrl, PHP_URL_HOST) ?: $githubSiteUrl;
    }
    $githubWebsites[] = ['title' => $githubSiteTitle, 'url' => $githubSiteUrl];
}
$githubRepos = [];
foreach (($githubSettings['repositories'] ?? []) as $githubRepo) {
    if (!is_array($githubRepo)) {
        continue;
    }
    $githubRepoName = trim((string)($githubRepo['name'] ?? ''));
    $githubRepoUrl = trim((string)($githubRepo['url'] ?? ''));
    if ($githubRepoName === '' || $githubRepoUrl === '') {
        continue;
    }
    $githubRepos[] = [
        'name' => $githubRepoName,
        'url' => $githubRepoUrl,
        'description' => trim((string)($githubRepo['description'] ?? '')),
        'language' => trim((string)($githubRepo['language'] ?? '')),
        'stars' => max(0, (int)($githubRepo['stars'] ?? 0)),
        'forks' => max(0, (int)($githubRepo['forks'] ?? 0)),
    ];
}
?>
<section class="home-module github-profile-module">
    <div class="container">
        <div class="github-profile-head">
            <h2 class="module-heading"><?php echo e($githubTitle); ?></h2>
            <?php if ($githubProfileUrl !== ''): ?>
                <a href="<?php echo e($githubProfileUrl); ?>" target="_blank" rel="noopener noreferrer">查看 GitHub 主页 →</a>
            <?php endif; ?>
        </div>
        <div class="github-profile-layout">
            <aside class="github-profile-card">
                <img class="github-profile-avatar" src="<?php echo e($githubAvatar); ?>" alt="<?php echo e($githubName); ?>" loading="lazy">
                <h3><?php echo e($githubName); ?></h3>
                <?php if ($githubUsername !== ''): ?>
                    <p class="github-profile-username"><?php echo e($githubUsername); ?></p>
                <?php endif; ?>
                <?php if ($githubBio !== ''): ?>
                    <p class="github-profile-bio"><?php echo e($githubBio); ?></p>
                <?php endif; ?>
                <?php if ($githubProfileUrl !== ''): ?>
                    <a class="github-profile-button" href="<?php echo e($githubProfileUrl); ?>" target="_blank" rel="noopener noreferrer">访问个人主页</a>
                <?php endif; ?>
                <?php if ($githubWebsites): ?>
                    <div class="github-profile-sites">
                        <?php foreach ($githubWebsites as $githubSite): ?>
                            <a href="<?php echo e($githubSite['url']); ?>" target="_blank" rel="noopener noreferrer">
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.1.1l2-2a5 5 0 0 0-7.1-7.1l-1.1 1.1M14 11a5 5 0 0 0-7.1-.1l-2 2A5 5 0 0 0 12 20l1.1-1.1"/></svg>
                                <span><?php echo e($githubSite['title']); ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </aside>
            <div class="github-repo-area">
                <div class="github-repo-area-title"><span>已置顶</span><small><?php echo count($githubRepos); ?> 个仓库</small></div>
                <?php if ($githubRepos): ?>
                    <div class="github-repo-grid">
                        <?php foreach ($githubRepos as $githubRepo): ?>
                            <article class="github-repo-card">
                                <div class="github-repo-title-row">
                                    <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20V3H6.5A2.5 2.5 0 0 0 4 5.5v14Z"/><path d="M4 19.5A2.5 2.5 0 0 0 6.5 22H20v-5"/></svg>
                                    <a href="<?php echo e($githubRepo['url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo e($githubRepo['name']); ?></a>
                                    <span>公开</span>
                                </div>
                                <?php if ($githubRepo['description'] !== ''): ?>
                                    <p class="github-repo-description"><?php echo e($githubRepo['description']); ?></p>
                                <?php endif; ?>
                                <div class="github-repo-meta">
                                    <?php if ($githubRepo['language'] !== ''): ?>
                                        <span><i></i><?php echo e($githubRepo['language']); ?></span>
                                    <?php endif; ?>
                                    <span title="Star 数">☆ <?php echo $githubRepo['stars']; ?></span>
                                    <span title="Fork 数">⑂ <?php echo $githubRepo['forks']; ?></span>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="github-repo-empty">在后台添加仓库名称与链接后，会在这里展示。</div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>
