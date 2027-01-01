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
            // 商品类型：新建时选择；已有订单后锁定，无订单时可修正
            $existing = $id > 0 ? Product::find($id) : null;
            $orderCount = 0;
            if ($id > 0) {
                try {
                    $orderCount = (int)(Database::fetch('SELECT COUNT(*) AS c FROM store_orders WHERE product_id = ?', [$id])['c'] ?? 0);
                } catch (\Throwable $e) {
                    $orderCount = 1;
                }
            }
            $typeLocked = $id > 0 && $orderCount > 0;
            $productType = $typeLocked
                ? Product::normalizeType($existing['type'] ?? 'virtual')
                : Product::normalizeType($_POST['type'] ?? ($existing['type'] ?? 'virtual'));
            $contentType = (string)($_POST['content_type'] ?? 'html');
            if (!in_array($contentType, ['html', 'markdown', 'bbcode', 'yitext'], true)) {
                $contentType = 'html';
            }
            // 定时上下架：datetime-local 转标准时间，留空表示立即上架 / 永久不下架
            $normalizeTime = function (mixed $value): ?string {
                $raw = trim((string)$value);
                if ($raw === '') {
                    return null;
                }
                $ts = strtotime(str_replace('T', ' ', $raw));
                return $ts !== false ? date('Y-m-d H:i:s', $ts) : null;
            };
            $data = [
                'title'          => $title,
                'slug'           => Product::uniqueSlug($title, (string)($_POST['slug'] ?? ''), $id),
                'description'    => trim((string)($_POST['description'] ?? '')),
                'content'        => (string)($_POST['content'] ?? ''),
                'content_type'   => $contentType,
                'cover'          => wp_media_value('cover', '', 'store'),
                'price'          => (float)($_POST['price'] ?? 0),
                'original_price' => isset($_POST['original_price']) ? (float)$_POST['original_price'] : (float)($existing['original_price'] ?? 0),
                'category_id'    => (int)($_POST['category_id'] ?? 0) ?: null,
                'status'         => ($_POST['status'] ?? 'draft') === 'published' ? 'published' : 'draft',
                'stock'          => isset($_POST['stock']) ? (int)$_POST['stock'] : (int)($existing['stock'] ?? -1),
                'delivery_text'  => (string)($_POST['delivery_text'] ?? ''),
                'delivery_file'  => trim((string)($_POST['delivery_file'] ?? '')),
                'sort_order'     => (int)($_POST['sort_order'] ?? 0),
                'variants'       => Product::normalizeVariants($_POST['variants_json'] ?? ''),
                'sub_months'     => Product::normalizeMonths($_POST['sub_months'] ?? '1'),
                'sub_auto_renew' => isset($_POST['sub_auto_renew']) ? 1 : ($productType === 'subscription' ? 0 : 1),
                'type'           => $productType,
                'publish_at'     => $normalizeTime($_POST['publish_at'] ?? ''),
                'unpublish_at'   => $normalizeTime($_POST['unpublish_at'] ?? ''),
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
// 老库首次使用：补齐商品类型 / 正文格式 / 订阅配置字段
Product::ensureSchema();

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
        <?php
        $isNewFlow = $editing === null;
        $chosenType = Product::normalizeType($_GET['type'] ?? '');
        $currentType = $editing !== null ? Product::normalizeType($editing['type'] ?? 'virtual') : $chosenType;
        // 有订单后属性锁定；无订单时允许修正（兼容早期版本属性未正确保存的商品）
        $editingTypeLocked = true;
        if ($editing !== null) {
            try {
                $editingTypeLocked = (int)(Database::fetch('SELECT COUNT(*) AS c FROM store_orders WHERE product_id = ?', [(int)$editing['id']])['c'] ?? 0) > 0;
            } catch (\Throwable $e) {
                $editingTypeLocked = true;
            }
        }
        $editingContentType = (string)($editing['content_type'] ?? 'html');
        if (!in_array($editingContentType, ['html', 'markdown', 'bbcode', 'yitext'], true)) {
            $editingContentType = 'html';
        }
        $editingContentMode = $editingContentType === 'html' ? 'rich' : $editingContentType;
        $modeLabels = ['rich' => '编辑器', 'markdown' => 'Markdown', 'bbcode' => 'BBCode', 'yitext' => '易文本'];
        ?>
        <div class="wp-detail-overlay">
            <div class="wp-detail-panel">
                <div class="wp-detail-head">
                    <div class="wp-detail-title">
                        <?php echo $editing ? '编辑商品' : '新建商品'; ?>
                        <?php if (!$editing && isset($_GET['type'])): ?>
                            <span class="badge badge-blue"><?php echo e(Product::typeLabel($chosenType)); ?></span>
                        <?php elseif ($editing): ?>
                            <span class="badge badge-blue"><?php echo e(Product::typeLabel(Product::normalizeType($editing['type'] ?? 'virtual'))); ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="wp-detail-head-actions">
                        <a href="<?php echo url('admin/index.php?page=products&tab=list'); ?>" class="modal-close" aria-label="关闭">×</a>
                    </div>
                </div>
                <?php if ($isNewFlow && !isset($_GET['type'])): ?>
                <div class="wp-detail-body" style="grid-template-columns:1fr;">
                    <div class="wp-detail-main" style="padding:26px;">
                        <h3 style="font-size:15px; margin:0 0 6px;">选择商品类型</h3>
                        <p class="hint" style="margin:0 0 18px;">类型决定发货方式与下单流程，<strong>创建后不可修改</strong>，请按实际售卖方式选择。</p>
                        <div class="product-type-grid">
                            <?php foreach (Product::TYPES as $typeKey => $typeLabel): ?>
                                <a class="product-type-card" href="<?php echo url('admin/index.php?page=products&tab=list&new=1&type=' . $typeKey); ?>">
                                    <span class="product-type-name"><?php echo e($typeLabel); ?></span>
                                    <span class="product-type-desc"><?php echo e(Product::TYPE_DESCS[$typeKey] ?? ''); ?></span>
                                    <span class="product-type-go">选择该类型 →</span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <?php else: ?>
                <div class="wp-detail-body" style="grid-template-columns:1fr;">
                    <div class="wp-detail-main" style="padding:22px 26px;">
            <form method="post" action="" enctype="multipart/form-data" onsubmit="return wp_product_sync_content()">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="save_product">
                <input type="hidden" name="id" value="<?php echo (int)($editing['id'] ?? 0); ?>">
                <?php if ($editingTypeLocked || $editing === null): ?>
                    <input type="hidden" name="type" value="<?php echo e($currentType); ?>">
                <?php endif; ?>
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
                <?php if (!$editingTypeLocked && $editing !== null): ?>
                <div class="form-group">
                    <label>商品属性</label>
                    <select name="type">
                        <?php foreach (Product::TYPES as $tk => $tl): ?>
                            <option value="<?php echo e($tk); ?>" <?php echo $currentType === $tk ? 'selected' : ''; ?>><?php echo e($tl); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="hint">该商品还没有订单，可在此修正属性；一旦产生订单，属性将永久锁定。</div>
                </div>
                <?php endif; ?>
                <div class="form-group">
                    <label>商品简介</label>
                    <textarea name="description" rows="2" placeholder="一句话描述，显示在商品卡片上"><?php echo e($editing['description'] ?? ''); ?></textarea>
                </div>
                <div class="form-group">
                    <div class="wp-field-head">
                        <label style="margin:0;">商品详情</label>
                        <div class="editor-mode-switch">
                            <button type="button" class="btn btn-sm btn-secondary editor-mode-current" onclick="wp_product_mode_toggle(event)">
                                <span id="product-mode-label"><?php echo e($modeLabels[$editingContentMode]); ?></span><span aria-hidden="true">▾</span>
                            </button>
                            <div class="editor-mode-menu" id="product-mode-menu" style="display:none;">
                                <?php foreach ($modeLabels as $mk => $mLabel): ?>
                                    <button type="button" class="editor-tab <?php echo $editingContentMode === $mk ? 'active' : ''; ?>" data-mode="<?php echo e($mk); ?>" onclick="wp_product_choose_mode('<?php echo e($mk); ?>')"><?php echo e($mLabel); ?></button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    <input type="hidden" name="content" id="post-content" value="<?php echo e((string)($editing['content'] ?? '')); ?>">
                    <input type="hidden" name="content_type" id="post-content-type" value="<?php echo e($editingContentType); ?>">
                    <?php
                    $esContent = (string)($editing['content'] ?? '');
                    $esMode = $editingContentMode;
                    include WP_ADMIN . '/includes/editor_shell.php';
                    ?>
                    <div class="hint">前台按所选格式渲染：编辑器为所见即所得富文本，Markdown / BBCode / 易文本请在源码框内按对应语法书写。</div>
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
                        <label>售价（<?php echo $currentType === 'subscription' ? '元 / 月' : '元'; ?>）</label>
                        <input type="number" step="0.01" min="0" name="price" value="<?php echo e((string)($editing['price'] ?? '0.00')); ?>">
                        <div class="hint">未添加套餐时按此价出售，添加套餐后以套餐价为准。</div>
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
                        <div style="display:flex; gap:8px; align-items:center;">
                            <select name="status" style="flex:1;">
                                <option value="published" <?php echo ($editing['status'] ?? '') === 'published' ? 'selected' : ''; ?>>已上架</option>
                                <option value="draft" <?php echo ($editing['status'] ?? 'draft') === 'draft' ? 'selected' : ''; ?>>草稿</option>
                            </select>
                            <button type="button" class="btn btn-sm btn-secondary publish-schedule-btn" onclick="wp_toggle_publish_panel(event)" title="定时上架 / 下架" aria-label="定时上下架">
                                <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M12 4a8 8 0 1 0 8 8h-2a6 6 0 1 1-6-6V4zm1 3v5.6l4.2 2.5 1-1.7-3.2-1.9V7h-2z"/><path fill="currentColor" d="M4 2l3 3-1.4 1.4-3-3z"/><path fill="currentColor" d="M20 2l-3 3 1.4 1.4 3-3z"/></svg>
                            </button>
                        </div>
                        <div class="publish-schedule-panel" id="publish-schedule-panel" style="display:none;">
                            <div class="form-row" style="margin-top:10px;">
                                <div class="form-group" style="margin-bottom:0;">
                                    <label style="font-size:12px;">开始上架时间</label>
                                    <input type="datetime-local" name="publish_at" value="<?php echo e(Product::datetimeLocal($editing['publish_at'] ?? null)); ?>">
                                </div>
                                <div class="form-group" style="margin-bottom:0;">
                                    <label style="font-size:12px;">自动下架时间</label>
                                    <input type="datetime-local" name="unpublish_at" value="<?php echo e(Product::datetimeLocal($editing['unpublish_at'] ?? null)); ?>">
                                </div>
                            </div>
                            <div class="hint">留空表示立即上架 / 永久不下架；需状态为「已上架」才会生效。</div>
                        </div>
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
                <?php if ($currentType === 'virtual'): ?>
                <h4 style="margin-bottom:10px; font-size:14px;">虚拟物品自动发货内容（用户付款后自动发货，买家在个人中心查看）</h4>
                <div class="form-group">
                    <label>发货文本</label>
                    <textarea name="delivery_text" rows="4" placeholder="例如：激活码、下载提取码、说明文字"><?php echo e($editing['delivery_text'] ?? ''); ?></textarea>
                </div>
                <div class="form-group">
                    <label>发货附件地址（可选）</label>
                    <input type="text" name="delivery_file" value="<?php echo e($editing['delivery_file'] ?? ''); ?>" placeholder="https://... 或附件库地址">
                </div>
                <?php elseif ($currentType === 'physical'): ?>
                <h4 style="margin-bottom:10px; font-size:14px;">实体商品发货</h4>
                <p class="hint" style="margin:-4px 0 12px;">实体商品需要物流发货：在订单详情点「发货」时填写物流公司与快递单号，买家可在订单详情查看物流进度。</p>
                <div class="form-group">
                    <label>发货备注（可选，买家可见）</label>
                    <textarea name="delivery_text" rows="3" placeholder="例如：已发出，预计 3 天到达"><?php echo e($editing['delivery_text'] ?? ''); ?></textarea>
                </div>
                <div class="form-group">
                    <label>发货附件地址（可选，如发票 / 说明书）</label>
                    <input type="text" name="delivery_file" value="<?php echo e($editing['delivery_file'] ?? ''); ?>" placeholder="https://... 或附件库地址">
                </div>
                <?php else: ?>
                <h4 style="margin-bottom:10px; font-size:14px;">订阅设置</h4>
                <p class="hint" style="margin:-4px 0 12px;">订阅商品按「元 / 月」计价，买家下单时选择一次购买几个月；开启自动续费后到期会用买家虚拟货币余额自动扣费续期。</p>
                <div class="form-row">
                    <div class="form-group">
                        <label>可选购买月数（逗号分隔）</label>
                        <input type="text" name="sub_months" value="<?php echo e((string)($editing['sub_months'] ?? '1,3,6,12')); ?>" placeholder="1,3,6,12">
                        <div class="hint">买家下单时从这些月数中单选，例如 1,3,6,12。</div>
                    </div>
                    <div class="form-group">
                        <label>自动续费</label>
                        <label class="checkbox">
                            <input type="checkbox" name="sub_auto_renew" value="1" <?php echo (int)($editing['sub_auto_renew'] ?? 1) === 1 ? 'checked' : ''; ?>>
                            允许买家开启自动续费（仅支持虚拟货币扣费）
                        </label>
                    </div>
                </div>
                <div class="form-group">
                    <label>订阅权益 / 开通说明（发货内容）</label>
                    <textarea name="delivery_text" rows="4" placeholder="例如：订阅期间可无限次下载全部资源"><?php echo e($editing['delivery_text'] ?? ''); ?></textarea>
                </div>
                <div class="form-group">
                    <label>发货附件地址（可选）</label>
                    <input type="text" name="delivery_file" value="<?php echo e($editing['delivery_file'] ?? ''); ?>" placeholder="https://... 或附件库地址">
                </div>
                <?php endif; ?>
                <div style="display:flex; gap:8px; margin-top:8px;">
                    <button type="submit" class="btn btn-primary">保存商品</button>
                    <a href="<?php echo url('admin/index.php?page=products&tab=list'); ?>" class="btn btn-secondary">取消</a>
                </div>
            </form>

            <!-- 编辑器弹窗：链接地址 / 链接模块 / 代码块 -->
            <div class="modal-overlay" id="url-panel" style="display:none;">
                <div class="modal" style="width:440px;">
                    <div class="modal-header">
                        <span class="card-title" id="url-panel-title">插入链接</span>
                        <button type="button" class="modal-close" onclick="wp_close_url_panel()">×</button>
                    </div>
                    <div class="modal-body">
                        <div class="form-group">
                            <label id="url-panel-label">链接地址</label>
                            <input type="text" id="url-panel-input" placeholder="https://..." onkeydown="if(event.key==='Enter'){event.preventDefault();wp_confirm_url_panel();}">
                        </div>
                        <div class="form-group" id="url-panel-text-group" style="display:none;">
                            <label>显示文字（可选）</label>
                            <input type="text" id="url-panel-text" placeholder="链接文字">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" onclick="wp_close_url_panel()">取消</button>
                        <button type="button" class="btn btn-primary" onclick="wp_confirm_url_panel()">确定</button>
                    </div>
                </div>
            </div>

            <div class="modal-overlay" id="link-card-panel" style="display:none;">
                <div class="modal" style="width:460px;">
                    <div class="modal-header">
                        <span class="card-title" id="link-card-title">链接小模块</span>
                        <button type="button" class="modal-close" onclick="wp_close_modal('link-card-panel')">×</button>
                    </div>
                    <div class="modal-body">
                        <div class="form-group">
                            <label for="link-card-img">图片地址</label>
                            <input type="text" id="link-card-img" placeholder="https://.../cover.png">
                        </div>
                        <div class="form-group">
                            <label for="link-card-name">名称</label>
                            <input type="text" id="link-card-name" placeholder="显示在卡片上的名称">
                        </div>
                        <div class="form-group">
                            <label for="link-card-desc">注释（可选）</label>
                            <input type="text" id="link-card-desc" placeholder="一句话说明">
                        </div>
                        <div class="form-group">
                            <label for="link-card-url">链接地址</label>
                            <input type="text" id="link-card-url" placeholder="https://...">
                        </div>
                        <div class="form-group">
                            <label for="link-card-target">打开方式</label>
                            <select id="link-card-target">
                                <option value="_blank">新窗口打开</option>
                                <option value="_self">当前窗口打开</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" onclick="wp_close_modal('link-card-panel')">取消</button>
                        <button type="button" class="btn btn-primary" onclick="wp_confirm_link_card()">插入</button>
                    </div>
                </div>
            </div>

            <div class="modal-overlay" id="code-panel" style="display:none;">
                <div class="modal" style="width:520px;">
                    <div class="modal-header">
                        <span class="card-title">插入代码块</span>
                        <button type="button" class="modal-close" onclick="wp_close_code_panel()">×</button>
                    </div>
                    <div class="modal-body">
                        <div class="form-group">
                            <label>语言（可选）</label>
                            <input type="text" id="code-lang-input" placeholder="例如：php / js / python">
                        </div>
                        <div class="form-group">
                            <label>代码内容</label>
                            <textarea id="code-content-input" rows="8" placeholder="粘贴代码..." style="font-family:monospace;"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" onclick="wp_close_code_panel()">取消</button>
                        <button type="button" class="btn btn-primary" onclick="wp_confirm_code_panel()">插入</button>
                    </div>
                </div>
            </div>
                    </div>
                </div>
                <?php endif; ?>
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
                        <th>属性</th>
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
                            <?php $rowType = Product::normalizeType($p['type'] ?? 'virtual'); ?>
                            <td><span class="badge <?php echo $rowType === 'physical' ? 'badge-orange' : ($rowType === 'subscription' ? 'badge-blue' : 'badge-green'); ?>"><?php echo e(Product::typeLabel($rowType)); ?></span></td>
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
                            <td>
                                <?php echo $p['status'] === 'published' ? '<span class="badge badge-green">已上架</span>' : '<span class="badge badge-gray">草稿</span>'; ?>
                                <?php
                                $pPublish = (string)($p['publish_at'] ?? '');
                                $pUnpublish = (string)($p['unpublish_at'] ?? '');
                                if ($p['status'] === 'published' && $pPublish !== '' && strtotime($pPublish) > time()) {
                                    echo '<div class="hint">将于 ' . e(substr($pPublish, 0, 16)) . ' 上架</div>';
                                }
                                if ($pUnpublish !== '') {
                                    echo '<div class="hint">' . e(substr($pUnpublish, 0, 16)) . ' 自动下架</div>';
                                }
                                ?>
                            </td>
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
