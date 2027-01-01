<?php
/**
 * 前台入口
 * 路由：首页 / 文章页 /article/{slug} / 分类 /category/{slug} / 标签 /tag/{slug} / 页面 /page/{slug} / 搜索 /search
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Models\Post;
use App\Models\Category;
use App\Models\Tag;
use App\Models\Page;
use App\Models\Menu;
use App\Models\Comment;
use App\Models\Product;
use App\Models\StoreOrder;
use App\Models\StoreCoupon;
use App\Models\StoreAddress;
use App\Models\Say;
use App\Models\Message;
use App\Models\Link;
use App\Core\Auth;
use App\Core\Markdown;
use App\Core\Csrf;

// 渲染分类归档（/category/{slug} 与短链 /{slug} 共用）
function render_category_archive(array $category): void
{
    $perPage = (int)setting('posts_per_page', '10');
    $pageNum = max(1, (int)($_GET['p'] ?? 1));
    $result = Post::paginate($pageNum, $perPage, 'published', $category['id']);
    $posts = $result['items'];
    $totalPages = max(1, (int)ceil($result['total'] / $perPage));
    $archiveCategories = Category::all();
    render_template('header', ['pageTitle' => $category['name'], 'archiveHeaderOverlay' => !empty($category['cover'])]);
    render_template('archive', compact('posts', 'pageNum', 'totalPages', 'category', 'archiveCategories'));
    render_template('footer');
}

// 渲染四季归档（按文章发布月份归类）
function render_season_archive(string $seasonKey): void
{
    $definitions = [
        'spring' => ['name' => '春', 'description' => '3 月至 5 月发布的文章', 'months' => [3, 4, 5]],
        'summer' => ['name' => '夏', 'description' => '6 月至 8 月发布的文章', 'months' => [6, 7, 8]],
        'autumn' => ['name' => '秋', 'description' => '9 月至 11 月发布的文章', 'months' => [9, 10, 11]],
        'winter' => ['name' => '冬', 'description' => '12 月至次年 2 月发布的文章', 'months' => [12, 1, 2]],
    ];
    $definition = $definitions[$seasonKey];
    $monthList = implode(',', $definition['months']);
    $perPage = (int)setting('posts_per_page', '10');
    $pageNum = max(1, (int)($_GET['p'] ?? 1));
    $offset = ($pageNum - 1) * $perPage;
    $total = (int)\App\Core\Database::fetch(
        "SELECT COUNT(*) AS c FROM posts
         WHERE status = 'published' AND MONTH(COALESCE(published_at, created_at)) IN ($monthList)"
    )['c'];
    $posts = \App\Core\Database::fetchAll(
        "SELECT p.*, c.name AS category_name, c.slug AS category_slug, u.nickname AS author_name, u.avatar AS author_avatar
         FROM posts p
         LEFT JOIN categories c ON p.category_id = c.id
         LEFT JOIN users u ON p.author_id = u.id
         WHERE p.status = 'published' AND MONTH(COALESCE(p.published_at, p.created_at)) IN ($monthList)
         ORDER BY COALESCE(p.published_at, p.created_at) DESC
         LIMIT $perPage OFFSET $offset"
    );
    $totalPages = max(1, (int)ceil($total / $perPage));
    $category = ['id' => 0, 'name' => $definition['name'] . '季', 'slug' => '', 'description' => $definition['description'], 'cover' => ''];
    $archiveCategories = Category::all();
    render_template('header', ['pageTitle' => $definition['name'] . '季文章']);
    render_template('archive', compact('posts', 'pageNum', 'totalPages', 'category', 'archiveCategories'));
    render_template('footer');
}

// 渲染标签归档（/tag/{slug} 与短链 /{slug} 共用）
function render_tag_archive(array $tag): void
{
    $perPage = (int)setting('posts_per_page', '10');
    $pageNum = max(1, (int)($_GET['p'] ?? 1));
    $total = (int)\App\Core\Database::fetch(
        "SELECT COUNT(*) AS c FROM post_tag pt JOIN posts p ON p.id = pt.post_id WHERE pt.tag_id = ? AND p.status = 'published'",
        [$tag['id']]
    )['c'];
    $offset = ($pageNum - 1) * $perPage;
    $posts = \App\Core\Database::fetchAll(
        "SELECT p.*, c.name AS category_name, c.slug AS category_slug
         FROM post_tag pt
         JOIN posts p ON p.id = pt.post_id
         LEFT JOIN categories c ON p.category_id = c.id
         WHERE pt.tag_id = ? AND p.status = 'published'
         ORDER BY p.created_at DESC LIMIT $perPage OFFSET $offset",
        [$tag['id']]
    );
    $totalPages = max(1, (int)ceil($total / $perPage));
    $archiveCategories = Category::all();
    render_template('header', ['pageTitle' => '标签：' . $tag['name']]);
    render_template('archive', compact('posts', 'pageNum', 'totalPages', 'tag', 'archiveCategories'));
    render_template('footer');
}

// ===== 商店辅助 =====

/** 计算商品售价（应用全场折扣） */
function store_price_info(array $product): array
{
    $price = (float)$product['price'];
    $percent = \App\Models\Promotion::globalDiscountPercent();
    $final = $percent > 0 ? round($price * (1 - $percent / 100), 2) : $price;
    $original = (float)$product['original_price'];
    // 折扣角标：优先按原价算，没有原价则按全场折扣算
    $markPrice = $original > $final ? $original : ($percent > 0 ? $price : 0.0);
    $offPercent = ($markPrice > 0 && $markPrice > $final) ? (int)round((1 - $final / $markPrice) * 100) : 0;
    return [
        'price'       => $final,
        'original'    => $original > $final ? $original : 0,
        'discount'    => $percent > 0,
        'off_percent' => $offPercent,
    ];
}

// ===== 虚拟货币 =====

/** 虚拟货币支付是否开启 */
function store_wallet_enabled(): bool
{
    return setting('store_wallet_enabled', '1') === '1';
}

/**
 * 用虚拟货币余额支付订单：扣款后自动发货
 * @return array{ok:bool,error?:string}
 */
function store_pay_with_wallet(array $order, int $userId): array
{
    if (!store_wallet_enabled()) {
        return ['ok' => false, 'error' => '虚拟货币支付暂未开启。'];
    }
    if ((int)($order['user_id'] ?? 0) !== $userId) {
        return ['ok' => false, 'error' => '无权操作该订单。'];
    }
    if ((string)$order['status'] !== 'pending') {
        return ['ok' => false, 'error' => '该订单当前状态不能支付。'];
    }
    $amount = round((float)$order['amount'], 2);
    if ($amount <= 0) {
        return ['ok' => false, 'error' => '订单金额异常。'];
    }
    // 先把订单改到 paid，避免并发重复扣款
    $affected = \App\Core\Database::execute(
        "UPDATE store_orders SET status = 'paid', pay_method = 'wallet', paid_at = NOW() WHERE id = ? AND status = 'pending'",
        [(int)$order['id']]
    );
    if ($affected !== 1) {
        return ['ok' => false, 'error' => '该订单已处理，请刷新页面。'];
    }
    $result = \App\Models\Wallet::change(
        $userId,
        -$amount,
        'consume',
        'order',
        (int)$order['id'],
        '购买 ' . (string)$order['product_title']
    );
    if (empty($result['ok'])) {
        \App\Core\Database::execute("UPDATE store_orders SET status = 'pending', paid_at = NULL WHERE id = ?", [(int)$order['id']]);
        $message = (string)($result['error'] ?? '支付失败。');
        if ($message === '余额不足。') {
            $message = '虚拟货币余额不足，请先到个人中心 → 虚拟货币充值。';
        }
        return ['ok' => false, 'error' => $message];
    }
    if (StoreOrder::typeOf($order) === 'physical') {
        // 实体商品：付款后进入「待发货」，等卖家填写物流单号再发货
        if (!empty($order['coupon_id'])) {
            \App\Models\StoreCoupon::markUsed((int)$order['coupon_id']);
        }
    } else {
        StoreOrder::ship((int)$order['id']);
    }
    return ['ok' => true];
}

// ===== 购物车（会话存储）=====
function wp_cart(): array
{
    $items = $_SESSION['wp_cart'] ?? [];
    return is_array($items) ? $items : [];
}

function wp_cart_save(array $items): void
{
    $_SESSION['wp_cart'] = $items;
}

function wp_cart_key(int $productId, int $variant): string
{
    return $productId . ':' . $variant;
}

/** 购物车条目对应的当前售价、标题与封面 */
function wp_cart_item_info(array $item): ?array
{
    $product = Product::find((int)($item['product_id'] ?? 0));
    if ($product === null || (string)$product['status'] !== 'published') {
        return null;
    }
    $priceInfo = store_price_info($product);
    $price = (float)$priceInfo['price'];
    $title = (string)$product['title'];
    $variantIndex = (int)($item['variant'] ?? -1);
    $variants = Product::variants($product);
    if ($variantIndex >= 0 && isset($variants[$variantIndex])) {
        $price = (float)$variants[$variantIndex]['price'];
        $title .= ' · ' . $variants[$variantIndex]['name'];
    }
    return [
        'product' => $product,
        'price'   => $price,
        'title'   => $title,
        'cover'   => (string)$product['cover'],
        'slug'    => (string)$product['slug'],
        'variant' => $variantIndex,
    ];
}

/** 商店商品列表页 */
function render_store_list(array $opts = []): void{
    $pageNum = max(1, (int)($_GET['p'] ?? 1));
    $search = trim((string)($_GET['q'] ?? ''));
    $categoryId = isset($opts['category']) ? (int)$opts['category']['id'] : null;
    $tagId = isset($opts['tag']) ? (int)$opts['tag']['id'] : null;
    $result = Product::paginate($pageNum, 12, 'published', $categoryId, $search ?: null, ['tag_id' => $tagId, 'publish_window' => true]);
    $products = $result['items'];
    $totalPages = max(1, (int)ceil($result['total'] / 12));
    $storeCategories = \App\Core\Database::fetchAll(
        "SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND p.status = 'published') AS product_count
         FROM product_categories c ORDER BY c.name ASC"
    );
    $storeTags = \App\Core\Database::fetchAll(
        'SELECT t.* FROM product_tags t ORDER BY t.name ASC'
    );
    $title = $opts['title'] ?? '商店';
    // 卡片列数与默认布局（模块未指定时使用）
    $storeGridCols = (int)setting('store_grid_cols', '4');
    if ($storeGridCols < 2 || $storeGridCols > 5) {
        $storeGridCols = 4;
    }
    $storeLayoutMode = setting('store_layout_mode', 'grid') === 'list' ? 'list' : 'grid';
    if (in_array($_GET['layout'] ?? '', ['grid', 'list'], true)) {
        $storeLayoutMode = (string)$_GET['layout'];
    }
    // 商店首页模块（后台「商店 → 模块」）
    $storeModules = store_modules();
    foreach ($storeModules as &$storeModule) {
        $moduleSettings = $storeModule['settings'] ?? [];
        if ($storeModule['type'] === 'grid' || $storeModule['type'] === 'list') {
            // source=all 时使用列表页的分页数据；category 时单独取指定数量
            if (($moduleSettings['source'] ?? 'all') === 'category') {
                $moduleCategory = (int)($moduleSettings['category_id'] ?? 0);
                $moduleLimit = max(1, (int)($moduleSettings['limit'] ?? 8));
                $moduleResult = Product::paginate(1, $moduleLimit, 'published', $moduleCategory > 0 ? $moduleCategory : null, null, ['publish_window' => true]);
                $storeModule['products'] = $moduleResult['items'];
                $storeModule['paged'] = false;
            } else {
                $storeModule['products'] = $products;
                $storeModule['paged'] = true;
            }
        }
    }
    unset($storeModule);
    render_template('header', ['pageTitle' => $title]);
    render_template('store', compact('products', 'pageNum', 'totalPages', 'storeCategories', 'storeTags', 'title', 'search', 'opts', 'storeGridCols', 'storeLayoutMode', 'storeModules'));
    render_template('footer');
}

if (!is_installed()) {
    header('Location: ' . url('install/'));
    exit;
}

// 解析请求路径
$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url($requestUri, PHP_URL_PATH) ?: '/';

// 兼容子目录部署：若 SCRIPT_NAME 含子目录前缀则剥离
$scriptName = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
$baseDir = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
// 去掉可能因重写而带的 /public 尾巴
if (str_ends_with($baseDir, '/public')) {
    $baseDir = substr($baseDir, 0, -7);
}
if ($baseDir !== '' && $baseDir !== '/' && str_starts_with($path, $baseDir)) {
    $path = substr($path, strlen($baseDir));
}
$path = '/' . trim($path, '/');
if ($path === '') {
    $path = '/';
}

// 加载主题；管理员可通过主题画廊临时预览，不写入全站设置
$activeTheme = (string)setting('theme', 'default');
$theme = $activeTheme;
$showThemeGallery = Auth::isAdmin() && ($_GET['theme_gallery'] ?? '') === '1';
if ($showThemeGallery) {
    $requestedTheme = $_GET['theme_preview'] ?? '';
    if (is_string($requestedTheme) && preg_match('/^[a-zA-Z0-9_-]+$/', $requestedTheme)
        && is_file(WP_THEMES . '/' . $requestedTheme . '/header.php')) {
        $theme = $requestedTheme;
    }
}
if ($theme !== $activeTheme) {
    $GLOBALS['wp_theme_preview'] = $theme;
}
$themeDir = WP_THEMES . '/' . $theme;

// 前台公共函数
function render_template(string $template, array $data = []): void
{
    global $themeDir;
    extract($data, EXTR_SKIP);
    $file = $themeDir . '/' . $template . '.php';
    if (is_file($file)) {
        include $file;
    } else {
        echo '模板文件不存在：' . $template;
    }
}

// 管理员专属主题预览画廊
function render_theme_preview_gallery(string $previewTheme, string $activeTheme): void
{
    $themes = [];
    foreach (glob(WP_THEMES . '/*') ?: [] as $dir) {
        $slug = basename($dir);
        if (!is_dir($dir) || !preg_match('/^[a-zA-Z0-9_-]+$/', $slug)
            || !is_file($dir . '/header.php')) {
            continue;
        }
        $metaFile = $dir . '/theme.json';
        $meta = is_file($metaFile) ? json_decode((string)file_get_contents($metaFile), true) : [];
        if (!is_array($meta)) {
            $meta = [];
        }
        $screenshot = $dir . '/screenshot.png';
        $themes[] = [
            'slug' => $slug,
            'name' => (string)($meta['name'] ?? $slug),
            'screenshot' => is_file($screenshot)
                ? url('themes/' . rawurlencode($slug) . '/screenshot.png') . '?v=' . (int)filemtime($screenshot)
                : '',
        ];
    }
    ?>
<div id="wp-theme-preview-gallery" aria-label="主题预览画廊">
<style>
    body.wp-theme-preview-active { padding-top: var(--wp-theme-gallery-height, 190px) !important; }
    body.wp-theme-preview-active .site-header { top: var(--wp-theme-gallery-height, 190px) !important; }
    body.wp-theme-preview-active .dropdown-menu { top: calc(var(--wp-theme-gallery-height, 190px) + 64px) !important; }
    #wp-theme-preview-gallery, #wp-theme-preview-gallery * { box-sizing: border-box; }
    #wp-theme-preview-gallery {
        position: fixed; top: 0; left: 0; right: 0; z-index: 2147483000;
        background: #fff; color: #1c1c1e; border-bottom: 1px solid #ddd;
        box-shadow: 0 4px 18px rgba(0,0,0,.12); font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", "PingFang SC", "Microsoft YaHei", sans-serif;
    }
    #wp-theme-preview-gallery .wp-theme-gallery-inner { max-width: 1440px; margin: 0 auto; padding: 10px 16px 12px; }
    #wp-theme-preview-gallery .wp-theme-gallery-head { display: flex; align-items: center; gap: 12px; margin-bottom: 8px; }
    #wp-theme-preview-gallery .wp-theme-gallery-title { font-size: 15px; font-weight: 700; white-space: nowrap; }
    #wp-theme-preview-gallery .wp-theme-gallery-note { flex: 1; color: #6b7280; font-size: 12px; }
    #wp-theme-preview-gallery .wp-theme-gallery-exit { padding: 4px 10px; border: 1px solid #d1d5db; border-radius: 2px; color: #1c1c1e; background: #fff; font-size: 12px; text-decoration: none; white-space: nowrap; }
    #wp-theme-preview-gallery .wp-theme-gallery-exit:hover { background: #f3f4f6; }
    #wp-theme-preview-gallery .wp-theme-gallery-list { display: flex; gap: 10px; overflow-x: auto; padding: 0 0 3px; }
    #wp-theme-preview-gallery .wp-theme-gallery-card { flex: 0 0 190px; padding: 6px; border: 1px solid #ddd; border-radius: 2px; background: #fff; color: #1c1c1e; text-decoration: none; }
    #wp-theme-preview-gallery .wp-theme-gallery-card:hover { border-color: #1c1c1e; }
    #wp-theme-preview-gallery .wp-theme-gallery-card.is-previewing { border: 2px solid #1c1c1e; padding: 5px; }
    #wp-theme-preview-gallery .wp-theme-gallery-shot { display: flex; align-items: center; justify-content: center; width: 100%; height: 72px; overflow: hidden; background: #000; color: #aaa; font-size: 12px; }
    #wp-theme-preview-gallery .wp-theme-gallery-shot img { width: 100%; height: 100%; object-fit: cover; object-position: top center; }
    #wp-theme-preview-gallery .wp-theme-gallery-name { display: block; margin-top: 6px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 13px; font-weight: 600; }
    #wp-theme-preview-gallery .wp-theme-gallery-badges { display: flex; gap: 5px; min-height: 18px; margin-top: 4px; }
    #wp-theme-preview-gallery .wp-theme-gallery-badge { padding: 1px 5px; border-radius: 2px; background: #e5e7eb; color: #374151; font-size: 10px; line-height: 16px; }
    #wp-theme-preview-gallery .wp-theme-gallery-badge.active { background: #dcf4e7; color: #146c43; }
    #wp-theme-preview-gallery .wp-theme-gallery-badge.previewing { background: #1c1c1e; color: #fff; }
    @media (max-width: 640px) {
        #wp-theme-preview-gallery .wp-theme-gallery-inner { padding-left: 10px; padding-right: 10px; }
        #wp-theme-preview-gallery .wp-theme-gallery-note { display: none; }
        #wp-theme-preview-gallery .wp-theme-gallery-head { justify-content: space-between; }
        #wp-theme-preview-gallery .wp-theme-gallery-card { flex-basis: 148px; }
        #wp-theme-preview-gallery .wp-theme-gallery-shot { height: 62px; }
    }
</style>
<div class="wp-theme-gallery-inner">
    <div class="wp-theme-gallery-head">
        <span class="wp-theme-gallery-title">主题预览</span>
        <span class="wp-theme-gallery-note">仅当前管理员可见，点击卡片临时切换，不会更改全站启用的主题。</span>
        <a class="wp-theme-gallery-exit" href="<?php echo e(url()); ?>">退出预览</a>
    </div>
    <div class="wp-theme-gallery-list">
        <?php foreach ($themes as $item): ?>
            <?php $previewUrl = url('?theme_gallery=1&theme_preview=' . rawurlencode($item['slug'])); ?>
            <a class="wp-theme-gallery-card <?php echo $item['slug'] === $previewTheme ? 'is-previewing' : ''; ?>"
               href="<?php echo e($previewUrl); ?>" title="点击预览 <?php echo e($item['name']); ?>">
                <span class="wp-theme-gallery-shot">
                    <?php if ($item['screenshot'] !== ''): ?>
                        <img src="<?php echo e($item['screenshot']); ?>" alt="<?php echo e($item['name']); ?>">
                    <?php else: ?>
                        暂无截图
                    <?php endif; ?>
                </span>
                <span class="wp-theme-gallery-name"><?php echo e($item['name']); ?></span>
                <span class="wp-theme-gallery-badges">
                    <?php if ($item['slug'] === $activeTheme): ?><span class="wp-theme-gallery-badge active">当前启用</span><?php endif; ?>
                    <?php if ($item['slug'] === $previewTheme): ?><span class="wp-theme-gallery-badge previewing">正在预览</span><?php endif; ?>
                </span>
            </a>
        <?php endforeach; ?>
    </div>
</div>
</div>
<script>
(function () {
    var gallery = document.getElementById('wp-theme-preview-gallery');
    if (!gallery || !document.body) return;
    document.body.classList.add('wp-theme-preview-active');
    function updateOffset() {
        var height = Math.ceil(gallery.getBoundingClientRect().height) + 'px';
        document.body.style.setProperty('--wp-theme-gallery-height', height);
        document.body.style.setProperty('padding-top', height, 'important');
    }
    updateOffset();
    window.addEventListener('resize', updateOffset);
    window.addEventListener('load', updateOffset);
})();
</script>
    <?php
}

// 管理员文章设备预览外壳，真实文章在 iframe 中按设备宽度渲染
function render_article_preview_shell(array $post): void
{
    $frameUrl = url('article/' . rawurlencode((string)$post['slug'])
        . '?post_preview=' . (int)$post['id'] . '&preview_frame=1');
    $isDraft = $post['status'] !== 'published' || $post['draft_content'] !== null;
    $previewTitle = (string)$post['title'];
    if ($post['status'] === 'published' && $post['draft_content'] !== null && $post['draft_title'] !== null) {
        $previewTitle = (string)$post['draft_title'];
    }
    ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>文章预览 - <?php echo e($previewTitle); ?></title>
<style>
    * { box-sizing: border-box; }
    html, body { width: 100%; height: 100%; margin: 0; overflow: hidden; }
    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", "PingFang SC", "Microsoft YaHei", sans-serif; background: #e5e7eb; color: #1c1c1e; }
    .article-device-bar { height: 66px; display: flex; align-items: center; gap: 20px; padding: 10px 20px; background: #fff; border-bottom: 1px solid #ddd; box-shadow: 0 2px 10px rgba(0,0,0,.08); position: relative; z-index: 2; }
    .article-device-info { flex: 1; min-width: 0; }
    .article-device-heading { display: flex; align-items: center; gap: 8px; font-size: 14px; font-weight: 700; }
    .article-device-title { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .article-device-badge { flex-shrink: 0; padding: 1px 6px; border-radius: 2px; background: #eef0f2; color: #4b5563; font-size: 10px; font-weight: 400; }
    .article-device-note { margin-top: 3px; color: #6b7280; font-size: 11px; }
    .article-device-actions { display: flex; gap: 4px; flex-shrink: 0; padding: 3px; background: #f0f1f2; border-radius: 4px; }
    .article-device-btn { min-width: 92px; padding: 7px 12px; border: 0; border-radius: 2px; background: transparent; color: #4b5563; font: inherit; font-size: 12px; cursor: pointer; }
    .article-device-btn:hover { background: #fff; color: #1c1c1e; }
    .article-device-btn.active { background: #1c1c1e; color: #fff; }
    .article-device-stage { height: calc(100vh - 66px); display: flex; justify-content: center; padding: 16px 20px; overflow: hidden; }
    .article-device-frame { width: 100%; max-width: 100%; height: 100%; background: #fff; box-shadow: 0 8px 30px rgba(0,0,0,.15); transition: width .25s ease; }
    .article-device-frame iframe { display: block; width: 100%; height: 100%; border: 0; background: #fff; }
    @media (max-width: 640px) {
        .article-device-bar { height: 62px; gap: 8px; padding: 8px 10px; }
        .article-device-note, .article-device-badge { display: none; }
        .article-device-heading { font-size: 12px; }
        .article-device-btn { min-width: 0; padding: 7px 9px; font-size: 11px; }
        .article-device-stage { height: calc(100vh - 62px); padding: 8px; }
    }
</style>
</head>
<body>
<header class="article-device-bar">
    <div class="article-device-info">
        <div class="article-device-heading">
            <span>文章预览</span>
            <span class="article-device-title"><?php echo e($previewTitle); ?></span>
            <span class="article-device-badge"><?php echo $isDraft ? '未发布内容' : '已发布内容'; ?></span>
        </div>
        <div class="article-device-note">使用真实前台主题，仅登录管理员可预览未发布修改。</div>
    </div>
    <div class="article-device-actions" role="toolbar" aria-label="选择预览设备">
        <button type="button" class="article-device-btn active" data-preview-device="pc" data-width="100%">PC 端</button>
        <button type="button" class="article-device-btn" data-preview-device="tablet" data-width="768px">iPad 端 · 768</button>
        <button type="button" class="article-device-btn" data-preview-device="mobile" data-width="390px">移动端 · 390</button>
    </div>
</header>
<main class="article-device-stage">
    <div class="article-device-frame" id="article-device-frame">
        <iframe src="<?php echo e($frameUrl); ?>" title="<?php echo e($previewTitle); ?>"></iframe>
    </div>
</main>
<script>
(function () {
    var frame = document.getElementById('article-device-frame');
    var buttons = document.querySelectorAll('[data-preview-device]');
    buttons.forEach(function (button) {
        button.addEventListener('click', function () {
            buttons.forEach(function (item) { item.classList.toggle('active', item === button); });
            frame.style.width = button.getAttribute('data-width');
            frame.setAttribute('data-device', button.getAttribute('data-preview-device'));
        });
    });
})();
</script>
</body>
</html>
    <?php
}

// 当前站点信息
$siteName = setting('site_name', 'Wordpowered');
$siteDesc = setting('site_description', '');

$previewIdInput = $_GET['post_preview'] ?? 0;
$requestedPreviewId = is_scalar($previewIdInput) ? (int)$previewIdInput : 0;
$showArticlePreviewShell = Auth::isAdmin()
    && ($_GET['preview_gallery'] ?? '') === '1'
    && $requestedPreviewId > 0;
if (($path === '/' || $path === '/index.php') && $showArticlePreviewShell) {
    $previewPost = Post::find($requestedPreviewId);
    if ($previewPost === null) {
        http_response_code(404);
        echo '文章不存在或已删除。';
        exit;
    }
    render_article_preview_shell($previewPost);
    exit;
}

// 路由分发
if ($path === '/' || $path === '/index.php') {
    // 首页：按模块配置顺序渲染（顶栏 / 封面 / 最新文章 / 分类文章 / 瀑布流 / 评论 / 标签 / 底栏）
    $modules = wp_home_modules($theme);
    $GLOBALS['wp_suppress_chrome'] = true;
    render_template('header', ['pageTitle' => $siteName]);
    if ($showThemeGallery) {
        render_theme_preview_gallery($theme, $activeTheme);
    }
    $themeMetaFile = $themeDir . '/theme.json';
    $themeMeta = is_file($themeMetaFile) ? json_decode((string)file_get_contents($themeMetaFile), true) : [];
    if (!empty($themeMeta['home_template'])) {
        render_template('home', compact('modules'));
    } else {
        $modulePrevType = '';
        foreach ($modules as $module) {
            $type = $module['type'] ?? '';
            $file = $themeDir . '/parts/' . $type . '.php';
            if (is_file($file)) {
                include $file;
                $modulePrevType = $type;
            }
        }
    }
    render_template('footer');

} elseif (preg_match('#^/article/([^/]+)$#', $path, $m)) {
    // 文章详情；管理员设备预览可读取草稿或未发布更新，且不会增加浏览量
    $requestedSlug = rawurldecode($m[1]);
    $isArticleFramePreview = Auth::isAdmin()
        && ($_GET['preview_frame'] ?? '') === '1'
        && $requestedPreviewId > 0;
    $post = $isArticleFramePreview ? Post::find($requestedPreviewId) : Post::findBySlug($requestedSlug);
    if ($isArticleFramePreview && $post !== null && (string)$post['slug'] !== $requestedSlug) {
        $post = null;
    }
    if ($isArticleFramePreview && $post !== null
        && $post['status'] === 'published' && $post['draft_content'] !== null) {
        $post['title'] = $post['draft_title'] ?? $post['title'];
        $post['content'] = $post['draft_content'];
        $post['excerpt'] = $post['draft_excerpt'] ?? $post['excerpt'];
        $post['content_type'] = $post['draft_content_type'] ?? $post['content_type'];
    }
    if ($post === null) {
        http_response_code(404);
        render_template('header', ['pageTitle' => '文章不存在']);
        echo '<div class="container"><div class="not-found"><h2>404</h2><p>文章不存在或已删除。</p><a href="' . url() . '">返回首页</a></div></div>';
        render_template('footer');
        exit;
    }
    if (!$isArticleFramePreview) {
        Post::incrementViews($post['id']);
    }
    $tags = Post::tags($post['id']);
    // 文章翻译：?lang=xx 时展示对应译文，并在页头提供语言切换
    $postTranslations = \App\Models\PostTranslation::available((int)$post['id']);
    $currentLangCode = '';
    if ($postTranslations !== []) {
        $requestedLang = strtolower(trim((string)($_GET['lang'] ?? '')));
        if ($requestedLang !== '') {
            foreach ($postTranslations as $translation) {
                if (strtolower((string)$translation['language_code']) !== $requestedLang) {
                    continue;
                }
                $currentLangCode = (string)$translation['language_code'];
                if ((string)$translation['title'] !== '') {
                    $post['title'] = (string)$translation['title'];
                }
                if ((string)($translation['excerpt'] ?? '') !== '') {
                    $post['excerpt'] = (string)$translation['excerpt'];
                }
                $post['content'] = (string)$translation['content'];
                $post['content_type'] = (string)($translation['content_type'] ?? 'markdown');
                break;
            }
        }
    }
    $langSwitcher = render_post_languages($postTranslations, $currentLangCode, (string)$post['slug']);
    $commentOpen = !$isArticleFramePreview && $post['comment_status'] === 'open' && setting('comment_enabled', '1') === '1';
    $comments = $commentOpen ? Comment::byPost($post['id']) : [];

    // 阅读权限：暗号解锁 / 付费购买（需在评论处理之前，避免被评论表单逻辑拦截）
    \App\Models\PostAccess::handleRequest($post);

    // 处理评论提交
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $commentOpen) {
        if (!Csrf::verify($_POST['_token'] ?? '')) {
            flash('error', '会话已过期，请重试。');
        } elseif (setting('comment_login_required', '0') === '1' && !\App\Core\Auth::check()) {
            flash('error', '请先登录后再发表评论。');
        } else {
            $authorName = trim($_POST['author_name'] ?? '');
            $content = trim($_POST['content'] ?? '');
            $email = trim($_POST['email'] ?? '');
            if ($authorName === '' || $content === '') {
                flash('error', '请填写昵称和评论内容。');
            } else {
                Comment::create([
                    'post_id' => $post['id'],
                    'user_id' => \App\Core\Auth::id() ?: null,
                    'author_name' => $authorName,
                    'email' => $email,
                    'content' => $content,
                ]);
                flash('success', '评论已提交' . (setting('comment_auto_approve', '1') === '1' ? '' : '，待审核后显示') . '。');
            }
        }
        redirect('article/' . $post['slug'] . '#comments');
    }

    render_template('header', [
        'pageTitle' => $post['title'],
        'isContentPage' => true,
        'articleHeaderOverlay' => setting('theme', 'default') === 'qingyue' && !empty($post['cover']),
    ]);
    render_template('single', compact('post', 'tags', 'comments', 'langSwitcher', 'postTranslations', 'currentLangCode'));
    render_template('footer');

} elseif ($path === '/archive') {
    // 归档：按年份 / 月份浏览
    $perPage = (int)setting('posts_per_page', '10');
    $pageNum = max(1, (int)($_GET['p'] ?? 1));
    // 有文章的年份，倒序
    $archiveYears = \App\Core\Database::fetchAll(
        "SELECT YEAR(COALESCE(published_at, created_at)) AS y, COUNT(*) AS c
         FROM posts WHERE status = 'published'
         GROUP BY y ORDER BY y DESC"
    );
    $validYears = array_map(fn($row) => (int)$row['y'], $archiveYears);
    $archiveYear = (int)($_GET['year'] ?? 0);
    if (!in_array($archiveYear, $validYears, true)) {
        $archiveYear = $validYears[0] ?? (int)date('Y');
    }
    $archiveMonth = (int)($_GET['month'] ?? 0);
    if ($archiveMonth < 1 || $archiveMonth > 12) {
        $archiveMonth = 0;
    }
    $archiveMonths = \App\Core\Database::fetchAll(
        "SELECT MONTH(COALESCE(published_at, created_at)) AS m, COUNT(*) AS c
         FROM posts WHERE status = 'published' AND YEAR(COALESCE(published_at, created_at)) = ?
         GROUP BY m ORDER BY m DESC",
        [$archiveYear]
    );
    $where = "p.status = 'published' AND YEAR(COALESCE(p.published_at, p.created_at)) = ?";
    $params = [$archiveYear];
    if ($archiveMonth > 0) {
        $where .= ' AND MONTH(COALESCE(p.published_at, p.created_at)) = ?';
        $params[] = $archiveMonth;
    }
    $total = (int)\App\Core\Database::fetch("SELECT COUNT(*) AS c FROM posts p WHERE $where", $params)['c'];
    $offset = ($pageNum - 1) * $perPage;
    $posts = \App\Core\Database::fetchAll(
        "SELECT p.*, c.name AS category_name, c.slug AS category_slug, u.nickname AS author_name
         FROM posts p
         LEFT JOIN categories c ON p.category_id = c.id
         LEFT JOIN users u ON p.author_id = u.id
         WHERE $where
         ORDER BY COALESCE(p.published_at, p.created_at) DESC
         LIMIT $perPage OFFSET $offset",
        $params
    );
    $totalPages = max(1, (int)ceil($total / $perPage));
    render_template('header', ['pageTitle' => '归档']);
    render_template('archive', compact('posts', 'pageNum', 'totalPages', 'archiveYear', 'archiveMonth', 'archiveYears', 'archiveMonths'));
    render_template('footer');

} elseif (preg_match('#^/category/([^/]+)$#', $path, $m)) {
    // 分类归档
    $category = Category::findBySlug(rawurldecode($m[1]));
    if ($category === null) {
        http_response_code(404);
        render_template('header', ['pageTitle' => '分类不存在']);
        echo '<div class="container"><div class="not-found"><h2>404</h2><p>分类不存在。</p></div></div>';
        render_template('footer');
        exit;
    }
    render_category_archive($category);

} elseif (preg_match('#^/season/(spring|summer|autumn|winter)$#', $path, $m)) {
    // 四季归档
    render_season_archive($m[1]);

} elseif (preg_match('#^/tag/([^/]+)$#', $path, $m)) {
    // 标签归档
    $tag = Tag::findBySlug(rawurldecode($m[1]));
    if ($tag === null) {
        http_response_code(404);
        render_template('header', ['pageTitle' => '标签不存在']);
        echo '<div class="container"><div class="not-found"><h2>404</h2><p>标签不存在。</p></div></div>';
        render_template('footer');
        exit;
    }
    render_tag_archive($tag);

} elseif (preg_match('#^/page/([^/]+)$#', $path, $m)) {
    // 独立页面
    $page = Page::findBySlug(rawurldecode($m[1]));
    if ($page === null) {
        http_response_code(404);
        render_template('header', ['pageTitle' => '页面不存在']);
        echo '<div class="container"><div class="not-found"><h2>404</h2><p>页面不存在。</p></div></div>';
        render_template('footer');
        exit;
    }
    render_template('header', ['pageTitle' => $page['title'], 'isContentPage' => true]);
    render_template('page', compact('page'));
    render_template('footer');

} elseif ($path === '/store' || $path === '/store/') {
    // 商店首页
    render_store_list();

} elseif (preg_match('#^/store/c/([^/]+)$#', $path, $m)) {
    $cat = \App\Core\Database::fetch('SELECT * FROM product_categories WHERE slug = ? LIMIT 1', [rawurldecode($m[1])]);
    if ($cat === null) {
        http_response_code(404);
        render_template('header', ['pageTitle' => '分类不存在']);
        echo '<div class="container"><div class="not-found"><h2>404</h2><p>商品分类不存在。</p></div></div>';
        render_template('footer');
    } else {
        render_store_list(['category' => $cat, 'title' => $cat['name']]);
    }

} elseif (preg_match('#^/store/t/([^/]+)$#', $path, $m)) {
    $tg = \App\Core\Database::fetch('SELECT * FROM product_tags WHERE slug = ? LIMIT 1', [rawurldecode($m[1])]);
    if ($tg === null) {
        http_response_code(404);
        render_template('header', ['pageTitle' => '标签不存在']);
        echo '<div class="container"><div class="not-found"><h2>404</h2><p>商品标签不存在。</p></div></div>';
        render_template('footer');
    } else {
        render_store_list(['tag' => $tg, 'title' => '标签：' . $tg['name']]);
    }

} elseif ($path === '/store/library' || $path === '/store/library/') {
    // 我的库：已购买且未退款的商品
    $libUser = \App\Core\Auth::user();
    if ($libUser === null) {
        flash('error', '请先登录后查看已购内容。');
        redirect('admin/login.php');
    }
    $libItems = \App\Models\StoreOrder::libraryForUser((int)$libUser['id']);
    render_template('header', ['pageTitle' => '库']);
    render_template('store-library', compact('libItems'));
    render_template('footer');

} elseif ($path === '/store/review' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    // 提交 / 修改评价
    $rvUser = \App\Core\Auth::user();
    if ($rvUser === null || !\App\Core\Csrf::verify($_POST['_token'] ?? '')) {
        flash('error', '请先登录后再评价。');
        redirect('admin/login.php');
    }
    $rvOrder = \App\Models\StoreOrder::find((int)($_POST['order_id'] ?? 0));
    if ($rvOrder === null || (int)$rvOrder['user_id'] !== (int)$rvUser['id'] || !in_array($rvOrder['status'], ['shipped', 'completed'], true)) {
        flash('error', '该订单暂不可评价。');
        redirect('admin/index.php?page=profile&view=store');
    }
    $rvRating = ($_POST['rating'] ?? 'good') === 'bad' ? 'bad' : 'good';
    \App\Models\StoreReview::saveForOrder($rvOrder, $rvRating, (string)($_POST['content'] ?? ''), (string)($_POST['content_type'] ?? 'html'));
    flash('success', '评价已提交，感谢你的反馈。');
    redirect('admin/index.php?page=profile&view=store');

} elseif (preg_match('#^/store/p/([^/]+)$#', $path, $m)) {
    // 商品详情
    $product = Product::findBySlug(rawurldecode($m[1]));
    if ($product === null) {
        http_response_code(404);
        render_template('header', ['pageTitle' => '商品不存在']);
        echo '<div class="container"><div class="not-found"><h2>404</h2><p>商品不存在或已下架。</p><a href="' . url('store') . '">返回商店</a></div></div>';
        render_template('footer');
    } else {
        $productTags = Product::tags((int)$product['id']);
        $priceInfo = store_price_info($product);
        $reviewFilter = in_array($_GET['review'] ?? '', ['good', 'bad'], true) ? (string)$_GET['review'] : 'all';
        $reviewSummary = \App\Models\StoreReview::summary((int)$product['id']);
        $reviewList = \App\Models\StoreReview::forProduct((int)$product['id'], $reviewFilter, 30);
        render_template('header', ['pageTitle' => $product['title']]);
        render_template('store-product', compact('product', 'productTags', 'priceInfo', 'reviewSummary', 'reviewList', 'reviewFilter'));
        render_template('footer');
    }

} elseif ($path === '/store/cart/add' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    // 加入购物车
    if (!\App\Core\Csrf::verify($_POST['_token'] ?? '')) {
        redirect('store');
    }
    $info = wp_cart_item_info([
        'product_id' => (int)($_POST['product_id'] ?? 0),
        'variant'    => (int)($_POST['variant'] ?? -1),
    ]);
    if ($info === null) {
        flash('error', '商品不存在或已下架。');
        redirect('store');
    }
    $qty = max(1, (int)($_POST['quantity'] ?? 1));
    $key = wp_cart_key((int)$info['product']['id'], (int)$info['variant']);
    $items = wp_cart();
    if (isset($items[$key])) {
        $items[$key]['qty'] = max(1, (int)$items[$key]['qty'] + $qty);
    } else {
        $items[$key] = [
            'product_id' => (int)$info['product']['id'],
            'variant'    => (int)$info['variant'],
            'qty'        => $qty,
            'price'      => $info['price'],
        ];
    }
    wp_cart_save($items);
    flash('success', '已加入购物车。');
    redirect('store/cart');

} elseif ($path === '/store/cart/update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    // 修改数量 / 移除
    if (\App\Core\Csrf::verify($_POST['_token'] ?? '')) {
        $key = (string)($_POST['key'] ?? '');
        $items = wp_cart();
        if ($key !== '' && isset($items[$key])) {
            if (($_POST['action'] ?? '') === 'remove') {
                unset($items[$key]);
                flash('success', '已从购物车移除。');
            } else {
                $items[$key]['qty'] = max(1, (int)($_POST['qty'] ?? 1));
                flash('success', '数量已更新。');
            }
            wp_cart_save($items);
        }
    }
    redirect('store/cart');

} elseif ($path === '/store/cart' || $path === '/store/cart/') {
    // 购物车：展示、降价提醒
    $cartRaw = wp_cart();
    $cartItems = [];
    $cartTotal = 0.0;
    $cartChanged = false;
    $cartUserId = (int)Auth::id();
    foreach ($cartRaw as $key => $item) {
        $info = wp_cart_item_info($item);
        if ($info === null) {
            unset($cartRaw[$key]);
            $cartChanged = true;
            continue;
        }
        $qty = max(1, (int)($item['qty'] ?? 1));
        // 降价提醒：加入购物车后价格变低时给登录用户发站内通知
        $snapshot = (float)($item['price'] ?? $info['price']);
        if ($cartUserId > 0 && $info['price'] + 0.001 < $snapshot) {
            try {
                \App\Core\Database::insert(
                    'INSERT INTO user_notifications (user_id, type, title, content, is_read, created_at) VALUES (?, ?, ?, ?, 0, NOW())',
                    [
                        $cartUserId,
                        'store',
                        '购物车商品降价提醒',
                        $info['title'] . ' 已降价：¥' . number_format($snapshot, 2) . ' → ¥' . number_format($info['price'], 2) . '，喜欢的可以下单啦。',
                    ]
                );
            } catch (\Throwable $e) {
                // 通知表缺失时忽略，不影响购物车
            }
            $cartRaw[$key]['price'] = $info['price'];
            $cartChanged = true;
        }
        $subtotal = round($info['price'] * $qty, 2);
        $cartTotal += $subtotal;
        $cartItems[] = [
            'key'      => $key,
            'info'     => $info,
            'qty'      => $qty,
            'subtotal' => $subtotal,
        ];
    }
    if ($cartChanged) {
        wp_cart_save($cartRaw);
    }
    render_template('header', ['pageTitle' => '购物车']);
    render_template('store-cart', compact('cartItems', 'cartTotal'));
    render_template('footer');

} elseif (preg_match('#^/store/checkout/([^/]+)$#', $path, $m)) {
    // 下单
    $product = Product::findBySlug(rawurldecode($m[1]));
    if ($product === null) {
        http_response_code(404);
        render_template('header', ['pageTitle' => '商品不存在']);
        echo '<div class="container"><div class="not-found"><h2>404</h2><p>商品不存在或已下架。</p></div></div>';
        render_template('footer');
    } elseif (!Auth::check()) {
        redirect('admin/login.php?redirect=' . rawurlencode('store/checkout/' . $product['slug']));
    } else {
        $userId = (int)Auth::id();
        $me = \App\Core\Database::fetch('SELECT store_status FROM users WHERE id = ? LIMIT 1', [$userId]);
        if ($me && $me['store_status'] === 'blocked') {
            render_template('header', ['pageTitle' => '无法下单']);
            echo '<div class="container"><div class="not-found"><h2>无法下单</h2><p>你的账号已被限制购买，请联系站长。</p></div></div>';
            render_template('footer');
        } else {
            $error = '';
            // 套餐（多规格）：?v=序号 决定单价
            $variants = Product::variants($product);
            $variantIndex = isset($_GET['v']) ? (int)$_GET['v'] : -1;
            $variant = ($variantIndex >= 0 && isset($variants[$variantIndex])) ? $variants[$variantIndex] : null;
            // 订阅商品：购买月数 / 自动续费
            $productType = Product::normalizeType($product['type'] ?? 'virtual');
            $isSubscription = $productType === 'subscription';
            $monthOptions = $isSubscription ? Product::monthOptions($product) : [];
            $allowAutoRenew = $isSubscription && (int)($product['sub_auto_renew'] ?? 1) === 1;
            $subMonths = 0;
            if ($isSubscription) {
                $subMonths = max(1, (int)($_POST['months'] ?? $_GET['m'] ?? 1));
                if (!in_array($subMonths, $monthOptions, true)) {
                    $subMonths = (int)($monthOptions[0] ?? 1);
                }
            }
            $subAutoRenew = $isSubscription && $allowAutoRenew
                && ((($_GET['ar'] ?? '') === '1') || !empty($_POST['auto_renew']));
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                if (!\App\Core\Csrf::verify($_POST['_token'] ?? '')) {
                    $error = '会话已过期，请重试。';
                } else {
                    $priceInfo = store_price_info($product);
                    if ($variant !== null) {
                        $priceInfo['price'] = (float)$variant['price'];
                        $priceInfo['original'] = (float)$variant['original_price'];
                    }
                    $qty = $isSubscription ? 1 : max(1, (int)($_POST['quantity'] ?? 1));
                    $amount = $isSubscription
                        ? round($priceInfo['price'] * $subMonths, 2)
                        : round($priceInfo['price'] * $qty, 2);
                    $discount = 0.0;
                    $couponId = null;
                    $couponCode = trim((string)($_POST['coupon_code'] ?? ''));
                    if ($couponCode !== '') {
                        $coupon = StoreCoupon::findUsable($couponCode);
                        if ($coupon === null) {
                            $error = '优惠券无效或已过期。';
                        } else {
                            $discount = StoreCoupon::discountFor($coupon, $amount);
                            if ($discount <= 0) {
                                $error = '该优惠券未达到最低消费。';
                            } else {
                                $couponId = (int)$coupon['id'];
                            }
                        }
                    }
                    if ($error === '') {
                        $payMethod = ($_POST['pay_method'] ?? '') === 'wallet' ? 'wallet' : 'qr';
                        $payTotal = round(max(0, $amount - $discount), 2);
                        if ($payMethod === 'wallet') {
                            // 虚拟货币支付优惠（在优惠券之后计算）
                            $walletPercent = \App\Models\Promotion::walletDiscountPercent();
                            if ($walletPercent > 0) {
                                $payTotal = round($payTotal * (1 - $walletPercent / 100), 2);
                            }
                            if (!store_wallet_enabled()) {
                                $error = '虚拟货币支付暂未开启。';
                            } elseif (\App\Models\Wallet::balance($userId) < $payTotal) {
                                $error = '虚拟货币余额不足（当前 ¥' . number_format(\App\Models\Wallet::balance($userId), 2) . '，需 ¥' . number_format($payTotal, 2) . '），请先到个人中心充值。';
                            }
                        }
                    }
                    if ($error === '') {
                        $addressSnapshot = '';
                        $addressId = (int)($_POST['address_id'] ?? 0);
                        if ($addressId > 0) {
                            $addr = StoreAddress::find($addressId);
                            if ($addr && (int)$addr['user_id'] === $userId) {
                                $addressSnapshot = StoreAddress::snapshot($addr);
                            }
                        }
                        if (!empty($_POST['buyer_note'])) {
                            $buyerNote = mb_substr(trim((string)$_POST['buyer_note']), 0, 500);
                        } else {
                            $buyerNote = '';
                        }
                        $orderId = StoreOrder::create([
                            'user_id'          => $userId,
                            'product_id'       => (int)$product['id'],
                            'product_title'    => $product['title']
                                . ($variant !== null ? ' · ' . $variant['name'] : '')
                                . ($isSubscription ? ' · ' . $subMonths . ' 个月' : ''),
                            'product_cover'    => $product['cover'],
                            'quantity'         => $qty,
                            'amount'           => $payTotal,
                            'coupon_id'        => $couponId,
                            'discount_amount'  => $discount,
                            'status'           => 'pending',
                            'pay_method'       => $payMethod,
                            'buyer_note'       => $buyerNote,
                            'address_snapshot' => $addressSnapshot,
                            'months'           => $isSubscription ? $subMonths : 0,
                            'auto_renew'       => $subAutoRenew ? 1 : 0,
                            'product_type'     => $productType,
                        ]);
                        $created = StoreOrder::find($orderId);
                        $paidFlag = '';
                        if ($payMethod === 'wallet' && $created !== null) {
                            $payResult = store_pay_with_wallet($created, $userId);
                            if (!empty($payResult['ok'])) {
                                flash('success', $productType === 'physical'
                                    ? '支付成功，等待站长通过物流发货。'
                                    : '支付成功，已自动发货，请查看发货内容。');
                                $paidFlag = '?paid=1';
                            } else {
                                flash('error', (string)($payResult['error'] ?? '支付失败，请稍后重试。'));
                            }
                        }
                        redirect('store/order/' . $created['order_no'] . $paidFlag);
                    }
                }
            }
            $priceInfo = store_price_info($product);
            if ($variant !== null) {
                $priceInfo['price'] = (float)$variant['price'];
                $priceInfo['original'] = (float)$variant['original_price'];
            }
            $addresses = StoreAddress::byUser($userId);
            render_template('header', ['pageTitle' => '确认下单']);
            render_template('store-checkout', compact('product', 'priceInfo', 'addresses', 'error', 'productType', 'isSubscription', 'monthOptions', 'subMonths', 'allowAutoRenew', 'subAutoRenew'));
            render_template('footer');
        }
    }

} elseif (preg_match('#^/store/order/([^/]+)$#', $path, $m)) {
    // 订单详情 / 填写交易单号
    $order = StoreOrder::findByNo(rawurldecode($m[1]));
    $isOwner = $order && Auth::check() && (int)$order['user_id'] === (int)Auth::id();
    if ($order === null || !($isOwner || Auth::isAdmin())) {
        http_response_code(404);
        render_template('header', ['pageTitle' => '订单不存在']);
        echo '<div class="container"><div class="not-found"><h2>404</h2><p>订单不存在或无权查看。</p></div></div>';
        render_template('footer');
    } else {
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && \App\Core\Csrf::verify($_POST['_token'] ?? '')) {
            $act = $_POST['action'] ?? '';
            $redirectExtra = '';
            if ($act === 'trade_no' && in_array($order['status'], ['pending'], true)) {
                $tradeNo = mb_substr(trim((string)($_POST['trade_no'] ?? '')), 0, 160);
                StoreOrder::update((int)$order['id'], ['trade_no' => $tradeNo]);
                flash('success', '交易单号已提交，等待站长核实。');
                $redirectExtra = '?submitted=1';
            } elseif ($act === 'pay_wallet' && $isOwner) {
                $payResult = store_pay_with_wallet($order, (int)Auth::id());
                if (!empty($payResult['ok'])) {
                    flash('success', StoreOrder::typeOf($order) === 'physical'
                        ? '支付成功，等待站长通过物流发货。'
                        : '支付成功，已自动发货，请查看发货内容。');
                    $redirectExtra = '?paid=1';
                } else {
                    flash('error', (string)($payResult['error'] ?? '支付失败。'));
                }
            } elseif ($act === 'cancel' && $isOwner && in_array($order['status'], ['pending', 'paid'], true)) {
                $cancelResult = StoreOrder::cancel((int)$order['id'], '买家主动取消');
                flash(!empty($cancelResult['ok']) ? 'success' : 'error', (string)$cancelResult['message']);
            }
            redirect('store/order/' . $order['order_no'] . $redirectExtra);
        }
        $order = StoreOrder::findByNo(rawurldecode($m[1]));
        $orderType = StoreOrder::typeOf($order);
        $justPaid = isset($_GET['paid']);
        $justSubmitted = isset($_GET['submitted']);
        render_template('header', ['pageTitle' => '订单 ' . $order['order_no']]);
        render_template('store-order', compact('order', 'orderType', 'justPaid', 'justSubmitted'));
        render_template('footer');
    }

} elseif ($path === '/says') {
    // 说说（全站）
    $perPage = 20;
    $pageNum = max(1, (int)($_GET['p'] ?? 1));
    $result = Say::paginate($pageNum, $perPage);
    $says = $result['items'];
    $totalPages = max(1, (int)ceil($result['total'] / $perPage));

    render_template('header', ['pageTitle' => '说说']);
    render_template('says', compact('says', 'pageNum', 'totalPages'));
    render_template('footer');

} elseif (preg_match('#^/says/([^/]+)$#', $path, $m)) {
    // 说说（按用户）
    $username = rawurldecode($m[1]);
    $author = \App\Core\Database::fetch('SELECT id, username, nickname, avatar FROM users WHERE username = ? LIMIT 1', [$username]);
    if ($author === null) {
        http_response_code(404);
        render_template('header', ['pageTitle' => '用户不存在']);
        echo '<div class="container"><div class="not-found"><h2>404</h2><p>用户不存在。</p></div></div>';
        render_template('footer');
    } else {
        $perPage = 20;
        $pageNum = max(1, (int)($_GET['p'] ?? 1));
        $result = Say::paginate($pageNum, $perPage, ['author_id' => (int)$author['id']]);
        $says = $result['items'];
        $totalPages = max(1, (int)ceil($result['total'] / $perPage));
        $sayAuthor = $author;
        render_template('header', ['pageTitle' => ($author['nickname'] ?: $author['username']) . ' 的说说']);
        render_template('says', compact('says', 'pageNum', 'totalPages', 'sayAuthor'));
        render_template('footer');
    }

} elseif ($path === '/messages') {
    // 留言板
    $boardEnabled = setting('messages_enabled', '1') === '1';
    $loginRequired = setting('messages_login_required', '0') === '1';
    $allowUserChoose = setting('messages_allow_user_choose', '0') === '1';
    $defaultVisibility = setting('messages_default_visibility', 'pending'); // public | pending | private

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$boardEnabled) {
            flash('error', '留言板未开启。');
        } elseif (!Csrf::verify($_POST['_token'] ?? '')) {
            flash('error', '会话已过期，请重试。');
        } elseif ($loginRequired && !Auth::check()) {
            flash('error', '请先登录后再留言。');
        } else {
            $content = trim((string)($_POST['content'] ?? ''));
            $user = Auth::check() ? Auth::user() : null;
            $nickname = trim((string)($_POST['nickname'] ?? ''));
            if ($nickname === '' && $user) {
                $nickname = trim((string)($user['nickname'] ?? '')) ?: (string)($user['username'] ?? '');
            }
            $email = trim((string)($_POST['email'] ?? ''));
            $website = trim((string)($_POST['website'] ?? ''));
            if ($nickname === '' || $content === '') {
                flash('error', '请填写昵称和留言内容。');
            } elseif ($website !== '' && (!filter_var($website, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $website))) {
                flash('error', '网站地址需以 http:// 或 https:// 开头。');
            } elseif (mb_strlen($content) > 2000) {
                flash('error', '留言内容过长（最多 2000 字）。');
            } else {
                // 默认可见性决定初始状态
                $status = 'approved';
                $visibility = 'public';
                if ($defaultVisibility === 'pending') {
                    $status = 'pending';
                    $visibility = 'public';
                } elseif ($defaultVisibility === 'private') {
                    $status = 'approved';
                    $visibility = 'private';
                }
                // 允许用户选择是否公开：不勾选则仅管理员可见
                if ($allowUserChoose && (string)($_POST['is_public'] ?? '0') !== '1') {
                    $visibility = 'private';
                    if ($status === 'pending') {
                        $status = 'approved'; // 私密留言无需公开审核，仅管理员可见
                    }
                }
                Message::create([
                    'user_id'    => $user ? (int)$user['id'] : null,
                    'nickname'   => mb_substr($nickname, 0, 60),
                    'email'      => mb_substr($email, 0, 120),
                    'website'    => mb_substr($website, 0, 255),
                    'content'    => mb_substr($content, 0, 2000),
                    'status'     => $status,
                    'visibility' => $visibility,
                    'ip'         => mb_substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
                ]);
                if ($status === 'pending') {
                    flash('success', '留言已提交，待管理员审核后显示。');
                } elseif ($visibility === 'private') {
                    flash('success', '留言已提交（仅管理员可见）。');
                } else {
                    flash('success', '留言已提交，已显示在留言板。');
                }
            }
        }
        redirect('messages');
    }

    $perPage = 20;
    $pageNum = max(1, (int)($_GET['p'] ?? 1));
    $messageFilter = (string)($_GET['filter'] ?? 'all');
    if (!in_array($messageFilter, ['all', 'unreplied', 'replied'], true)) {
        $messageFilter = 'all';
    }
    $composeMode = $boardEnabled && (string)($_GET['compose'] ?? '') === '1';
    $result = $composeMode ? ['total' => 0, 'items' => []] : Message::publicPaginate($pageNum, $perPage, $messageFilter);
    $messages = $result['items'];
    $totalPages = max(1, (int)ceil($result['total'] / $perPage));

    render_template('header', ['pageTitle' => '留言板']);
    render_template('messages', compact('messages', 'pageNum', 'totalPages', 'boardEnabled', 'loginRequired', 'allowUserChoose', 'messageFilter', 'composeMode'));
    render_template('footer');

} elseif ($path === '/links') {
    // 友情链接：分类浏览 / 动态 RSS / 申请
    $linkCategories = Link::categories();
    $linkCatSlug = trim((string)($_GET['cat'] ?? ''));
    $activeLinkCategory = $linkCatSlug !== '' ? Link::findCategoryBySlug($linkCatSlug) : null;
    $isRssView = $activeLinkCategory !== null && ($activeLinkCategory['type'] ?? 'normal') === 'rss';
    $linksApplyOpen = setting('links_apply_open', '1') === '1';
    $linksIntro = trim((string)setting('links_intro', ''));

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$linksApplyOpen) {
            flash('error', '友链申请暂未开放。');
        } elseif (!Csrf::verify($_POST['_token'] ?? '')) {
            flash('error', '会话已过期，请重试。');
        } else {
            $linkName = trim((string)($_POST['name'] ?? ''));
            $linkUrl = wp_link_url_safe((string)($_POST['url'] ?? ''));
            $linkDesc = mb_substr(trim((string)($_POST['description'] ?? '')), 0, 200);
            $linkRss = wp_link_url_safe((string)($_POST['rss'] ?? ''));
            $linkAvatar = wp_link_url_safe((string)($_POST['avatar'] ?? ''));
            $duplicate = $linkUrl !== '' ? \App\Core\Database::fetch('SELECT id FROM links WHERE url = ? LIMIT 1', [$linkUrl]) : null;
            if ($linkName === '' || $linkUrl === '') {
                flash('error', '请填写网站名称和有效的网站地址。');
            } elseif ($duplicate) {
                flash('error', '该网站已经提交过申请，请等待审核。');
            } else {
                $defaultCat = null;
                foreach ($linkCategories as $linkCategoryRow) {
                    if (($linkCategoryRow['type'] ?? 'normal') !== 'rss') {
                        $defaultCat = (int)$linkCategoryRow['id'];
                        break;
                    }
                }
                Link::create([
                    'category_id' => $defaultCat ?? 0,
                    'name'        => mb_substr($linkName, 0, 60),
                    'url'         => $linkUrl,
                    'description' => $linkDesc,
                    'avatar'      => $linkAvatar,
                    'rss'         => $linkRss,
                    'status'      => 'pending',
                ]);
                flash('success', '友链申请已提交，审核通过后会显示在列表中。');
            }
        }
        redirect('links' . ($linkCatSlug !== '' ? '?cat=' . rawurlencode($linkCatSlug) : ''));
    }

    if ($isRssView) {
        $links = [];
        $rssItems = wp_links_rss_items(Link::approved(), 30);
    } else {
        $links = Link::approved($activeLinkCategory ? (int)$activeLinkCategory['id'] : null);
        $rssItems = [];
    }

    render_template('header', ['pageTitle' => '友情链接']);
    render_template('links', compact('linkCategories', 'activeLinkCategory', 'isRssView', 'links', 'rssItems', 'linksApplyOpen', 'linksIntro'));
    render_template('footer');

} elseif ($path === '/search') {
    // 搜索
    $q = trim($_GET['q'] ?? '');
    $perPage = (int)setting('posts_per_page', '10');
    $pageNum = max(1, (int)($_GET['p'] ?? 1));
    $result = Post::paginate($pageNum, $perPage, 'published', null, $q);
    $posts = $result['items'];
    $totalPages = max(1, (int)ceil($result['total'] / $perPage));

    render_template('header', ['pageTitle' => '搜索：' . $q]);
    render_template('archive', compact('posts', 'pageNum', 'totalPages', 'q'));
    render_template('footer');

} elseif (preg_match('#^/([^/]+)$#', $path, $m)) {
    // 短链：/{分类别名} 或 /{标签别名}（前面所有精确路由优先，互不影响）
    $slug = rawurldecode($m[1]);
    $shortCategory = Category::findBySlug($slug);
    if ($shortCategory !== null) {
        render_category_archive($shortCategory);
    } else {
        $shortTag = Tag::findBySlug($slug);
        if ($shortTag !== null) {
            render_tag_archive($shortTag);
        } else {
            http_response_code(404);
            render_template('header', ['pageTitle' => '页面不存在']);
            echo '<div class="container"><div class="not-found"><h2>404</h2><p>页面不存在。</p><a href="' . url() . '">返回首页</a></div></div>';
            render_template('footer');
        }
    }

} else {
    echo '<div class="container"><div class="not-found"><h2>404</h2><p>页面不存在。</p><a href="' . url() . '">返回首页</a></div></div>';
    render_template('footer');
}
