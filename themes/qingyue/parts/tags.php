<?php
/**
 * 标签滚动模块
 * 全站标签左右滚动展示，点击跳转到该标签下的文章列表。
 * 变量 $module：['settings'=>[]]
 */
use App\Models\Tag;
$tags = Tag::all();
if (!$tags) {
    return;
}
?>
<section class="home-module tags-module">
    <div class="container">
        <div class="tags-marquee">
            <div class="tags-track">
                <?php foreach (array_merge($tags, $tags) as $t): // 复制一份实现无缝滚动 ?>
                    <a href="<?php echo url('tag/' . $t['slug']); ?>" class="tag-chip">
                        <span class="tag-name"><?php echo e($t['name']); ?></span>
                        <?php if (!empty($t['post_count'])): ?><span class="tag-count"><?php echo (int)$t['post_count']; ?></span><?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</section>
