<?php
/**
 * 附件（媒体库）管理
 */

declare(strict_types=1);

use App\Models\Attachment;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Upload;

$pageTitle = '附件';
$picker = ($_GET['picker'] ?? '') === '1'; // 选择器模式：点选附件回传给打开者
$embed = ($_GET['embed'] ?? '') === '1';
$pickerSuffix = ($picker ? '&picker=1' : '') . ($embed ? '&embed=1' : '');

// AJAX：供当前页面的上传菜单使用
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload_ajax') {
    header('Content-Type: application/json; charset=utf-8');
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        echo json_encode(['ok' => false, 'error' => 'CSRF 校验失败'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (empty($_FILES['file'])) {
        echo json_encode(['ok' => false, 'error' => '未选择文件'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!can_upload_attachments()) {
        echo json_encode(['ok' => false, 'error' => '当前用户等级没有上传附件的权限'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $up = Upload::file($_FILES['file']);
    if ($up['success']) {
        Attachment::create([
            'filename' => $_FILES['file']['name'],
            'path' => $up['path'],
            'mime' => $_FILES['file']['type'] ?? '',
            'size' => $_FILES['file']['size'] ?? 0,
            'user_id' => Auth::id(),
            'folder_id' => (int)($_POST['folder_id'] ?? 0) ?: null,
        ]);
        echo json_encode(['ok' => true, 'url' => url($up['path']), 'path' => $up['path']], JSON_UNESCAPED_UNICODE);
    } else {
        echo json_encode(['ok' => false, 'error' => $up['error']], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// 上传
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['file'])) {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        flash('error', 'CSRF 校验失败。');
    } elseif (!can_upload_attachments()) {
        flash('error', '当前用户等级没有上传附件的权限。');
    } else {
        $up = Upload::file($_FILES['file']);
        if ($up['success']) {
            Attachment::create([
                'filename' => $_FILES['file']['name'],
                'path' => $up['path'],
                'mime' => $_FILES['file']['type'] ?? '',
                'size' => $_FILES['file']['size'] ?? 0,
                'user_id' => Auth::id(),
                'folder_id' => (int)($_POST['folder_id'] ?? 0) ?: null,
            ]);
            flash('success', '文件上传成功。');
        } else {
            flash('error', $up['error']);
        }
    }
    redirect('admin/index.php?page=media' . $pickerSuffix);
}

// 删除
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        flash('error', 'CSRF 校验失败。');
    } else {
        $att = Attachment::delete((int)($_POST['id'] ?? 0));
        if ($att) {
            $filePath = WP_PUBLIC . '/' . $att['path'];
            if (is_file($filePath)) {
                @unlink($filePath);
            }
            flash('success', '附件已删除。');
        }
    }
    redirect('admin/index.php?page=media' . $pickerSuffix);
}

// 创建文件夹
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create_folder') {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        flash('error', 'CSRF 校验失败。');
    } else {
        $name = trim($_POST['folder_name'] ?? '');
        if ($name !== '') {
            $slug = preg_replace('/[^a-zA-Z0-9\x{4e00}-\x{9fa5}-]+/u', '-', $name);
            $slug = trim($slug, '-') ?: 'folder-' . time();
            \App\Core\Database::execute('INSERT INTO attachment_folders (name, slug, created_at) VALUES (?, ?, NOW())', [$name, $slug]);
            flash('success', '文件夹已创建。');
        }
    }
    redirect('admin/index.php?page=media' . $pickerSuffix);
}

// 保存转存文件位置
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_transload_folder') {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        flash('error', 'CSRF 校验失败。');
    } else {
        $targetFolderId = max(0, (int)($_POST['transload_folder_id'] ?? 0));
        $folderExists = $targetFolderId > 0
            ? \App\Core\Database::fetch('SELECT id FROM attachment_folders WHERE id = ?', [$targetFolderId])
            : null;
        if ($targetFolderId > 0 && !$folderExists) {
            flash('error', '所选文件夹不存在。');
        } else {
            \App\Models\Setting::save(['transload_folder_id' => $targetFolderId]);
            flash('success', $targetFolderId > 0 ? '转存保存位置已更新。' : '转存时将自动使用「转存文件」文件夹。');
        }
    }
    redirect('admin/index.php?page=media' . $pickerSuffix);
}

$pageNum = max(1, (int)($_GET['p'] ?? 1));
$folderId = (int)($_GET['folder'] ?? 0);
$view = $_GET['view'] ?? 'grid'; // grid 网格 / list 列表
$result = Attachment::paginate($pageNum, 24, $folderId);
$attachments = $result['items'];
$total = $result['total'];
$totalPages = max(1, (int)ceil($total / 24));

// 文件夹列表
$folders = \App\Core\Database::fetchAll('SELECT * FROM attachment_folders ORDER BY created_at DESC');

// 转存保存位置（0 表示自动使用「转存文件」）
$transloadFolderId = (int)setting('transload_folder_id', 0);
if ($transloadFolderId > 0) {
    $transloadFolderExists = \App\Core\Database::fetch('SELECT id FROM attachment_folders WHERE id = ?', [$transloadFolderId]);
    if (!$transloadFolderExists) {
        $transloadFolderId = 0;
    }
}

// 判断是否为图片
function is_image(string $path): bool
{
    return (bool)preg_match('/\.(jpg|jpeg|png|gif|webp|svg|bmp|ico)$/i', $path);
}

// 顶栏上传按钮（label 触发隐藏的文件选择，选择后自动提交）
$topbarAction = '<form method="post" action="" enctype="multipart/form-data" id="media-upload-form" style="display:inline;">
        ' . csrf_field() . '
        <input type="hidden" name="folder_id" value="' . $folderId . '">
        <input type="file" name="file" id="media-file-input" required style="display:none;" onchange="document.getElementById(\'media-upload-form\').submit();">
        <label for="media-file-input" class="btn btn-sm btn-primary" style="cursor:pointer;">上传文件</label>
    </form>';

ob_start();
?>
<div class="card">
    <div class="card-header">
        <span class="card-title">媒体库（<?php echo $total; ?>）</span>
        <div style="display:flex; gap:8px; align-items:center;">
            <a href="<?php echo url('admin/index.php?page=media&folder=' . $folderId . $pickerSuffix); ?>" class="btn btn-sm <?php echo $folderId === 0 ? 'btn-primary' : 'btn-secondary'; ?>">全部</a>
            <?php foreach ($folders as $f): ?>
                <a href="<?php echo url('admin/index.php?page=media&folder=' . $f['id'] . $pickerSuffix); ?>" class="btn btn-sm <?php echo $folderId === (int)$f['id'] ? 'btn-primary' : 'btn-secondary'; ?>"><?php echo e($f['name']); ?></a>
            <?php endforeach; ?>
            <button type="button" class="btn btn-sm btn-secondary" onclick="wp_create_folder()">+ 新建文件夹</button>
            <span style="width:1px; height:20px; background:#d9d9d9; display:inline-block;"></span>
            <button type="button" class="btn btn-sm btn-secondary" onclick="wp_open_transload_settings()" title="转存设置" aria-label="转存设置">
                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.7 1.7 0 0 0 .34 1.87l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.7 1.7 0 0 0-1.87-.34 1.7 1.7 0 0 0-1 1.55V21a2 2 0 1 1-4 0v-.09a1.7 1.7 0 0 0-1.11-1.55 1.7 1.7 0 0 0-1.87.34l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.7 1.7 0 0 0 4.6 15a1.7 1.7 0 0 0-1.55-1H3a2 2 0 1 1 0-4h.09A1.7 1.7 0 0 0 4.6 9a1.7 1.7 0 0 0-.34-1.87l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.7 1.7 0 0 0 9 4.6a1.7 1.7 0 0 0 1-1.55V3a2 2 0 1 1 4 0v.09a1.7 1.7 0 0 0 1 1.55 1.7 1.7 0 0 0 1.87-.34l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.7 1.7 0 0 0 19.4 9v.09a1.7 1.7 0 0 0 1.55 1H21a2 2 0 1 1 0 4h-.09a1.7 1.7 0 0 0-1.51 1z"></path></svg>
            </button>
            <a href="<?php echo url('admin/index.php?page=media&folder=' . $folderId . '&view=grid' . $pickerSuffix); ?>" class="btn btn-sm <?php echo $view === 'grid' ? 'btn-primary' : 'btn-secondary'; ?>" title="网格视图">▦</a>
            <a href="<?php echo url('admin/index.php?page=media&folder=' . $folderId . '&view=list' . $pickerSuffix); ?>" class="btn btn-sm <?php echo $view === 'list' ? 'btn-primary' : 'btn-secondary'; ?>" title="列表视图">☰</a>
        </div>
    </div>
    <?php if ($attachments): ?>
    <?php if ($view === 'list'): ?>
    <table class="data-table media-table">
        <thead>
            <tr><th style="width:60px;">预览</th><th>文件名</th><th>类型</th><th>大小</th><th>上传时间</th><th style="width:80px;">操作</th></tr>
        </thead>
        <tbody>
            <?php foreach ($attachments as $att): ?>
            <tr>
                <td>
                    <?php if (is_image($att['path'])): ?>
                        <img src="<?php echo url($att['path']); ?>" style="width:44px; height:44px; object-fit:cover; border-radius:0;">
                    <?php else: ?>
                        <span class="file-icon">📄</span>
                    <?php endif; ?>
                </td>
                <td><a href="javascript:;" onclick="<?php echo $picker ? "wp_pick_attachment('" . e(url($att['path'])) . "')" : "wp_view_attachment(" . $att['id'] . ", '" . e(addslashes($att['filename'])) . "', '" . e($att['mime']) . "', " . (int)$att['size'] . ", '" . e($att['created_at']) . "', '" . url($att['path']) . "')"; ?>"><?php echo e($att['filename']); ?></a></td>
                <td><?php echo e($att['mime'] ?: '—'); ?></td>
                <td><?php echo format_bytes((int)$att['size']); ?></td>
                <td><?php echo e(date('Y-m-d H:i', strtotime($att['created_at']))); ?></td>
                <td><?php if ($picker): ?><a href="javascript:;" onclick="wp_pick_attachment('<?php echo e(url($att['path'])); ?>')" class="btn btn-sm btn-primary">选择</a><?php else: ?><a href="javascript:;" onclick="wp_view_attachment(<?php echo $att['id']; ?>, '<?php echo e(addslashes($att['filename'])); ?>', '<?php echo e($att['mime']); ?>', '<?php echo (int)$att['size']; ?>', '<?php echo e($att['created_at']); ?>', '<?php echo url($att['path']); ?>')" class="btn btn-sm btn-secondary">详情</a><?php endif; ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php else: ?>
    <div class="media-grid">
        <?php foreach ($attachments as $att): ?>
            <?php if ($picker): ?>
            <div class="media-item" title="点击选择此附件" onclick="wp_pick_attachment('<?php echo e(url($att['path'])); ?>')">
            <?php else: ?>
            <div class="media-item" onclick="wp_view_attachment(<?php echo $att['id']; ?>, '<?php echo e(addslashes($att['filename'])); ?>', '<?php echo e($att['mime']); ?>', '<?php echo (int)$att['size']; ?>', '<?php echo e($att['created_at']); ?>', '<?php echo url($att['path']); ?>')">
            <?php endif; ?>
                <div class="media-thumb">
                    <?php if (is_image($att['path'])): ?>
                        <img src="<?php echo url($att['path']); ?>" alt="<?php echo e($att['filename']); ?>">
                    <?php else: ?>
                        <span class="file-icon">📄</span>
                    <?php endif; ?>
                </div>
                <div class="media-name" title="<?php echo e($att['filename']); ?>"><?php echo e($att['filename']); ?></div>
                <div style="padding:0 10px 10px; font-size:11px; color:#aaa; display:flex; justify-content:space-between;">
                    <span><?php echo format_bytes((int)$att['size']); ?></span>
                    <span><?php echo e(date('Y-m-d', strtotime($att['created_at']))); ?></span>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if ($totalPages > 1): ?>
    <div class="pagination">
        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
            <?php if ($i === $pageNum): ?>
                <span class="current"><?php echo $i; ?></span>
            <?php else: ?>
                <a href="<?php echo url('admin/index.php?page=media&folder=' . $folderId . '&p=' . $i . $pickerSuffix); ?>"><?php echo $i; ?></a>
            <?php endif; ?>
        <?php endfor; ?>
    </div>
    <?php endif; ?>

    <?php else: ?>
        <div class="empty"><p>还没有上传任何文件。</p></div>
    <?php endif; ?>
</div>

<!-- 附件详情面板 -->
<div class="modal-overlay" id="attachment-modal" style="display:none;">
    <div class="modal" style="width:520px;">
        <div class="modal-header">
            <span class="card-title" id="att-modal-title">附件详情</span>
            <button type="button" class="modal-close" onclick="wp_close_attachment()">×</button>
        </div>
        <div class="modal-body">
            <div id="att-preview" style="text-align:center; margin-bottom:16px;"></div>
            <table class="data-table">
                <tbody>
                    <tr><td style="width:100px; font-weight:600;">附件名称</td><td id="att-name">—</td></tr>
                    <tr><td style="font-weight:600;">文件类型</td><td id="att-mime">—</td></tr>
                    <tr><td style="font-weight:600;">文件大小</td><td id="att-size">—</td></tr>
                    <tr><td style="font-weight:600;">上传时间</td><td id="att-time">—</td></tr>
                </tbody>
            </table>
            <div class="form-group" style="margin-top:16px;">
                <label>链接</label>
                <div style="display:flex; gap:8px;">
                    <input type="text" id="att-url" readonly value="" style="flex:1;">
                    <button type="button" class="btn btn-sm btn-secondary" onclick="wp_copy_att_url()">复制</button>
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="wp_close_attachment()">关闭</button>
            <button type="button" class="btn btn-danger" id="att-delete-btn" onclick="return false;">删除</button>
        </div>
    </div>
</div>

<!-- 转存设置面板 -->
<div class="modal-overlay" id="transload-settings-modal" style="display:none;">
    <div class="modal" style="width:460px;">
        <div class="modal-header">
            <span class="card-title">转存设置</span>
            <button type="button" class="modal-close" onclick="wp_close_transload_settings()">×</button>
        </div>
        <form method="post" action="">
            <div class="modal-body">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="save_transload_folder">
                <div class="form-group">
                    <label>转存文件的保存位置</label>
                    <select name="transload_folder_id">
                        <option value="0" <?php echo $transloadFolderId === 0 ? 'selected' : ''; ?>>自动使用「转存文件」文件夹</option>
                        <?php foreach ($folders as $f): ?>
                            <option value="<?php echo (int)$f['id']; ?>" <?php echo $transloadFolderId === (int)$f['id'] ? 'selected' : ''; ?>><?php echo e($f['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="hint">文章、封面或编辑器里的图床图片点击「转存」后，会下载到这里。未设置或文件夹被删除时，会自动创建并使用「转存文件」文件夹。</span>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="wp_close_transload_settings()">取消</button>
                <button type="submit" class="btn btn-primary">保存设置</button>
            </div>
        </form>
    </div>
</div>

<!-- 新建文件夹面板 -->
<div class="modal-overlay" id="folder-modal" style="display:none;">
    <div class="modal" style="width:400px;">
        <div class="modal-header">
            <span class="card-title">新建文件夹</span>
            <button type="button" class="modal-close" onclick="wp_close_folder()">×</button>
        </div>
        <form method="post" action="">
            <div class="modal-body">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="create_folder">
                <div class="form-group">
                    <label>文件夹名称</label>
                    <input type="text" name="folder_name" placeholder="例如：图片、压缩包" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="wp_close_folder()">取消</button>
                <button type="submit" class="btn btn-primary">创建</button>
            </div>
        </form>
    </div>
</div>
<?php
$content = ob_get_clean();
admin_render_content($content);
