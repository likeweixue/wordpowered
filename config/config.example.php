<?php
/**
 * Wordpowered 配置文件示例
 * 复制本文件为 config.php 并填写实际配置，或直接通过安装向导生成。
 */

return [
    'app' => [
        'name'    => 'Wordpowered',
        'version' => '1.32.1-beta',
        'debug'   => false,
        'url'     => '',        // 站点根 URL，例如 https://example.com（留空自动探测）
        'timezone'=> 'Asia/Shanghai',
    ],

    'db' => [
        'host'     => '127.0.0.1',
        'port'     => 3306,
        'database' => 'wordpowered',
        'username' => '',
        'password' => '',
        'charset'  => 'utf8mb4',
    ],

    'security' => [
        'session_name' => 'wordpowered_session',
        'csrf_token'   => true,
    ],
];
