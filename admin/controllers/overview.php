<?php
/**
 * 系统概述
 */

declare(strict_types=1);

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Markdown;
use App\Core\Updater;
use App\Models\Setting;

$pageTitle = '概述';

$isAdmin = Auth::isAdmin();
// 「检查更新」面板/刷新按钮会强制请求 GitHub，其余情况走短缓存
$forceUpdateCheck = isset($_GET['refresh']);
$updateInfo = Updater::info($forceUpdateCheck);
$latestVersion = (string)($updateInfo['version'] ?? '');
$hasUpdate = !empty($updateInfo['update']) && setting('update_dismissed', '') !== $latestVersion;
$updateStale = !empty($updateInfo['error']) && $latestVersion !== '';
$checkedAt = !empty($updateInfo['fetched_at']) ? date('Y-m-d H:i', (int)$updateInfo['fetched_at']) : '';

// 处理更新相关操作
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isAdmin) {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        flash('error', 'CSRF 校验失败。');
        redirect('admin/index.php?page=overview');
    }
    $action = $_POST['action'] ?? '';
    if ($action === 'update_dismiss') {
        Setting::save(['update_dismissed' => (string)($_POST['version'] ?? '')]);
        flash('success', '已忽略该版本的更新提醒，可在「更新」面板中随时查看。');
        redirect('admin/index.php?page=overview');
    }
    if ($action === 'update_install') {
        $result = Updater::install();
        if ($result['ok']) {
            $msg = '已更新到 ' . $result['version'] . '，共写入 ' . $result['files'] . ' 个文件。';
            if (!empty($result['failed'])) {
                $msg .= '另有 ' . $result['failed'] . ' 个文件因权限不足未写入，请检查站点目录属主后重试。';
                flash('error', $msg);
            } else {
                flash('success', $msg);
            }
        } else {
            flash('error', $result['error']);
        }
        redirect('admin/index.php?page=overview');
    }
}

$notesHtml = '';
if (!empty($updateInfo['body'])) {
    $notesHtml = Markdown::parse($updateInfo['body']);
}

ob_start();
?>
<div class="card">
    <div class="card-header">
        <span class="card-title">关于系统</span>
        <?php if ($isAdmin): ?>
        <div style="display:flex;align-items:center;gap:8px;">
            <button type="button" class="btn btn-sm btn-secondary wp-update-trigger" onclick="wp_open_update_panel()">
                更新<?php if ($hasUpdate): ?><span class="wp-dot" aria-hidden="true"></span><?php endif; ?>
            </button>
            <button type="button" class="btn btn-sm btn-secondary" onclick="wp_toggle_license()" id="license-toggle-btn">许可证</button>
        </div>
        <?php else: ?>
        <button type="button" class="btn btn-sm btn-secondary" onclick="wp_toggle_license()" id="license-toggle-btn">许可证</button>
        <?php endif; ?>
    </div>
    <div id="overview-table">
    <table class="data-table">
        <tbody>
            <tr><td style="width:140px;">系统名称</td><td>Wordpowered</td></tr>
            <tr><td>版本</td><td><?php echo e(defined('WP_VERSION') ? WP_VERSION : config('app.version', '1.0.0')); ?></td></tr>
            <tr><td>PHP 版本</td><td><?php echo PHP_VERSION; ?></td></tr>
            <tr><td>MySQL 版本</td><td><?php echo \App\Core\Database::getInstance()->getAttribute(PDO::ATTR_SERVER_VERSION); ?></td></tr>
            <tr><td>运行环境</td><td><?php echo PHP_OS; ?></td></tr>
            <tr><td>站点地址</td><td><?php echo e(setting('site_url', '') ?: url()); ?></td></tr>
            <tr><td>当前主题</td><td><?php echo e(setting('theme', 'default')); ?></td></tr>
            <tr><td>时区</td><td><?php echo date_default_timezone_get(); ?></td></tr>
            <tr><td>开源地址</td><td><a href="https://github.com/likeweixue/wordpowered" target="_blank">https://github.com/likeweixue/wordpowered</a></td></tr>
            <tr><td>项目官网</td><td><a href="https://wordpowered.likeweixue.com" target="_blank">https://wordpowered.likeweixue.com</a></td></tr>
            <tr>
                <td>贡献者</td>
                <td>
                    <span class="badge badge-gray" style="margin-right:6px;">WorkBuddy</span>
                    <span class="badge badge-gray" style="margin-right:6px;">DeepSeek</span>
                    <span class="badge badge-gray" style="margin-right:6px;">Trae</span>
                    <span class="badge badge-gray">麻昌生</span>
                </td>
            </tr>
            <tr>
                <td>关于</td>
                <td>我希望每个普通的人都可以简单的创建自己的网站</td>
            </tr>
        </tbody>
    </table>
    </div>
    <div id="license-panel" style="display:none;">
        <div class="hint" style="margin-bottom:8px;">本项目基于 MIT 许可证开源。</div>
        <pre class="license-text">MIT License

Copyright (c) 2026 machnagsheng

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.</pre>
    </div>
</div>
<?php if ($isAdmin): ?>
<div class="modal-overlay" id="update-modal" style="display:none;">
    <div class="modal update-modal">
        <div class="modal-header">
            <span class="card-title">检查更新</span>
            <button type="button" class="modal-close" onclick="wp_close_modal('update-modal')">×</button>
        </div>
        <div class="modal-body">
            <div class="update-versions">
                <div class="update-version-cell">
                    <span class="update-version-label">当前安装版本</span>
                    <strong><?php echo e(Updater::currentVersion()); ?></strong>
                </div>
                <div class="update-version-cell">
                    <span class="update-version-label">GitHub 最新版本</span>
                    <strong class="<?php echo $hasUpdate ? 'is-new' : ''; ?>">
                        <?php echo e($latestVersion !== '' ? $latestVersion : '未获取到'); ?>
                    </strong>
                </div>
            </div>
            <?php if ($latestVersion === ''): ?>
                <p class="hint" style="margin:12px 0 0;">暂时无法连接 GitHub，请检查服务器网络后重试。</p>
            <?php elseif ($updateStale): ?>
                <p class="hint" style="margin:12px 0 0;">暂时无法连接 GitHub，以下为上次检查结果<?php echo $checkedAt !== '' ? '（' . e($checkedAt) . '）' : ''; ?>，可点击「重新检查」重试。</p>
            <?php elseif (!$hasUpdate): ?>
                <p class="hint" style="margin:12px 0 0;">当前已是最新版本<?php echo $checkedAt !== '' ? '（检查于 ' . e($checkedAt) . '）' : ''; ?>。</p>
            <?php endif; ?>
            <div class="update-notes-title">
                更新内容
                <?php if (!empty($updateInfo['published_at'])): ?>
                    <span class="hint" style="font-weight:400;margin-left:8px;">发布于 <?php echo e(substr((string)$updateInfo['published_at'], 0, 10)); ?></span>
                <?php endif; ?>
            </div>
            <div class="update-notes">
                <?php echo $notesHtml !== '' ? $notesHtml : '<p class="hint">该版本没有提供更新说明。</p>'; ?>
            </div>
        </div>
        <div class="modal-footer">
            <?php if ($hasUpdate): ?>
                <form method="post" action="" style="margin:0;" onsubmit="return wp_confirm('将从 GitHub 下载 v<?php echo e($latestVersion); ?> 并覆盖程序文件（站点配置、上传文件、备份不会被修改），确定立即更新？')">
                    <input type="hidden" name="_token" value="<?php echo e(Csrf::token()); ?>">
                    <input type="hidden" name="action" value="update_install">
                    <button type="submit" class="btn btn-primary">立即更新</button>
                </form>
                <form method="post" action="" style="margin:0;">
                    <input type="hidden" name="_token" value="<?php echo e(Csrf::token()); ?>">
                    <input type="hidden" name="action" value="update_dismiss">
                    <input type="hidden" name="version" value="<?php echo e($latestVersion); ?>">
                    <button type="submit" class="btn btn-secondary">不再提醒</button>
                </form>
            <?php endif; ?>
            <?php if (!empty($updateInfo['url'])): ?>
                <a class="btn btn-secondary" href="<?php echo e((string)$updateInfo['url']); ?>" target="_blank" rel="noopener">在 GitHub 查看</a>
            <?php endif; ?>
            <a class="btn btn-secondary" href="<?php echo url('admin/index.php?page=overview&refresh=1'); ?>">重新检查</a>
            <button type="button" class="btn btn-secondary" onclick="wp_close_modal('update-modal')">关闭</button>
        </div>
    </div>
</div>
<script>
window.WP_UPDATE = {
    update: <?php echo $hasUpdate ? 'true' : 'false'; ?>,
    version: <?php echo json_encode($latestVersion, JSON_UNESCAPED_UNICODE); ?>,
    checkedAt: <?php echo (int)($updateInfo['fetched_at'] ?? 0); ?>
};
<?php if (isset($_GET['open_update'])): ?>
document.addEventListener('DOMContentLoaded', function () { wp_open_update_panel(); });
<?php endif; ?>
</script>
<?php endif; ?>
<?php
$content = ob_get_clean();
admin_render_content($content);
