<?php
/**
 * 分类管理
 */

declare(strict_types=1);

use App\Models\Category;
use App\Core\Csrf;
use App\Core\Upload;

$pageTitle = '分类';

// 处理操作
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        flash('error', 'CSRF 校验失败。');
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'set_cover' && (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest')) {
            header('Content-Type: application/json; charset=utf-8');
            $id = (int)($_POST['id'] ?? 0);
            $category = Category::find($id);
            if (!$category) {
                echo json_encode(['ok' => false, 'error' => '分类不存在'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $cover = trim((string)($_POST['cover'] ?? ''));
            Category::update($id, ['cover' => $cover]);
            $coverUrl = $cover !== '' ? (preg_match('#^https?://#i', $cover) ? $cover : url($cover)) : '';
            echo json_encode(['ok' => true, 'cover' => $cover, 'cover_url' => $coverUrl], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($action === 'create' || $action === 'update') {
            $id = (int)($_POST['id'] ?? 0);
            $current = $action === 'update' ? Category::find($id) : null;
            $name = trim($_POST['name'] ?? '');
            $cover = trim($_POST['cover'] ?? ($current['cover'] ?? ''));
            $uploadError = '';
            if (isset($_FILES['cover_file']) && ($_FILES['cover_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $upload = Upload::file($_FILES['cover_file'], 'images');
                if ($upload['success']) {
                    $cover = $upload['path'];
                } else {
                    $uploadError = $upload['error'] ?? '封面上传失败。';
                }
            }
            if ($uploadError !== '') {
                flash('error', $uploadError);
            } elseif ($name === '') {
                flash('error', '请填写分类名称。');
            } else {
                $data = [
                    'name' => $name,
                    'slug' => Category::uniqueSlug($name, trim($_POST['slug'] ?? ''), $id),
                    'description' => trim($_POST['description'] ?? ''),
                    'cover' => $cover,
                ];
                if ($action === 'update' && $current) {
                    Category::update($id, $data);
                    flash('success', '分类已更新。');
                } else {
                    Category::create($data);
                    flash('success', '分类已添加，访问地址为 /category/' . $data['slug'] . '。');
                }
            }
        } elseif ($action === 'delete') {
            Category::delete((int)($_POST['id'] ?? 0));
            flash('success', '分类已删除（其下文章已归为未分类）。');
        }
    }
    redirect('admin/index.php?page=categories');
}

$categories = Category::all();
$editing = isset($_GET['edit']) ? Category::find((int)$_GET['edit']) : null;

// 顶栏主操作按钮
$topbarAction = '<button type="button" class="btn btn-sm btn-primary" onclick="wp_toggle_add_category()">+ 新建分类</button>';

ob_start();
?>
<div class="card" id="add-category-card" style="<?php echo $editing ? '' : 'display:none;'; ?>">
    <div class="card-header">
        <span class="card-title"><?php echo $editing ? '编辑分类' : '新建分类'; ?></span>
        <button type="button" class="btn btn-sm btn-secondary" onclick="wp_toggle_add_category()">收起</button>
    </div>
    <form method="post" action="" enctype="multipart/form-data">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="<?php echo $editing ? 'update' : 'create'; ?>">
        <?php if ($editing): ?><input type="hidden" name="id" value="<?php echo $editing['id']; ?>"><?php endif; ?>
        <div class="form-row">
            <div class="form-group" style="flex:2;">
                <label>名称</label>
                <input type="text" name="name" value="<?php echo e($editing['name'] ?? ''); ?>" required>
            </div>
            <div class="form-group" style="flex:2;">
                <label>别名 (slug)</label>
                <input type="text" name="slug" value="<?php echo e($editing['slug'] ?? ''); ?>" placeholder="留空自动生成">
                <div class="hint">保存后可通过 /category/别名 访问，并能作为自定义菜单链接。</div>
            </div>
            <div class="form-group" style="flex:3;">
                <label>描述</label>
                <input type="text" name="description" value="<?php echo e($editing['description'] ?? ''); ?>">
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label>分类封面地址</label>
                <input type="text" name="cover" value="<?php echo e($editing['cover'] ?? ''); ?>" placeholder="https://... 或上传下方图片">
            </div>
            <div class="form-group">
                <label>上传分类封面</label>
                <input type="file" name="cover_file" accept="image/*">
            </div>
        </div>
        <button type="submit" class="btn btn-primary"><?php echo $editing ? '保存' : '添加'; ?></button>
    </form>
</div>

<div class="card">
    <div class="card-header"><span class="card-title">全部分类</span></div>
    <?php if ($categories): ?>
    <div class="table-wrap">
        <table class="data-table">
            <thead><tr><th>封面</th><th>名称</th><th>别名 / 前台地址</th><th>描述</th><th>文章数</th><th>操作</th></tr></thead>
            <tbody>
            <?php foreach ($categories as $c): ?>
                <tr data-category-id="<?php echo $c['id']; ?>">
                    <td class="col-cover">
                        <div class="col-cover-box<?php echo empty($c['cover']) ? ' is-empty' : ''; ?>">
                            <?php if (!empty($c['cover'])): ?>
                                <img src="<?php echo e(preg_match('#^https?://#i', $c['cover']) ? $c['cover'] : url($c['cover'])); ?>" alt="<?php echo e($c['name']); ?>封面" loading="lazy">
                            <?php endif; ?>
                            <button type="button" class="col-cover-dots" onclick="wp_posts_cover_menu(event, this)" title="封面操作" aria-label="封面操作">
                                <svg viewBox="0 0 24 24" width="14" height="14"><path fill="currentColor" d="M12 8a2 2 0 1 0 0-4 2 2 0 0 0 0 4zm0 2a2 2 0 1 0 0 4 2 2 0 0 0 0-4zm0 6a2 2 0 1 0 0 4 2 2 0 0 0 0-4z"/></svg>
                            </button>
                            <button type="button" class="col-cover-empty" onclick="wp_posts_cover_menu(event, this)" title="选择封面" aria-label="选择封面"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path fill="currentColor" fill-rule="evenodd" d="M12 2c5.523 0 10 4.477 10 10s-4.477 10-10 10S2 17.523 2 12S6.477 2 12 2m0 5a1 1 0 0 0-1 1v3H8a1 1 0 1 0 0 2h3v3a1 1 0 1 0 2 0v-3h3a1 1 0 1 0 0-2h-3V8a1 1 0 0 0-1-1"/></svg></button>
                            <div class="dropdown-menu col-cover-menu">
                                <button type="button" class="dropdown-item" onclick="wp_category_cover_action('upload', <?php echo $c['id']; ?>)">上传</button>
                                <button type="button" class="dropdown-item" onclick="wp_category_cover_action('library', <?php echo $c['id']; ?>)">附件库</button>
                                <button type="button" class="dropdown-item cover-transload" style="display:none;" onclick="wp_category_cover_action('transload', <?php echo $c['id']; ?>)">转存</button>
                                <button type="button" class="dropdown-item" onclick="wp_category_cover_action('link', <?php echo $c['id']; ?>)">链接</button>
                                <button type="button" class="dropdown-item danger" data-cover-delete onclick="wp_category_cover_action('delete', <?php echo $c['id']; ?>)">删除</button>
                            </div>
                        </div>
                        <?php if (!empty($c['cover'])): ?>
                            <div class="theme-cover-preview" aria-hidden="true"><img src="<?php echo e(preg_match('#^https?://#i', $c['cover']) ? $c['cover'] : url($c['cover'])); ?>" alt="" loading="lazy"></div>
                        <?php endif; ?>
                    </td>
                    <td><?php echo e($c['name']); ?> <a href="<?php echo url('category/' . rawurlencode($c['slug'])); ?>" target="_blank" class="go-front" title="打开前台分类"><svg viewBox="0 0 24 24" width="13" height="13"><path fill="currentColor" d="M14 3h7v7h-2V6.41l-9.29 9.3-1.42-1.42 9.3-9.29H14V3zM5 5h6v2H7v10h10v-4h2v6H5V5z"/></svg></a></td>
                    <td><a href="<?php echo url('category/' . rawurlencode($c['slug'])); ?>" target="_blank" title="打开分类前台"><code><?php echo e($c['slug']); ?></code></a></td>
                    <td><?php echo e($c['description'] ?? ''); ?></td>
                    <td><?php echo $c['post_count']; ?></td>
                    <td class="actions">
                        <div class="dropdown">
                            <button type="button" class="icon-btn dots-btn" onclick="wp_toggle_dropdown(this)" title="更多操作">
                                <svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M12 8a2 2 0 1 0 0-4 2 2 0 0 0 0 4zm0 2a2 2 0 1 0 0 4 2 2 0 0 0 0-4zm0 6a2 2 0 1 0 0 4 2 2 0 0 0 0-4z"/></svg>
                            </button>
                            <div class="dropdown-menu">
                                <a href="<?php echo url('admin/index.php?page=categories&edit=' . $c['id']); ?>" class="dropdown-item">编辑</a>
                                <form method="post" action="">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo $c['id']; ?>">
                                    <button type="submit" class="dropdown-item danger" onclick="return wp_confirm('删除分类后，其下文章将归为未分类。确定删除？')">删除</button>
                                </form>
                            </div>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
        <div class="empty"><p>还没有分类。</p></div>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
admin_render_content($content);
