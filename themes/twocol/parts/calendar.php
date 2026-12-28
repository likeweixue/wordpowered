<?php
/**
 * 侧边栏日历模块：显示当月日历，今天高亮
 * 变量 $module：['settings'=>['title','show_post_dots']]
 */
$settings = $module['settings'] ?? [];
$title = trim((string)($settings['title'] ?? '')) ?: '日历';
$showPostDots = !isset($settings['show_post_dots']) || !empty($settings['show_post_dots']);

// 当前月份的第一天与天数
$now = new DateTime('now');
$year = (int)$now->format('Y');
$month = (int)$now->format('n');
$today = (int)$now->format('j');
$firstDay = new DateTime(sprintf('%04d-%02d-01', $year, $month));
$daysInMonth = (int)$firstDay->format('t');
// 周一为一周开始（1=周一 … 7=周日）
$startWeekday = (int)$firstDay->format('N');

// 查询当月有文章的日期（用于小圆点标记）
$postDays = [];
if ($showPostDots) {
    $monthStart = sprintf('%04d-%02d-01 00:00:00', $year, $month);
    $monthEnd = sprintf('%04d-%02d-%02d 23:59:59', $year, $month, $daysInMonth);
    $rows = \App\Core\Database::fetchAll(
        "SELECT DISTINCT DAY(created_at) AS d FROM posts WHERE status = 'published' AND created_at BETWEEN ? AND ?",
        [$monthStart, $monthEnd]
    );
    foreach ($rows as $r) {
        $postDays[(int)$r['d']] = true;
    }
}

$weekdays = ['一', '二', '三', '四', '五', '六', '日'];
?>
<section class="widget twocol-widget twocol-calendar-widget">
    <h3 class="widget-title twocol-widget-title"><?php echo e($title); ?></h3>
    <div class="twocol-calendar">
        <div class="twocol-cal-head">
            <span class="twocol-cal-year"><?php echo $year; ?> 年 <?php echo $month; ?> 月</span>
        </div>
        <div class="twocol-cal-grid">
            <?php foreach ($weekdays as $wd): ?>
                <span class="twocol-cal-wd"><?php echo $wd; ?></span>
            <?php endforeach; ?>
            <?php for ($i = 1; $i < $startWeekday; $i++): ?>
                <span class="twocol-cal-day is-empty"></span>
            <?php endfor; ?>
            <?php for ($d = 1; $d <= $daysInMonth; $d++): ?>
                <span class="twocol-cal-day<?php echo $d === $today ? ' is-today' : ''; ?><?php echo !empty($postDays[$d]) ? ' has-post' : ''; ?>"><?php echo $d; ?></span>
            <?php endfor; ?>
        </div>
    </div>
</section>
