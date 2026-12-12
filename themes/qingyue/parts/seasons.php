<?php
/**
 * 四季模块：默认按发布月份归档，也可为每一季绑定分类。
 */
use App\Core\Database;
use App\Models\Category;

$seasonSettings = $module['settings'] ?? [];
$seasonAutomatic = (int)($seasonSettings['auto_seasons'] ?? 1) === 1;
$seasonColumns = max(1, min(3, (int)($seasonSettings['columns'] ?? 3)));
$seasonRadius = max(0, min(40, (int)($seasonSettings['radius'] ?? 18)));
$seasonTitle = trim((string)($seasonSettings['title'] ?? '')) ?: '四季';
$seasonDefinitions = [
    'spring' => ['label' => '春', 'en' => 'SPRING', 'months' => [3, 4, 5]],
    'summer' => ['label' => '夏', 'en' => 'SUMMER', 'months' => [6, 7, 8]],
    'autumn' => ['label' => '秋', 'en' => 'AUTUMN', 'months' => [9, 10, 11]],
    'winter' => ['label' => '冬', 'en' => 'WINTER', 'months' => [12, 1, 2]],
];
$seasonImageUrl = static function (string $path): string {
    if ($path === '') {
        return '';
    }
    return preg_match('#^https?://#i', $path) ? $path : url($path);
};
$seasonCards = [];
foreach ($seasonDefinitions as $seasonKey => $seasonDefinition) {
    $seasonLabel = trim((string)($seasonSettings[$seasonKey . '_label'] ?? '')) ?: $seasonDefinition['label'];
    $seasonImage = $seasonImageUrl((string)($seasonSettings[$seasonKey . '_image'] ?? ''));
    if ($seasonAutomatic) {
        $seasonLink = url('season/' . $seasonKey);
        $monthList = implode(',', $seasonDefinition['months']);
        $latestSeasonCover = Database::fetch(
            "SELECT cover FROM posts
             WHERE status = 'published' AND cover <> ''
               AND MONTH(COALESCE(published_at, created_at)) IN ($monthList)
             ORDER BY COALESCE(published_at, created_at) DESC LIMIT 1"
        );
    } else {
        $seasonCategoryId = (int)($seasonSettings[$seasonKey . '_category'] ?? 0);
        if ($seasonCategoryId <= 0) {
            continue;
        }
        $seasonCategory = Category::find($seasonCategoryId);
        if ($seasonCategory === null) {
            continue;
        }
        $seasonLink = url('category/' . $seasonCategory['slug']);
        if ($seasonImage === '' && !empty($seasonCategory['cover'])) {
            $seasonImage = $seasonImageUrl((string)$seasonCategory['cover']);
        }
        $latestSeasonCover = Database::fetch(
            "SELECT cover FROM posts
             WHERE status = 'published' AND category_id = ? AND cover <> ''
             ORDER BY COALESCE(published_at, created_at) DESC LIMIT 1",
            [$seasonCategoryId]
        );
    }
    if ($seasonImage === '' && $latestSeasonCover && !empty($latestSeasonCover['cover'])) {
        $seasonImage = $seasonImageUrl((string)$latestSeasonCover['cover']);
    }
    $seasonCards[] = [
        'key' => $seasonKey,
        'label' => $seasonLabel,
        'en' => $seasonDefinition['en'],
        'link' => $seasonLink,
        'image' => $seasonImage,
    ];
}
if (!$seasonCards) {
    return;
}
?>
<section class="home-module seasons-module">
    <div class="container">
        <h2 class="module-heading"><?php echo e($seasonTitle); ?></h2>
        <div class="seasons-grid" style="grid-template-columns:repeat(<?php echo $seasonColumns; ?>,minmax(0,1fr));--season-radius:<?php echo $seasonRadius; ?>px;">
            <?php foreach ($seasonCards as $seasonCard): ?>
                <a href="<?php echo e($seasonCard['link']); ?>" class="season-card season-<?php echo e($seasonCard['key']); ?><?php echo $seasonCard['image'] !== '' ? ' has-image' : ''; ?>">
                    <?php if ($seasonCard['image'] !== ''): ?>
                        <img src="<?php echo e($seasonCard['image']); ?>" alt="<?php echo e($seasonCard['label']); ?>季文章" loading="lazy">
                    <?php endif; ?>
                    <span class="season-card-shade" aria-hidden="true"></span>
                    <span class="season-card-content">
                        <small><?php echo e($seasonCard['en']); ?></small>
                        <strong><?php echo e($seasonCard['label']); ?></strong>
                        <span>查看这一季的文章 →</span>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>
