<?php
/**
 * 菜单管理（含拖拽排序）
 */

declare(strict_types=1);

use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Category;
use App\Models\Page;
use App\Core\Csrf;

$pageTitle = '菜单';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        // AJAX 请求返回 JSON，普通请求 flash
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest') {
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'error' => 'CSRF 校验失败']);
            exit;
        }
        flash('error', 'CSRF 校验失败。');
    } else {
        $action = $_POST['action'] ?? '';

        // AJAX 拖拽排序
        if ($action === 'reorder') {
            header('Content-Type: application/json');
            $data = json_decode($_POST['order'] ?? '[]', true);
            if (is_array($data)) {
                MenuItem::reorder($data);
                echo json_encode(['ok' => true]);
            } else {
                echo json_encode(['ok' => false, 'error' => '数据格式错误']);
            }
            exit;
        }

        if ($action === 'add_menu') {
            $name = trim($_POST['name'] ?? '');
            if ($name) {
                $slug = 'menu-' . time();
                $newId = Menu::create(['name' => $name, 'slug' => $slug]);
                flash('success', '菜单已创建。');
                redirect('admin/index.php?page=menus&menu=' . $newId);
            }
            flash('error', '菜单名称不能为空。');
        } elseif ($action === 'delete_menu') {
            Menu::delete((int)($_POST['menu_id'] ?? 0));
            flash('success', '菜单已删除。');
        } elseif ($action === 'add_item') {
            $menuId = (int)($_POST['menu_id'] ?? 0);
            $title = trim($_POST['title'] ?? '');
            $url = trim($_POST['url'] ?? '#');
            if ($title !== '') {
                MenuItem::create([
                    'menu_id' => $menuId,
                    'parent_id' => (int)($_POST['parent_id'] ?? 0),
                    'title' => $title,
                    'url' => $url ?: '#',
                    'type' => $_POST['type'] ?? 'custom',
                    'target' => $_POST['target'] ?? '_self',
                    'sort_order' => (int)($_POST['sort_order'] ?? 0),
                ]);
                flash('success', '菜单项已添加。');
            }
        } elseif ($action === 'update_item') {
            $itemId = (int)($_POST['item_id'] ?? 0);
            $title = trim($_POST['title'] ?? '');
            if ($itemId > 0 && $title !== '') {
                MenuItem::update($itemId, [
                    'title' => $title,
                    'url' => trim($_POST['url'] ?? '') ?: '#',
                    'target' => ($_POST['target'] ?? '_self') === '_blank' ? '_blank' : '_self',
                ]);
                flash('success', '菜单项已更新。');
            }
        } elseif ($action === 'delete_item') {
            MenuItem::delete((int)($_POST['item_id'] ?? 0));
            flash('success', '菜单项已删除。');
        }
    }
    if (!isset($_POST['action']) || $_POST['action'] !== 'reorder') {
        redirect('admin/index.php?page=menus&menu=' . ($_POST['menu_id'] ?? ''));
    }
}

$menus = Menu::all();
$currentMenuId = isset($_GET['menu']) ? (int)$_GET['menu'] : ($menus[0]['id'] ?? 0);
$items = $currentMenuId ? MenuItem::tree($currentMenuId) : [];
$categories = Category::all();
$pages = Page::all('published');

// 顶栏按钮
$topbarAction = '<button type="button" class="btn btn-sm btn-primary" onclick="wp_toggle_card(\'add-menu-card\')">+ 新建菜单</button>';

ob_start();
?>
<div class="menu-manager">
    <!-- 新建菜单表单（默认隐藏，顶栏按钮触发） -->
    <div class="card" id="add-menu-card" style="display:none;">
        <form method="post" action="">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="add_menu">
            <div class="form-row" style="align-items:flex-end;">
                <div class="form-group" style="margin-bottom:0;">
                    <label>菜单名称</label>
                    <input type="text" name="name" placeholder="例如：页脚菜单" required>
                </div>
                <div class="form-group" style="margin-bottom:0; flex:0 0 auto;">
                    <button type="submit" class="btn btn-primary">创建菜单</button>
                </div>
            </div>
        </form>
    </div>

    <?php if ($currentMenuId): ?>
        <div class="card">
            <div class="card-header">
                <div class="menu-tab-bar">
                    <span class="card-title">菜单项</span>
                    <span class="menu-tab-divider"></span>
                    <?php foreach ($menus as $m): ?>
                        <a href="<?php echo url('admin/index.php?page=menus&menu=' . $m['id']); ?>"
                           class="menu-tab <?php echo $currentMenuId === (int)$m['id'] ? 'active' : ''; ?>">
                            <?php echo e($m['name']); ?>
                        </a>
                    <?php endforeach; ?>
                </div>
                <div class="header-actions">
                    <button type="button" class="btn btn-sm btn-secondary" onclick="wp_toggle_card('add-item-card')">+ 添加菜单项</button>
                    <form method="post" action="" style="display:inline;" onsubmit="return wp_confirm('删除菜单将同时删除其下所有菜单项，确定？')">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="delete_menu">
                        <input type="hidden" name="menu_id" value="<?php echo $currentMenuId; ?>">
                        <button type="submit" class="btn btn-sm btn-danger">删除菜单</button>
                    </form>
                </div>
            </div>

                <!-- 添加菜单项表单（默认隐藏） -->
                <div id="add-item-card" style="display:none; margin-bottom:16px; padding:16px; border:1px solid #eee; border-radius:8px; background:#fafafa;">
                    <form method="post" action="">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="add_item">
                        <input type="hidden" name="menu_id" value="<?php echo $currentMenuId; ?>">
                        <div class="form-row">
                            <div class="form-group">
                                <label>标题</label>
                                <input type="text" name="title" placeholder="菜单显示文字" required>
                            </div>
                            <div class="form-group">
                                <label>链接类型</label>
                                <select name="type" id="item-type" onchange="wp_menu_type_change()">
                                    <option value="custom">自定义链接</option>
                                    <option value="category">分类</option>
                                    <option value="page">页面</option>
                                </select>
                            </div>
                        </div>
                        <div class="form-group" id="url-group">
                            <label>链接地址</label>
                            <input type="text" name="url" placeholder="https:// 或 /">
                        </div>
                        <div class="form-group" id="object-group" style="display:none;">
                            <label>选择对象</label>
                            <select id="object-select">
                                <option value="">请选择</option>
                            </select>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>打开方式</label>
                                <select name="target">
                                    <option value="_self">当前窗口</option>
                                    <option value="_blank">新窗口</option>
                                </select>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm">添加</button>
                    </form>
                </div>

                <!-- 菜单项拖拽排序列表 -->
                <p class="hint" style="margin-bottom:12px;">拖拽菜单项可调整顺序；拖到另一项上可将其变为子菜单。</p>
                <div class="menu-items-sortable" id="menu-items-sortable">
                    <?php if ($items): ?>
                        <?php foreach ($items as $it): ?>
                            <div class="menu-item-row<?php echo $it['depth'] > 0 ? ' is-child' : ''; ?>" data-id="<?php echo $it['id']; ?>" data-parent="<?php echo $it['parent_id']; ?>" data-title="<?php echo e($it['title']); ?>" data-url="<?php echo e($it['url']); ?>" data-target="<?php echo e($it['target']); ?>" draggable="true" style="margin-left:<?php echo (int)$it['depth'] * 26; ?>px;">
                                <span class="drag-handle">⠿</span>
                                <span class="menu-item-title"><?php echo e($it['title']); ?></span>
                                <code class="menu-item-url"><?php echo e($it['url']); ?></code>
                                <span class="badge badge-gray"><?php echo e($it['type']); ?></span>
                                <div class="menu-item-actions">
                                    <button type="button" class="item-dots-btn" onclick="wp_toggle_item_menu(event, <?php echo (int)$it['id']; ?>)" title="更多操作" aria-label="更多操作">
                                        <svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M5 10a2 2 0 1 1 0 4 2 2 0 0 1 0-4zm7 0a2 2 0 1 1 0 4 2 2 0 0 1 0-4zm7 0a2 2 0 1 1 0 4 2 2 0 0 1 0-4z"></path></svg>
                                    </button>
                                    <div class="item-menu" id="item-menu-<?php echo (int)$it['id']; ?>" style="display:none;">
                                        <button type="button" onclick="wp_edit_menu_item(<?php echo (int)$it['id']; ?>)">编辑</button>
                                        <button type="button" class="danger" onclick="wp_delete_menu_item(<?php echo (int)$it['id']; ?>)">删除</button>
                                    </div>
                                    <form method="post" action="" id="item-delete-form-<?php echo (int)$it['id']; ?>" style="display:none;">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="delete_item">
                                        <input type="hidden" name="menu_id" value="<?php echo $currentMenuId; ?>">
                                        <input type="hidden" name="item_id" value="<?php echo $it['id']; ?>">
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="empty"><p>该菜单还没有菜单项，点击「添加菜单项」开始。</p></div>
                    <?php endif; ?>
                </div>
            </div>
        <?php else: ?>
            <div class="card">
                <div class="empty">
                    <p>请先创建一个菜单。</p>
                    <button type="button" class="btn btn-primary btn-sm" onclick="wp_toggle_card('add-menu-card')">+ 新建菜单</button>
                </div>
            </div>
        <?php endif; ?>

    <!-- 菜单项编辑面板 -->
    <?php if ($currentMenuId): ?>
    <div class="item-edit-overlay" id="item-edit-overlay" style="display:none;" onclick="if (event.target === this) { wp_close_item_editor(); }">
        <div class="item-edit-panel" role="dialog" aria-modal="true" aria-label="编辑菜单项">
            <div class="item-edit-head">
                <strong>编辑菜单项</strong>
                <button type="button" class="item-edit-close" onclick="wp_close_item_editor()" aria-label="关闭">×</button>
            </div>
            <form method="post" action="" id="item-edit-form">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="update_item">
                <input type="hidden" name="menu_id" value="<?php echo $currentMenuId; ?>">
                <input type="hidden" name="item_id" id="item-edit-id" value="0">
                <div class="form-group">
                    <label>标题</label>
                    <input type="text" name="title" id="item-edit-title" required>
                </div>
                <div class="form-group">
                    <label>链接地址</label>
                    <input type="text" name="url" id="item-edit-url" placeholder="https:// 或 /">
                </div>
                <div class="form-group">
                    <label>打开方式</label>
                    <select name="target" id="item-edit-target">
                        <option value="_self">当前窗口</option>
                        <option value="_blank">新窗口</option>
                    </select>
                </div>
                <div class="item-edit-foot">
                    <button type="button" class="btn btn-sm btn-secondary" onclick="wp_close_item_editor()">取消</button>
                    <button type="submit" class="btn btn-sm btn-primary">保存</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>
</div>

<script>
// 分类与页面数据（供菜单选择）
var wp_menu_data = {
    category: <?php echo json_encode(array_map(fn($c) => ['id' => $c['id'], 'name' => $c['name'], 'url' => '/category/' . $c['slug']], $categories), JSON_UNESCAPED_UNICODE); ?>,
    page: <?php echo json_encode(array_map(fn($p) => ['id' => $p['id'], 'name' => $p['title'], 'url' => '/page/' . $p['slug']], $pages), JSON_UNESCAPED_UNICODE); ?>
};
function wp_menu_type_change() {
    var type = document.getElementById('item-type').value;
    var urlGroup = document.getElementById('url-group');
    var objGroup = document.getElementById('object-group');
    var select = document.getElementById('object-select');
    if (type === 'custom') {
        urlGroup.style.display = '';
        objGroup.style.display = 'none';
    } else {
        urlGroup.style.display = 'none';
        objGroup.style.display = '';
        var data = wp_menu_data[type] || [];
        select.innerHTML = '<option value="">请选择</option>';
        data.forEach(function (d) {
            var opt = document.createElement('option');
            opt.value = d.id;
            opt.textContent = d.name;
            opt.dataset.url = d.url;
            select.appendChild(opt);
        });
    }
}
document.addEventListener('DOMContentLoaded', function () {
    var select = document.getElementById('object-select');
    if (select) {
        select.addEventListener('change', function () {
            var opt = select.options[select.selectedIndex];
            var urlInput = document.querySelector('#add-item-card input[name="url"]');
            if (opt.dataset.url && urlInput) {
                urlInput.value = opt.dataset.url;
            }
        });
    }
    wp_menu_init_drag();
});

// ===== 拖拽排序 =====
function wp_menu_init_drag() {
    var container = document.getElementById('menu-items-sortable');
    if (!container) return;
    var dragged = null;

    function bindRow(row) {
        row.addEventListener('dragstart', function (e) {
            dragged = row;
            row.classList.add('dragging');
            e.dataTransfer.effectAllowed = 'move';
        });
        row.addEventListener('dragend', function () {
            row.classList.remove('dragging');
            container.querySelectorAll('.menu-item-row').forEach(function (r) {
                r.classList.remove('drag-over', 'drag-over-child');
            });
            dragged = null;
        });
        row.addEventListener('dragover', function (e) {
            e.preventDefault();
            if (dragged === row) return;
            var rect = row.getBoundingClientRect();
            var offset = e.clientY - rect.top;
            container.querySelectorAll('.menu-item-row').forEach(function (r) {
                r.classList.remove('drag-over', 'drag-over-child');
            });
            if (offset < rect.height * 0.25) {
                row.classList.add('drag-over');       // 插到前面（同级）
            } else if (offset > rect.height * 0.75) {
                row.classList.add('drag-over-child'); // 插到后面（同级）
            } else {
                row.classList.add('drag-over-child'); // 中间 → 成为其子菜单
            }
        });
        row.addEventListener('drop', function (e) {
            e.preventDefault();
            if (dragged === row) return;
            var rect = row.getBoundingClientRect();
            var offset = e.clientY - rect.top;

            if (offset < rect.height * 0.25) {
                // 插到 row 前面，层级与 row 相同
                row.parentNode.insertBefore(dragged, row);
                wp_set_level(dragged, wp_get_level(row));
            } else if (offset > rect.height * 0.75) {
                // 插到 row 后面，层级与 row 相同
                row.parentNode.insertBefore(dragged, row.nextSibling);
                wp_set_level(dragged, wp_get_level(row));
            } else {
                // 成为 row 的子菜单，插到 row 后面，层级 +1
                row.parentNode.insertBefore(dragged, row.nextSibling);
                wp_set_level(dragged, wp_get_level(row) + 1);
            }
            // 重排：确保子项紧跟父项
            wp_menu_reflow();
            wp_menu_save_order();
        });
    }

    container.querySelectorAll('.menu-item-row').forEach(bindRow);

    container.addEventListener('dragover', function (e) { e.preventDefault(); });
    container.addEventListener('drop', function (e) {
        e.preventDefault();
        if (dragged && e.target === container) {
            container.appendChild(dragged);
            wp_set_level(dragged, 0);
            wp_menu_reflow();
            wp_menu_save_order();
        }
    });
}

function wp_get_level(row) {
    var indent = parseInt(row.style.marginLeft || '0px', 10);
    return Math.max(0, Math.round(indent / 26));
}
function wp_set_level(row, level) {
    row.style.marginLeft = (Math.max(0, level) * 26) + 'px';
}

// 重新排列：把子项移动到父项之后
function wp_menu_reflow() {
    var container = document.getElementById('menu-items-sortable');
    if (!container) return;
    var rows = Array.prototype.slice.call(container.querySelectorAll('.menu-item-row'));
    // 按当前顺序 + 层级，把高一层级的项移到其父项之后
    var result = [];
    var pending = {};
    rows.forEach(function (row) {
        var level = wp_get_level(row);
        result.push(row);
        pending[level] = pending[level] || [];
        pending[level].push(row);
        // 简化：直接按顺序保留，父级通过 save_order 里的扫描推断
    });
    // 实际上 DOM 顺序即最终顺序，父级由 save_order 推断
}

function wp_menu_save_order() {
    var container = document.getElementById('menu-items-sortable');
    if (!container) return;
    var rows = Array.prototype.slice.call(container.querySelectorAll('.menu-item-row'));
    var order = [];
    rows.forEach(function (row, index) {
        var level = wp_get_level(row);
        var parentId = wp_find_parent(rows, index, level);
        order.push({ id: parseInt(row.dataset.id, 10), parent_id: parentId, sort_order: index });
    });

    var token = document.querySelector('#menu-items-sortable input[name="_token"]') || document.querySelector('input[name="_token"]');
    var fd = new FormData();
    fd.append('action', 'reorder');
    fd.append('order', JSON.stringify(order));
    if (token) fd.append('_token', token.value);

    fetch(window.location.href, {
        method: 'POST',
        body: fd,
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (r) { return r.json(); }).then(function (res) {
        if (!res.ok) wp_alert('保存失败');
    }).catch(function () { wp_alert('保存失败'); });
}

function wp_find_parent(rows, currentIndex, currentLevel) {
    if (currentLevel <= 0) return 0;
    for (var i = currentIndex - 1; i >= 0; i--) {
        var indent = parseInt(rows[i].style.marginLeft || '0px', 10);
        var level = Math.max(0, Math.round(indent / 26));
        if (level === currentLevel - 1) {
            return parseInt(rows[i].dataset.id, 10);
        }
    }
    return 0;
}
</script>
<?php
$content = ob_get_clean();
admin_render_content($content);
