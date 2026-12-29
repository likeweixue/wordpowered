<?php
/**
 * 用户管理
 */

declare(strict_types=1);

use App\Models\User;
use App\Core\Auth;
use App\Core\Csrf;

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

$roleNames = ['admin' => '管理员', 'editor' => '编辑', 'author' => '作者', 'subscriber' => '普通用户'];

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

<div class="card">
    <div class="card-header"><span class="card-title">所有用户（<?php echo count($users); ?>）</span></div>
    <div class="table-wrap">
        <table class="data-table">
            <thead><tr><th>ID</th><th>用户名</th><th>昵称</th><th>邮箱</th><th>角色</th><th>勋章</th><th>注册时间</th><th>操作</th></tr></thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <tr>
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
<?php
$content = ob_get_clean();
admin_render_content($content);
