<?php
/**
 * HTML 自定义模块
 * 变量 $module：['settings'=>['content']]
 * 内容由管理员在后台填写，原样输出到前台（含样式/脚本）。
 */
$settings = $module['settings'] ?? [];
$content = (string)($settings['content'] ?? '');
?>
<section class="home-module module-html">
    <div class="container">
        <?php echo $content; ?>
    </div>
</section>
