<?php
/**
 * 独立页面模板
 */
use App\Core\Markdown;
?>
<main class="container">
    <article class="single-post page-content">
        <h1 class="single-title"><?php echo e($page['title']); ?></h1>
        <div class="single-content">
            <?php echo Markdown::parse($page['content']); ?>
        </div>
    </article>
</main>
