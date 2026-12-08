<?php
/**
 * 友情链接管理：前台设置 / 链接分类 / 链接列表 / 添加链接
 */

declare(strict_types=1);

use App\Models\Link;
use App\Models\Setting;
use App\Core\Csrf;
use App\Core\Upload;

$pageTitle = '友情链接';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        flash('error', 'CSRF 校验失败。');
        redirect('admin/index.php?page=links');
    }
    $action = $_POST['action'] ?? '';
    $backTab = 'list';

    if ($action === 'create_cat' || $action === 'update_cat') {
        $backTab = 'categories';
        $name = trim((string)($_POST['cat_name'] ?? ''));
        $id = (int)($_POST['cat_id'] ?? 0);
        if ($name === '') {
            flash('error', '请填写分类名称。');
        } else {
            $data = [
                'name'       => $name,
                'slug'       => Link::uniqueCategorySlug($name, trim((string)($_POST['cat_slug'] ?? '')), $id),
                'type'       => ($_POST['cat_type'] ?? 'normal') === 'rss' ? 'rss' : 'normal',
                'sort_order' => (int)($_POST['cat_sort'] ?? 0),
            ];
            if ($action === 'update_cat') {
                Link::updateCategory($id, $data);
                flash('success', '分类已更新。');
            } else {
                Link::createCategory($data);
                flash('success', '分类已添加。');
            }
        }
    } elseif ($action === 'delete_cat') {
        $backTab = 'categories';
        Link::deleteCategory((int)($_POST['cat_id'] ?? 0));
        flash('success', '分类及其链接已删除。');
    } elseif ($action === 'create_link' || $action === 'update_link') {
        $id = (int)($_POST['link_id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        $url = wp_link_url_safe((string)($_POST['url'] ?? ''));
        $rss = trim((string)($_POST['rss'] ?? ''));
        $avatar = trim((string)($_POST['avatar'] ?? ''));
        if ($avatar !== '' && !preg_match('#^https?://#i', $avatar) && !preg_match('#^[A-Za-z0-9_./-]+$#', $avatar)) {
            $avatar = '';
        }
        $uploadError = '';
        if (isset($_FILES['avatar_file']) && ($_FILES['avatar_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $upload = Upload::file($_FILES['avatar_file'], 'images');
            if ($upload['success']) {
                $avatar = $upload['path'];
            } else {
                $uploadError = $upload['error'] ?? '头像上传失败。';
            }
        }
        if ($uploadError !== '') {
            flash('error', $uploadError);
        } elseif ($name === '') {
            flash('error', '请填写网站名称。');
        } elseif ($url === '') {
            flash('error', '请填写有效的网站地址（http/https）。');
        } else {
            $data = [
                'category_id' => (int)($_POST['category_id'] ?? 0),
                'name'        => $name,
                'url'         => $url,
                'description' => mb_substr(trim((string)($_POST['description'] ?? '')), 0, 200),
                'avatar'      => $avatar,
                'rss'         => $rss !== '' ? wp_link_url_safe($rss) : '',
                'status'      => in_array($_POST['status'] ?? '', ['approved', 'pending', 'rejected'], true) ? $_POST['status'] : 'pending',
                'sort_order'  => (int)($_POST['sort_order'] ?? 0),
            ];
            if ($action === 'update_link') {
                Link::update($id, $data);
                flash('success', '链接已更新。');
            } else {
                Link::create($data);
                flash('success', '链接已添加。');
            }
        }
    } elseif ($action === 'approve') {
        Link::update((int)($_POST['link_id'] ?? 0), ['status' => 'approved']);
        flash('success', '链接已通过审核，并已在前台显示。');
    } elseif ($action === 'reject') {
        Link::update((int)($_POST['link_id'] ?? 0), ['status' => 'rejected']);
        flash('success', '链接已拒绝。');
    } elseif ($action === 'delete_link') {
        Link::delete((int)($_POST['link_id'] ?? 0));
        flash('success', '链接已删除。');
    } elseif ($action === 'save_settings') {
        $backTab = 'settings';
        Setting::save([
            'links_show_nav'   => isset($_POST['links_show_nav']) ? '1' : '0',
            'links_apply_open' => isset($_POST['links_apply_open']) ? '1' : '0',
            'links_intro'      => mb_substr(trim((string)($_POST['links_intro'] ?? '')), 0, 500),
        ]);
        flash('success', '友情链接设置已保存。');
    }
    redirect('admin/index.php?page=links&tab=' . $backTab);
}

$categories = Link::categories();
$statusFilter = (string)($_GET['status'] ?? 'all');
$linkList = Link::all($statusFilter);
$editingLink = isset($_GET['edit_link']) ? Link::find((int)$_GET['edit_link']) : null;
$pendingCount = Link::pendingCount();
$tab = (string)($_GET['tab'] ?? 'list');
if ($editingLink) {
    $tab = 'add';
}
if (!in_array($tab, ['settings', 'categories', 'list', 'add'], true)) {
    $tab = 'list';
}

$topbarAction = '<a href="' . url('admin/index.php?page=links&tab=add') . '" class="btn btn-sm btn-primary">+ 添加链接</a>';

ob_start();
?>
<div class="card">
    <div class="theme-tabs">
        <a href="<?php echo url('admin/index.php?page=links&tab=settings'); ?>" class="theme-tab <?php echo $tab === 'settings' ? 'active' : ''; ?>"><?php echo wp_icon_svg('settings', 15); ?> 前台设置</a>
        <a href="<?php echo url('admin/index.php?page=links&tab=categories'); ?>" class="theme-tab <?php echo $tab === 'categories' ? 'active' : ''; ?>"><?php echo wp_icon_svg('category', 15); ?> 链接分类</a>
        <a href="<?php echo url('admin/index.php?page=links&tab=list'); ?>" class="theme-tab <?php echo $tab === 'list' ? 'active' : ''; ?>"><?php echo wp_icon_svg('list', 15); ?> 链接列表<?php echo $pendingCount > 0 ? '（' . $pendingCount . '）' : ''; ?></a>
        <a href="<?php echo url('admin/index.php?page=links&tab=add'); ?>" class="theme-tab <?php echo $tab === 'add' ? 'active' : ''; ?>"><?php echo wp_icon_svg('plus', 15); ?> 添加链接</a>
    </div>

    <?php if ($tab === 'settings'): ?>
        <h3 class="links-admin-title">前台设置</h3>
        <p class="hint">控制顶部导航入口、申请表单以及友情链接页面的说明文字。</p>
        <form method="post" action="">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="save_settings">
            <div class="form-group">
                <label class="switch-field">
                    <span class="switch-field-label">在顶部导航显示「友情链接」入口</span>
                    <span class="switch"><input type="checkbox" name="links_show_nav" value="1"<?php echo setting('links_show_nav', '1') === '1' ? ' checked' : ''; ?>><span class="switch-track"></span></span>
                </label>
            </div>
            <div class="form-group">
                <label class="switch-field">
                    <span class="switch-field-label">开放「申请友链」表单</span>
                    <span class="switch"><input type="checkbox" name="links_apply_open" value="1"<?php echo setting('links_apply_open', '1') === '1' ? ' checked' : ''; ?>><span class="switch-track"></span></span>
                </label>
            </div>
            <div class="form-group">
                <label>页面说明</label>
                <textarea name="links_intro" rows="3" placeholder="例如：欢迎交换友链，请先添加本站。"><?php echo e(setting('links_intro', '')); ?></textarea>
            </div>
            <button type="submit" class="btn btn-primary"><?php echo wp_icon_svg('device-floppy', 15); ?> 保存设置</button>
        </form>

    <?php elseif ($tab === 'categories'): ?>
        <h3 class="links-admin-title">链接分类</h3>
        <form method="post" action="" class="form-row" style="align-items:flex-end;gap:12px;flex-wrap:wrap;">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="create_cat">
            <div class="form-group" style="flex:2;margin:0;">
                <label>分类名称</label>
                <input type="text" name="cat_name" placeholder="例如：技术" required>
            </div>
            <div class="form-group" style="flex:2;margin:0;">
                <label>别名（可选）</label>
                <input type="text" name="cat_slug" placeholder="留空自动生成">
            </div>
            <div class="form-group" style="flex:2;margin:0;">
                <label>类型</label>
                <select name="cat_type">
                    <option value="normal">普通链接</option>
                    <option value="rss">动态（显示 RSS）</option>
                </select>
            </div>
            <div class="form-group" style="width:90px;margin:0;">
                <label>排序</label>
                <input type="number" name="cat_sort" value="0">
            </div>
            <button type="submit" class="btn btn-primary"><?php echo wp_icon_svg('plus', 15); ?> 添加分类</button>
        </form>

        <?php if ($categories): ?>
        <div class="table-wrap" style="margin-top:14px;">
            <table class="data-table">
                <thead><tr><th>名称</th><th>别名</th><th>类型</th><th>链接数</th><th>排序</th><th>操作</th></tr></thead>
                <tbody>
                <?php foreach ($categories as $c): ?>
                    <tr>
                        <td>
                            <form method="post" action="" style="display:flex;gap:8px;align-items:center;">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="update_cat">
                                <input type="hidden" name="cat_id" value="<?php echo (int)$c['id']; ?>">
                                <input type="text" name="cat_name" value="<?php echo e($c['name']); ?>" style="width:140px;">
                                <input type="hidden" name="cat_slug" value="<?php echo e($c['slug']); ?>">
                                <input type="hidden" name="cat_type" value="<?php echo e($c['type']); ?>">
                                <input type="hidden" name="cat_sort" value="<?php echo (int)$c['sort_order']; ?>">
                                <button type="submit" class="btn btn-sm btn-secondary"><?php echo wp_icon_svg('edit', 15); ?> 重命名</button>
                            </form>
                        </td>
                        <td><code><?php echo e($c['slug']); ?></code></td>
                        <td><?php echo $c['type'] === 'rss' ? '<span class="badge badge-blue">动态 RSS</span>' : '普通'; ?></td>
                        <td><?php echo (int)$c['link_count']; ?></td>
                        <td><?php echo (int)$c['sort_order']; ?></td>
                        <td class="actions">
                            <form method="post" action="" onsubmit="return wp_confirm('删除该分类及其下全部链接？');" style="display:inline;">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="delete_cat">
                                <input type="hidden" name="cat_id" value="<?php echo (int)$c['id']; ?>">
                                <button type="submit" class="btn btn-sm btn-danger"><?php echo wp_icon_svg('trash', 15); ?> 删除</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
            <p class="hint" style="margin-top:14px;">还没有分类，先添加「技术」「生活」「动态」等分类。</p>
        <?php endif; ?>

    <?php elseif ($tab === 'add'): ?>
        <h3 class="links-admin-title"><?php echo $editingLink ? '编辑链接' : '添加链接'; ?></h3>
        <form method="post" action="" enctype="multipart/form-data">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="<?php echo $editingLink ? 'update_link' : 'create_link'; ?>">
            <?php if ($editingLink): ?><input type="hidden" name="link_id" value="<?php echo (int)$editingLink['id']; ?>"><?php endif; ?>
            <div class="form-row">
                <div class="form-group" style="flex:2;">
                    <label>网站名称</label>
                    <input type="text" name="name" value="<?php echo e($editingLink['name'] ?? ''); ?>" required>
                </div>
                <div class="form-group" style="flex:3;">
                    <label>网站地址</label>
                    <input type="url" name="url" value="<?php echo e($editingLink['url'] ?? ''); ?>" placeholder="https://" required>
                </div>
                <div class="form-group" style="flex:2;">
                    <label>所属分类</label>
                    <select name="category_id">
                        <option value="0">未分类</option>
                        <?php foreach ($categories as $c): ?>
                            <option value="<?php echo (int)$c['id']; ?>"<?php echo (int)($editingLink['category_id'] ?? 0) === (int)$c['id'] ? ' selected' : ''; ?>><?php echo e($c['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group" style="flex:3;">
                    <label>介绍</label>
                    <input type="text" name="description" value="<?php echo e($editingLink['description'] ?? ''); ?>" placeholder="一句话介绍">
                </div>
                <div class="form-group" style="flex:3;">
                    <label>RSS 地址（可选）</label>
                    <input type="url" name="rss" value="<?php echo e($editingLink['rss'] ?? ''); ?>" placeholder="https://example.com/feed">
                </div>
                <div class="form-group" style="flex:2;">
                    <label>状态</label>
                    <select name="status">
                        <?php foreach (['approved' => '已通过', 'pending' => '待审核', 'rejected' => '已拒绝'] as $value => $label): ?>
                            <option value="<?php echo $value; ?>"<?php echo ($editingLink['status'] ?? 'approved') === $value ? ' selected' : ''; ?>><?php echo $label; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="width:90px;">
                    <label>排序</label>
                    <input type="number" name="sort_order" value="<?php echo (int)($editingLink['sort_order'] ?? 0); ?>">
                </div>
            </div>
            <?php
            $currentAvatar = trim((string)($editingLink['avatar'] ?? ''));
            $currentAvatarUrl = $currentAvatar !== '' ? (preg_match('#^https?://#i', $currentAvatar) ? $currentAvatar : url($currentAvatar)) : '';
            ?>
            <div class="form-group">
                <label>头像 / Logo</label>
                <div class="link-avatar-field">
                    <span class="link-avatar-preview" id="link-avatar-preview"<?php echo $currentAvatarUrl === '' ? ' style="display:none;"' : ''; ?>>
                        <img src="<?php echo e($currentAvatarUrl); ?>" alt="">
                    </span>
                    <input type="text" id="link-avatar" name="avatar" value="<?php echo e($currentAvatar); ?>" placeholder="头像地址，留空自动获取网站图标">
                    <button type="button" class="btn btn-sm btn-secondary" onclick="wp_link_pick_avatar()"><?php echo wp_icon_svg('folder-open', 15); ?> 附件库</button>
                    <button type="button" class="btn btn-sm btn-secondary" onclick="wp_link_clear_avatar()"><?php echo wp_icon_svg('trash', 15); ?> 删除</button>
                </div>
                <div class="link-avatar-upload">
                    <input type="file" name="avatar_file" accept="image/*">
                    <span class="hint">可直接上传图片，或用「附件库」选择，也可粘贴图床链接。</span>
                </div>
            </div>
            <button type="submit" class="btn btn-primary"><?php echo wp_icon_svg('device-floppy', 15); ?> <?php echo $editingLink ? '保存链接' : '添加链接'; ?></button>
            <?php if ($editingLink): ?>
                <a href="<?php echo url('admin/index.php?page=links&tab=list'); ?>" class="btn btn-secondary">取消</a>
            <?php endif; ?>
        </form>

    <?php else: ?>
        <div class="links-list-head">
            <h3 class="links-admin-title">链接列表</h3>
            <div class="filter-tabs" style="display:flex;gap:6px;">
                <?php foreach (['all' => '全部', 'pending' => '待审核', 'approved' => '已通过', 'rejected' => '已拒绝'] as $key => $label): ?>
                    <a href="<?php echo url('admin/index.php?page=links&tab=list&status=' . $key); ?>" class="btn btn-sm <?php echo $statusFilter === $key ? 'btn-primary' : 'btn-secondary'; ?>"><?php echo $label; ?></a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($linkList): ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>网站</th><th>地址</th><th>分类</th><th>RSS</th><th>状态</th><th>操作</th></tr></thead>
                <tbody>
                <?php foreach ($linkList as $l): ?>
                    <?php $rowAvatar = wp_link_avatar_url($l); ?>
                    <tr>
                        <td>
                            <div class="link-row-site">
                                <span class="link-row-logo">
                                    <?php if ($rowAvatar !== ''): ?><img src="<?php echo e($rowAvatar); ?>" alt="" loading="lazy"><?php endif; ?>
                                </span>
                                <span>
                                    <?php echo e($l['name']); ?>
                                    <?php if ($l['description']): ?><div class="hint"><?php echo e($l['description']); ?></div><?php endif; ?>
                                </span>
                            </div>
                        </td>
                        <td><a href="<?php echo e($l['url']); ?>" target="_blank" rel="noopener nofollow"><?php echo e($l['url']); ?></a></td>
                        <td><?php echo e($l['category_name'] ?? '未分类'); ?></td>
                        <td><?php echo $l['rss'] !== '' ? '<span class="badge badge-blue">有</span>' : '—'; ?></td>
                        <td>
                            <?php if ($l['status'] === 'approved'): ?>
                                <span class="badge badge-green">已通过</span>
                            <?php elseif ($l['status'] === 'rejected'): ?>
                                <span class="badge badge-gray">已拒绝</span>
                            <?php else: ?>
                                <span class="badge badge-orange">待审核</span>
                            <?php endif; ?>
                        </td>
                        <td class="actions">
                            <?php if ($l['status'] !== 'approved'): ?>
                            <form method="post" action="" style="display:inline;">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="approve">
                                <input type="hidden" name="link_id" value="<?php echo (int)$l['id']; ?>">
                                <button type="submit" class="btn btn-sm btn-primary"><?php echo wp_icon_svg('check', 15); ?> 通过</button>
                            </form>
                            <?php endif; ?>
                            <?php if ($l['status'] !== 'rejected'): ?>
                            <form method="post" action="" style="display:inline;">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="reject">
                                <input type="hidden" name="link_id" value="<?php echo (int)$l['id']; ?>">
                                <button type="submit" class="btn btn-sm btn-secondary"><?php echo wp_icon_svg('x', 15); ?> 拒绝</button>
                            </form>
                            <?php endif; ?>
                            <a href="<?php echo url('admin/index.php?page=links&tab=add&edit_link=' . (int)$l['id']); ?>" class="btn btn-sm btn-secondary"><?php echo wp_icon_svg('edit', 15); ?> 编辑</a>
                            <form method="post" action="" onsubmit="return wp_confirm('删除该链接？');" style="display:inline;">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="delete_link">
                                <input type="hidden" name="link_id" value="<?php echo (int)$l['id']; ?>">
                                <button type="submit" class="btn btn-sm btn-danger"><?php echo wp_icon_svg('trash', 15); ?> 删除</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
            <p class="hint">暂无链接。</p>
        <?php endif; ?>
    <?php endif; ?>
</div>

<script>
function wp_link_sync_avatar(url) {
    var input = document.getElementById('link-avatar');
    var preview = document.getElementById('link-avatar-preview');
    if (input) { input.value = url || ''; }
    if (preview) {
        if (url) {
            preview.style.display = '';
            var img = preview.querySelector('img');
            if (img) { img.src = url; }
        } else {
            preview.style.display = 'none';
        }
    }
}
function wp_link_pick_avatar() {
    wp_open_media_picker(function (url) { wp_link_sync_avatar(url); });
}
function wp_link_clear_avatar() {
    wp_link_sync_avatar('');
}
</script>
<?php
$content = ob_get_clean();
admin_render_content($content);
