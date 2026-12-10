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
    render_template('header', ['pageTitle' => $category['name']]);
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
    $enabled = setting('store_global_discount_enabled', '0') === '1';
    $percent = (float)setting('store_global_discount', '0');
    $final = ($enabled && $percent > 0) ? round($price * (1 - $percent / 100), 2) : $price;
    $original = (float)$product['original_price'];
    return [
        'price'    => $final,
        'original' => $original > $final ? $original : 0,
        'discount' => $enabled && $percent > 0,
    ];
}

/** 商店商品列表页 */
function render_store_list(array $opts = []): void
{
    $pageNum = max(1, (int)($_GET['p'] ?? 1));
    $search = trim((string)($_GET['q'] ?? ''));
    $categoryId = isset($opts['category']) ? (int)$opts['category']['id'] : null;
    $tagId = isset($opts['tag']) ? (int)$opts['tag']['id'] : null;
    $result = Product::paginate($pageNum, 12, 'published', $categoryId, $search ?: null, ['tag_id' => $tagId]);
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
    render_template('header', ['pageTitle' => $title]);
    render_template('store', compact('products', 'pageNum', 'totalPages', 'storeCategories', 'storeTags', 'title', 'search', 'opts'));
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

// 加载主题
$theme = setting('theme', 'default');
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

// 当前站点信息
$siteName = setting('site_name', 'Wordpowered');
$siteDesc = setting('site_description', '');

// 路由分发
if ($path === '/' || $path === '/index.php') {
    // 首页：按模块配置顺序渲染（顶栏 / 封面 / 最新文章 / 分类文章 / 瀑布流 / 评论 / 标签 / 底栏）
    $modules = wp_home_modules($theme);
    $GLOBALS['wp_suppress_chrome'] = true;
    render_template('header', ['pageTitle' => $siteName]);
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
    // 文章详情
    $post = Post::findBySlug(rawurldecode($m[1]));
    if ($post === null) {
        http_response_code(404);
        render_template('header', ['pageTitle' => '文章不存在']);
        echo '<div class="container"><div class="not-found"><h2>404</h2><p>文章不存在或已删除。</p><a href="' . url() . '">返回首页</a></div></div>';
        render_template('footer');
        exit;
    }
    Post::incrementViews($post['id']);
    $tags = Post::tags($post['id']);
    $commentOpen = $post['comment_status'] === 'open' && setting('comment_enabled', '1') === '1';
    $comments = $commentOpen ? Comment::byPost($post['id']) : [];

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

    render_template('header', ['pageTitle' => $post['title'], 'isContentPage' => true]);
    render_template('single', compact('post', 'tags', 'comments'));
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
        render_template('header', ['pageTitle' => $product['title']]);
        render_template('store-product', compact('product', 'productTags', 'priceInfo'));
        render_template('footer');
    }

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
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                if (!\App\Core\Csrf::verify($_POST['_token'] ?? '')) {
                    $error = '会话已过期，请重试。';
                } else {
                    $priceInfo = store_price_info($product);
                    $qty = max(1, (int)($_POST['quantity'] ?? 1));
                    $amount = round($priceInfo['price'] * $qty, 2);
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
                            'product_title'    => $product['title'],
                            'product_cover'    => $product['cover'],
                            'quantity'         => $qty,
                            'amount'           => max(0, $amount - $discount),
                            'coupon_id'        => $couponId,
                            'discount_amount'  => $discount,
                            'status'           => 'pending',
                            'buyer_note'       => $buyerNote,
                            'address_snapshot' => $addressSnapshot,
                        ]);
                        $created = StoreOrder::find($orderId);
                        redirect('store/order/' . $created['order_no']);
                    }
                }
            }
            $priceInfo = store_price_info($product);
            $addresses = StoreAddress::byUser($userId);
            render_template('header', ['pageTitle' => '确认下单']);
            render_template('store-checkout', compact('product', 'priceInfo', 'addresses', 'error'));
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
            if ($act === 'trade_no' && in_array($order['status'], ['pending'], true)) {
                $tradeNo = mb_substr(trim((string)($_POST['trade_no'] ?? '')), 0, 160);
                StoreOrder::update((int)$order['id'], ['trade_no' => $tradeNo]);
                flash('success', '交易单号已提交，等待站长核实。');
            } elseif ($act === 'cancel' && $isOwner && in_array($order['status'], ['pending', 'paid'], true)) {
                StoreOrder::update((int)$order['id'], ['status' => 'cancelled', 'cancelled_at' => date('Y-m-d H:i:s')]);
                flash('success', '订单已取消。');
            }
            redirect('store/order/' . $order['order_no']);
        }
        $order = StoreOrder::findByNo(rawurldecode($m[1]));
        render_template('header', ['pageTitle' => '订单 ' . $order['order_no']]);
        render_template('store-order', compact('order'));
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
