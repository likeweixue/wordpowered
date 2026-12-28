<?php
/**
 * 双栏首页：顶栏 / 主栏文章 / 侧边栏模块 / 底栏
 * 侧边栏模块按照后台「界面」中的相对顺序渲染。
 */
$topbars = [];
$postModules = [];
$sidebars = [];
$footers = [];
$sidebarPosition = setting('theme_twocol_sidebar_position', 'right') === 'left' ? 'left' : 'right';

foreach ($modules as $homeModule) {
    $type = (string)($homeModule['type'] ?? '');
    if ($type === 'topbar') {
        $topbars[] = $homeModule;
    } elseif ($type === 'posts') {
        $postModules[] = $homeModule;
    } elseif (in_array($type, ['author-card', 'categories', 'tags-cloud', 'calendar', 'sticky-posts', 'friend-links'], true)) {
        $sidebars[] = $homeModule;
    } elseif ($type === 'footer') {
        $footers[] = $homeModule;
    }
}

foreach ($topbars as $module) {
    include __DIR__ . '/parts/topbar.php';
}
?>
<?php if ($postModules || $sidebars): ?>
<main class="container twocol-main">
    <div class="post-grid twocol-grid<?php echo $sidebarPosition === 'left' ? ' sidebar-left' : ''; ?><?php echo !$postModules ? ' sidebar-only' : ''; ?>">
        <?php if ($postModules): ?>
        <div class="post-list twocol-post-list">
            <?php foreach ($postModules as $module): ?>
                <?php include __DIR__ . '/parts/posts.php'; ?>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if ($sidebars): ?>
        <aside class="sidebar twocol-sidebar" aria-label="侧边栏">
            <?php foreach ($sidebars as $module): ?>
                <?php include __DIR__ . '/parts/' . $module['type'] . '.php'; ?>
            <?php endforeach; ?>
        </aside>
        <?php endif; ?>
    </div>
</main>
<?php endif; ?>
<?php
foreach ($footers as $module) {
    include __DIR__ . '/parts/footer.php';
}
