<?php
/**
 * 写作热力图模块（清越主题）
 * 支持「波形图」与 GitHub 式「贡献图」两种每日写作字数视图。
 * 变量 $module：['settings'=>['title','style','days','height','bar_width','color','cell_size','cell_gap']]
 */
use App\Core\Database;

$settings  = $module['settings'] ?? [];
$title     = trim((string)($settings['title'] ?? '')) ?: '写作热力图';
$chartStyle = ($settings['style'] ?? 'wave') === 'contribution' ? 'contribution' : 'wave';
$days      = max(30, min(730, (int)($settings['days'] ?? 365)));
$waveH     = max(40, min(240, (int)($settings['height'] ?? 110)));
$barWidth  = max(1, min(20, (int)($settings['bar_width'] ?? 2)));
$cellSize  = max(8, min(24, (int)($settings['cell_size'] ?? 12)));
$cellGap   = max(1, min(8, (int)($settings['cell_gap'] ?? 3)));
$color     = (string)($settings['color'] ?? '#0f9d76');

$startDate = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));

// 统计每日写作字数（去除 HTML 标签后按字符数计算）
$rows = Database::fetchAll(
    "SELECT DATE(created_at) AS d, COALESCE(SUM(CHAR_LENGTH(REGEXP_REPLACE(content, '<[^>]*>', ''))), 0) AS w
     FROM posts
     WHERE status = 'published' AND created_at >= ?
     GROUP BY DATE(created_at)",
    [$startDate . ' 00:00:00']
);
$map = [];
foreach ($rows as $r) {
    $map[(string)$r['d']] = (int)$r['w'];
}

$series = [];
for ($i = 0; $i < $days; $i++) {
    $day = date('Y-m-d', strtotime('+' . $i . ' days', strtotime($startDate)));
    $series[] = ['date' => $day, 'words' => $map[$day] ?? 0];
}

// 演示数据：仅用于预览效果，不写入数据库
$isDemo = !empty($settings['demo']);
if ($isDemo) {
    foreach ($series as $i => &$point) {
        if ($point['words'] === 0) {
            $seed = abs(sin(($i + 1) * 12.9898) * 43758.5453);
            $f = $seed - floor($seed);
            // 用幂函数压低平均值，让稀疏分布看起来更自然
            $point['words'] = (int)round(pow($f, 1.7) * 3600);
        }
    }
    unset($point);
}

$total = 0;
$active = 0;
$max = 0;
foreach ($series as $point) {
    $w = (int)$point['words'];
    $total += $w;
    if ($w > 0) { $active++; }
    if ($w > $max) { $max = $w; }
}

$fmtTotal = $total >= 10000
    ? round($total / 10000, 1) . ' 万'
    : (string)$total;

// 紧跟封面模块时，热力图卡片上移与封面形成柔和过渡
$overlap = (($modulePrevType ?? '') === 'cover');
?>
<section class="home-module module-heatmap<?php echo $overlap ? ' heatmap-overlap' : ''; ?>">
    <div class="container">
        <div class="heatmap-card" style="--hm-color:<?php echo e($color); ?>;--hm-bar-width:<?php echo $barWidth; ?>px;--hm-cell-size:<?php echo $cellSize; ?>px;--hm-cell-gap:<?php echo $cellGap; ?>px;">
            <div class="heatmap-head">
                <div class="heatmap-heading">
                    <h3 class="heatmap-title"><?php echo e($title); ?></h3>
                    <p class="heatmap-sub">
                        最近 <?php echo $days; ?> 天 · 共 <?php echo e($fmtTotal); ?> 字 · 活跃 <?php echo $active; ?> 天
                        <?php if ($isDemo): ?> · <span class="heatmap-demo">演示数据</span><?php endif; ?>
                    </p>
                </div>
                <div class="heatmap-legend">
                    <span>少</span>
                    <i class="heatmap-legend-bar" style="opacity:.18;"></i>
                    <i class="heatmap-legend-bar" style="opacity:.42;"></i>
                    <i class="heatmap-legend-bar" style="opacity:.7;"></i>
                    <i class="heatmap-legend-bar" style="opacity:1;"></i>
                    <span>多</span>
                </div>
            </div>
            <?php if ($chartStyle === 'contribution'): ?>
                <div class="heatmap-contribution-scroll">
                    <div class="heatmap-contribution">
                        <?php $leading = (int)date('N', strtotime($startDate)) - 1; ?>
                        <?php for ($i = 0; $i < $leading; $i++): ?>
                            <span class="heatmap-cell is-placeholder" aria-hidden="true"></span>
                        <?php endfor; ?>
                        <?php foreach ($series as $point): ?>
                            <?php
                            $ratio = $max > 0 ? $point['words'] / $max : 0;
                            $level = $point['words'] <= 0 ? 0 : ($ratio <= .25 ? 1 : ($ratio <= .5 ? 2 : ($ratio <= .75 ? 3 : 4)));
                            ?>
                            <span class="heatmap-cell level-<?php echo $level; ?>" title="<?php echo e($point['date']); ?> · <?php echo (int)$point['words']; ?> 字"></span>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php else: ?>
                <div class="heatmap-wave" style="height:<?php echo $waveH; ?>px;">
                    <?php foreach ($series as $point): ?>
                        <?php
                        $ratio = $max > 0 ? $point['words'] / $max : 0;
                        $h = $point['words'] > 0 ? max(14, (int)round($ratio * $waveH)) : 4;
                        $opacity = $point['words'] > 0 ? (0.45 + $ratio * 0.55) : 0.14;
                        ?>
                        <span class="heatmap-bar" style="height:<?php echo $h; ?>px; opacity:<?php echo round($opacity, 2); ?>;" title="<?php echo e($point['date']); ?> · <?php echo (int)$point['words']; ?> 字"></span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>
