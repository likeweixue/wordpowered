<?php
/**
 * 后台登录页
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\TwoFactor;
use App\Core\WebAuthn;
use App\Models\Passkey;
use App\Models\User;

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
$loginAction = (string)($_POST['action'] ?? '');

// 个性化：登录背景与 Logo
$loginBg = (string)setting('admin_login_bg', '');
$loginLogo = (string)setting('admin_login_logo', '');
$assetUrl = static function (string $path): string {
    return preg_match('#^https?://#i', $path) ? $path : url($path);
};
$loginBgUrl = $loginBg !== '' ? $assetUrl($loginBg) : '';
$loginLogoUrl = $loginLogo !== '' ? $assetUrl($loginLogo) : '';

// ===== 通行密钥（WebAuthn）JSON 接口 =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($loginAction, ['passkey_options', 'passkey_login'], true)) {
    header('Content-Type: application/json; charset=utf-8');
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        echo json_encode(['ok' => false, 'error' => '会话已过期，请刷新页面重试。']);
        exit;
    }
    if ($loginAction === 'passkey_options') {
        $challenge = WebAuthn::challenge();
        $_SESSION['wp_passkey_login'] = ['challenge' => $challenge, 'ts' => time()];
        echo json_encode([
            'ok'        => true,
            'challenge' => $challenge,
            'rpId'      => WebAuthn::rpId(),
            'timeout'   => 60000,
        ]);
        exit;
    }
    $pending = $_SESSION['wp_passkey_login'] ?? null;
    unset($_SESSION['wp_passkey_login']);
    if (!is_array($pending) || time() - (int)($pending['ts'] ?? 0) > 180) {
        echo json_encode(['ok' => false, 'error' => '登录请求已过期，请重试。']);
        exit;
    }
    $credential = Passkey::find((string)($_POST['id'] ?? ''));
    if ($credential === null) {
        echo json_encode(['ok' => false, 'error' => '未找到该通行密钥，请改用密码登录。']);
        exit;
    }
    $verifyError = WebAuthn::verifyAssertion(
        (string)$credential['public_key'],
        (string)($_POST['client_data'] ?? ''),
        (string)($_POST['auth_data'] ?? ''),
        (string)($_POST['signature'] ?? ''),
        (string)$pending['challenge']
    );
    if ($verifyError !== '') {
        echo json_encode(['ok' => false, 'error' => $verifyError]);
        exit;
    }
    $passkeyUser = User::find((int)$credential['user_id']);
    if ($passkeyUser === null) {
        echo json_encode(['ok' => false, 'error' => '账号不存在。']);
        exit;
    }
    $authDataRaw = WebAuthn::b64urlDecode((string)($_POST['auth_data'] ?? ''));
    $signCount = strlen($authDataRaw) >= 37 ? (int)unpack('N', substr($authDataRaw, 33, 4))[1] : 0;
    Passkey::touch((int)$credential['id'], $signCount);
    Auth::login($passkeyUser);
    // 登录本身不作为敏感操作验证窗口，删除等操作仍需单独输入动态码
    TwoFactor::resetVerifyWindow();
    echo json_encode(['ok' => true, 'redirect' => url('admin/')]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        $error = '会话已过期，请重试。';
    } elseif ($loginAction === 'verify_2fa') {
        $pending = $_SESSION['wp_2fa_pending'] ?? null;
        if (!is_array($pending) || time() - (int)($pending['ts'] ?? 0) > 300) {
            unset($_SESSION['wp_2fa_pending']);
            $error = '验证已超时，请重新登录。';
        } elseif (TwoFactor::verifyCode((int)($pending['id'] ?? 0), (string)($_POST['code'] ?? ''))) {
            $pendingUser = User::find((int)($pending['id'] ?? 0));
            unset($_SESSION['wp_2fa_pending']);
            if ($pendingUser !== null) {
                Auth::login($pendingUser);
                // 登录通过后不自动放行敏感操作，删除等操作需再次输入动态码
                TwoFactor::resetVerifyWindow();
                header('Location: ' . url('admin/'));
                exit;
            }
            $error = '账号不存在。';
        } else {
            $error = '验证码不正确，请重试。';
        }
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $loginUser = User::findByUsername($username);
        if ($loginUser !== null && password_verify($password, (string)$loginUser['password'])) {
            if (TwoFactor::isEnabled((int)$loginUser['id'])) {
                $_SESSION['wp_2fa_pending'] = ['id' => (int)$loginUser['id'], 'ts' => time()];
                header('Location: ' . url('admin/login.php?step=2fa'));
                exit;
            }
            Auth::login($loginUser);
            header('Location: ' . url('admin/'));
            exit;
        }
        $error = '用户名或密码错误。';
    }
}

$step = (string)($_GET['step'] ?? '');
$pending2fa = $_SESSION['wp_2fa_pending'] ?? null;
$want2fa = ($step === '2fa') || ($loginAction === 'verify_2fa');
$show2fa = $want2fa && is_array($pending2fa) && (time() - (int)($pending2fa['ts'] ?? 0) <= 300);
if ($want2fa && !$show2fa) {
    unset($_SESSION['wp_2fa_pending']);
    $error = $error !== '' ? $error : '验证已超时，请重新登录。';
}
$csrfToken = csrf_field();
$csrfValue = (string)($_SESSION['_csrf'] ?? '');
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
    .login-title { font-size: 20px; font-weight: 700; margin-bottom: 8px; }
    .login-sub { font-size: 13px; color: #6b7280; margin-bottom: 22px; line-height: 1.7; }
    .brand-side { width: 280px; flex-shrink: 0; background: #fff; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 14px; padding: 36px 24px; }
    .brand-side img { max-height: 56px; max-width: 180px; display: block; }
    .brand-site-name { font-size: 20px; font-weight: 700; text-align: center; overflow-wrap: anywhere; }
    .field { margin-bottom: 16px; }
    label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; }
    .FormControl { display: block; width: 100%; height: 36px; padding: 8px 13px; border: 2px solid transparent; border-radius: 4px; background: #e8ecf0; color: #667f99; font-size: 13px; line-height: 1.5; font-family: inherit; -webkit-appearance: none; appearance: none; transition: border-color .15s, background .15s, color .15s; }
    .FormControl::placeholder { color: #667f99; opacity: 1; }
    .FormControl:focus { outline: none; border-color: #93a8bb; background: #fff; color: #1c1c1c; box-shadow: none; }
    .FormControl:disabled, .FormControl[readonly] { opacity: .5; }
    .FormControl.code { letter-spacing: .5em; text-align: center; font-size: 20px; height: 46px; }
    @media (max-width: 767px) { .FormControl { font-size: 16px; } }
    .btn { width: 100%; padding: 11px; background: #1c1c1e; color: #fff; border: none; border-radius: 6px; font-size: 15px; font-weight: 600; cursor: pointer; }
    .btn:hover { background: #3a3a3c; }
    .btn-ghost { width: 100%; padding: 10px; margin-top: 10px; background: #fff; color: #1c1c1e; border: 1px solid #d9d9d9; border-radius: 6px; font-size: 14px; font-weight: 600; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; }
    .btn-ghost:hover { background: #f7f7f7; }
    .error { background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; padding: 10px 14px; border-radius: 6px; margin-bottom: 16px; font-size: 13px; }
    .ok { background: #f0fdf4; border: 1px solid #bbf7d0; color: #166534; padding: 10px 14px; border-radius: 6px; margin-bottom: 16px; font-size: 13px; }
    .back { text-align: center; margin-top: 16px; font-size: 13px; }
    .back a { color: #666; text-decoration: none; }
    .back a:hover { color: #1c1c1e; }
    .alt { margin-top: 12px; font-size: 13px; text-align: center; }
    .alt a { color: #6b7280; text-decoration: none; }
    .alt a:hover { color: #1c1c1e; text-decoration: underline; }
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
            <img src="<?php echo url('admin/assets/img/logo.svg') . '?v=' . WP_VERSION; ?>" alt="Wordpowered">
        <?php endif; ?>
        <div class="brand-site-name"><?php echo e(setting('site_name', 'Wordpowered')); ?></div>
    </div>
    <div class="login-side">
    <?php if ($show2fa): ?>
        <h1 class="login-title">双重认证</h1>
        <p class="login-sub">请输入验证器 App 中显示的 6 位动态码；验证器不在身边时，可使用备用恢复码登录。</p>
    <?php else: ?>
        <h1 class="login-title">管理后台登录</h1>
        <p class="login-sub">使用账号密码登录，已绑定通行密钥的账号可直接用通行密钥登录。</p>
    <?php endif; ?>
    <?php if ($error): ?><div class="error"><?php echo e($error); ?></div><?php endif; ?>
    <?php if (!empty($flashes['error'])): foreach ($flashes['error'] as $m): ?><div class="error"><?php echo e($m); ?></div><?php endforeach; endif; ?>
    <?php if (!empty($flashes['success'])): foreach ($flashes['success'] as $m): ?><div class="ok"><?php echo e($m); ?></div><?php endforeach; endif; ?>

    <?php if ($show2fa): ?>
    <form method="post" action="<?php echo url('admin/login.php'); ?>">
        <?php echo $csrfToken; ?>
        <input type="hidden" name="action" value="verify_2fa">
        <div class="field">
            <label for="login-code">动态码 / 恢复码</label>
            <input class="FormControl code" id="login-code" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" placeholder="000000" autofocus required>
        </div>
        <button type="submit" class="btn">验 证</button>
    </form>
    <div class="alt"><a href="<?php echo url('admin/login.php'); ?>">← 使用其他账号登录</a></div>
    <?php else: ?>
    <form method="post" action="<?php echo url('admin/login.php'); ?>">
        <?php echo $csrfToken; ?>
        <div class="field">
            <input class="FormControl" type="text" name="username" placeholder="用户名" autocomplete="username" autofocus required>
        </div>
        <div class="field">
            <input class="FormControl" type="password" name="password" placeholder="密码" autocomplete="current-password" required>
        </div>
        <button type="submit" class="btn">登 录</button>
    </form>
    <button type="button" class="btn-ghost" onclick="wp_login_passkey()">
        <svg viewBox="0 0 24 24" width="17" height="17" aria-hidden="true"><path fill="currentColor" d="M12 2a5 5 0 0 1 5 5v2h.5A2.5 2.5 0 0 1 20 11.5v9A2.5 2.5 0 0 1 17.5 23h-11A2.5 2.5 0 0 1 4 20.5v-9A2.5 2.5 0 0 1 6.5 9H7V7a5 5 0 0 1 5-5zm0 2a3 3 0 0 0-3 3v2h6V7a3 3 0 0 0-3-3zm0 10a2 2 0 0 0-1 3.7V19a1 1 0 0 0 2 0v-1.3A2 2 0 0 0 12 14z"/></svg>
        使用通行密钥登录
    </button>
    <div class="back"><a href="<?php echo url(); ?>">← 返回站点</a></div>
    <?php endif; ?>
    </div>
</div>
<script>
var WP_LOGIN_URL = <?php echo json_encode(url('admin/login.php'), JSON_UNESCAPED_SLASHES); ?>;
var WP_LOGIN_CSRF = <?php echo json_encode($csrfValue, JSON_UNESCAPED_SLASHES); ?>;

function wp_b64url_to_buf(value) {
    var raw = atob(String(value).replace(/-/g, '+').replace(/_/g, '/'));
    var buf = new Uint8Array(raw.length);
    for (var i = 0; i < raw.length; i++) { buf[i] = raw.charCodeAt(i); }
    return buf.buffer;
}

function wp_buf_to_b64url(buf) {
    var bytes = new Uint8Array(buf);
    var str = '';
    for (var i = 0; i < bytes.length; i++) { str += String.fromCharCode(bytes[i]); }
    return btoa(str).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

function wp_login_post(params) {
    var body = new URLSearchParams();
    body.append('_token', WP_LOGIN_CSRF);
    Object.keys(params).forEach(function (k) { body.append(k, params[k]); });
    return fetch(WP_LOGIN_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest' },
        body: body.toString(),
        credentials: 'same-origin'
    }).then(function (r) { return r.json(); });
}

function wp_login_passkey() {
    if (!window.PublicKeyCredential || !navigator.credentials) {
        alert('当前浏览器不支持通行密钥，请使用密码登录。');
        return;
    }
    wp_login_post({ action: 'passkey_options' }).then(function (res) {
        if (!res || !res.ok) { throw new Error((res && res.error) || '获取验证参数失败'); }
        return navigator.credentials.get({
            publicKey: {
                challenge: wp_b64url_to_buf(res.challenge),
                rpId: res.rpId,
                timeout: res.timeout || 60000,
                userVerification: 'preferred'
            }
        });
    }).then(function (cred) {
        if (!cred) { throw new Error('未获取到通行密钥。'); }
        return wp_login_post({
            action: 'passkey_login',
            id: cred.id,
            client_data: wp_buf_to_b64url(cred.response.clientDataJSON),
            auth_data: wp_buf_to_b64url(cred.response.authenticatorData),
            signature: wp_buf_to_b64url(cred.response.signature)
        });
    }).then(function (res) {
        if (res && res.ok && res.redirect) {
            window.location.href = res.redirect;
            return;
        }
        alert((res && res.error) || '通行密钥登录失败。');
    }).catch(function (err) {
        if (err && err.name === 'NotAllowedError') { return; }
        alert(err && err.message ? err.message : '通行密钥登录失败。');
    });
}
</script>
</body>
</html>
