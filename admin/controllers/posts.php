<?php
/**
 * 文章管理：列表
 */

declare(strict_types=1);

use App\Models\Post;
use App\Models\Category;
use App\Models\Tag;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Csrf;

$pageTitle = '文章';

$status = $_GET['status'] ?? 'all';
$search = trim($_GET['search'] ?? '');
$pageNum = max(1, (int)($_GET['p'] ?? 1));
$perPage = 20;
$filterCategory = (int)($_GET['category'] ?? 0);
$filterTag = (int)($_GET['tag'] ?? 0);
$filterAuthor = (int)($_GET['author'] ?? 0);
$filterVisibility = $_GET['visibility'] ?? '';

// 个人中心态：self=1 或非管理员，只看自己的文章，侧栏保持精简
$selfMode = (($_GET['self'] ?? '') === '1') || !Auth::isAdmin();
$selfSuffix = $selfMode ? '&self=1' : '';

// 判断是否为 AJAX 请求
$wpIsAjax = (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest');

// 处理操作
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        if ($wpIsAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'CSRF 校验失败'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        flash('error', 'CSRF 校验失败。');
    } else {
        $action = $_POST['action'] ?? '';

        // ===== AJAX 动作：返回 JSON，不跳转 =====
        if ($wpIsAjax && in_array($action, ['toggle_visibility', 'unpublish', 'delete', 'set_category', 'set_cover', 'save_settings', 'create_tag'], true)) {
            header('Content-Type: application/json; charset=utf-8');

            $wpJson = static function (array $data): void {
                echo json_encode($data, JSON_UNESCAPED_UNICODE);
                exit;
            };
            // 加载文章并校验归属：非管理员只能操作自己的文章
            $wpLoadPost = static function (int $id): ?array {
                $p = Post::find($id);
                if (!$p) {
                    return null;
                }
                if (!Auth::isAdmin() && (int)$p['author_id'] !== (int)Auth::id()) {
                    return null;
                }
                return $p;
            };

            if ($action === 'create_tag') {
                $tagName = trim((string)($_POST['tag_name'] ?? ''));
                if ($tagName === '') {
                    $wpJson(['ok' => false, 'error' => '标签名不能为空']);
                }
                $slug = preg_replace('/[^a-zA-Z0-9\x{4e00}-\x{9fa5}-]+/u', '-', $tagName);
                $slug = trim($slug, '-') ?: 'tag-' . time();
                $newId = \App\Models\Tag::create(['name' => $tagName, 'slug' => $slug]);
                $wpJson(['ok' => true, 'id' => $newId, 'name' => $tagName]);
            }

            $id = (int)($_POST['id'] ?? 0);
            $p = $wpLoadPost($id);
            if (!$p) {
                $wpJson(['ok' => false, 'error' => '文章不存在或无权操作']);
            }

            if ($action === 'toggle_visibility') {
                $newStatus = $p['status'] === 'published' ? 'draft' : 'published';
                if ($newStatus === 'published' && \App\Models\PostReview::needsReview(Auth::user() ?? [])) {
                    // 需要审核：不直接上线，改为提交审核
                    \App\Models\PostReview::submit((int)$p['id'], Auth::user() ?? []);
                    $wpJson(['ok' => true, 'status' => 'draft', 'review' => true]);
                }
                Post::update($p['id'], ['status' => $newStatus]);
                $wpJson(['ok' => true, 'status' => $newStatus]);
            }
            if ($action === 'unpublish') {
                Post::update($p['id'], ['status' => 'draft']);
                $wpJson(['ok' => true, 'status' => 'draft']);
            }
            if ($action === 'delete') {
                // 敏感操作：已开启双重认证的用户需额外校验动态码
                if (\App\Core\TwoFactor::needsSensitiveVerify(Auth::id())) {
                    if (!\App\Core\TwoFactor::verifyCode(Auth::id(), (string)($_POST['_otp'] ?? ''))) {
                        $wpJson(['ok' => false, 'error' => '该操作需要二次验证：请重新删除并输入验证器动态码。']);
                    }
                    \App\Core\TwoFactor::markVerified();
                }
                Post::trash($p['id']);
                $wpJson(['ok' => true]);
            }
            if ($action === 'restore') {
                Post::restore($p['id']);
                $wpJson(['ok' => true]);
            }
            if ($action === 'force_delete') {
                if (\App\Core\TwoFactor::needsSensitiveVerify(Auth::id())) {
                    if (!\App\Core\TwoFactor::verifyCode(Auth::id(), (string)($_POST['_otp'] ?? ''))) {
                        $wpJson(['ok' => false, 'error' => '彻底删除需要二次验证：请输入验证器动态码。']);
                    }
                    \App\Core\TwoFactor::markVerified();
                }
                Post::delete($p['id']);
                $wpJson(['ok' => true]);
            }
            if ($action === 'set_category') {
                $cid = (int)($_POST['category_id'] ?? 0);
                Post::update($p['id'], ['category_id' => $cid > 0 ? $cid : null]);
                $cat = $cid > 0 ? Category::find($cid) : null;
                $wpJson(['ok' => true, 'category_id' => $cid, 'name' => $cat ? $cat['name'] : '未分类']);
            }
            if ($action === 'set_cover') {
                $cover = trim((string)($_POST['cover'] ?? ''));
                Post::update($p['id'], ['cover' => $cover]);
                $wpJson(['ok' => true, 'cover' => $cover, 'cover_url' => $cover !== '' ? url($cover) : '']);
            }
            if ($action === 'save_settings') {
                $cid = (int)($_POST['category_id'] ?? 0);
                $excerpt = (string)($_POST['excerpt'] ?? '');
                $cs = ($_POST['comment_status'] ?? 'open') === 'closed' ? 'closed' : 'open';
                $cover = trim((string)($_POST['cover'] ?? ''));
                $tagIds = isset($_POST['tag_ids']) ? array_values(array_filter(array_map('intval', (array)$_POST['tag_ids']))) : [];
                $publishedAt = '';
                $paIn = trim((string)($_POST['published_at'] ?? ''));
                if ($paIn !== '') {
                    $ts = strtotime(str_replace('T', ' ', $paIn));
                    if ($ts !== false) {
                        $publishedAt = date('Y-m-d H:i:s', $ts);
                    }
                }
                $data = [
                    'category_id' => $cid > 0 ? $cid : null,
                    'excerpt' => $excerpt,
                    'comment_status' => $cs,
                    'cover' => $cover,
                ];
                if ($publishedAt !== '') {
                    $data['published_at'] = $publishedAt;
                }
                Post::update($p['id'], $data);
                Post::syncTags($p['id'], $tagIds);
                $cat = $cid > 0 ? Category::find($cid) : null;
                $tags = Post::tags($p['id']);
                $wpJson([
                    'ok' => true,
                    'status' => $p['status'],
                    'category_id' => $cid,
                    'category_name' => $cat ? $cat['name'] : '未分类',
                    'cover' => $cover,
                    'cover_url' => $cover !== '' ? url($cover) : '',
                    'tags' => array_map(static fn($t) => ['id' => (int)$t['id'], 'name' => (string)$t['name']], $tags),
                ]);
            }
            $wpJson(['ok' => false, 'error' => '未知操作']);
        }

        // ===== 传统表单提交（保留兼容，非 AJAX）=====
        $wpBulkIds = static function () use ($selfMode): array {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
            if (!$ids) {
                return [];
            }
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $sql = 'SELECT id FROM posts WHERE id IN (' . $placeholders . ')';
            $params = $ids;
            if ($selfMode) {
                $sql .= ' AND author_id = ?';
                $params[] = Auth::id();
            }
            return array_map(static fn($row) => (int)$row['id'], Database::fetchAll($sql, $params));
        };

        // 敏感操作（单篇 / 批量删除）：已开启双重认证的用户需额外校验动态码
        if (in_array($action, ['delete', 'bulk_delete', 'empty_trash'], true)) {
            \App\Core\TwoFactor::requireSensitive(Auth::id(), 'admin/index.php?page=posts' . $selfSuffix);
        }

        if ($action === 'delete' && !empty($_POST['id'])) {
            Post::delete((int)$_POST['id']);
            flash('success', '文章已删除。');
        } elseif ($action === 'bulk_delete' && !empty($_POST['ids'])) {
            $ids = $wpBulkIds();
            foreach ($ids as $id) {
                Post::trash($id);
            }
            flash('success', '已将所选文章移入回收站。');
        } elseif ($action === 'bulk_restore' && !empty($_POST['ids'])) {
            $ids = $wpBulkIds();
            foreach ($ids as $id) {
                Post::restore($id);
            }
            flash('success', '已将所选文章恢复到原状态。');
        } elseif ($action === 'empty_trash') {
            $removed = Post::emptyTrash();
            flash('success', '回收站已清空，共彻底删除 ' . $removed . ' 篇。');
        } elseif (in_array($action, ['bulk_publish', 'bulk_unpublish'], true)) {
            $ids = $wpBulkIds();
            if (!$ids) {
                flash('error', '请先选择要操作的文章。');
            } else {
                $publish = $action === 'bulk_publish';
                $now = date('Y-m-d H:i:s');
                $changed = 0;
                // 需要审核的用户批量发布时，改为批量提交审核
                $wpBulkReviewUser = Auth::user() ?? [];
                $wpBulkNeedReview = $publish && \App\Models\PostReview::needsReview($wpBulkReviewUser);
                $db = Database::getInstance();
                $db->beginTransaction();
                try {
                    foreach ($ids as $id) {
                        $p = Post::find($id);
                        if (!$p) {
                            continue;
                        }
                        // 只处理状态不一致的文章，其余保持原状
                        if (($p['status'] === 'published') === $publish) {
                            continue;
                        }
                        if ($wpBulkNeedReview) {
                            \App\Models\PostReview::submit((int)$id, $wpBulkReviewUser);
                            $changed++;
                            continue;
                        }
                        $data = ['status' => $publish ? 'published' : 'draft'];
                        if ($publish) {
                            // 已发布的文章存在未发布的草稿更新时，一并合并上线并清空草稿
                            if (!empty($p['draft_content'])) {
                                $data['title'] = ($p['draft_title'] ?? '') !== '' ? $p['draft_title'] : $p['title'];
                                $data['content'] = $p['draft_content'];
                                $data['excerpt'] = $p['draft_excerpt'] ?? $p['excerpt'];
                                $data['content_type'] = ($p['draft_content_type'] ?? '') !== '' ? $p['draft_content_type'] : $p['content_type'];
                                $data['draft_title'] = null;
                                $data['draft_content'] = null;
                                $data['draft_excerpt'] = null;
                                $data['draft_content_type'] = null;
                            }
                            if (empty($p['published_at'])) {
                                $data['published_at'] = $now;
                            }
                        }
                        Post::update($id, $data);
                        $changed++;
                    }
                    $db->commit();
                    if ($changed > 0 && $wpBulkNeedReview) {
                        flash('success', '已提交 ' . $changed . ' 篇文章审核，通过后才会在前台显示。');
                    } elseif ($changed > 0) {
                        flash('success', ($publish ? '已发布 ' : '已取消发布 ') . $changed . ' 篇文章，其余所选文章保持原状态。');
                    } else {
                        flash('error', $publish ? '所选文章均已是发布状态，无需变更。' : '所选文章均已是私密状态，无需变更。');
                    }
                } catch (Throwable $e) {
                    if ($db->inTransaction()) $db->rollBack();
                    flash('error', '批量操作失败：' . $e->getMessage());
                }
            }
        } elseif ($action === 'bulk_move_category') {
            $ids = $wpBulkIds();
            $categoryId = (int)($_POST['category_id'] ?? 0);
            $category = $categoryId > 0 ? Category::find($categoryId) : null;
            if (!$ids) {
                flash('error', '请先选择要移动的文章。');
            } elseif ($categoryId > 0 && !$category) {
                flash('error', '所选分类不存在。');
            } else {
                $db = Database::getInstance();
                $db->beginTransaction();
                try {
                    foreach ($ids as $id) {
                        Post::update($id, ['category_id' => $categoryId > 0 ? $categoryId : null]);
                    }
                    $db->commit();
                    flash('success', '已将 ' . count($ids) . ' 篇文章移动到' . ($category ? '「' . $category['name'] . '」' : '未分类') . '。');
                } catch (Throwable $e) {
                    if ($db->inTransaction()) $db->rollBack();
                    flash('error', '批量移动分类失败：' . $e->getMessage());
                }
            }
        } elseif ($action === 'bulk_edit_tags') {
            $ids = $wpBulkIds();
            $mode = ($_POST['tag_mode'] ?? 'add') === 'remove' ? 'remove' : 'add';
            $parts = preg_split('/[,，、\n]+/u', (string)($_POST['tag_names'] ?? '')) ?: [];
            $names = [];
            foreach ($parts as $name) {
                $name = trim($name);
                if ($name !== '') $names[mb_strtolower($name)] = $name;
            }
            $tooLong = array_filter($names, static fn($name) => mb_strlen($name) > 120);
            if (!$ids) {
                flash('error', '请先选择要编辑标签的文章。');
            } elseif (!$names) {
                flash('error', '请输入至少一个标签。');
            } elseif ($tooLong) {
                flash('error', '单个标签名不能超过 120 个字符。');
            } else {
                $tagByName = [];
                foreach (Tag::all() as $tag) {
                    $tagByName[mb_strtolower($tag['name'])] = $tag;
                }
                $db = Database::getInstance();
                $db->beginTransaction();
                try {
                    $tagIds = [];
                    foreach ($names as $key => $name) {
                        if (isset($tagByName[$key])) {
                            $tagIds[] = (int)$tagByName[$key]['id'];
                            continue;
                        }
                        if ($mode === 'remove') continue;
                        $baseSlug = trim((string)preg_replace('/[^a-zA-Z0-9\x{4e00}-\x{9fa5}-]+/u', '-', $name), '-') ?: 'tag-' . time();
                        $slug = $baseSlug;
                        $suffix = 2;
                        while (Tag::findBySlug($slug)) {
                            $slug = $baseSlug . '-' . $suffix++;
                        }
                        $tagIds[] = Tag::create(['name' => $name, 'slug' => $slug]);
                    }
                    $tagIds = array_values(array_unique($tagIds));
                    if (!$tagIds) {
                        throw new RuntimeException('没有找到可移除的已有标签。');
                    }
                    foreach ($ids as $id) {
                        if ($mode === 'add') {
                            foreach ($tagIds as $tagId) {
                                Database::execute('INSERT IGNORE INTO post_tag (post_id, tag_id) VALUES (?, ?)', [$id, $tagId]);
                            }
                        } else {
                            $placeholders = implode(',', array_fill(0, count($tagIds), '?'));
                            Database::execute('DELETE FROM post_tag WHERE post_id = ? AND tag_id IN (' . $placeholders . ')', array_merge([$id], $tagIds));
                        }
                    }
                    $db->commit();
                    flash('success', ($mode === 'add' ? '已为 ' : '已从 ') . count($ids) . ' 篇文章' . ($mode === 'add' ? '添加 ' : '移除 ') . count($tagIds) . ' 个标签。');
                } catch (Throwable $e) {
                    if ($db->inTransaction()) $db->rollBack();
                    flash('error', '批量编辑标签失败：' . $e->getMessage());
                }
            }
        } elseif ($action === 'toggle_visibility' && !empty($_POST['id'])) {
            $p = Post::find((int)$_POST['id']);
            if ($p) {
                $newStatus = $p['status'] === 'published' ? 'draft' : 'published';
                Post::update($p['id'], ['status' => $newStatus]);
                flash('success', $newStatus === 'published' ? '文章已设为公开。' : '文章已设为私密。');
            }
        } elseif ($action === 'unpublish' && !empty($_POST['id'])) {
            Post::update((int)$_POST['id'], ['status' => 'draft']);
            flash('success', '文章已取消发布。');
        }
    }
    redirect('admin/index.php?page=posts&status=' . urlencode($status) . $selfSuffix);
}

$filters = [];
if ($filterAuthor > 0) $filters['author_id'] = $filterAuthor;
if ($filterTag > 0) $filters['tag_id'] = $filterTag;
if ($filterVisibility !== '') $filters['visibility'] = $filterVisibility;

// 个人中心态（self=1）或非管理员：只看自己的文章
if ($selfMode) {
    $filters['author_id'] = Auth::id();
}

$result = Post::paginate($pageNum, $perPage, $status, $filterCategory > 0 ? $filterCategory : null, $search, $filters);
$trashCount = Post::trashCount();
$posts = $result['items'];
$total = $result['total'];
$totalPages = max(1, (int)ceil($total / $perPage));

// 行内元数据（供前端设定弹窗 / 快捷操作用）
$postsMeta = [];
foreach ($posts as $p) {
    $pid = (int)$p['id'];
    $tags = Post::tags($pid);
    $ts = strtotime((string)($p['published_at'] ?: $p['created_at']));
    $postsMeta[$pid] = [
        'id' => $pid,
        'category_id' => (int)($p['category_id'] ?? 0),
        'excerpt' => (string)($p['excerpt'] ?? ''),
        'cover' => (string)($p['cover'] ?? ''),
        'cover_url' => !empty($p['cover']) ? url($p['cover']) : '',
        'comment_status' => (string)($p['comment_status'] ?? 'open'),
        'published_at' => $ts ? date('Y-m-d\TH:i', $ts) : '',
        'status' => (string)$p['status'],
        'tags' => array_map(static fn($t) => ['id' => (int)$t['id'], 'name' => (string)$t['name']], $tags),
    ];
}

// 筛选用数据
$allCategories = Category::all();
$allTags = \App\Models\Tag::all();
$allUsers = \App\Models\User::all();

// 顶栏主操作按钮
$topbarAction = '<a href="' . url('admin/index.php?page=post_edit' . $selfSuffix) . '" class="btn btn-sm btn-primary">+ 写文章</a>';

ob_start();
?>
<div class="card">
    <div class="card-header">
        <div class="posts-filter-bar" style="display:flex; gap:8px; align-items:center; flex-wrap:nowrap; overflow:visible; min-width:0;">
            <a href="<?php echo url('admin/index.php?page=posts' . $selfSuffix); ?>" class="btn btn-sm <?php echo $status === 'all' ? 'btn-primary' : 'btn-secondary'; ?>">全部</a>
            <a href="<?php echo url('admin/index.php?page=posts&status=published' . $selfSuffix); ?>" class="btn btn-sm <?php echo $status === 'published' ? 'btn-primary' : 'btn-secondary'; ?>">已发布</a>
            <a href="<?php echo url('admin/index.php?page=posts&status=draft' . $selfSuffix); ?>" class="btn btn-sm <?php echo $status === 'draft' ? 'btn-primary' : 'btn-secondary'; ?>">草稿</a>
            <a href="<?php echo url('admin/index.php?page=posts&status=trash' . $selfSuffix); ?>" class="btn btn-sm <?php echo $status === 'trash' ? 'btn-primary' : 'btn-secondary'; ?>">回收站<?php if (!empty($trashCount)): ?> (<?php echo (int)$trashCount; ?>)<?php endif; ?></a>
            <span style="flex:1;"></span>
            <?php if ($status === 'trash' && !empty($trashCount)): ?>
                <form method="post" action="#" onsubmit="return wp_confirm('清空回收站会彻底删除其中的全部文章，确定继续？')" data-otp style="margin:0 8px 0 0;">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="empty_trash">
                    <button type="submit" class="btn btn-sm btn-danger">清空回收站</button>
                </form>
            <?php endif; ?>
            <!-- 筛选器 -->
            <form method="get" action="<?php echo url('admin/index.php'); ?>" style="display:flex; gap:6px; align-items:center;">
                <input type="hidden" name="page" value="posts">
                <input type="hidden" name="status" value="<?php echo e($status); ?>">
                <?php if ($selfMode): ?><input type="hidden" name="self" value="1"><?php endif; ?>
                <select name="category" class="search-input-sm" style="width:auto;" onchange="this.form.submit()">
                    <option value="0" data-short="分类">全部分类</option>
                    <?php foreach ($allCategories as $c): ?>
                        <option value="<?php echo $c['id']; ?>" <?php echo $filterCategory === (int)$c['id'] ? 'selected' : ''; ?>><?php echo e($c['name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="tag" class="search-input-sm" style="width:auto;" onchange="this.form.submit()">
                    <option value="0" data-short="标签">全部标签</option>
                    <?php foreach ($allTags as $t): ?>
                        <option value="<?php echo $t['id']; ?>" <?php echo $filterTag === (int)$t['id'] ? 'selected' : ''; ?>><?php echo e($t['name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (Auth::isAdmin() && !$selfMode): ?>
                <select name="author" class="search-input-sm" style="width:auto;" onchange="this.form.submit()">
                    <option value="0">全部用户</option>
                    <?php foreach ($allUsers as $u): ?>
                        <option value="<?php echo $u['id']; ?>" <?php echo $filterAuthor === (int)$u['id'] ? 'selected' : ''; ?>><?php echo e($u['nickname'] ?? $u['username']); ?></option>
                    <?php endforeach; ?>
                </select>
                <?php endif; ?>
                <select name="visibility" class="search-input-sm" style="width:auto;" onchange="this.form.submit()">
                    <option value="" data-short="可见性">全部可见性</option>
                    <option value="published" <?php echo $filterVisibility === 'published' ? 'selected' : ''; ?>>公开</option>
                    <option value="draft" <?php echo $filterVisibility === 'draft' ? 'selected' : ''; ?>>私密</option>
                </select>
            </form>
            <?php
            $searchHidden = ['status' => $status];
            if ($selfMode) {
                $searchHidden['self'] = 1;
            }
            echo wp_admin_search('posts', $searchHidden, '搜索标题或内容...', $search);
            ?>
        </div>
    </div>

    <?php if ($posts): ?>
    <form method="post" action="" id="bulk-posts-form">
        <?php echo csrf_field(); ?>
        <div class="bulk-bar" id="bulk-bar" style="display:none;">
            <span id="bulk-count">已选 0 项</span>
            <button type="submit" name="action" value="bulk_publish" class="btn btn-sm btn-secondary">批量发布</button>
            <button type="submit" name="action" value="bulk_unpublish" class="btn btn-sm btn-secondary">取消发布</button>
            <button type="submit" name="action" value="bulk_delete" data-otp onclick="return wp_confirm('确定删除所选文章吗？')" class="btn btn-sm btn-danger">批量删除</button>
            <button type="button" class="btn btn-sm btn-secondary" onclick="wp_posts_open_bulk_category()">批量移动分类</button>
            <button type="button" class="btn btn-sm btn-secondary" onclick="wp_posts_open_bulk_tags()">批量编辑标签</button>
            <button type="button" class="btn btn-sm btn-secondary" onclick="wp_bulk_clear()">清空选择</button>
        </div>
        <div class="table-wrap">
            <table class="data-table posts-table">
                <thead>
                    <tr>
                        <th style="width:36px;"><input type="checkbox" id="select-all"></th>
                        <th style="width:64px;">封面</th>
                        <th>标题</th>
                        <th class="col-cat">分类</th>
                        <th class="col-status">状态</th>
                        <th class="col-views">浏览量</th>
                        <th class="col-date">发布时间</th>
                        <th class="col-actions">操作</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($posts as $p): ?>
                    <?php $meta = $postsMeta[(int)$p['id']] ?? null; ?>
                    <tr data-post-id="<?php echo $p['id']; ?>">
                        <td><input type="checkbox" name="ids[]" value="<?php echo $p['id']; ?>" class="row-checkbox"></td>
                        <td class="col-cover">
                            <div class="col-cover-box<?php echo empty($p['cover']) ? ' is-empty' : ''; ?>">
                                <?php if (!empty($p['cover'])): ?>
                                    <img src="<?php echo e(url($p['cover'])); ?>" alt="" loading="lazy">
                                <?php endif; ?>
                                <button type="button" class="col-cover-dots" onclick="wp_posts_cover_menu(event, this)" title="封面操作" aria-label="封面操作">
                                    <svg viewBox="0 0 24 24" width="14" height="14"><path fill="currentColor" d="M5 10a2 2 0 1 1 0 4 2 2 0 0 1 0-4zm7 0a2 2 0 1 1 0 4 2 2 0 0 1 0-4zm7 0a2 2 0 1 1 0 4 2 2 0 0 1 0-4z"/></svg>
                                </button>
                                <button type="button" class="col-cover-empty" onclick="wp_posts_cover_menu(event, this)" title="选择封面" aria-label="选择封面"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path fill="currentColor" fill-rule="evenodd" d="M12 2c5.523 0 10 4.477 10 10s-4.477 10-10 10S2 17.523 2 12S6.477 2 12 2m0 5a1 1 0 0 0-1 1v3H8a1 1 0 1 0 0 2h3v3a1 1 0 1 0 2 0v-3h3a1 1 0 1 0 0-2h-3V8a1 1 0 0 0-1-1"/></svg></button>
                                <div class="dropdown-menu col-cover-menu">
                                    <button type="button" class="dropdown-item" onclick="wp_posts_cover_action('upload', <?php echo $p['id']; ?>)">上传</button>
                                    <button type="button" class="dropdown-item" onclick="wp_posts_cover_action('library', <?php echo $p['id']; ?>)">附件库</button>
                                    <button type="button" class="dropdown-item cover-transload" style="display:none;" onclick="wp_posts_cover_action('transload', <?php echo $p['id']; ?>)">转存</button>
                                    <button type="button" class="dropdown-item" onclick="wp_posts_cover_action('link', <?php echo $p['id']; ?>)">链接</button>
                                    <button type="button" class="dropdown-item danger" data-cover-delete onclick="wp_posts_cover_action('delete', <?php echo $p['id']; ?>)">删除</button>
                                </div>
                            </div>
                            <?php if (!empty($p['cover'])): ?>
                                <div class="theme-cover-preview" aria-hidden="true"><img src="<?php echo e(url($p['cover'])); ?>" alt="" loading="lazy"></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php
                            if ($p['status'] !== 'published') {
                                $dotClass = 'dot-red'; $dotTitle = '草稿（未发布 / 隐藏）';
                            } elseif (!empty($p['draft_content'])) {
                                $dotClass = 'dot-blue'; $dotTitle = '有未发布的更新';
                            } else {
                                $dotClass = 'dot-green'; $dotTitle = '已发布';
                            }
                            ?>
                            <span class="status-dot <?php echo $dotClass; ?>" title="<?php echo e($dotTitle); ?>"></span>
                            <a href="<?php echo url('admin/index.php?page=post_edit&id=' . $p['id'] . $selfSuffix); ?>"><?php echo e($p['title']); ?></a>
                            <?php if ($p['status'] === 'published'): ?>
                                <a href="<?php echo url('article/' . e($p['slug'])); ?>" target="_blank" class="title-arrow" title="查看前台页面">
                                    <svg viewBox="0 0 24 24" width="14" height="14"><path fill="currentColor" d="M14 4h6v6h-2V7.4l-8.3 8.3-1.4-1.4L16.6 6H14V4zM4 20h16v-2H4v2z"/></svg>
                                </a>
                            <?php endif; ?>
                        </td>
                        <td class="col-cat" data-post-id="<?php echo $p['id']; ?>" data-current="<?php echo (int)($p['category_id'] ?? 0); ?>" onclick="wp_posts_open_cat_panel(this, event)" title="点击切换分类"><?php echo e($p['category_name'] ?? '—'); ?></td>
                        <td class="col-status"><?php echo $p['status'] === 'published' ? '<span class="badge badge-green">已发布</span>' : '<span class="badge badge-gray">草稿</span>'; ?></td>
                        <td class="col-views"><?php echo $p['views']; ?></td>
                        <td class="col-date"><?php echo e($p['created_at']); ?></td>
                        <td class="actions col-actions">
                            <button type="button" class="icon-btn eye-btn <?php echo $p['status'] === 'published' ? 'is-public' : ''; ?>" title="<?php echo $p['status'] === 'published' ? '公开（点击设为私密）' : '私密（点击设为公开）'; ?>" onclick="wp_posts_toggle_visibility(<?php echo $p['id']; ?>)">
                                <svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M12 4C6 4 1.5 8 1.5 12S6 20 12 20s10.5-4 10.5-8S18 4 12 4zm0 13a5 5 0 1 1 0-10 5 5 0 0 1 0 10zm0-8a3 3 0 1 0 0 6 3 3 0 0 0 0-6z"/></svg>
                            </button>
                            <div class="dropdown">
                                <button type="button" class="icon-btn dots-btn" onclick="wp_toggle_dropdown(this)" title="更多操作">
                                    <svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M12 8a2 2 0 1 0 0-4 2 2 0 0 0 0 4zm0 2a2 2 0 1 0 0 4 2 2 0 0 0 0-4zm0 6a2 2 0 1 0 0 4 2 2 0 0 0 0-4z"/></svg>
                                </button>
                                <div class="dropdown-menu">
                                    <?php if ($p['status'] === 'trash'): ?>
                                        <button type="button" class="dropdown-item" onclick="wp_posts_restore(<?php echo $p['id']; ?>)">恢复到文章列表</button>
                                        <button type="button" class="dropdown-item danger" onclick="wp_posts_force_delete(<?php echo $p['id']; ?>)">彻底删除</button>
                                    <?php else: ?>
                                    <button type="button" class="dropdown-item" onclick="wp_posts_open_settings(<?php echo $p['id']; ?>)">编辑</button>
                                    <a href="<?php echo url('article/' . e($p['slug'])); ?>" target="_blank" class="dropdown-item">查看</a>
                                    <?php if ($p['status'] === 'published'): ?>
                                        <button type="button" class="dropdown-item danger" data-action="unpublish" onclick="wp_posts_unpublish(<?php echo $p['id']; ?>)">取消发布</button>
                                    <?php endif; ?>
                                    <button type="button" class="dropdown-item danger" onclick="wp_posts_delete(<?php echo $p['id']; ?>)">移入回收站</button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </form>

    <?php if ($totalPages > 1): ?>
    <div class="pagination">
        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
            <?php if ($i === $pageNum): ?>
                <span class="current"><?php echo $i; ?></span>
            <?php else: ?>
                <a href="<?php echo url('admin/index.php?page=posts&status=' . urlencode($status) . '&search=' . urlencode($search) . '&p=' . $i . $selfSuffix); ?>"><?php echo $i; ?></a>
            <?php endif; ?>
        <?php endfor; ?>
    </div>
    <?php endif; ?>

    <?php else: ?>
        <div class="empty"><p>没有找到文章。</p></div>
    <?php endif; ?>
</div>

<!-- 批量移动分类 -->
<div class="modal-overlay" id="bulk-category-modal" style="display:none;">
    <div class="modal" style="width:440px;">
        <div class="modal-header">
            <span class="card-title">批量移动分类</span>
            <button type="button" class="modal-close" onclick="wp_close_modal('bulk-category-modal')">×</button>
        </div>
        <div class="modal-body">
            <div class="form-group">
                <label>目标分类</label>
                <select name="category_id" id="bulk-category-id" form="bulk-posts-form">
                    <option value="0">未分类</option>
                    <?php foreach ($allCategories as $c): ?>
                        <option value="<?php echo $c['id']; ?>"><?php echo e($c['name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="hint">所选文章将统一移动到该分类，原有分类会被替换。</span>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="wp_close_modal('bulk-category-modal')">取消</button>
            <button type="submit" form="bulk-posts-form" name="action" value="bulk_move_category" class="btn btn-primary" onclick="return wp_posts_has_bulk_selection()">确认移动</button>
        </div>
    </div>
</div>

<!-- 批量编辑标签 -->
<div class="modal-overlay" id="bulk-tags-modal" style="display:none;">
    <div class="modal" style="width:460px;">
        <div class="modal-header">
            <span class="card-title">批量编辑标签</span>
            <button type="button" class="modal-close" onclick="wp_close_modal('bulk-tags-modal')">×</button>
        </div>
        <div class="modal-body">
            <div class="form-group">
                <label>操作方式</label>
                <div class="bulk-tag-mode">
                    <label><input type="radio" name="tag_mode" value="add" form="bulk-posts-form" checked> 添加标签</label>
                    <label><input type="radio" name="tag_mode" value="remove" form="bulk-posts-form"> 移除标签</label>
                </div>
            </div>
            <div class="form-group">
                <label>标签名称</label>
                <input type="text" id="bulk-tag-names" name="tag_names" form="bulk-posts-form" placeholder="例如：WordPress, 迁移, 教程" autocomplete="off">
                <span class="hint">多个标签用逗号、顿号或换行分隔。添加时不存在会自动创建；移除只解除文章关联，不删除标签本身。</span>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="wp_close_modal('bulk-tags-modal')">取消</button>
            <button type="submit" form="bulk-posts-form" name="action" value="bulk_edit_tags" class="btn btn-primary" onclick="return wp_posts_validate_bulk_tags()">确认执行</button>
        </div>
    </div>
</div>

<!-- 文章「设定」弹窗：复用 post_edit 的发布设置结构与已有 JS -->
<div class="modal-overlay" id="publish-modal" style="display:none;">
    <div class="modal">
        <div class="modal-header">
            <span class="card-title">发布设置</span>
            <button type="button" class="modal-close" onclick="wp_close_publish()">×</button>
        </div>
        <div class="modal-body">
            <div class="form-group">
                <label>分类</label>
                <select id="publish-category">
                    <option value="0">未分类</option>
                    <?php foreach ($allCategories as $c): ?>
                        <option value="<?php echo $c['id']; ?>"><?php echo e($c['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>标签</label>
                <div class="tag-picker" id="publish-tags">
                    <input type="text" class="tag-create-input" id="tag-create-input" placeholder="点击选择标签，或输入后回车创建">
                    <div class="tag-suggest-panel" id="tag-suggest-panel" style="display:none;"></div>
                </div>
                <span class="hint">输入关键词可筛选已有标签；没有匹配时按回车直接创建。</span>
            </div>
            <div class="form-group">
                <label>摘要（可选）</label>
                <textarea id="publish-excerpt" rows="3" placeholder="文章摘要，留空则自动截取"></textarea>
            </div>
            <div class="form-group">
                <label>封面图</label>
                <div class="media-field">
                <div class="upload-zone upload-zone-cover" id="upload-zone-cover" onclick="wp_toggle_upload_panel('cover')">
                    <span class="upload-zone-plus">+</span>
                    <span class="upload-zone-text">选择封面图</span>
                    <div class="media-preview-wrap" id="media-wrap-cover" onclick="event.stopPropagation()" style="display:none;">
                        <img src="" id="publish-cover-preview" style="display:none;">
                        <button type="button" class="media-dots-btn" onclick="wp_toggle_media_menu(event,'cover')" title="更多操作" aria-label="更多操作">
                            <svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M5 10a2 2 0 1 1 0 4 2 2 0 0 1 0-4zm7 0a2 2 0 1 1 0 4 2 2 0 0 1 0-4zm7 0a2 2 0 1 1 0 4 2 2 0 0 1 0-4z"/></svg>
                        </button>
                        <div class="media-dots-menu" id="media-menu-cover" style="display:none;">
                            <button type="button" onclick="wp_media_upload_cover()">上传</button>
                            <button type="button" onclick="wp_open_attachment_library('cover')">从附件库选择</button>
                            <button type="button" class="media-transload" style="display:none;" onclick="wp_media_transload('cover')">转存</button>
                            <button type="button" onclick="wp_media_link('cover')">图床链接</button>
                            <button type="button" class="danger" onclick="wp_clear_cover()">删除</button>
                        </div>
                    </div>
                </div>
                <div class="upload-panel" id="upload-panel-cover" style="display:none;">
                    <label for="cover-file-input" class="upload-option" style="cursor:pointer;">
                        <svg class="upload-option-icon" viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M12 16V4m0 0L7 9m5-5l5 5M5 20h14"/></svg> 上传
                    </label>
                    <button type="button" class="upload-option" onclick="wp_open_attachment_library('cover')">
                        <svg class="upload-option-icon" viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M3 4h18v16H3V4zm2 2v12h14V6H5zm2 9l3-4 2 2 3-4 3 5H7z"/></svg> 附件库
                    </button>
                    <button type="button" class="upload-option" onclick="wp_show_link_input('cover')">
                        <svg class="upload-option-icon" viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M10.6 13.4a4 4 0 0 0 5.7 0l3-3a4 4 0 1 0-5.7-5.7l-1.5 1.5a4 4 0 0 0 0 5.7m-2.6 2.6a4 4 0 0 1-5.7 0l-3-3a4 4 0 1 1 5.7-5.7l1.5 1.5a4 4 0 0 0 0-5.7"/></svg> 链接
                    </button>
                    <div class="upload-link-row" id="upload-link-row-cover" style="display:none;">
                        <input type="text" id="cover-url-input" placeholder="粘贴图片链接 (https://...)" style="flex:1;">
                        <button type="button" class="btn btn-sm btn-primary" onclick="wp_apply_cover_url()">确定</button>
                    </div>
                </div>
                </div>
                <input type="hidden" id="post-cover" value="">
                <input type="file" id="cover-file-input" accept="image/*" style="display:none;">
                <span class="hint" id="cover-file-name" style="margin-left:0;"></span>
            </div>
            <div class="form-group">
                <label>评论</label>
                <select id="publish-comment-status">
                    <option value="open">允许评论</option>
                    <option value="closed">关闭评论</option>
                </select>
            </div>
            <div class="form-group">
                <label>发布时间</label>
                <input type="datetime-local" id="publish-published-at" value="">
                <span class="hint">默认首次发布时间，可自行修改。</span>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="wp_close_publish()">取消</button>
            <button type="button" class="btn btn-primary" onclick="wp_posts_save_settings()">保存</button>
        </div>
    </div>
</div>
<script>
window.WP_ALL_TAGS = <?php echo json_encode(array_values(array_map(static fn($t) => ['id' => (int)$t['id'], 'name' => (string)$t['name']], $allTags ?: [])), JSON_UNESCAPED_UNICODE); ?>;
window.WP_SELECTED_TAG_IDS = [];
window.WP_CATEGORIES = <?php echo json_encode(array_values(array_map(static fn($c) => ['id' => (int)$c['id'], 'name' => (string)$c['name']], $allCategories ?: [])), JSON_UNESCAPED_UNICODE); ?>;
window.WP_POSTS_META = <?php echo json_encode($postsMeta, JSON_UNESCAPED_UNICODE); ?>;
</script>
<?php
$content = ob_get_clean();
admin_render_content($content);
