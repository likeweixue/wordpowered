<?php
/**
 * 商店 - 商品管理（商品 / 分类 / 标签）
 */

declare(strict_types=1);

use App\Models\Product;
use App\Models\Setting;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;

$pageTitle = '商品';

$tab = $_GET['tab'] ?? 'list';
$editingId = (int)($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        flash('error', 'CSRF 校验失败。');
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'save_product') {
            $id = (int)($_POST['id'] ?? 0);
            $title = trim((string)($_POST['title'] ?? ''));
            if ($title === '') {
                flash('error', '请填写商品名称。');
                redirect('admin/index.php?page=products&tab=list');
            }
            $data = [
                'title'          => $title,
                'slug'           => Product::uniqueSlug($title, (string)($_POST['slug'] ?? ''), $id),
                'description'    => trim((string)($_POST['description'] ?? '')),
                'content'        => (string)($_POST['content'] ?? ''),
                'cover'          => wp_media_value('cover', '', 'store'),
                'price'          => (float)($_POST['price'] ?? 0),
                'original_price' => (float)($_POST['original_price'] ?? 0),
                'category_id'    => (int)($_POST['category_id'] ?? 0) ?: null,
                'status'         => ($_POST['status'] ?? 'draft') === 'published' ? 'published' : 'draft',
                'stock'          => (int)($_POST['stock'] ?? -1),
                'delivery_text'  => (string)($_POST['delivery_text'] ?? ''),
                'delivery_file'  => trim((string)($_POST['delivery_file'] ?? '')),
                'sort_order'     => (int)($_POST['sort_order'] ?? 0),
                'variants'       => Product::normalizeVariants($_POST['variants_json'] ?? ''),
            ];
            $tagIds = array_map('intval', (array)($_POST['tags'] ?? []));
            // 商品图集：g1 ~ g4
            Product::ensureSchema();
            $gallery = [];
            for ($gi = 1; $gi <= 4; $gi++) {
                $gv = wp_media_value('g' . $gi, trim((string)($_POST['g' . $gi] ?? '')), 'store');
                if ($gv !== '') {
                    $gallery[] = $gv;
                }
            }
            $galleryJson = json_encode($gallery, JSON_UNESCAPED_UNICODE);
            if ($id > 0) {
                Product::update($id, $data);
                Product::syncTags($id, $tagIds);
                Database::execute('UPDATE products SET gallery = ? WHERE id = ?', [$galleryJson, $id]);
                flash('success', '商品已更新。');
            } else {
                $data['author_id'] = Auth::id();
                $newId = Product::create($data);
                Product::syncTags($newId, $tagIds);
                Database::execute('UPDATE products SET gallery = ? WHERE id = ?', [$galleryJson, $newId]);
                flash('success', '商品已创建。');
            }
            redirect('admin/index.php?page=products&tab=list');

        } elseif ($action === 'delete_product') {
            Product::delete((int)($_POST['id'] ?? 0));
            flash('success', '商品已删除。');
            redirect('admin/index.php?page=products&tab=list');

        } elseif ($action === 'save_category') {
            $cid = (int)($_POST['id'] ?? 0);
            $name = trim((string)($_POST['name'] ?? ''));
            if ($name !== '') {
                $slug = trim((string)preg_replace('/[^a-zA-Z0-9\x{4e00}-\x{9fa5}-]+/u', '-', trim((string)($_POST['slug'] ?? '')) ?: $name), '-');
                if ($cid > 0) {
                    Database::execute('UPDATE product_categories SET name = ?, slug = ?, description = ? WHERE id = ?', [$name, $slug, (string)($_POST['description'] ?? ''), $cid]);
                } else {
                    Database::execute('INSERT INTO product_categories (name, slug, description) VALUES (?, ?, ?)', [$name, $slug, (string)($_POST['description'] ?? '')]);
                }
                flash('success', '商品分类已保存。');
            }
            redirect('admin/index.php?page=products&tab=categories');

        } elseif ($action === 'delete_category') {
            $cid = (int)($_POST['id'] ?? 0);
            Database::execute('UPDATE products SET category_id = NULL WHERE category_id = ?', [$cid]);
            Database::execute('DELETE FROM product_categories WHERE id = ?', [$cid]);
            flash('success', '商品分类已删除。');
            redirect('admin/index.php?page=products&tab=categories');

        } elseif ($action === 'save_tag') {
            $tid = (int)($_POST['id'] ?? 0);
            $name = trim((string)($_POST['name'] ?? ''));
            if ($name !== '') {
                $slug = trim((string)preg_replace('/[^a-zA-Z0-9\x{4e00}-\x{9fa5}-]+/u', '-', trim((string)($_POST['slug'] ?? '')) ?: $name), '-');
                if ($tid > 0) {
                    Database::execute('UPDATE product_tags SET name = ?, slug = ? WHERE id = ?', [$name, $slug, $tid]);
                } else {
                    Database::execute('INSERT INTO product_tags (name, slug) VALUES (?, ?)', [$name, $slug]);
                }
                flash('success', '商品标签已保存。');
            }
            redirect('admin/index.php?page=products&tab=tags');

        } elseif ($action === 'delete_tag') {
            $tid = (int)($_POST['id'] ?? 0);
            Database::execute('DELETE FROM product_tag WHERE tag_id = ?', [$tid]);
            Database::execute('DELETE FROM product_tags WHERE id = ?', [$tid]);
            flash('success', '商品标签已删除。');
            redirect('admin/index.php?page=products&tab=tags');
        }
    }
    redirect('admin/index.php?page=products&tab=' . $tab);
}

$tabs = ['list' => '商品列表', 'categories' => '分类', 'tags' => '标签'];

// 商品列表
$pageNum = max(1, (int)($_GET['p'] ?? 1));
$search = trim((string)($_GET['search'] ?? ''));
$statusFilter = $_GET['status'] ?? 'all';
if (!in_array($statusFilter, ['published', 'draft'], true)) {
    $statusFilter = 'all';
}
$sortKey = (string)($_GET['sort'] ?? '');
if (!in_array($sortKey, ['id', 'stock', 'price', 'sales'], true)) {
    $sortKey = '';
}
$sortDir = ($_GET['dir'] ?? '') === 'desc' ? 'desc' : 'asc';
$categoryFilter = (int)($_GET['category'] ?? 0);
$tagFilter = (int)($_GET['tag'] ?? 0);
$result = Product::paginate(
    $pageNum,
    20,
    $statusFilter,
    $categoryFilter ?: null,
    $search ?: null,
    ['order_by' => $sortKey, 'order_dir' => $sortDir, 'tag_id' => $tagFilter ?: null]
);
$products = $result['items'];
$totalPages = max(1, (int)ceil($result['total'] / 20));

// 列表链接生成器（保留筛选 / 排序条件）
$buildListUrl = function (array $overrides = []) use ($search, $statusFilter, $sortKey, $sortDir, $categoryFilter, $tagFilter): string {
    $params = array_filter([
        'page'     => 'products',
        'tab'      => 'list',
        'search'   => $search !== '' ? $search : null,
        'status'   => $statusFilter !== 'all' ? $statusFilter : null,
        'sort'     => $sortKey !== '' ? $sortKey : null,
        'dir'      => $sortKey !== '' ? $sortDir : null,
        'category' => $categoryFilter ?: null,
        'tag'      => $tagFilter ?: null,
    ], fn($v) => $v !== null && $v !== '');
    foreach ($overrides as $k => $v) {
        if ($v === null || $v === '') {
            unset($params[$k]);
        } else {
            $params[$k] = $v;
        }
    }
    return url('admin/index.php?' . http_build_query($params));
};
$sortHeader = function (string $key, string $label) use ($sortKey, $sortDir, $buildListUrl): string {
    $isActive = $sortKey === $key;
    $next = ($isActive && $sortDir === 'asc') ? 'desc' : 'asc';
    $arrow = $isActive ? ($sortDir === 'asc' ? '▲' : '▼') : '⇅';
    return '<a href="' . $buildListUrl(['sort' => $key, 'dir' => $next]) . '" class="th-sort' . ($isActive ? ' is-active' : '') . '">'
        . e($label) . '<span class="th-arrow">' . $arrow . '</span></a>';
};

// 顶栏「新建商品」按钮（位于「访问商店」右侧）
$topbarAction = '<a href="' . url('admin/index.php?page=products&tab=list&new=1') . '" class="btn btn-sm btn-primary">+ 新建商品</a>';

$productCategories = Database::fetchAll('SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS product_count FROM product_categories c ORDER BY c.name ASC');
$productTags = Database::fetchAll('SELECT t.*, (SELECT COUNT(*) FROM product_tag pt WHERE pt.tag_id = t.id) AS product_count FROM product_tags t ORDER BY t.name ASC');

$editing = $editingId > 0 ? Product::find($editingId) : null;
$editingTagIds = $editingId > 0 ? array_map(fn($t) => (int)$t['id'], Product::tags($editingId)) : [];
$editingGallery = $editing ? Product::gallery($editing) : [];

ob_start();
?>
<div class="card">
    <div class="theme-tabs">
        <?php foreach ($tabs as $key => $label): ?>
            <a href="<?php echo url('admin/index.php?page=products&tab=' . $key); ?>" class="theme-tab <?php echo $tab === $key ? 'active' : ''; ?>"><?php echo e($label); ?></a>
        <?php endforeach; ?>
        <?php if ($tab === 'list'): ?>
            <?php echo wp_admin_search('products', ['tab' => 'list'], '搜索商品...', $search); ?>
        <?php endif; ?>
    </div>

    <?php if ($tab === 'list'): ?>
        <?php if ($editingId > 0 || isset($_GET['new'])): ?>
        <div class="wp-detail-overlay">
            <div class="wp-detail-panel">
                <div class="wp-detail-head">
                    <div class="wp-detail-title"><?php echo $editing ? '编辑商品' : '新建商品'; ?></div>
                    <div class="wp-detail-head-actions">
                        <a href="<?php echo url('admin/index.php?page=products&tab=list'); ?>" class="modal-close" aria-label="关闭">×</a>
                    </div>
                </div>
                <div class="wp-detail-body" style="grid-template-columns:1fr;">
                    <div class="wp-detail-main" style="padding:22px 26px;">
            <form method="post" action="" enctype="multipart/form-data" onsubmit="return wp_product_sync_content()">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="save_product">
                <input type="hidden" name="id" value="<?php echo (int)($editing['id'] ?? 0); ?>">
                <div class="form-row">
                    <div class="form-group">
                        <label>商品名称</label>
                        <input type="text" name="title" value="<?php echo e($editing['title'] ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label>别名 (slug)</label>
                        <input type="text" name="slug" value="<?php echo e($editing['slug'] ?? ''); ?>" placeholder="留空自动生成">
                    </div>
                </div>
                <div class="form-group">
                    <label>商品简介</label>
                    <textarea name="description" rows="2" placeholder="一句话描述，显示在商品卡片上"><?php echo e($editing['description'] ?? ''); ?></textarea>
                </div>
                <div class="form-group">
                    <div class="wp-field-head">
                        <label style="margin:0;">商品详情</label>
                        <button type="button" class="btn btn-sm btn-secondary editor-mode-current" onclick="wp_product_mode_toggle()">
                            <span id="product-mode-label">富文本</span><span aria-hidden="true">▾</span>
                        </button>
                    </div>
                    <div id="product-content-rich" class="wp-inline-rich" contenteditable="true"><?php echo $editing['content'] ?? ''; ?></div>
                    <textarea name="content" id="product-content-source" rows="6" placeholder="支持 HTML" style="display:none;"><?php echo e($editing['content'] ?? ''); ?></textarea>
                </div>
                <div class="form-group">
                    <label>商品封面（16:9 推荐）</label>
                    <?php echo wp_media_field('cover', (string)($editing['cover'] ?? ''), '上传商品封面'); ?>
                    <input type="hidden" name="cover" id="cover-input" value="<?php echo e((string)($editing['cover'] ?? '')); ?>">
                </div>
                <div class="form-group">
                    <label>商品图集（轮播图，可选）</label>
                    <div class="product-gallery" id="product-gallery">
                        <?php for ($gi = 1; $gi <= 4; $gi++): ?>
                            <?php $gv = (string)($editingGallery[$gi - 1] ?? ''); ?>
                            <div class="product-gallery-item" data-slot="<?php echo $gi; ?>" style="<?php echo (!$gv && $gi > count($editingGallery) + 1) ? 'display:none;' : ''; ?>">
                                <?php echo wp_media_field('g' . $gi, $gv, '上传图片'); ?>
                                <input type="hidden" name="g<?php echo $gi; ?>" id="g<?php echo $gi; ?>-input" value="<?php echo e($gv); ?>">
                            </div>
                        <?php endfor; ?>
                        <button type="button" class="product-gallery-add" onclick="wp_gallery_add()" title="添加图片" aria-label="添加图片">+</button>
                    </div>
                    <div class="hint">第一张作为封面之外的轮播图，前台商品页可点击切换。</div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>售价（元）</label>
                        <input type="number" step="0.01" min="0" name="price" value="<?php echo e((string)($editing['price'] ?? '0.00')); ?>">
                    </div>
                    <div class="form-group">
                        <label>原价（元，可选）</label>
                        <input type="number" step="0.01" min="0" name="original_price" value="<?php echo e((string)($editing['original_price'] ?? '0.00')); ?>">
                    </div>
                    <div class="form-group">
                        <label>库存（-1 表示不限）</label>
                        <input type="number" name="stock" value="<?php echo (int)($editing['stock'] ?? -1); ?>">
                    </div>
                </div>
                <?php
                $productVariants = $editing !== null ? Product::variants($editing) : [];
                ?>
                <div class="form-group">
                    <label>套餐 / 规格（可选）</label>
                    <div class="variant-rows" id="variant-rows"></div>
                    <div class="variant-actions">
                        <button type="button" class="btn btn-sm btn-secondary" onclick="wp_variant_add()">+ 添加套餐</button>
                        <span class="hint" style="margin:0;">例如「小份 / 中份 / 大份」「月付 / 年付」。添加后前台由用户选择，价格以套餐为准；不添加则按上面的售价出售。</span>
                    </div>
                    <input type="hidden" name="variants_json" id="variants-json" value="<?php echo e(json_encode($productVariants, JSON_UNESCAPED_UNICODE)); ?>">
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>商品分类</label>
                        <select name="category_id">
                            <option value="0">不分类</option>
                            <?php foreach ($productCategories as $c): ?>
                                <option value="<?php echo $c['id']; ?>" <?php echo (int)($editing['category_id'] ?? 0) === (int)$c['id'] ? 'selected' : ''; ?>><?php echo e($c['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>状态</label>
                        <select name="status">
                            <option value="published" <?php echo ($editing['status'] ?? '') === 'published' ? 'selected' : ''; ?>>已上架</option>
                            <option value="draft" <?php echo ($editing['status'] ?? 'draft') === 'draft' ? 'selected' : ''; ?>>草稿</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>排序（越大越靠前）</label>
                        <input type="number" name="sort_order" value="<?php echo (int)($editing['sort_order'] ?? 0); ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label>商品标签</label>
                    <div class="checkbox-wrap">
                        <?php if ($productTags): foreach ($productTags as $t): ?>
                            <label class="checkbox">
                                <input type="checkbox" name="tags[]" value="<?php echo $t['id']; ?>" <?php echo in_array((int)$t['id'], $editingTagIds, true) ? 'checked' : ''; ?>>
                                <?php echo e($t['name']); ?>
                            </label>
                        <?php endforeach; else: ?>
                            <span class="hint">还没有商品标签，可在「标签」标签页创建。</span>
                        <?php endif; ?>
                    </div>
                </div>
                <hr style="border:none; border-top:1px solid #eee; margin:18px 0;">
                <h4 style="margin-bottom:10px; font-size:14px;">虚拟商品发货内容（用户付款并点击发货后才可见）</h4>
                <div class="form-group">
                    <label>发货文本</label>
                    <textarea name="delivery_text" rows="4" placeholder="例如：激活码、下载提取码、说明文字"><?php echo e($editing['delivery_text'] ?? ''); ?></textarea>
                </div>
                <div class="form-group">
                    <label>发货附件地址（可选）</label>
                    <input type="text" name="delivery_file" value="<?php echo e($editing['delivery_file'] ?? ''); ?>" placeholder="https://... 或附件库地址">
                </div>
                <div style="display:flex; gap:8px; margin-top:8px;">
                    <button type="submit" class="btn btn-primary">保存商品</button>
                    <a href="<?php echo url('admin/index.php?page=products&tab=list'); ?>" class="btn btn-secondary">取消</a>
                </div>
            </form>
                    </div>
                </div>
            </div>
        </div>
        <?php else: ?>
            <?php if ($products): ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead><tr>
                        <th style="width:60px;">封面</th>
                        <th><?php echo $sortHeader('id', '商品号'); ?></th>
                        <th>名称</th>
                        <th>
                            <div class="th-filter">
                                <button type="button" class="th-filter-btn" onclick="wp_th_toggle('cat')">分类<span class="th-arrow">▾</span></button>
                                <div class="th-filter-menu" id="th-menu-cat">
                                    <input type="text" class="th-filter-search" placeholder="搜索分类" oninput="wp_th_search(this)">
                                    <a href="<?php echo $buildListUrl(['category' => null, 'p' => null]); ?>" class="<?php echo $categoryFilter === 0 ? 'active' : ''; ?>">全部分类</a>
                                    <?php foreach ($productCategories as $c): ?>
                                        <a href="<?php echo $buildListUrl(['category' => (int)$c['id'], 'p' => null]); ?>" class="<?php echo $categoryFilter === (int)$c['id'] ? 'active' : ''; ?>"><?php echo e($c['name']); ?><span class="th-count"><?php echo (int)$c['product_count']; ?></span></a>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </th>
                        <th>
                            <div class="th-filter">
                                <button type="button" class="th-filter-btn" onclick="wp_th_toggle('tag')">标签<span class="th-arrow">▾</span></button>
                                <div class="th-filter-menu" id="th-menu-tag">
                                    <input type="text" class="th-filter-search" placeholder="搜索标签" oninput="wp_th_search(this)">
                                    <a href="<?php echo $buildListUrl(['tag' => null, 'p' => null]); ?>" class="<?php echo $tagFilter === 0 ? 'active' : ''; ?>">全部标签</a>
                                    <?php foreach ($productTags as $t): ?>
                                        <a href="<?php echo $buildListUrl(['tag' => (int)$t['id'], 'p' => null]); ?>" class="<?php echo $tagFilter === (int)$t['id'] ? 'active' : ''; ?>"># <?php echo e($t['name']); ?><span class="th-count"><?php echo (int)$t['product_count']; ?></span></a>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </th>
                        <th><?php echo $sortHeader('price', '价格'); ?></th>
                        <th><?php echo $sortHeader('stock', '库存'); ?></th>
                        <th><?php echo $sortHeader('sales', '销量'); ?></th>
                        <th>
                            <div class="th-filter">
                                <button type="button" class="th-filter-btn" onclick="wp_th_toggle('status')">状态<span class="th-arrow">▾</span></button>
                                <div class="th-filter-menu" id="th-menu-status">
                                    <a href="<?php echo $buildListUrl(['status' => null, 'p' => null]); ?>" class="<?php echo $statusFilter === 'all' ? 'active' : ''; ?>">全部</a>
                                    <a href="<?php echo $buildListUrl(['status' => 'published', 'p' => null]); ?>" class="<?php echo $statusFilter === 'published' ? 'active' : ''; ?>">已上架</a>
                                    <a href="<?php echo $buildListUrl(['status' => 'draft', 'p' => null]); ?>" class="<?php echo $statusFilter === 'draft' ? 'active' : ''; ?>">草稿</a>
                                </div>
                            </div>
                        </th>
                        <th>操作</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($products as $p): ?>
                        <tr>
                            <td class="col-cover"><?php if ($p['cover']): ?><img src="<?php echo e(url($p['cover'])); ?>" alt=""><?php endif; ?></td>
                            <td><code><?php echo e($p['product_no']); ?></code></td>
                            <td><a href="<?php echo url('admin/index.php?page=products&tab=list&id=' . $p['id']); ?>"><?php echo e($p['title']); ?></a></td>
                            <td><?php echo e($p['category_name'] ?? '—'); ?></td>
                            <td>
                                <?php $rowTags = Product::tags((int)$p['id']); ?>
                                <?php if ($rowTags): ?>
                                    <?php foreach ($rowTags as $rt): ?><span class="badge badge-gray"># <?php echo e($rt['name']); ?></span> <?php endforeach; ?>
                                <?php else: ?>—<?php endif; ?>
                            </td>
                            <td>¥<?php echo number_format((float)$p['price'], 2); ?></td>
                            <td><?php echo (int)$p['stock'] < 0 ? '不限' : (int)$p['stock']; ?></td>
                            <td><?php echo (int)$p['sales']; ?></td>
                            <td><?php echo $p['status'] === 'published' ? '<span class="badge badge-green">已上架</span>' : '<span class="badge badge-gray">草稿</span>'; ?></td>
                            <td class="actions">
                                <a href="<?php echo url('store/p/' . rawurlencode($p['slug'])); ?>" target="_blank" class="btn btn-sm btn-secondary">预览</a>
                                <form method="post" action="" style="display:inline;" onsubmit="return wp_confirm('删除该商品？')">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="delete_product">
                                    <input type="hidden" name="id" value="<?php echo $p['id']; ?>">
                                    <button type="submit" class="btn btn-sm btn-danger">删除</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($totalPages > 1): ?>
            <div class="pagination">
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <?php if ($i === $pageNum): ?><span class="current"><?php echo $i; ?></span>
                    <?php else: ?><a href="<?php echo $buildListUrl(['p' => $i]); ?>"><?php echo $i; ?></a><?php endif; ?>
                <?php endfor; ?>
            </div>
            <?php endif; ?>
            <?php else: ?>
                <div class="empty"><p><?php echo ($search !== '' || $statusFilter !== 'all' || $categoryFilter || $tagFilter) ? '没有匹配的商品，试试调整筛选条件。' : '还没有商品。'; ?></p></div>
            <?php endif; ?>
        <?php endif; ?>

    <?php elseif ($tab === 'categories'): ?>
        <form method="post" action="" class="inline-form">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="save_category">
            <input type="text" name="name" placeholder="分类名称" required>
            <input type="text" name="slug" placeholder="别名（可留空）">
            <input type="text" name="description" placeholder="描述（可选）">
            <button type="submit" class="btn btn-sm btn-primary">添加分类</button>
        </form>
        <?php if ($productCategories): ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>名称</th><th>别名</th><th>商品数</th><th>描述</th><th>操作</th></tr></thead>
                <tbody>
                <?php foreach ($productCategories as $c): ?>
                    <tr>
                        <td><?php echo e($c['name']); ?></td>
                        <td><a href="<?php echo url('store/c/' . rawurlencode($c['slug'])); ?>" target="_blank" title="打开前台"><code><?php echo e($c['slug']); ?></code></a></td>
                        <td><?php echo (int)$c['product_count']; ?></td>
                        <td><?php echo e($c['description'] ?? ''); ?></td>
                        <td>
                            <form method="post" action="" style="display:inline;" onsubmit="return wp_confirm('删除该分类？其下商品将变为未分类。')">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="delete_category">
                                <input type="hidden" name="id" value="<?php echo $c['id']; ?>">
                                <button type="submit" class="btn btn-sm btn-danger">删除</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?><div class="empty"><p>还没有商品分类。</p></div><?php endif; ?>

    <?php else: ?>
        <form method="post" action="" class="inline-form">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="save_tag">
            <input type="text" name="name" placeholder="标签名称" required>
            <input type="text" name="slug" placeholder="别名（可留空）">
            <button type="submit" class="btn btn-sm btn-primary">添加标签</button>
        </form>
        <?php if ($productTags): ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>名称</th><th>别名</th><th>商品数</th><th>操作</th></tr></thead>
                <tbody>
                <?php foreach ($productTags as $t): ?>
                    <tr>
                        <td><span class="badge badge-gray"># <?php echo e($t['name']); ?></span></td>
                        <td><a href="<?php echo url('store/t/' . rawurlencode($t['slug'])); ?>" target="_blank"><code><?php echo e($t['slug']); ?></code></a></td>
                        <td><?php echo (int)$t['product_count']; ?></td>
                        <td>
                            <form method="post" action="" style="display:inline;" onsubmit="return wp_confirm('删除该标签？')">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="delete_tag">
                                <input type="hidden" name="id" value="<?php echo $t['id']; ?>">
                                <button type="submit" class="btn btn-sm btn-danger">删除</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?><div class="empty"><p>还没有商品标签。</p></div><?php endif; ?>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
admin_render_content($content);
