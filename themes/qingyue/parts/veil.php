<?php
/**
 * 蒙版 / 纱罩：在站点背景与内容之间覆盖一层半透明纱罩，并显示竖排文字。
 * 由 header.php 全站渲染；首页模块循环里再次 include 时会直接跳过。
 */
if (empty($module) || ($module['type'] ?? '') !== 'veil') {
    return;
}
if (!empty($GLOBALS['wp_veil_rendered'])) {
    return;
}
$GLOBALS['wp_veil_rendered'] = true;

$veilSettings = $module['settings'] ?? [];
$veilText = trim((string)($veilSettings['text'] ?? ''));
if ($veilText === '') {
    $veilText = "清越\n见山见水\n亦见自己";
}
$veilColor = normalize_hex_color((string)($veilSettings['color'] ?? ''), '#c3dfd4');
$veilTextColor = normalize_hex_color((string)($veilSettings['text_color'] ?? ''), '#334537');
$veilAlpha = max(0, min(100, (int)($veilSettings['opacity'] ?? 22)));
$veilSize = max(12, min(72, (int)($veilSettings['font_size'] ?? 26)));
$veilAlign = (string)($veilSettings['align'] ?? 'center');
if (!in_array($veilAlign, ['left', 'center', 'right'], true)) {
    $veilAlign = 'center';
}
$veilJustify = ['left' => 'flex-start', 'center' => 'center', 'right' => 'flex-end'][$veilAlign];
?>
<div class="site-veil" aria-hidden="true" style="--veil-color:<?php echo e($veilColor); ?>;--veil-alpha:<?php echo $veilAlpha; ?>%;--veil-text:<?php echo e($veilTextColor); ?>;--veil-size:<?php echo $veilSize; ?>px;">
    <div class="site-veil-inner" style="--veil-justify:<?php echo $veilJustify; ?>;">
        <p class="site-veil-text"><?php echo e($veilText); ?></p>
    </div>
</div>
