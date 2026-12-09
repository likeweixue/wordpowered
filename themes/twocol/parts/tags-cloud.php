<?php
/**
 * 侧边栏标签云
 */
use App\Models\Tag;

$settings = $module['settings'] ?? [];
$title = trim((string)($settings['title'] ?? '')) ?: '标签云';
$tags = Tag::all();
?>
<section class="widget twocol-widget">
    <h3 class="widget-title twocol-widget-title"><?php echo e($title); ?></h3>
    <?php if ($tags): ?>
        <div class="tag-cloud twocol-tag-cloud">
            <?php foreach ($tags as $tag): ?>
                <a href="<?php echo url('tag/' . $tag['slug']); ?>" class="tag-chip"><?php echo e($tag['name']); ?></a>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p class="twocol-widget-empty">暂无标签</p>
    <?php endif; ?>
</section>
