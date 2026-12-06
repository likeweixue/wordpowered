<?php
/**
 * 时间线模块
 * 变量 $module：['settings'=>['title','direction','items'=>[['date','title','content']]]]
 */
$settings = $module['settings'] ?? [];
$direction = (string)($settings['direction'] ?? 'vertical-down');
$allowedDirs = ['vertical-down', 'vertical-up', 'horizontal-left', 'horizontal-right'];
if (!in_array($direction, $allowedDirs, true)) {
    $direction = 'vertical-down';
}
$items = [];
foreach ((array)($settings['items'] ?? []) as $item) {
    if (!is_array($item)) {
        continue;
    }
    $date = trim((string)($item['date'] ?? ''));
    $title = trim((string)($item['title'] ?? ''));
    $content = trim((string)($item['content'] ?? ''));
    if ($date === '' && $title === '' && $content === '') {
        continue;
    }
    $items[] = ['date' => $date, 'title' => $title, 'content' => $content];
}
if (!$items) {
    return; // 没有条目则不渲染
}
$heading = trim((string)($settings['title'] ?? ''));
?>
<section class="home-module">
    <div class="container">
        <?php if ($heading !== ''): ?>
            <h2 class="module-heading"><?php echo e($heading); ?></h2>
        <?php endif; ?>
        <div class="wp-tl wp-tl-<?php echo e($direction); ?>">
            <?php foreach ($items as $item): ?>
                <div class="wp-tl-item">
                    <div class="wp-tl-dot"></div>
                    <div class="wp-tl-body">
                        <?php if ($item['date'] !== ''): ?>
                            <div class="wp-tl-date"><?php echo e($item['date']); ?></div>
                        <?php endif; ?>
                        <?php if ($item['title'] !== ''): ?>
                            <div class="wp-tl-title"><?php echo e($item['title']); ?></div>
                        <?php endif; ?>
                        <?php if ($item['content'] !== ''): ?>
                            <div class="wp-tl-content"><?php echo nl2br(e($item['content'])); ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
