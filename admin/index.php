<?php
/**
 * 后台入口
 * 统一路由：/admin/index.php?page=xxx
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once __DIR__ . '/includes/icons.php';

use App\Core\Auth;

// 未安装则跳转安装
if (!is_installed()) {
    header('Location: ' . url('install/'));
    exit;
}

// 未登录跳转登录页
if (!Auth::check()) {
    header('Location: ' . url('admin/login.php'));
    exit;
}

// 获取当前页面
$page = $_GET['page'] ?? 'profile';

// 个人中心态：self=1 或默认 profile 页时，只看自己的数据（简化侧栏）
$selfMode = (($_GET['self'] ?? '') === '1') || ($page === 'profile');

// 后台菜单定义（分组）
$adminNav = [
    '个人' => [
        'profile' => ['我的', 'people'],
    ],
    '仪表盘' => [
        'dashboard' => ['仪表盘', 'home'],
    ],
    '内容' => [
        'posts'        => ['文章', 'article'],
        'translations' => ['翻译', 'language'],
        'categories'   => ['分类', 'folder'],
        'tags'       => ['标签', 'tag'],
        'comments'   => ['评论', 'comment'],
        'says'       => ['说说', 'comment'],
        'messages'   => ['留言板', 'comment'],
        'pages'      => ['页面', 'file'],
        'media'      => ['附件', 'image'],
        'medals'     => ['勋章', 'medal'],
        'links'      => ['友情链接', 'link'],
        'reviews'    => ['审核', 'check'],
    ],
    '商店' => [
        'store'        => ['全局', 'store'],
        'products'     => ['商品', 'tag'],
        'store_orders' => ['订单', 'cart'],
        'store_users'  => ['用户', 'people'],
        'store_wallets' => ['虚拟货币', 'wallet'],
        'promotions'   => ['促销', 'gift'],
        'aftersales'   => ['售后服务', 'comment'],
    ],
    '外观' => [
        'theme' => ['主题', 'palette'],
        'menus' => ['菜单', 'menu'],
    ],
    '系统' => [
        'overview' => ['概述', 'settings'],
        'settings' => ['系统设置', 'settings'],
        'migrate'  => ['迁移', 'migrate'],
        'plugins'  => ['插件', 'plugin'],
        'users'    => ['用户管理', 'people'],
        'backup'   => ['备份', 'database'],
    ],
];

// 角色权限定义
$role = Auth::user()['role'] ?? 'subscriber';
$isAdmin = Auth::isAdmin(); // admin 或 editor

// 各角色可访问的页面（key => true）
$allowedPages = [
    'profile' => true,
    'dashboard' => true,
    'posts' => true,
    'post_edit' => true,
    'says' => true,
    'comments' => true,
];

// author：可上传附件、管理评论
if ($role === 'author') {
    $allowedPages['media'] = true;
    $allowedPages['comments'] = true;
    $allowedPages['says'] = true;
}

// editor / admin：内容、外观、系统全部权限
if ($isAdmin) {
    foreach (['says', 'messages', 'categories', 'tags', 'pages', 'page_edit', 'comments', 'media', 'medals', 'links', 'reviews', 'theme', 'menus', 'settings', 'overview', 'store', 'products', 'store_orders', 'store_users', 'store_wallets', 'promotions', 'aftersales', 'translations'] as $p) {
        $allowedPages[$p] = true;
    }
}
// 仅超级管理员（admin）可管理用户与备份
if (Auth::isSuperAdmin()) {
    $allowedPages['users'] = true;
    $allowedPages['backup'] = true;
    $allowedPages['plugins'] = true;
    $allowedPages['migrate'] = true;
}

// 按角色过滤导航菜单
$roleNavMap = [
    'subscriber' => ['profile', 'dashboard', 'posts', 'comments', 'says'],
    'author'     => ['profile', 'dashboard', 'posts', 'comments', 'says', 'media'],
    'editor'     => ['profile', 'dashboard', 'posts', 'translations', 'comments', 'says', 'messages', 'categories', 'tags', 'pages', 'media', 'medals', 'links', 'reviews', 'theme', 'menus', 'settings', 'overview', 'store', 'products', 'store_orders', 'store_users', 'store_wallets', 'promotions', 'aftersales'],
    'admin'      => ['profile', 'dashboard', 'posts', 'translations', 'comments', 'says', 'messages', 'categories', 'tags', 'pages', 'media', 'medals', 'links', 'reviews', 'theme', 'menus', 'settings', 'migrate', 'plugins', 'users', 'backup', 'overview', 'store', 'products', 'store_orders', 'store_users', 'store_wallets', 'promotions', 'aftersales'],
];
$visiblePages = $roleNavMap[$role] ?? ['profile', 'dashboard', 'posts'];

// 审核页：被指定为审核人的用户（即使不是管理员）也可以进入
$isReviewer = false;
try {
    $isReviewer = \App\Models\PostReview::isReviewer((int)Auth::id());
} catch (\Throwable $e) {
    $isReviewer = false;
}
if ($isReviewer) {
    $allowedPages['reviews'] = true;
    if (!in_array('reviews', $visiblePages, true)) {
        $visiblePages[] = 'reviews';
    }
}

$filteredNav = [];
foreach ($adminNav as $group => $items) {
    $filtered = array_filter($items, fn($key) => in_array($key, $visiblePages, true), ARRAY_FILTER_USE_KEY);
    if ($filtered) {
        $filteredNav[$group] = $filtered;
    }
}
$adminNav = $filteredNav;

// 「高级功能」里的商城模式未开启时，整组商店菜单都不显示
if (setting('store_enabled', '0') !== '1') {
    unset($adminNav['商店']);
}

if (!isset($allowedPages[$page])) {
    $page = 'profile';
    $forbidden = true;
}

// 加载对应控制器
$controllerFile = __DIR__ . '/controllers/' . $page . '.php';
if (!is_file($controllerFile)) {
    http_response_code(404);
    die('页面不存在');
}

// 定义后台渲染函数：接收已生成的 HTML 内容并套用布局
function admin_render_content(string $html): void
{
    global $page, $adminNav, $isAdmin, $pageTitle, $topbarAction, $selfMode;
    $activePage = $page;
    $nav = $adminNav;
    $admin = $isAdmin;
    $selfMode = $selfMode ?? false;
    $content = $html;
    $topbarAction = $topbarAction ?? '';
    include __DIR__ . '/includes/layout.php';
}

require $controllerFile;
