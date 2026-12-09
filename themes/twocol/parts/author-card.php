<?php
/**
 * 管理员卡片：头像、昵称、签名
 */
$settings = $module['settings'] ?? [];
$admin = \App\Core\Database::fetch(
    "SELECT id, username, nickname, avatar, bio FROM users WHERE role = 'admin' ORDER BY id ASC LIMIT 1"
) ?: [];

$nickname = trim((string)($settings['nickname'] ?? ''));
if ($nickname === '') {
    $nickname = trim((string)($admin['nickname'] ?? ''));
}
if ($nickname === '') {
    $nickname = (string)($admin['username'] ?? setting('site_name', 'Wordpowered'));
}

$signature = trim((string)($settings['signature'] ?? ''));
if ($signature === '') {
    $signature = trim((string)($admin['bio'] ?? ''));
}
if ($signature === '') {
    $signature = (string)setting('site_description', '');
}

$avatar = trim((string)($settings['avatar'] ?? ''));
if ($avatar === '') {
    $avatar = trim((string)($admin['avatar'] ?? ''));
}
$avatarUrl = $avatar !== '' ? url($avatar) : '';
$adminMedals = !empty($admin['id']) ? wp_user_medals((int)$admin['id']) : [];
?>
<section class="widget twocol-widget twocol-author-card">
    <div class="twocol-author-avatar">
        <?php if ($avatarUrl !== ''): ?>
            <img src="<?php echo e($avatarUrl); ?>" alt="<?php echo e($nickname); ?>" loading="lazy">
        <?php else: ?>
            <span><?php echo e(mb_substr($nickname, 0, 1, 'UTF-8')); ?></span>
        <?php endif; ?>
    </div>
    <div class="twocol-author-name">
        <?php echo e($nickname); ?>
        <?php foreach ($adminMedals as $medal): ?>
            <?php echo wp_medal_html($medal, 16); ?>
        <?php endforeach; ?>
    </div>
    <span class="twocol-author-role">管理员</span>
    <?php if ($signature !== ''): ?>
        <p class="twocol-author-sign"><?php echo e($signature); ?></p>
    <?php endif; ?>
</section>
