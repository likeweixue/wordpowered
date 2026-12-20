<?php
/**
 * 后台登录页
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;

if (!is_installed()) {
    header('Location: ' . url('install/'));
    exit;
}

if (Auth::check()) {
    header('Location: ' . url('admin/'));
    exit;
}

$error = '';
$flashes = flash();
// 个性化：登录背景与 Logo
$loginBg = (string)setting('admin_login_bg', '');
$loginLogo = (string)setting('admin_login_logo', '');
$assetUrl = static function (string $path): string {
    return preg_match('#^https?://#i', $path) ? $path : url($path);
};
$loginBgUrl = $loginBg !== '' ? $assetUrl($loginBg) : '';
$loginLogoUrl = $loginLogo !== '' ? $assetUrl($loginLogo) : '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!\App\Core\Csrf::verify($_POST['_token'] ?? '')) {
        $error = '会话已过期，请重试。';
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        if (Auth::attempt($username, $password)) {
            header('Location: ' . url('admin/'));
            exit;
        }
        $error = '用户名或密码错误。';
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>登录 - <?php echo e(setting('site_name', 'Wordpowered')); ?> 后台</title>
<style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, "PingFang SC", "Microsoft YaHei", sans-serif; background: #f5f5f5; display: flex; align-items: center; justify-content: center; min-height: 100vh; color: #1c1c1c; }
    .card { background: #fff; border: 1px solid #e5e5e5; border-radius: 0; width: 760px; max-width: calc(100vw - 40px); box-shadow: 0 1px 2px rgba(0,0,0,.04), 0 10px 30px rgba(0,0,0,.07); display: flex; overflow: hidden; }
    .login-side { flex: 1; min-width: 0; padding: 36px; }
    .login-title { font-size: 20px; font-weight: 700; margin-bottom: 24px; }
    .brand-side { width: 280px; flex-shrink: 0; background: #fff; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 14px; padding: 36px 24px; }
    .brand-side img { max-height: 56px; max-width: 180px; display: block; }
    .brand-site-name { font-size: 20px; font-weight: 700; text-align: center; overflow-wrap: anywhere; }
    .field { margin-bottom: 16px; }
    label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; }
    .FormControl { display: block; width: 100%; height: 36px; padding: 8px 13px; border: 2px solid transparent; border-radius: 4px; background: #e8ecf0; color: #667f99; font-size: 13px; line-height: 1.5; font-family: inherit; -webkit-appearance: none; appearance: none; transition: border-color .15s, background .15s, color .15s; }
    .FormControl::placeholder { color: #667f99; opacity: 1; }
    .FormControl:focus { outline: none; border-color: #93a8bb; background: #fff; color: #1c1c1c; box-shadow: none; }
    .FormControl:disabled, .FormControl[readonly] { opacity: .5; }
    @media (max-width: 767px) { .FormControl { font-size: 16px; } }
    .btn { width: 100%; padding: 11px; background: #1c1c1e; color: #fff; border: none; border-radius: 6px; font-size: 15px; font-weight: 600; cursor: pointer; }
    .btn:hover { background: #3a3a3c; }
    .error { background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; padding: 10px 14px; border-radius: 6px; margin-bottom: 16px; font-size: 13px; }
    .back { text-align: center; margin-top: 16px; font-size: 13px; }
    .back a { color: #666; text-decoration: none; }
    .back a:hover { color: #1c1c1e; }
    @media (max-width: 640px) {
        .card { flex-direction: column; }
        .brand-side { width: 100%; padding: 24px; }
    }
</style>
</head>
<body<?php if ($loginBgUrl !== ''): ?> style="background-image:url('<?php echo e($loginBgUrl); ?>'); background-size:cover; background-position:center;"<?php endif; ?>>
<div class="card">
    <div class="brand-side">
        <?php if ($loginLogoUrl !== ''): ?>
            <img src="<?php echo e($loginLogoUrl); ?>" alt="<?php echo e(setting('site_name', 'Wordpowered')); ?>">
        <?php else: ?>
            <img src="<?php echo url('admin/assets/img/logo.svg'); ?>" alt="Wordpowered">
        <?php endif; ?>
        <div class="brand-site-name"><?php echo e(setting('site_name', 'Wordpowered')); ?></div>
    </div>
    <div class="login-side">
        <h1 class="login-title">管理后台登录</h1>
    <?php if ($error): ?><div class="error"><?php echo e($error); ?></div><?php endif; ?>
    <?php if (!empty($flashes['error'])): foreach ($flashes['error'] as $m): ?><div class="error"><?php echo e($m); ?></div><?php endforeach; endif; ?>
    <?php if (!empty($flashes['success'])): foreach ($flashes['success'] as $m): ?><div class="error" style="background:#f0fdf4;border-color:#bbf7d0;color:#166534;"><?php echo e($m); ?></div><?php endforeach; endif; ?>
    <form method="post" action="">
        <?php echo csrf_field(); ?>
        <div class="field">
            <input class="FormControl" type="text" name="username" placeholder="用户名" autocomplete="username" autofocus required>
        </div>
        <div class="field">
            <input class="FormControl" type="password" name="password" placeholder="密码" autocomplete="current-password" required>
        </div>
        <button type="submit" class="btn">登 录</button>
    </form>
    <div class="back"><a href="<?php echo url(); ?>">← 返回站点</a></div>
    </div>
</div>
</body>
</html>
