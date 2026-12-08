<?php
/**
 * 封面图 / 轮播图模块
 * 变量 $module：['settings'=>['bg','images','height','fit','align','title','subtitle','title_size','subtitle_size','text_color']]
 */
$settings = $module['settings'] ?? [];
$images = $settings['images'] ?? [];
$isFullUrl = function ($u) { return (bool)preg_match('#^https?://#i', $u); };
$height = max(100, (int)($settings['height'] ?? 400));
$fit = $settings['fit'] ?? 'cover';
$align = $settings['align'] ?? 'left';
$title = (string)($settings['title'] ?? '');
$subtitle = (string)($settings['subtitle'] ?? '');
$titleSize = (int)($settings['title_size'] ?? 75);
$subtitleSize = (int)($settings['subtitle_size'] ?? 40);
$textColor = (string)($settings['text_color'] ?? '#ffffff');
$veil = max(0, min(100, (int)($settings['veil'] ?? 26)));
$bg = !empty($settings['bg']) ? (string)$settings['bg'] : '';

$slides = [];
if (!empty($images)) {
    foreach ($images as $img) {
        if (!empty($img['url'])) {
            $mediaType = (string)($img['media_type'] ?? '');
            $mediaPath = (string)(parse_url($img['url'], PHP_URL_PATH) ?: $img['url']);
            if (!in_array($mediaType, ['image', 'video'], true)) {
                $mediaType = preg_match('/\.(mp4|webm|ogg|ogv|mov|m4v)$/i', $mediaPath) ? 'video' : 'image';
            }
            $slides[] = [
                'cover' => $img['url'],
                'media_type' => $mediaType,
                'title' => isset($img['title']) && $img['title'] !== '' ? $img['title'] : $title,
                'subtitle' => isset($img['subtitle']) && $img['subtitle'] !== '' ? $img['subtitle'] : $subtitle,
            ];
        }
    }
}
// 没有图片但有标题时，渲染一张纯文字封面
if (empty($slides) && ($title !== '' || $subtitle !== '')) {
    $slides = [['cover' => '', 'title' => $title, 'subtitle' => $subtitle]];
}
if (empty($slides)) {
    return;
}
$coverStyle = $bg !== '' ? 'background:' . e($bg) . ';' : '';
?>
<div class="carousel" id="carousel" style="height:<?php echo $height; ?>px;--cover-veil:<?php echo $veil; ?>%;<?php echo $coverStyle; ?>">
    <?php foreach ($slides as $i => $slide): ?>
        <?php
        $hasCover = !empty($slide['cover']);
        $isVideo = ($slide['media_type'] ?? 'image') === 'video';
        $coverUrl = $hasCover ? ($isFullUrl($slide['cover']) ? $slide['cover'] : url($slide['cover'])) : '';
        $slideStyle = $hasCover && !$isVideo ? "background-image:url('" . e($coverUrl) . "'); background-size:" . e($fit) . ";" : '';
        ?>
        <div class="slide <?php echo $i === 0 ? 'active' : ''; ?> <?php echo !$hasCover ? 'slide-plain' : ''; ?>" style="<?php echo $slideStyle; ?>">
            <?php if ($hasCover && $isVideo): ?>
                <video class="slide-media" src="<?php echo e($coverUrl); ?>" style="object-fit:<?php echo e($fit); ?>;" autoplay muted loop playsinline preload="metadata" aria-hidden="true"></video>
            <?php endif; ?>
            <span class="slide-veil" aria-hidden="true"></span>
            <span class="slide-fade" aria-hidden="true"></span>
            <div class="slide-overlay">
                <div class="container">
                    <div class="slide-content" style="text-align:<?php echo e($align); ?>;">
                        <?php if (!empty($slide['title'])): ?>
                            <h2 style="font-size:<?php echo $titleSize; ?>px; color:<?php echo e($textColor); ?>; margin:0;"><?php echo e($slide['title']); ?></h2>
                        <?php endif; ?>
                        <?php if (!empty($slide['subtitle'])): ?>
                            <p class="slide-subtitle" style="font-size:<?php echo $subtitleSize; ?>px; color:<?php echo e($textColor); ?>; margin-top:8px;"><?php echo e($slide['subtitle']); ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
    <?php if (count($slides) > 1): ?>
        <button class="carousel-btn prev" onclick="carouselMove(-1)">‹</button>
        <button class="carousel-btn next" onclick="carouselMove(1)">›</button>
        <div class="carousel-dots">
            <?php foreach ($slides as $i => $s): ?>
                <span class="dot <?php echo $i === 0 ? 'active' : ''; ?>" onclick="carouselGo(<?php echo $i; ?>)"></span>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
