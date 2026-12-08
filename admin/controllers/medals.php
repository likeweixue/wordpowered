<?php
/**
 * 勋章管理：内置勋章（认证用户 / 管理员）+ 自定义勋章
 */

declare(strict_types=1);

use App\Models\Setting;
use App\Core\Csrf;

$pageTitle = '勋章';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        flash('error', 'CSRF 校验失败。');
    } else {
        $items = json_decode((string)($_POST['medals_json'] ?? '[]'), true);
        $clean = [];
        if (is_array($items)) {
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $name = trim((string)($item['name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $icon = trim((string)($item['icon'] ?? ''));
                if ($icon !== '' && !preg_match('#^https?://#i', $icon) && !preg_match('#^[A-Za-z0-9_./-]+$#', $icon)) {
                    $icon = '';
                }
                $clean[] = [
                    'id'    => !empty($item['id']) ? (string)$item['id'] : ('medal-' . substr(md5(uniqid('', true)), 0, 6)),
                    'name'  => mb_substr($name, 0, 30),
                    'icon'  => $icon,
                    'color' => normalize_hex_color($item['color'] ?? '', '#0f9d76'),
                ];
            }
        }
        Setting::save(['medals' => json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        flash('success', '勋章已保存。');
    }
    redirect('admin/index.php?page=medals');
}

$builtinMedals = wp_builtin_medals();
$customMedals = wp_custom_medals();

$topbarAction = '<button type="button" class="btn btn-sm btn-primary" onclick="wp_medal_add()">+ 添加勋章</button>';

ob_start();
?>
<div class="card">
    <div class="card-header"><span class="card-title">内置勋章</span></div>
    <div class="medal-builtin-list">
        <?php foreach ($builtinMedals as $medal): ?>
            <div class="medal-builtin-item">
                <img src="<?php echo e(wp_medal_icon_url($medal)); ?>" alt="<?php echo e($medal['name']); ?>">
                <div>
                    <div class="medal-builtin-name"><?php echo e($medal['name']); ?></div>
                    <div class="medal-builtin-id">ID：<code><?php echo e($medal['id']); ?></code></div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <p class="hint" style="padding:0 20px 16px;">内置勋章随系统提供，可在「用户管理 → 编辑用户」中直接授予用户。</p>
</div>

<form method="post" action="" id="medal-form">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="medals_json" id="medals-json" value="<?php echo e(json_encode($customMedals, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>">
    <div class="card">
        <div class="card-header">
            <span class="card-title">自定义勋章</span>
            <button type="button" class="btn btn-sm btn-secondary" onclick="wp_medal_add()">+ 添加勋章</button>
        </div>
        <div class="medal-rows" id="medal-rows"></div>
        <p class="hint" style="padding:0 20px;">支持本地上传、附件库或直接填写图床链接；未设置图标的勋章使用默认样式。</p>
        <div style="padding:0 20px 18px;">
            <button type="submit" class="btn btn-primary">保存勋章</button>
        </div>
    </div>
</form>

<script>
var WP_MEDALS = <?php echo json_encode($customMedals, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
document.addEventListener('DOMContentLoaded', function () {
    if (window.wp_medal_init) { wp_medal_init(); }
});
</script>
<?php
$content = ob_get_clean();
admin_render_content($content);
