<?php
/**
 * 约定模块：按起止日期自动计算进度。
 */
$promiseSettings = $module['settings'] ?? [];
$promiseTitle = trim((string)($promiseSettings['title'] ?? '')) ?: '共赴十年之约';
$promiseStartText = (string)($promiseSettings['start_date'] ?? '2020-05-31');
$promiseEndText = (string)($promiseSettings['end_date'] ?? '2030-05-31');
$promiseStart = strtotime($promiseStartText . ' 00:00:00');
$promiseEnd = strtotime($promiseEndText . ' 23:59:59');
if ($promiseStart === false || $promiseEnd === false) {
    return;
}
$promiseNow = time();
if ($promiseNow <= $promiseStart) {
    $promiseProgress = 0;
} elseif ($promiseNow >= $promiseEnd) {
    $promiseProgress = 100;
} else {
    $promiseProgress = (int)round(($promiseNow - $promiseStart) / max(1, $promiseEnd - $promiseStart) * 100);
}
?>
<section class="home-module promise-module">
    <div class="container">
        <div class="promise-card">
            <span class="promise-eyebrow">OUR TIME</span>
            <div class="promise-orbit" aria-hidden="true"></div>
            <h2 class="promise-title"><?php echo e($promiseTitle); ?></h2>
            <div class="promise-dates">
                <time datetime="<?php echo e(date('Y-m-d', $promiseStart)); ?>"><?php echo e(date('Y年m月d日', $promiseStart)); ?></time>
                <span></span>
                <time datetime="<?php echo e(date('Y-m-d', $promiseEnd)); ?>"><?php echo e(date('Y年m月d日', $promiseEnd)); ?></time>
            </div>
            <div class="promise-progress" role="progressbar" aria-label="约定进度" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo $promiseProgress; ?>">
                <strong><?php echo $promiseProgress; ?>%</strong>
            </div>
        </div>
    </div>
</section>
