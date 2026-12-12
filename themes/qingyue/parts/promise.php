<?php
/**
 * 约定 / 已过模块：展示约定进度，或从开始日期至今的天数。
 */
$promiseSettings = $module['settings'] ?? [];
$promiseIsElapsed = ($module['type'] ?? '') === 'elapsed';
$promiseTitle = trim((string)($promiseSettings['title'] ?? '')) ?: ($promiseIsElapsed ? '我们已经走过' : '共赴十年之约');
$promiseStartText = (string)($promiseSettings['start_date'] ?? '2020-05-31');
$promiseEndText = (string)($promiseSettings['end_date'] ?? '2030-05-31');
$promiseColor = normalize_hex_color((string)($promiseSettings['color'] ?? ''), '#0f9d76');
$promiseStart = strtotime($promiseStartText . ' 00:00:00');
$promiseEnd = $promiseIsElapsed ? time() : strtotime($promiseEndText . ' 23:59:59');
if ($promiseStart === false || $promiseEnd === false) {
    return;
}
$promiseNow = time();
$promiseElapsedDays = max(0, (int)floor(($promiseNow - $promiseStart) / 86400));
if (!$promiseIsElapsed) {
    if ($promiseNow <= $promiseStart) {
        $promiseProgress = 0;
    } elseif ($promiseNow >= $promiseEnd) {
        $promiseProgress = 100;
    } else {
        $promiseProgress = (int)round(($promiseNow - $promiseStart) / max(1, $promiseEnd - $promiseStart) * 100);
    }
}
?>
<section class="home-module promise-module">
    <div class="container">
        <div class="promise-card" style="--promise-color:<?php echo e($promiseColor); ?>;">
            <span class="promise-eyebrow"><?php echo $promiseIsElapsed ? 'SINCE DAY ONE' : 'OUR TIME'; ?></span>
            <div class="promise-orbit" aria-hidden="true"></div>
            <h2 class="promise-title"><?php echo e($promiseTitle); ?></h2>
            <div class="promise-dates">
                <time datetime="<?php echo e(date('Y-m-d', $promiseStart)); ?>"><?php echo e(date('Y年m月d日', $promiseStart)); ?></time>
                <span></span>
                <?php if ($promiseIsElapsed): ?>
                    <time datetime="<?php echo e(date('Y-m-d', $promiseNow)); ?>">今天 · <?php echo e(date('Y年m月d日', $promiseNow)); ?></time>
                <?php else: ?>
                    <time datetime="<?php echo e(date('Y-m-d', $promiseEnd)); ?>"><?php echo e(date('Y年m月d日', $promiseEnd)); ?></time>
                <?php endif; ?>
            </div>
            <?php if ($promiseIsElapsed): ?>
                <div class="promise-progress promise-elapsed" role="timer" aria-label="已经过了 <?php echo $promiseElapsedDays; ?> 天">
                    <strong><?php echo $promiseElapsedDays; ?><small>天</small></strong>
                </div>
            <?php else: ?>
                <div class="promise-progress" role="progressbar" aria-label="约定进度" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo $promiseProgress; ?>">
                    <strong><?php echo $promiseProgress; ?>%</strong>
                </div>
            <?php endif; ?>
            <div class="promise-semicircle" aria-hidden="true"></div>
        </div>
    </div>
</section>
