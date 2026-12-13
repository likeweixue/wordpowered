<?php
/**
 * 竖排书法评论滚动：将已审核评论排成竖列，前实后虚、横向无缝滚动。
 * 支持自定义文字（一行一条），填写后优先于评论显示。
 */
use App\Models\Comment;

$scrollSettings = $module['settings'] ?? [];
$scrollTitle = trim((string)($scrollSettings['title'] ?? '')) ?: '笔底烟云';
$scrollDirection = (($scrollSettings['direction'] ?? 'ltr') === 'rtl') ? 'rtl' : 'ltr';
$scrollSpeed = max(10, min(300, (int)($scrollSettings['speed'] ?? 65)));
$scrollFont = max(12, min(40, (int)($scrollSettings['font_size'] ?? 18)));

$scrollItems = [];
$scrollCustom = trim((string)($scrollSettings['custom_text'] ?? ''));
if ($scrollCustom !== '') {
    foreach (preg_split('/\r\n|\r|\n/', $scrollCustom) as $scrollLine) {
        $scrollLine = trim($scrollLine);
        if ($scrollLine === '') {
            continue;
        }
        $scrollItems[] = ['text' => $scrollLine, 'href' => '', 'title' => '自定义文字'];
    }
} else {
    $scrollIds = $scrollSettings['comment_ids'] ?? [];
    $scrollComments = (is_array($scrollIds) && $scrollIds)
        ? Comment::byIds($scrollIds)
        : Comment::paginate(1, 60, 'approved')['items'];
    foreach ($scrollComments as $scrollComment) {
        $scrollText = trim((string)($scrollComment['content'] ?? ''));
        if ($scrollText === '') {
            continue;
        }
        $scrollItems[] = [
            'text' => $scrollText,
            'href' => !empty($scrollComment['post_slug'])
                ? url('article/' . $scrollComment['post_slug']) . '#comments'
                : url('archive'),
            'title' => ($scrollComment['author_name'] ?: '匿名') . ' · ' . ($scrollComment['post_title'] ?? ''),
        ];
    }
}
if (!$scrollItems) {
    return;
}
?>
<section class="home-module comment-scroll-module">
    <div class="container">
        <div class="comment-scroll-head">
            <span>CALLIGRAPHY NOTES</span>
            <h2><?php echo e($scrollTitle); ?></h2>
            <p>把读过的话，写成一行行竖排小字。</p>
        </div>
    </div>
    <div class="comment-scroll-viewport<?php echo $scrollDirection === 'rtl' ? ' is-reverse' : ''; ?>" style="--scroll-speed:<?php echo $scrollSpeed; ?>s;--scroll-font:<?php echo $scrollFont; ?>px;">
        <div class="comment-scroll-track">
            <?php for ($scrollCopy = 0; $scrollCopy < 2; $scrollCopy++): ?>
                <div class="comment-scroll-group"<?php echo $scrollCopy === 1 ? ' aria-hidden="true"' : ''; ?>>
                    <?php foreach ($scrollItems as $scrollIndex => $scrollItem): ?>
                        <?php $scrollTag = $scrollItem['href'] !== '' ? 'a' : 'span'; ?>
                        <<?php echo $scrollTag; ?> class="scroll-note" style="--note-h:<?php echo 240 + ($scrollIndex % 3) * 44; ?>px;"<?php if ($scrollTag === 'a'): ?> href="<?php echo e($scrollItem['href']); ?>" title="<?php echo e($scrollItem['title']); ?>"<?php endif; ?>>
                            <?php echo e(excerpt($scrollItem['text'], 40)); ?>
                        </<?php echo $scrollTag; ?>>
                    <?php endforeach; ?>
                </div>
            <?php endfor; ?>
        </div>
    </div>
</section>
