<?php
/**
 * 单栏首页：背景模块存在时保持原布局；删除后仍显示文章流，但不渲染背景、昵称和头像区域。
 */
$hasBackground = false;
foreach ($modules as $homeModule) {
    if (($homeModule['type'] ?? '') === 'background') {
        $hasBackground = true;
        break;
    }
}

if (!$hasBackground) {
    $module = [
        'id' => 'background-feed',
        'type' => 'background',
        'settings' => [
            'show_hero' => 0,
            'per_page' => (int)setting('posts_per_page', '10'),
        ],
    ];
    include __DIR__ . '/parts/background.php';
}

foreach ($modules as $module) {
    $type = (string)($module['type'] ?? '');
    $file = __DIR__ . '/parts/' . $type . '.php';
    if (is_file($file)) {
        include $file;
    }
}
