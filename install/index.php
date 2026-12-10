<?php
/**
 * Wordpowered 安装向导
 * 访问 /install/ 完成安装。
 *
 * 流程：
 *   第 1 步：展示 MIT 许可证（仅阅读，无需勾选同意）→ 点击「下一步」
 *   第 2 步：环境检查 + 数据库/站点/管理员信息 → 开始安装
 */

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('WP_ROOT', dirname(__DIR__));
define('WP_INSTALL', __DIR__);

$configFile = WP_ROOT . '/config/config.php';
$lockFile = WP_INSTALL . '/.lock';

// 安装锁定：防止上线后被再次访问安装向导
if (is_file($lockFile) && !isset($_GET['force'])) {
    http_response_code(403);
    die('安装程序已锁定。如需重新安装，请先删除 install/.lock 与 config/config.php。');
}

$cfg = is_file($configFile) ? require $configFile : [];
$installed = !empty($cfg['db']['database']);

if ($installed && !isset($_GET['force'])) {
    die('系统已安装。如需重新安装，请删除 config/config.php 后重试，或访问 ?force=1。');
}

// 读取 MIT 许可证原文
$licenseText = '';
if (is_file(WP_ROOT . '/LICENSE')) {
    $licenseText = (string)file_get_contents(WP_ROOT . '/LICENSE');
}
if (trim($licenseText) === '') {
    $licenseText = "MIT License\n\nCopyright (c) 2026 machnagsheng\n\nPermission is hereby granted, free of charge, to any person obtaining a copy\nof this software and associated documentation files (the \"Software\"), to deal\nin the Software without restriction, including without limitation the rights\nto use, copy, modify, merge, publish, distribute, sublicense, and/or sell\ncopies of the Software, and to permit persons to whom the Software is\nfurnished to do so, subject to the following conditions:\n\nThe above copyright notice and this permission notice shall be included in all\ncopies or substantial portions of the Software.\n\nTHE SOFTWARE IS PROVIDED \"AS IS\", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR\nIMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,\nFITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE\nAUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER\nLIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,\nOUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE\nSOFTWARE.\n";
}

$errors = [];
$success = false;
$step = $_POST['step'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $step === 'install') {
    $dbHost = trim($_POST['db_host'] ?? '127.0.0.1');
    $dbPort = (int)($_POST['db_port'] ?? 3306);
    $dbName = trim($_POST['db_name'] ?? '');
    $dbUser = trim($_POST['db_user'] ?? '');
    $dbPass = $_POST['db_pass'] ?? '';

    $siteName = trim($_POST['site_name'] ?? 'Wordpowered');
    $adminUser = trim($_POST['admin_user'] ?? '');
    $adminPass = $_POST['admin_pass'] ?? '';
    $adminEmail = trim($_POST['admin_email'] ?? '');

    // 校验
    if ($dbName === '' || $dbUser === '') {
        $errors[] = '请填写完整的数据库信息。';
    }
    if ($adminUser === '' || strlen($adminPass) < 6) {
        $errors[] = '管理员密码至少 6 位。';
    }
    if (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
        $errors[] = '请填写有效的邮箱地址。';
    }

    if (!$errors) {
        try {
            $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $dbHost, $dbPort);
            $pdo = new PDO($dsn, $dbUser, $dbPass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);

            // 创建数据库（若不存在）
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `$dbName` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $pdo->exec("USE `$dbName`");

            // 导入表结构
            $schema = file_get_contents(WP_INSTALL . '/schema.sql');
            $pdo->exec($schema);

            // 创建管理员
            $hash = password_hash($adminPass, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare('INSERT INTO users (username, password, nickname, email, role, created_at) VALUES (?, ?, ?, ?, ?, NOW())');
            $stmt->execute([$adminUser, $hash, $siteName ? '管理员' : $adminUser, $adminEmail, 'admin']);

            // 默认分类与菜单
            $pdo->exec("INSERT INTO categories (name, slug, description) VALUES ('未分类', 'uncategorized', '默认分类')");
            $pdo->exec("INSERT INTO menus (name, slug, location) VALUES ('主导航', 'primary', 'primary')");
            $menuId = (int)$pdo->lastInsertId();
            $stmt = $pdo->prepare('INSERT INTO menu_items (menu_id, parent_id, title, url, type, target, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([$menuId, 0, '首页', '/', 'custom', '_self', 0]);
            $stmt->execute([$menuId, 0, '说说', '/says', 'custom', '_self', 1]);
            $stmt->execute([$menuId, 0, '归档', '/archive', 'custom', '_self', 2]);

            // 默认设置
            $settings = [
                'site_name' => $siteName,
                'site_description' => '又一个 Wordpowered 站点',
                'site_url' => '',
                'theme' => 'default',
                'posts_per_page' => '10',
                'comment_auto_approve' => '1',
                'allow_registration' => '0',
            ];
            $ins = $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?)');
            foreach ($settings as $k => $v) {
                $ins->execute([$k, $v]);
            }

            // 写入配置文件
            $baseUrl = (isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
            $baseUrl = rtrim($baseUrl, '/') . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/install/index.php')), '/');
            $baseUrl = str_replace('/install', '', $baseUrl);

            $configContent = "<?php\nreturn " . var_export([
                'app' => [
                    'name' => $siteName,
                    'version' => '1.16.0',
                    'debug' => false,
                    'url' => $baseUrl,
                    'timezone' => 'Asia/Shanghai',
                ],
                'db' => [
                    'host' => $dbHost,
                    'port' => $dbPort,
                    'database' => $dbName,
                    'username' => $dbUser,
                    'password' => $dbPass,
                    'charset' => 'utf8mb4',
                ],
                'security' => [
                    'session_name' => 'wordpowered_session',
                    'csrf_token' => true,
                ],
            ], true) . ";\n";

            file_put_contents($configFile, $configContent);

            // 写入锁文件：安装向导后续访问直接返回 403
            @file_put_contents($lockFile, 'installed at ' . date('Y-m-d H:i:s') . PHP_EOL);

            $success = true;
        } catch (Throwable $e) {
            $errors[] = '数据库连接失败：' . $e->getMessage();
        }
    }
}

// 检查 PHP 版本
$phpOk = version_compare(PHP_VERSION, '8.0.0', '>=');
$pdoOk = extension_loaded('pdo_mysql');
$mbOk = extension_loaded('mbstring');
$gdOk = extension_loaded('gd') || extension_loaded('fileinfo');
$writeOk = is_writable(WP_ROOT . '/config') && is_writable(WP_ROOT . '/public/uploads');

function check_item(bool $ok, string $label): string
{
    $icon = $ok ? '<span style="color:#0a7ea4">✓</span>' : '<span style="color:#e5484d">✗</span>';
    return '<li>' . $icon . ' ' . htmlspecialchars($label) . '</li>';
}

// 当前视图：默认许可证页；?step=install 显示安装表单；提交出错或成功时停留在安装页
$view = ($_GET['step'] ?? '') === 'install' ? 'install' : 'license';
if (!empty($errors) || $success) {
    $view = 'install';
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Wordpowered 安装向导</title>
<style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, "PingFang SC", "Microsoft YaHei", sans-serif; background: #f5f5f5; color: #1c1c1c; line-height: 1.6; }
    .wrap { width: 100%; max-width: 1200px; margin: 0 auto; padding: 0 20px; }
    /* 顶部白色菜单栏，与前台站点头部保持一致 */
    .site-header { background: #fff; border-bottom: 1px solid #e5e5e5; box-shadow: 0 1px 3px rgba(0,0,0,.04); }
    .header-inner { display: flex; align-items: center; height: 64px; gap: 10px; }
    .brand-mark { width: 34px; height: 34px; background: #1c1c1c; color: #fff; border-radius: 4px; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 18px; }
    .brand-text { font-size: 20px; font-weight: 700; letter-spacing: -.3px; }
    .header-sub { margin-left: auto; font-size: 13px; color: #888; }
    .page { padding-top: 28px; padding-bottom: 48px; }
    .steps { display: flex; justify-content: center; gap: 8px; margin-bottom: 20px; }
    .step-dot { width: 28px; height: 28px; border-radius: 50%; background: #e5e5e5; color: #888; display: flex; align-items: center; justify-content: center; font-size: 13px; font-weight: 600; }
    .step-dot.active { background: #0a7ea4; color: #fff; }
    .step-dot.done { background: #0a7ea4; color: #fff; }
    .card { background: #fff; border: 1px solid #e5e5e5; border-radius: 4px; padding: 28px; box-shadow: 0 1px 3px rgba(0,0,0,.05); }
    h2 { font-size: 17px; margin-bottom: 18px; }
    .license-intro { font-size: 13px; color: #666; margin-bottom: 14px; }
    .license-box { background: #fafafa; border: 1px solid #eee; border-radius: 4px; padding: 16px 18px; max-height: 320px; overflow-y: auto; margin-bottom: 20px; }
    .license-box pre { font-family: "SFMono-Regular", Consolas, "Liberation Mono", Menlo, monospace; font-size: 12.5px; line-height: 1.6; white-space: pre-wrap; word-break: break-word; color: #333; }
    .field { margin-bottom: 16px; }
    label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; }
    input[type=text], input[type=password], input[type=number] { width: 100%; padding: 9px 12px; border: 1px solid #d9d9d9; border-radius: 4px; font-size: 14px; }
    input:focus { outline: none; border-color: #0a7ea4; box-shadow: 0 0 0 2px rgba(10,126,164,.15); }
    .row { display: flex; gap: 12px; }
    .row .field { flex: 1; }
    .btn { display: block; width: 100%; padding: 11px; background: #0a7ea4; color: #fff; border: none; border-radius: 4px; font-size: 15px; font-weight: 600; cursor: pointer; text-align: center; text-decoration: none; }
    .btn:hover { background: #0b6a88; }
    .checks { background: #fafafa; border: 1px solid #eee; border-radius: 4px; padding: 14px 18px; margin-bottom: 20px; }
    .checks ul { list-style: none; font-size: 13px; }
    .checks li { padding: 2px 0; }
    .error { background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; padding: 12px 16px; border-radius: 4px; margin-bottom: 18px; font-size: 13px; }
    .success { background: #f0fdf4; border: 1px solid #bbf7d0; color: #166534; padding: 16px; border-radius: 4px; margin-bottom: 18px; font-size: 14px; }
    .success a { color: #0a7ea4; font-weight: 600; }
    .divider { border: none; border-top: 1px solid #eee; margin: 20px 0; }
    .section-title { font-size: 13px; font-weight: 700; color: #666; text-transform: uppercase; letter-spacing: .5px; margin: 20px 0 12px; }
</style>
</head>
<body>
<header class="site-header">
    <div class="wrap header-inner">
        <span class="brand-mark">W</span>
        <span class="brand-text">Wordpowered</span>
        <span class="header-sub">安装向导</span>
    </div>
</header>

<main class="wrap page">
    <?php if (!$success): ?>
    <div class="steps">
        <div class="step-dot <?php echo $view === 'license' ? 'active' : 'done'; ?>">1</div>
        <div class="step-dot <?php echo $view === 'install' ? 'active' : ''; ?>">2</div>
    </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="card">
            <div class="success">
                <strong>安装成功！</strong><br>
                请立即删除 <code>install/</code> 目录以确保安全。<br><br>
                <a href="<?php echo htmlspecialchars($baseUrl ?? ''); ?>/">访问前台 →</a>
                &nbsp;|&nbsp;
                <a href="<?php echo htmlspecialchars($baseUrl ?? ''); ?>/admin/">进入后台 →</a>
            </div>
        </div>
    <?php elseif ($view === 'license'): ?>
        <div class="card">
            <h2>软件许可协议</h2>
            <p class="license-intro">请阅读以下 MIT 许可证内容。本软件以 MIT 协议开源，阅读后点击「下一步」即可继续安装。</p>
            <div class="license-box">
                <pre><?php echo htmlspecialchars($licenseText); ?></pre>
            </div>
            <a href="?step=install" class="btn">下一步 →</a>
        </div>
    <?php else: ?>
        <div class="card">
            <h2>环境检查</h2>
            <div class="checks">
                <ul>
                    <?php
                    echo check_item($phpOk, 'PHP 版本 >= 8.0（当前 ' . PHP_VERSION . '）');
                    echo check_item($pdoOk, 'PDO MySQL 扩展');
                    echo check_item($mbOk, 'mbstring 扩展');
                    echo check_item($gdOk, 'GD 或 fileinfo 扩展');
                    echo check_item($writeOk, 'config/ 与 uploads/ 目录可写');
                    ?>
                </ul>
            </div>

            <?php if ($errors): ?>
                <div class="error"><?php echo implode('<br>', array_map('htmlspecialchars', $errors)); ?></div>
            <?php endif; ?>

            <form method="post" action="?step=install">
                <input type="hidden" name="step" value="install">
                <div class="section-title">数据库设置</div>
                <div class="row">
                    <div class="field">
                        <label>数据库主机</label>
                        <input type="text" name="db_host" value="127.0.0.1" required>
                    </div>
                    <div class="field" style="max-width:100px;">
                        <label>端口</label>
                        <input type="number" name="db_port" value="3306" required>
                    </div>
                </div>
                <div class="field">
                    <label>数据库名</label>
                    <input type="text" name="db_name" placeholder="wordpowered" required>
                </div>
                <div class="field">
                    <label>数据库用户名</label>
                    <input type="text" name="db_user" required>
                </div>
                <div class="field">
                    <label>数据库密码</label>
                    <input type="password" name="db_pass">
                </div>

                <div class="divider"></div>
                <div class="section-title">站点设置</div>
                <div class="field">
                    <label>站点名称</label>
                    <input type="text" name="site_name" value="Wordpowered" required>
                </div>

                <div class="divider"></div>
                <div class="section-title">管理员账号</div>
                <div class="field">
                    <label>用户名</label>
                    <input type="text" name="admin_user" placeholder="admin" required>
                </div>
                <div class="field">
                    <label>密码（至少 6 位）</label>
                    <input type="password" name="admin_pass" required>
                </div>
                <div class="field">
                    <label>邮箱</label>
                    <input type="text" name="admin_email" placeholder="admin@example.com" required>
                </div>

                <button type="submit" class="btn">开始安装</button>
            </form>
        </div>
    <?php endif; ?>
</main>
</body>
</html>
