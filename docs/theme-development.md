# Wordpowered 主题开发文档

本文介绍如何为 Wordpowered 开发一套主题，包括目录结构、模板、模块化首页、配色与常用函数。

## 一、主题目录结构

主题放在项目根目录的 `themes/<slug>/` 下，`slug` 只能包含小写字母、数字和连字符。

```
themes/qingyue/
├── theme.json          # 主题清单（必需）
├── header.php          # 页头模板
├── footer.php          # 页脚模板
├── home.php            # 首页模板
├── single.php          # 文章详情模板
├── page.php            # 独立页面模板
├── archive.php         # 归档（分类 / 标签 / 搜索）模板
├── style.css           # 主题样式
├── script.js           # 主题脚本（可选）
├── logo.svg            # 默认 Logo（可选）
└── parts/              # 首页模块，文件名即模块类型
    ├── topbar.php
    ├── cover.php
    ├── latest.php
    ├── category.php
    ├── waterfall.php
    ├── comments.php
    ├── tags.php
    ├── timeline.php
    ├── heatmap.php
    └── footer.php
```

## 二、theme.json

```json
{
    "name": "清越",
    "slug": "qingyue",
    "description": "冷调青绿、模块化首页，内置写作热力图",
    "author": "likeweixue",
    "version": "0.0.1",
    "license": "MIT",
    "website": "https://wordpowered.likeweixue.com",
    "repo": "",
    "color_defaults": {
        "header": "#ffffff00",
        "footer": "#ffffff",
        "bg": "#f1f7f4"
    }
}
```

字段说明：

- `name`：主题显示名称
- `slug`：唯一标识，必须与目录名一致
- `description` / `author` / `version` / `license` / `website`：主题信息
- `repo`：GitHub 仓库地址，用于后台在线安装与更新，可留空
- `color_defaults`：后台「主题自定义」三个颜色项的默认值，点击「恢复为默认」时使用

背景色支持 8 位十六进制透明度：`#RRGGBBAA`。例如 `#ffffff00` 表示完全透明，`#ffffff80` 表示约 50% 不透明度。

## 三、模板与可用变量

模板由前台入口渲染：

```php
render_template(string $template, array $data = []): void
```

它会在当前主题目录下查找 `<template>.php`，并把 `$data` 展开为局部变量。模板中可直接使用这些变量：

### header.php

- `$pageTitle`：页面标题
- `$isContentPage`：是否为内容页（文章 / 页面），可用于调整顶栏样式

### home.php

- `$modules`：首页模块数组，元素形如 `['type' => 'cover', 'settings' => [...]]`

### single.php

- `$post`：文章数组（`title`、`content`、`created_at`、`views` 等）
- `$tags`：文章标签数组
- `$comments`：已通过审核的评论数组

### page.php

- `$page`：独立页面数组

### archive.php

- `$posts`：文章列表
- `$pageNum`、`$totalPages`：分页信息
- `$category`、`$tag`、`$q`：当前分类 / 标签 / 搜索词（按路由存在）

## 四、模块化首页

首页不使用固定的 `home.php` 排版，而是按后台「主题设置 → 首页模块」的顺序依次 include `parts/<type>.php`：

```php
$modules = wp_home_modules($theme);
render_template('header', ['pageTitle' => $siteName]);
foreach ($modules as $module) {
    $type = $module['type'] ?? '';
    $file = $themeDir . '/parts/' . $type . '.php';
    if (is_file($file)) {
        include $file;   // 模块内可直接使用 $module
    }
}
render_template('footer');
```

每个模块文件都能拿到 `$module['settings']`，例如封面模块：

```php
<?php
$settings = $module['settings'] ?? [];
$images = $settings['images'] ?? [];
foreach ($images as $img) {
    echo '<img src="' . e($img['url']) . '" alt="' . e($img['title'] ?? '') . '">';
}
```

模块配置保存在 `theme_<slug>_home_modules` 这个 setting 中，是 JSON 数组：

```json
[
    {"type": "topbar", "settings": {"menu_id": 1, "bg": ""}},
    {"type": "cover", "settings": {"images": [], "height": 400}},
    {"type": "latest", "settings": {"count": 6}}
]
```

内置模块类型：

| 类型 | 说明 |
| --- | --- |
| `topbar` | 顶栏，可绑定菜单与背景色 |
| `cover` | 封面图 / 轮播图 |
| `latest` | 最新文章 |
| `category` | 按分类输出文章 |
| `waterfall` | 瀑布流 |
| `comments` | 最新评论 |
| `tags` | 标签云 |
| `timeline` | 时间线 |
| `heatmap` | 写作热力图 |
| `footer` | 页脚 |

只要在 `parts/` 下新增同名 PHP 文件，并在后台模块构建器里加入对应类型，就能扩展新的首页模块。

## 五、配色与自定义

后台「主题 → 主题自定义」会把颜色保存为以下 setting：

- `theme_<slug>_color_header`：顶栏背景
- `theme_<slug>_color_footer`：底栏背景
- `theme_<slug>_color_bg`：页面背景
- `theme_<slug>_gray_mode`：灰度模式开关

主题里读取并注入 CSS 变量：

```php
<?php
$slug = 'qingyue';
$header = setting('theme_' . $slug . '_color_header', '#ffffff00');
$footer = setting('theme_' . $slug . '_color_footer', '#ffffff');
$bg     = setting('theme_' . $slug . '_color_bg', '#f1f7f4');
?>
<style>
:root {
    --header-bg: <?php echo e($header); ?>;
    --footer-bg: <?php echo e($footer); ?>;
    --bg: <?php echo e($bg); ?>;
}
</style>
```

建议 CSS 中不要写死颜色，统一使用变量，这样后台改色才能生效。

## 六、常用函数

| 函数 | 说明 |
| --- | --- |
| `e($str)` | HTML 转义输出，所有用户内容必须经过它 |
| `url($path = '')` | 生成站点绝对地址；外链、`data:` 原样返回 |
| `setting($key, $default = null)` | 读取站点配置 |
| `wp_menu_tree($menuId)` | 读取菜单树，返回含 `children` 的数组 |
| `wp_home_modules($slug)` | 读取首页模块配置 |
| `format_bytes($bytes)` | 格式化文件大小 |
| `excerpt($content, $length = 200)` | 生成纯文本摘要 |
| `csrf_field()` | 输出 CSRF 隐藏字段 |
| `render_template($template, $data)` | 渲染模板 |

引入静态资源时建议带文件修改时间，避免浏览器缓存旧文件：

```php
<link rel="stylesheet" href="<?php echo url('themes/qingyue/style.css'); ?>?v=<?php echo (int)(@filemtime($themeDir . '/style.css') ?: time()); ?>">
```

## 七、从零创建主题

1. 新建目录 `themes/mytheme/`
2. 编写 `theme.json`，`slug` 与目录名一致
3. 复制或编写 `header.php`、`footer.php`、`home.php`、`single.php`、`page.php`、`archive.php`
4. 在 `parts/` 下实现需要的首页模块
5. 编写 `style.css`，颜色使用 CSS 变量
6. 后台「主题」中启用新主题
7. 在「主题设置」里配置首页模块和配色

最小可用主题只需要 `theme.json` + `header.php` + `footer.php` + `single.php` + `page.php` + `archive.php` + `style.css`。

## 八、打包与分发

- 主题目录整体压缩为 ZIP，根目录或唯一一级子目录中需包含 `theme.json`
- 后台「主题 → 安装主题」上传 ZIP 即可安装
- 若填写了 `repo`，后续可通过 GitHub 仓库更新主题

## 九、注意事项

- 所有输出到 HTML 的动态内容都要用 `e()` 转义
- 前台模板不要直接拼接 SQL，统一使用 `Database` / `Model` 提供的方法
- 修改主题后如果前台样式没变化，先检查资源地址上的 `?v=` 是否更新
- 顶栏若使用透明背景，建议同时处理滚动状态，避免和正文内容重叠
