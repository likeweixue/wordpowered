<?php
/**
 * 侧边栏分类列表
 */
use App\Models\Category;

$settings = $module['settings'] ?? [];
$title = trim((string)($settings['title'] ?? '')) ?: '栏目分类';
$categories = Category::all();
?>
<section class="widget twocol-widget">
    <h3 class="widget-title twocol-widget-title"><?php echo e($title); ?></h3>
    <?php if ($categories): ?>
        <ul class="widget-list twocol-category-list">
            <?php foreach ($categories as $category): ?>
                <li>
                    <a href="<?php echo url('category/' . $category['slug']); ?>">
                        <span class="twocol-category-name"><?php echo e($category['name']); ?></span>
                        <span class="twocol-category-count"><?php echo (int)$category['post_count']; ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <p class="twocol-widget-empty">暂无分类</p>
    <?php endif; ?>
</section>
