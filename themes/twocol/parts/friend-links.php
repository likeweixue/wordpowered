<?php
/**
 * 侧边栏友情链接模块：显示已通过审核的友情链接
 * 变量 $module：['settings'=>['title','source','count','links']]
 * source = system 读取后台友链表；custom 使用模块内自定义链接
 */
use App\Models\Link;

$settings = $module['settings'] ?? [];
$title = trim((string)($settings['title'] ?? '')) ?: '友情链接';
$count = max(1, min(30, (int)($settings['count'] ?? 8)));
$source = ($settings['source'] ?? 'system') === 'custom' ? 'custom' : 'system';

$links = [];
if ($source === 'custom') {
    foreach (($settings['links'] ?? []) as $cl) {
        if (!is_array($cl)) continue;
        $name = trim((string)($cl['name'] ?? ''));
        $url = trim((string)($cl['url'] ?? ''));
        if ($name === '' || $url === '') continue;
        $links[] = ['name' => $name, 'url' => $url, 'avatar' => trim((string)($cl['avatar'] ?? ''))];
    }
} else {
    $links = Link::approved();
}
$links = array_slice($links, 0, $count);
if (!$links) {
    return;
}
?>
<section class="widget twocol-widget twocol-friendlinks-widget">
    <h3 class="widget-title twocol-widget-title"><?php echo e($title); ?></h3>
    <ul class="twocol-friendlinks-list">
        <?php foreach ($links as $lk): ?>
            <?php $avatar = wp_link_avatar_url($lk); ?>
            <li>
                <a href="<?php echo e($lk['url']); ?>" target="_blank" rel="noopener nofollow" class="twocol-friendlinks-link">
                    <span class="twocol-friendlinks-avatar<?php echo $avatar === '' ? ' is-empty' : ''; ?>">
                        <?php if ($avatar !== ''): ?>
                            <img src="<?php echo e($avatar); ?>" alt="" loading="lazy" onerror="this.parentNode.classList.add('is-empty');this.remove();">
                        <?php endif; ?>
                        <span class="twocol-friendlinks-fallback"><?php echo e(mb_substr($lk['name'], 0, 1)); ?></span>
                    </span>
                    <span class="twocol-friendlinks-name"><?php echo e($lk['name']); ?></span>
                    <svg class="twocol-friendlinks-arrow" viewBox="0 0 24 24" width="12" height="12" aria-hidden="true"><path fill="currentColor" d="M14 3h7v7h-2V6.41l-9.29 9.3-1.42-1.42 9.3-9.29H14V3zM5 5h6v2H7v10h10v-4h2v6H5V5z"/></svg>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
