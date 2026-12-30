<?php
/**
 * Wordpowered 核心启动文件
 * 负责自动加载、错误处理、会话、时区等初始化工作。
 */

declare(strict_types=1);

// 定义路径常量
define('WP_ROOT', dirname(__DIR__));
define('WP_APP', WP_ROOT . '/app');
define('WP_CONFIG', WP_ROOT . '/config');
define('WP_PUBLIC', WP_ROOT . '/public');
define('WP_UPLOADS', WP_PUBLIC . '/uploads');
define('WP_THEMES', WP_ROOT . '/themes');
define('WP_ADMIN', WP_ROOT . '/admin');

// 程序版本：随代码发布更新，后台概述等位置统一读取这里（不再依赖安装时写入的配置）
define('WP_VERSION', '1.32.1-beta');

// 注册自动加载器（PSR-4 简化版：App\ 命名空间映射到 app/ 目录）
spl_autoload_register(function (string $class): void {
    $prefix = 'App\\';
    if (str_starts_with($class, $prefix)) {
        $relative = substr($class, strlen($prefix));
        $file = WP_APP . '/' . str_replace('\\', '/', $relative) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

// 基础错误处理
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

// 加载配置
$configFile = WP_CONFIG . '/config.php';
$GLOBALS['wp_config'] = require $configFile;
$config = &$GLOBALS['wp_config'];

// 时区
date_default_timezone_set($config['app']['timezone'] ?? 'Asia/Shanghai');

// 启动会话（安全 cookie）
if (session_status() === PHP_SESSION_NONE) {
    session_name($config['security']['session_name'] ?? 'wordpowered_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// 引入辅助函数
require_once WP_APP . '/Helpers/functions.php';

// 数据库连接（延迟初始化，仅在需要时连接）
require_once WP_APP . '/Core/Database.php';

// 加载已启用的插件
\App\Core\Plugin::loadActive();
