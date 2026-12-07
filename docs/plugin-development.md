# Wordpowered 插件开发文档

本文介绍 Wordpowered 的插件机制：目录结构、元数据、加载时机、可用 API 与打包安装方式。

## 一、插件目录结构

插件放在项目根目录的 `plugins/<slug>/` 下，`slug` 只能包含小写字母、数字和连字符。

```
plugins/my-plugin/
├── plugin.php      # 插件入口（必需）
├── assets/         # 静态资源（可选）
└── README.md       # 说明（可选）
```

`plugin.php` 是唯一的必需文件，插件被启用后每次请求都会执行它。

## 二、插件元数据

元数据写在 `plugin.php` 顶部的注释中，后台插件列表会解析以下字段：

```php
<?php
/**
 * Plugin Name: 访问统计
 * Description: 记录并展示每日访问量
 * Version: 1.0.0
 * Author: 你的名字
 */

// 防止插件文件被公网直接访问
if (!defined('WP_ROOT')) {
    exit;
}
```

- `Plugin Name`：插件显示名称
- `Description`：一句话说明
- `Version`：版本号
- `Author`：作者

未填写的字段会显示默认值。

## 三、加载与启用机制

- 插件默认不执行，需要在后台「系统 → 插件」中启用
- 启用列表保存在 `active_plugins` 这个 setting 中，内容是插件 slug 的 JSON 数组
- 每次请求在 `app/bootstrap.php` 中调用 `Plugin::loadActive()` 依次 `require_once` 各插件入口，前台和后台都会执行
- 单个插件抛出的异常会被捕获并写入 `error_log`，不会导致整站白屏

相关 API：

```php
\App\Core\Plugin::all();                  // 所有已安装插件
\App\Core\Plugin::get($slug);             // 单个插件信息
\App\Core\Plugin::isActive($slug);        // 是否已启用
\App\Core\Plugin::activate($slug);        // 启用
\App\Core\Plugin::deactivate($slug);      // 停用
```

## 四、能力边界

当前版本没有 `add_action` / `add_filter` 这类钩子，也没有开放路由注册。插件入口在路由分发之前执行，因此常用三种扩展方式：

### 1. 提供自定义接口

利用插件先于路由执行的特性，拦截自定义查询参数并直接输出：

```php
if (isset($_GET['my_plugin_ping'])) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true, 'time' => date('c')], JSON_UNESCAPED_UNICODE);
    exit;
}
```

访问 `https://你的域名/?my_plugin_ping=1` 即可得到 JSON。

### 2. 改写前台输出

用输出缓冲在页面输出前做统一处理：

```php
ob_start(function (string $html): string {
    return str_replace('</body>', '<script src="/plugins/my-plugin/assets/app.js"></script></body>', $html);
});
```

### 3. 定义可复用函数供主题调用

```php
function my_plugin_hot_posts(int $limit = 5): array
{
    return \App\Core\Database::fetchAll(
        'SELECT id, title, slug FROM posts WHERE status = ? ORDER BY views DESC LIMIT ' . (int)$limit,
        ['published']
    );
}
```

在主题模板中调用 `my_plugin_hot_posts(5)` 即可。注意主题需自行处理“插件未启用”的情况，可用 `function_exists()` 判断。

## 五、可用的核心 API

### 数据库

```php
use App\Core\Database;

$rows = Database::fetchAll('SELECT * FROM posts WHERE status = ?', ['published']);
$one  = Database::fetch('SELECT * FROM posts WHERE id = ?', [1]);
Database::execute('UPDATE posts SET views = views + 1 WHERE id = ?', [1]);
```

> 表名与字段请以数据库实际结构为准，所有外部输入使用参数绑定。

### 配置读写

```php
$name = setting('site_name', 'Wordpowered');

\App\Models\Setting::save([
    'my_plugin_enabled' => '1',
]);
```

### 附件上传

```php
use App\Core\Upload;
use App\Models\Attachment;

$result = Upload::file($_FILES['file']);
if ($result['success']) {
    Attachment::create([
        'filename'  => $_FILES['file']['name'],
        'path'      => $result['path'],
        'mime'      => $_FILES['file']['type'] ?? '',
        'size'      => $_FILES['file']['size'] ?? 0,
        'user_id'   => \App\Core\Auth::id(),
        'folder_id' => null,
    ]);
}
```

### 当前用户

```php
if (\App\Core\Auth::check()) {
    $user = \App\Core\Auth::user();
    $id   = \App\Core\Auth::id();
}
```

## 六、完整最小示例

`plugins/hello-bar/plugin.php`：

```php
<?php
/**
 * Plugin Name: 公告条
 * Description: 在页面顶部插入一条公告
 * Version: 1.0.0
 * Author: 你的名字
 */

if (!defined('WP_ROOT')) {
    exit;
}

// 自定义接口：返回公告内容
if (isset($_GET['hello_bar_json'])) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'text' => (string)setting('hello_bar_text', '欢迎访问本站'),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 前台注入公告条
$text = (string)setting('hello_bar_text', '');
if ($text !== '' && !\App\Core\Auth::check()) {
    ob_start(function (string $html) use ($text): string {
        $bar = '<div style="padding:10px 16px;background:#0f9d76;color:#fff;text-align:center;">'
             . htmlspecialchars($text, ENT_QUOTES, 'UTF-8')
             . '</div>';
        return preg_replace('#<body([^>]*)>#i', '<body$1>' . $bar, $html, 1);
    });
}
```

## 七、打包与安装

1. 把插件目录压缩为 ZIP
2. 压缩包根目录或唯一的一级子目录中必须包含 `plugin.php`
3. 后台「系统 → 插件 → 安装插件」上传 ZIP
4. 安装后在列表中点「启用」

限制与规则：

- ZIP 不超过 20MB，解压后不超过 100MB
- slug 只能是小写字母、数字、连字符，来自压缩包文件名或目录名
- 同名插件已存在时不能重复安装
- 已启用的插件不能直接删除，需先停用

## 八、开发建议

- 入口文件先判断 `defined('WP_ROOT')`，避免被公网直接访问
- 所有输入做校验，所有 HTML 输出用 `htmlspecialchars` 或 `e()` 转义
- 写数据库一律使用参数绑定，不要拼接 SQL
- 涉及表单提交的接口要校验 CSRF（`\App\Core\Csrf::verify($_POST['_token'] ?? '')`）
- 耗时逻辑加缓存或写入设置，避免每次请求重复查询
- 插件异常会被捕获，但出错时功能会静默失效，建议自行 `error_log` 记录关键流程
- 卸载前先停用，避免残留 `active_plugins` 配置导致加载失败
