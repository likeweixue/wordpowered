<?php
/**
 * 用户管理
 */

declare(strict_types=1);

use App\Models\User;
use App\Models\Role;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;

$pageTitle = '用户管理';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        flash('error', 'CSRF 校验失败。');
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'create') {
            $username = trim($_POST['username'] ?? '');
            $password = $_POST['password'] ?? '';
            $email = trim($_POST['email'] ?? '');
            $role = $_POST['role'] ?? 'subscriber';
            if (User::findByUsername($username)) {
                flash('error', '用户名已存在。');
            } elseif (strlen($password) < 6) {
                flash('error', '密码至少 6 位。');
            } else {
                User::create([
                    'username' => $username,
                    'password' => password_hash($password, PASSWORD_DEFAULT),
                    'nickname' => $_POST['nickname'] ?? $username,
                    'email' => $email,
                    'role' => $role,
                ]);
                flash('success', '用户已创建。');
            }
        } elseif ($action === 'update') {
            $id = (int)($_POST['id'] ?? 0);
            $data = [
                'nickname' => trim($_POST['nickname'] ?? ''),
                'email' => trim($_POST['email'] ?? ''),
                'role' => $_POST['role'] ?? 'subscriber',
            ];
            // 勋章：仅保留存在的勋章 ID
            $allMedalIds = array_map(fn($m) => $m['id'], wp_all_medals());
            $pickedMedals = array_map('strval', (array)($_POST['medals'] ?? []));
            $data['medals'] = json_encode(array_values(array_intersect($pickedMedals, $allMedalIds)), JSON_UNESCAPED_UNICODE);
            if (!empty($_POST['password'])) {
                if (strlen($_POST['password']) < 6) {
                    flash('error', '密码至少 6 位。');
                    redirect('admin/index.php?page=users');
                }
                $data['password'] = password_hash($_POST['password'], PASSWORD_DEFAULT);
            }
            // 不能降级最后一个管理员
            $target = User::find($id);
            if ($target && $target['role'] === 'admin' && Auth::id() === $id && $data['role'] !== 'admin') {
                flash('error', '不能修改自己的管理员权限。');
            } else {
                User::update($id, $data);
                flash('success', '用户已更新。');
            }
        } elseif ($action === 'create_role') {
            $roleName = trim((string)($_POST['role_name'] ?? ''));
            if ($roleName === '') {
                flash('error', '角色名称不能为空。');
            } elseif (mb_strlen($roleName) > 30) {
                flash('error', '角色名称不能超过 30 个字符。');
            } else {
                Role::create($roleName);
                flash('success', '角色已创建。');
            }
        } elseif ($action === 'rename_role') {
            $roleId = (int)($_POST['role_id'] ?? 0);
            $roleName = trim((string)($_POST['role_name'] ?? ''));
            if ($roleId > 0 && $roleName !== '') {
                Role::rename($roleId, $roleName);
                flash('success', '角色已重命名。');
            } else {
                flash('error', '角色名称不能为空。');
            }
        } elseif ($action === 'delete_role') {
            $res = Role::delete((int)($_POST['role_id'] ?? 0));
            if ($res['ok']) {
                flash('success', '角色已删除。');
            } else {
                flash('error', (string)$res['error']);
            }
        } elseif ($action === 'bulk') {
            $bulkIds = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
            $bulkAction = (string)($_POST['bulk_action'] ?? '');
            // 批量操作不处理自己，避免把自己锁在门外
            $bulkIds = array_values(array_diff($bulkIds, [Auth::id()]));
            $roleLabels = Role::labels();
            if (!$bulkIds) {
                flash('error', '请先勾选要操作的用户（不能选择自己）。');
            } elseif ($bulkAction === 'role') {
                $bulkRole = (string)($_POST['bulk_role'] ?? '');
                if (!isset($roleLabels[$bulkRole])) {
                    flash('error', '请选择有效的角色。');
                } else {
                    foreach ($bulkIds as $bulkId) {
                        User::update($bulkId, ['role' => $bulkRole]);
                    }
                    flash('success', '已将 ' . count($bulkIds) . ' 个用户设为「' . $roleLabels[$bulkRole] . '」。');
                }
            } elseif ($bulkAction === 'password') {
                $bulkPassword = (string)($_POST['bulk_password'] ?? '');
                if (strlen($bulkPassword) < 6) {
                    flash('error', '批量密码至少 6 位。');
                } else {
                    $hash = password_hash($bulkPassword, PASSWORD_DEFAULT);
                    foreach ($bulkIds as $bulkId) {
                        User::update($bulkId, ['password' => $hash]);
                    }
                    flash('success', '已重置 ' . count($bulkIds) . ' 个用户的密码。');
                }
            } elseif ($bulkAction === 'logout') {
                $place = implode(',', array_fill(0, count($bulkIds), '?'));
                Database::execute('UPDATE user_sessions SET revoked = 1 WHERE user_id IN (' . $place . ')', $bulkIds);
                flash('success', '已撤销 ' . count($bulkIds) . ' 个用户的登录状态，他们需要重新登录。');
            }
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id === Auth::id()) {
                flash('error', '不能删除自己的账号。');
            } else {
                // 敏感操作：删除用户前按需二次验证
                \App\Core\TwoFactor::requireSensitive(Auth::id(), 'admin/index.php?page=users');
                User::delete($id);
                flash('success', '用户已删除。');
            }
        }
    }
    redirect('admin/index.php?page=users');
}

$users = User::all();
$editing = isset($_GET['edit']) ? User::find((int)$_GET['edit']) : null;

$roleNames = Role::labels();
$allRoles = Role::all();
$roleUserCounts = [];
foreach ($allRoles as $roleRow) {
    $roleUserCounts[(string)$roleRow['slug']] = (int)(\App\Core\Database::fetch(
        'SELECT COUNT(*) AS c FROM users WHERE role = ?',
        [(string)$roleRow['slug']]
    )['c'] ?? 0);
}

// 顶栏主操作按钮
$topbarAction = '<button type="button" class="btn btn-sm btn-primary" onclick="wp_toggle_add_user()">+ 添加用户</button>';

ob_start();
?>
<div class="card" id="add-user-card" style="<?php echo ($editing || isset($_GET['new'])) ? '' : 'display:none;'; ?>">
    <div class="card-header">
        <span class="card-title"><?php echo $editing ? '编辑用户' : '添加用户'; ?></span>
        <button type="button" class="btn btn-sm btn-secondary" onclick="wp_toggle_add_user()">收起</button>
    </div>
    <form method="post" action="">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="<?php echo $editing ? 'update' : 'create'; ?>">
        <?php if ($editing): ?><input type="hidden" name="id" value="<?php echo $editing['id']; ?>"><?php endif; ?>

        <div class="form-row">
            <div class="form-group">
                <label>用户名</label>
                <input type="text" name="username" value="<?php echo e($editing['username'] ?? ''); ?>" <?php echo $editing ? 'disabled' : 'required'; ?>>
            </div>
            <div class="form-group">
                <label>昵称</label>
                <input type="text" name="nickname" value="<?php echo e($editing['nickname'] ?? ''); ?>">
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label>邮箱</label>
                <input type="email" name="email" value="<?php echo e($editing['email'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <label>角色</label>
                <select name="role">
                    <?php foreach ($roleNames as $rk => $rn): ?>
                        <option value="<?php echo $rk; ?>" <?php echo ($editing['role'] ?? 'subscriber') === $rk ? 'selected' : ''; ?>><?php echo $rn; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="form-group">
            <label><?php echo $editing ? '重置密码（留空则不修改）' : '密码'; ?></label>
            <input type="password" name="password" <?php echo $editing ? '' : 'required'; ?> placeholder="<?php echo $editing ? '留空保持原密码' : '至少 6 位'; ?>">
        </div>
        <?php
        $editingMedals = [];
        if ($editing && !empty($editing['medals'])) {
            $decodedMedals = json_decode((string)$editing['medals'], true);
            if (is_array($decodedMedals)) {
                $editingMedals = array_map('strval', $decodedMedals);
            }
        }
        ?>
        <div class="form-group">
            <label>勋章</label>
            <div class="medal-choices">
                <?php foreach (wp_all_medals() as $medalOption): ?>
                    <label class="medal-choice">
                        <input type="checkbox" name="medals[]" value="<?php echo e($medalOption['id']); ?>" <?php echo in_array($medalOption['id'], $editingMedals, true) ? 'checked' : ''; ?>>
                        <img src="<?php echo e(wp_medal_icon_url($medalOption)); ?>" alt="" loading="lazy">
                        <span><?php echo e($medalOption['name']); ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <p class="hint">勋章会显示在前台文章作者信息旁，可同时授予多个。</p>
        </div>
        <button type="submit" class="btn btn-primary"><?php echo $editing ? '保存修改' : '创建用户'; ?></button>
    </form>
</div>

<div class="card" id="role-card" style="display:none;">
    <div class="card-header">
        <span class="card-title">角色管理</span>
        <button type="button" class="btn btn-sm btn-secondary" onclick="wp_toggle_role_card()">收起</button>
    </div>
    <p class="hint" style="margin-bottom:12px;">内置角色（管理员 / 编辑 / 作者 / 普通用户）不可删除；自定义角色可在「系统设置 → 权限」中作为投稿审核角色使用。</p>
    <div class="table-wrap">
        <table class="data-table">
            <thead><tr><th>角色</th><th>标识</th><th>用户数</th><th style="width:320px;">操作</th></tr></thead>
            <tbody>
            <?php foreach ($allRoles as $roleRow): ?>
                <tr>
                    <td><?php echo e((string)$roleRow['name']); ?></td>
                    <td><code><?php echo e((string)$roleRow['slug']); ?></code></td>
                    <td><?php echo (int)($roleUserCounts[(string)$roleRow['slug']] ?? 0); ?></td>
                    <td>
                        <div style="display:flex; gap:6px; align-items:center;">
                            <?php if ((int)$roleRow['is_system'] === 0): ?>
                                <form method="post" action="" style="display:flex; gap:6px; margin:0;">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="rename_role">
                                    <input type="hidden" name="role_id" value="<?php echo (int)$roleRow['id']; ?>">
                                    <input type="text" name="role_name" value="<?php echo e((string)$roleRow['name']); ?>" style="width:130px;">
                                    <button type="submit" class="btn btn-sm btn-secondary">重命名</button>
                                </form>
                                <form method="post" action="" style="margin:0;" onsubmit="return wp_confirm('确定删除该角色吗？')">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="delete_role">
                                    <input type="hidden" name="role_id" value="<?php echo (int)$roleRow['id']; ?>">
                                    <button type="submit" class="btn btn-sm btn-secondary">删除</button>
                                </form>
                            <?php else: ?>
                                <span class="hint">内置角色</span>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <form method="post" action="" class="form-row" style="margin-top:14px;">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="create_role">
        <div class="form-group">
            <label>新角色名称</label>
            <input type="text" name="role_name" placeholder="例如：审核、主管、经理" required maxlength="30">
        </div>
        <div class="form-group" style="align-self:flex-end;">
            <button type="submit" class="btn btn-primary">创建角色</button>
        </div>
    </form>
</div>

<div class="card">
    <div class="card-header">
        <span class="card-title">所有用户（<?php echo count($users); ?>）</span>
        <button type="button" class="btn btn-sm btn-secondary" onclick="wp_toggle_role_card()">角色</button>
    </div>
    <style>
        .users-bulk-bar {
            display: none; align-items: center; gap: 8px; flex-wrap: wrap;
            padding: 10px 12px; margin-bottom: 12px;
            background: var(--cf-sidebar-active); border: 1px solid var(--cf-border);
        }
        .users-bulk-bar.is-active { display: flex; }
        .users-bulk-count { font-size: 13px; color: var(--cf-text-muted); }
        .user-avatar-cell .avatar-circle { width: 30px; height: 30px; font-size: 12px; display: inline-flex; }
        .bulk-modal {
            position: fixed; inset: 0; z-index: 2500; display: none;
            align-items: center; justify-content: center; padding: 16px;
            background: rgba(0, 0, 0, .35);
        }
        .bulk-modal.is-open { display: flex; }
        .bulk-modal-panel {
            width: min(540px, 94vw); background: var(--cf-surface);
            border: 1px solid var(--cf-border); box-shadow: 0 20px 48px rgba(0, 0, 0, .22);
        }
        .bulk-modal-head {
            display: flex; align-items: center; justify-content: space-between;
            padding: 12px 16px; border-bottom: 1px solid var(--cf-border);
        }
        .bulk-modal-head strong { font-size: 15px; }
        .bulk-modal-head button { background: none; border: 0; font-size: 20px; cursor: pointer; color: var(--cf-text-muted); line-height: 1; }
        .bulk-modal-body { padding: 14px 16px; max-height: 62vh; overflow-y: auto; }
        .bulk-modal-body > div { display: none; }
        .bulk-modal-body > div.is-active { display: block; }
        .bulk-modal-foot {
            display: flex; justify-content: flex-end; gap: 8px;
            padding: 12px 16px; border-top: 1px solid var(--cf-border);
        }
        .bulk-user-row {
            display: flex; align-items: center; justify-content: space-between;
            gap: 12px; padding: 7px 0; font-size: 13px;
            border-bottom: 1px dashed var(--cf-border);
        }
        .bulk-user-row:last-child { border-bottom: 0; }
        .bulk-user-role { color: var(--cf-text-muted); font-size: 12px; }
        .bulk-role-box { margin: 10px 0 14px; max-height: 200px; overflow-y: auto; }
    </style>
    <form method="post" action="" id="users-bulk-form">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="bulk">
        <div class="users-bulk-bar" id="users-bulk-bar">
            <span class="users-bulk-count">已选 <strong id="users-selected-count">0</strong> 人</span>
            <button type="button" class="btn btn-sm btn-secondary" onclick="wp_bulk_open('role')">批量设置角色</button>
            <button type="button" class="btn btn-sm btn-secondary" onclick="wp_bulk_open('password')">批量改密码</button>
            <button type="button" class="btn btn-sm btn-secondary" onclick="wp_bulk_open('logout')">批量退出登录</button>
        </div>

        <div class="bulk-modal" id="users-bulk-modal">
            <div class="bulk-modal-panel">
                <div class="bulk-modal-head">
                    <strong id="bulk-modal-title">批量操作</strong>
                    <button type="button" onclick="wp_bulk_close()" aria-label="关闭">×</button>
                </div>
                <div class="bulk-modal-body">
                    <div data-mode="role">
                        <div class="hint">所选用户当前角色：</div>
                        <div class="bulk-role-box" id="bulk-role-list"></div>
                        <label>目标角色</label>
                        <select name="bulk_role" id="bulk-role-select">
                            <?php foreach ($roleNames as $bulkRoleSlug => $bulkRoleName): ?>
                                <option value="<?php echo e($bulkRoleSlug); ?>"><?php echo e($bulkRoleName); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="hint" style="margin-top:8px;">确定后，所选用户的角色都会变成目标角色（不会修改你自己）。</div>
                    </div>
                    <div data-mode="password">
                        <label>新密码</label>
                        <input type="password" name="bulk_password" id="bulk-password" placeholder="至少 6 位" autocomplete="new-password">
                        <div class="hint" style="margin-top:8px;">将对所选用户统一设置该密码（不会修改你自己）。</div>
                    </div>
                    <div data-mode="logout">
                        <p style="margin:0 0 10px;">将撤销所选用户的全部登录状态，他们需要重新登录（不会影响你自己）。</p>
                        <div class="bulk-role-box" id="bulk-logout-list"></div>
                    </div>
                </div>
                <div class="bulk-modal-foot">
                    <button type="button" class="btn btn-sm btn-secondary" onclick="wp_bulk_close()">取消</button>
                    <button type="submit" class="btn btn-sm btn-primary" name="bulk_action" id="bulk-submit" value="role">确定</button>
                </div>
            </div>
        </div>
    </form>
    <div class="table-wrap">
        <table class="data-table">
            <thead><tr>
                <th style="width:34px;"><input type="checkbox" id="users-select-all" title="全选"></th>
                <th style="width:56px;">头像</th>
                <th>ID</th><th>用户名</th><th>昵称</th><th>邮箱</th><th>角色</th><th>勋章</th><th>注册时间</th><th>操作</th>
            </tr></thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <?php $uAvatar = (string)($u['avatar'] ?? ''); ?>
                <tr>
                    <td>
                        <?php if ((int)$u['id'] !== Auth::id()): ?>
                            <input type="checkbox" name="ids[]" value="<?php echo (int)$u['id']; ?>" form="users-bulk-form" class="users-row-check">
                        <?php endif; ?>
                    </td>
                    <td class="user-avatar-cell">
                        <span class="avatar-circle<?php echo $uAvatar !== '' ? ' has-image' : ''; ?>">
                            <?php if ($uAvatar !== ''): ?>
                                <img src="<?php echo e(url($uAvatar)); ?>" alt="">
                            <?php else: ?>
                                <?php echo e(mb_substr(($u['nickname'] ?: $u['username']), 0, 1)); ?>
                            <?php endif; ?>
                        </span>
                    </td>
                    <td><?php echo $u['id']; ?></td>
                    <td><?php echo e($u['username']); ?> <?php echo (int)$u['id'] === Auth::id() ? '<span class="badge badge-blue">我</span>' : ''; ?></td>
                    <td><?php echo e($u['nickname']); ?></td>
                    <td><?php echo e($u['email']); ?></td>
                    <td><span class="badge <?php echo $u['role'] === 'admin' ? 'badge-orange' : 'badge-gray'; ?>"><?php echo e($roleNames[$u['role']] ?? $u['role']); ?></span></td>
                    <td class="medal-cell">
                        <?php $rowMedals = wp_user_medals((int)$u['id']); ?>
                        <?php if ($rowMedals): ?>
                            <?php foreach ($rowMedals as $rowMedal): ?>
                                <?php echo wp_medal_html($rowMedal, 16); ?>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <span style="color:#bbb;">—</span>
                        <?php endif; ?>
                    </td>
                    <td><?php echo e($u['created_at']); ?></td>
                    <td class="actions">
                        <a href="<?php echo url('admin/index.php?page=users&edit=' . $u['id']); ?>" class="btn btn-sm btn-secondary">编辑</a>
                        <?php if ((int)$u['id'] !== Auth::id()): ?>
                        <form method="post" action="" style="display:inline;" data-otp>
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?php echo $u['id']; ?>">
                            <button type="submit" class="btn btn-sm btn-danger" onclick="return wp_confirm('确定删除这个用户吗？')">删除</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<script>
function wp_toggle_role_card() {
    var card = document.getElementById('role-card');
    if (!card) { return; }
    card.style.display = card.style.display === 'none' ? '' : 'none';
}
window.WP_USERS = <?php
$bulkUserData = [];
foreach ($users as $bulkUser) {
    $bulkUserData[] = [
        'id'   => (int)$bulkUser['id'],
        'name' => ($bulkUser['nickname'] ?? '') !== '' ? (string)$bulkUser['nickname'] : (string)$bulkUser['username'],
        'role' => $roleNames[$bulkUser['role']] ?? (string)$bulkUser['role'],
    ];
}
echo json_encode($bulkUserData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>;
(function () {
    var all = document.getElementById('users-select-all');
    var checks = document.querySelectorAll('.users-row-check');
    var counter = document.getElementById('users-selected-count');
    var bar = document.getElementById('users-bulk-bar');
    var modal = document.getElementById('users-bulk-modal');
    var submitBtn = document.getElementById('bulk-submit');

    function selectedIds() {
        var ids = [];
        checks.forEach(function (c) { if (c.checked) { ids.push(parseInt(c.value, 10)); } });
        return ids;
    }

    function fillList(el, ids) {
        if (!el) { return; }
        el.innerHTML = '';
        ids.forEach(function (id) {
            var user = null;
            (window.WP_USERS || []).forEach(function (u) { if (u.id === id) { user = u; } });
            var row = document.createElement('div');
            row.className = 'bulk-user-row';
            var name = document.createElement('span');
            name.textContent = user ? user.name : ('用户#' + id);
            var role = document.createElement('span');
            role.className = 'bulk-user-role';
            role.textContent = user ? user.role : '';
            row.appendChild(name);
            row.appendChild(role);
            el.appendChild(row);
        });
    }

    window.wp_bulk_close = function () {
        if (modal) { modal.classList.remove('is-open'); }
    };

    window.wp_bulk_open = function (mode) {
        var ids = selectedIds();
        if (!modal || ids.length < 2) { return; }
        var titles = { role: '批量设置角色', password: '批量改密码', logout: '批量退出登录' };
        document.getElementById('bulk-modal-title').textContent = titles[mode] || '批量操作';
        modal.querySelectorAll('[data-mode]').forEach(function (panel) {
            panel.classList.toggle('is-active', panel.getAttribute('data-mode') === mode);
        });
        if (submitBtn) {
            submitBtn.value = mode;
            submitBtn.textContent = mode === 'logout' ? '确定退出登录' : '确定';
        }
        fillList(document.getElementById('bulk-role-list'), ids);
        fillList(document.getElementById('bulk-logout-list'), ids);
        modal.classList.add('is-open');
    };

    function refresh() {
        var ids = selectedIds();
        if (counter) { counter.textContent = ids.length; }
        if (all) { all.checked = ids.length > 0 && ids.length === checks.length; }
        if (bar) {
            bar.classList.toggle('is-active', ids.length >= 2);
        }
        if (ids.length < 2) { window.wp_bulk_close(); }
    }

    if (all) {
        all.addEventListener('change', function () {
            checks.forEach(function (c) { c.checked = all.checked; });
            refresh();
        });
    }
    checks.forEach(function (c) { c.addEventListener('change', refresh); });
    refresh();
})();
</script>
<?php
$content = ob_get_clean();
admin_render_content($content);
