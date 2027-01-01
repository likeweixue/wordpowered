<?php
/**
 * 文章编辑 / 新增（富文本 + Markdown 双编辑器）
 */

declare(strict_types=1);

use App\Models\Post;
use App\Models\PostRevision;
use App\Models\Category;
use App\Models\Tag;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Upload;

$pageTitle = '写文章';

// 个人中心态：保持精简侧栏
$selfMode = (($_GET['self'] ?? '') === '1') || !Auth::isAdmin();
$selfSuffix = $selfMode ? '&self=1' : '';

// 新文章自动保存后会把 id 写入表单隐藏域，提交时优先用 POST 的 id，避免重复创建
$id = (int)($_GET['id'] ?? 0);
if ($id === 0) {
    $id = (int)($_POST['id'] ?? 0);
}
$post = $id > 0 ? Post::find($id) : null;

// 非管理员不能编辑他人文章
if ($post !== null && !Auth::isAdmin() && (int)$post['author_id'] !== Auth::id()) {
    flash('error', '无权编辑该文章。');
    redirect('admin/index.php?page=posts' . $selfSuffix);
}

// 已发布文章若存在未发布的草稿更新，编辑器优先展示草稿内容
$hasUnpublishedDraft = false;
if ($post && $post['status'] === 'published' && !empty($post['draft_content'])) {
    $hasUnpublishedDraft = true;
    $post['title'] = $post['draft_title'] ?? $post['title'];
    $post['content'] = $post['draft_content'];
    $post['excerpt'] = $post['draft_excerpt'] ?? $post['excerpt'];
    $post['content_type'] = $post['draft_content_type'] ?? $post['content_type'];
}

$categories = Category::all();
$allTags = Tag::all();
$selectedTags = $post ? array_column(Post::tags($post['id']), 'id') : [];

// 发布后跳转位置，由「系统设置 → 文章设置 → 发布文章后跳转」决定
if (!function_exists('wp_after_publish_redirect')) {
    function wp_after_publish_redirect(string $slug, int $postId, string $selfSuffix): void
    {
        $target = setting('publish_redirect', 'article');
        if ($target === 'posts') {
            redirect('admin/index.php?page=posts' . $selfSuffix);
        }
        if ($target === 'editor') {
            redirect('admin/index.php?page=post_edit&id=' . $postId . $selfSuffix);
        }
        redirect('article/' . rawurlencode($slug));
    }
}

// 处理保存
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        flash('error', 'CSRF 校验失败。');
        redirect('admin/index.php?page=posts' . $selfSuffix);
    }

    // AJAX：创建标签（回车创建）
    if (($_POST['action'] ?? '') === 'create_tag') {
        header('Content-Type: application/json');
        $tagName = trim($_POST['tag_name'] ?? '');
        if ($tagName === '') {
            echo json_encode(['ok' => false, 'error' => '标签名不能为空']);
            exit;
        }
        $slug = preg_replace('/[^a-zA-Z0-9\x{4e00}-\x{9fa5}-]+/u', '-', $tagName);
        $slug = trim($slug, '-') ?: 'tag-' . time();
        $newId = Tag::create(['name' => $tagName, 'slug' => $slug]);
        echo json_encode(['ok' => true, 'id' => $newId, 'name' => $tagName]);
        exit;
    }

    // AJAX：历史版本列表与差异对比
    if (in_array($_POST['action'] ?? '', ['revision_list', 'revision_diff'], true)) {
        header('Content-Type: application/json; charset=utf-8');
        $revisionPostId = (int)($_POST['post_id'] ?? 0);
        if ($post === null || $revisionPostId !== (int)$post['id']) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => '无权查看该文章的历史版本'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (($_POST['action'] ?? '') === 'revision_list') {
            echo json_encode([
                'ok' => true,
                'revisions' => PostRevision::forPost($revisionPostId),
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $oldId = (int)($_POST['old_id'] ?? 0);
        $newId = (int)($_POST['new_id'] ?? 0);
        $diff = $oldId > 0 && $newId > 0
            ? PostRevision::compare($oldId, $newId, $revisionPostId)
            : null;
        if ($diff === null) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => '所选版本不存在或不属于当前文章'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo json_encode(['ok' => true, 'diff' => $diff], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // AJAX：自动保存草稿
    if (($_POST['action'] ?? '') === 'autosave') {
        header('Content-Type: application/json');
        $title = trim($_POST['title'] ?? '');
        $content = $_POST['content'] ?? '';
        if ($title === '') {
            echo json_encode(['ok' => false, 'error' => '标题为空，跳过自动保存']);
            exit;
        }
        $autosaveId = (int)($_POST['id'] ?? 0);
        $savedId = 0;
        if ($autosaveId > 0) {
            $existing = Post::find($autosaveId);
            if ($existing && $existing['status'] === 'published') {
                // 已发布文章：自动保存写入草稿字段，不影响线上已发布状态与内容
                Post::update($autosaveId, [
                    'draft_title' => $title,
                    'draft_content' => $content,
                    'draft_content_type' => $_POST['content_type'] ?? 'html',
                ]);
            } else {
                // 草稿：正常写入正文（保持草稿状态）
                Post::update($autosaveId, [
                    'title' => $title,
                    'content' => $content,
                    'content_type' => $_POST['content_type'] ?? 'html',
                    'status' => 'draft',
                ]);
            }
            $savedId = $autosaveId;
        } else {
            // 新文章：生成 slug 并创建
            $maxId = (int)(\App\Core\Database::fetch('SELECT MAX(id) AS m FROM posts')['m'] ?? 0);
            $data = [
                'title' => $title,
                'content' => $content,
                'content_type' => $_POST['content_type'] ?? 'html',
                'status' => 'draft',
                'slug' => 'draft-' . ($maxId + 1) . '-' . time(),
                'author_id' => Auth::id(),
            ];
            $savedId = Post::create($data);
        }
        echo json_encode(['ok' => true, 'id' => $savedId, 'time' => date('H:i:s')]);
        exit;
    }

    // AJAX：上传附件（插入面板用）
    if (($_POST['action'] ?? '') === 'upload_ajax') {
        header('Content-Type: application/json');
        if (!can_upload_attachments()) {
            echo json_encode(['ok' => false, 'error' => '当前用户等级没有上传附件的权限']);
            exit;
        }
        if (empty($_FILES['file'])) {
            echo json_encode(['ok' => false, 'error' => '未选择文件']);
            exit;
        }
        $up = Upload::file($_FILES['file']);
        if ($up['success']) {
            \App\Models\Attachment::create([
                'filename' => $_FILES['file']['name'],
                'path' => $up['path'],
                'mime' => $_FILES['file']['type'] ?? '',
                'size' => $_FILES['file']['size'] ?? 0,
                'user_id' => Auth::id(),
            ]);
            echo json_encode(['ok' => true, 'url' => url($up['path']), 'path' => $up['path']]);
        } else {
            echo json_encode(['ok' => false, 'error' => $up['error']]);
        }
        exit;
    }

    $title = trim($_POST['title'] ?? '');
    $slug = trim($_POST['slug'] ?? '');
    $content = $_POST['content'] ?? '';
    $contentType = $_POST['content_type'] ?? 'html';
    $excerpt = trim($_POST['excerpt'] ?? '');
    $status = $_POST['status'] ?? 'draft';
    $categoryId = (int)($_POST['category_id'] ?? 0);
    $commentStatus = $_POST['comment_status'] ?? 'open';
    $tagIds = array_map('intval', $_POST['tag_ids'] ?? []);

    if ($title === '') {
        flash('error', '标题不能为空。');
        redirect('admin/index.php?page=post_edit' . ($id ? '&id=' . $id : '') . $selfSuffix);
    }

    // 自动保存产生的内部草稿后缀不视为用户自定义后缀，正式发布时仍需按设置生成
    if ($post && $post['status'] !== 'published' && preg_match('/^draft-\d+-\d+$/', $slug)) {
        $slug = '';
    }

    // 生成 slug（按设置的链接后缀风格）；自动保存过的未发布草稿也适用
    $urlStyle = setting('post_url_style', 'slug');
    $isUnpublished = !$post || $post['status'] !== 'published';
    if ($slug === '') {
        if ($urlStyle === 'id' && $isUnpublished) {
            // 已有自动草稿直接使用自身 ID，全新文章使用下一个 ID
            $maxId = (int)(\App\Core\Database::fetch('SELECT MAX(id) AS m FROM posts')['m'] ?? 0);
            $slug = $post ? (string)$post['id'] : (string)($maxId + 1);
        } elseif ($urlStyle === 'timestamp' && $isUnpublished) {
            $slug = (string)time();
        } elseif ($urlStyle === 'datetime' && $isUnpublished) {
            $baseSlug = date('YmdHis');
            $slug = $baseSlug;
            $suffix = 2;
            while (\App\Core\Database::fetch('SELECT id FROM posts WHERE slug = ?', [$slug])) {
                $slug = $baseSlug . '-' . $suffix++;
            }
        } else {
            $slug = preg_replace('/[^a-zA-Z0-9\x{4e00}-\x{9fa5}-]+/u', '-', $title);
            $slug = trim($slug, '-');
            $slug = $slug ?: 'post-' . time();
        }
    } else {
        $slug = preg_replace('/[^a-zA-Z0-9\x{4e00}-\x{9fa5}-]+/u', '-', $slug);
        $slug = trim($slug, '-');
    }

    // 处理封面（图床链接优先，其次文件上传）
    $cover = trim($_POST['cover'] ?? '');
    if ($cover === '') {
        $cover = $post['cover'] ?? '';
    }
    if (!empty($_FILES['cover']) && $_FILES['cover']['error'] === UPLOAD_ERR_OK) {
        $up = Upload::file($_FILES['cover'], 'covers');
        if ($up['success']) {
            $cover = $up['path'];
        } else {
            flash('error', $up['error']);
        }
    }

    $baseData = [
        'title' => $title,
        'slug' => $slug,
        'content' => $content,
        'content_type' => $contentType,
        'excerpt' => $excerpt,
        'category_id' => $categoryId > 0 ? $categoryId : null,
        'comment_status' => $commentStatus,
        'cover' => $cover,
    ];

    // 阅读权限：整篇
    $accessType = (string)($_POST['access_type'] ?? 'public');
    if (!isset(\App\Models\PostAccess::TYPES[$accessType])) {
        $accessType = 'public';
    }
    $wpAccessTime = static function ($value): string {
        $value = trim((string)$value);
        return preg_match('/^\d{1,2}:\d{2}$/', $value) ? str_pad($value, 5, '0', STR_PAD_LEFT) : '';
    };
    $baseData['access_type'] = $accessType;
    $baseData['access_password'] = mb_substr(trim((string)($_POST['access_password'] ?? '')), 0, 120);
    $baseData['access_price'] = max(0, round((float)($_POST['access_price'] ?? 0), 2));
    $baseData['access_time_start'] = $wpAccessTime($_POST['access_time_start'] ?? '');
    $baseData['access_time_end'] = $wpAccessTime($_POST['access_time_end'] ?? '');
    $baseData['access_roles'] = mb_substr(trim((string)($_POST['access_roles'] ?? '')), 0, 255);
    $baseData['access_users'] = mb_substr(trim((string)($_POST['access_users'] ?? '')), 0, 255);

    $now = date('Y-m-d H:i:s');
    // 自定义发布时间（发布面板中的「发布时间」字段）
    $publishedAtInput = trim((string)($_POST['published_at'] ?? ''));
    $customPublishedAt = '';
    if ($publishedAtInput !== '') {
        $ts = strtotime(str_replace('T', ' ', $publishedAtInput));
        if ($ts !== false) {
            $customPublishedAt = date('Y-m-d H:i:s', $ts);
        }
    }
    $wpReviewUser = Auth::user() ?? [];
    $wpNeedReview = \App\Models\PostReview::needsReview($wpReviewUser);

    if ($post) {
        if ($status === 'published') {
            if ($wpNeedReview) {
                // 需要审核：内容先保存为草稿并提交审核，通过后才会出现在前台
                if ($post['status'] === 'published') {
                    Post::update($post['id'], [
                        'draft_title' => $title,
                        'draft_content' => $content,
                        'draft_content_type' => $contentType,
                        'draft_excerpt' => $excerpt,
                        'category_id' => $categoryId > 0 ? $categoryId : null,
                        'cover' => $cover,
                    ]);
                } else {
                    $data = $baseData;
                    $data['status'] = 'draft';
                    Post::update($post['id'], $data);
                }
                Post::syncTags($post['id'], $tagIds);
                \App\Models\PostReview::submit((int)$post['id'], $wpReviewUser);
                flash('success', '已提交审核，审核通过后前端才会显示。');
                redirect('admin/index.php?page=posts' . $selfSuffix);
            }
            // 发布：把编辑内容（可能来自草稿字段）合并到线上，清空草稿，记录发布时间
            $data = $baseData;
            $data['status'] = 'published';
            $data['published_at'] = $customPublishedAt !== '' ? $customPublishedAt : ($post['published_at'] ?: $now);
            $data['draft_title'] = null;
            $data['draft_content'] = null;
            $data['draft_excerpt'] = null;
            $data['draft_content_type'] = null;
            Post::update($post['id'], $data);
            Post::syncTags($post['id'], $tagIds);
            PostRevision::record((int)$post['id'], $baseData, 'published', Auth::id());
            flash('success', '文章已发布。');
            wp_after_publish_redirect($slug, (int)$post['id'], $selfSuffix);
        } elseif ($post['status'] === 'published') {
            // 已发布文章点「保存草稿」：编辑内容存入草稿字段，线上已发布版本不受影响
            Post::update($post['id'], [
                'draft_title' => $title,
                'draft_content' => $content,
                'draft_content_type' => $contentType,
                'draft_excerpt' => $excerpt,
                'category_id' => $categoryId > 0 ? $categoryId : null,
                'cover' => $cover,
            ]);
            Post::syncTags($post['id'], $tagIds);
            PostRevision::record((int)$post['id'], $baseData, 'draft', Auth::id());
            flash('success', '已保存为未发布的更新，线上版本不变。');
        } else {
            // 普通草稿保存
            $data = $baseData;
            $data['status'] = 'draft';
            Post::update($post['id'], $data);
            Post::syncTags($post['id'], $tagIds);
            PostRevision::record((int)$post['id'], $baseData, 'draft', Auth::id());
            flash('success', '草稿已保存。');
        }
    } else {
        $data = $baseData;
        $data['status'] = ($status === 'published' && !$wpNeedReview) ? 'published' : 'draft';
        if ($data['status'] === 'published') {
            $data['published_at'] = $customPublishedAt !== '' ? $customPublishedAt : $now;
        }
        $data['author_id'] = Auth::id();
        $newId = Post::create($data);
        Post::syncTags($newId, $tagIds);
        PostRevision::record((int)$newId, $baseData, (string)$data['status'], Auth::id());
        if ($status === 'published' && $wpNeedReview) {
            \App\Models\PostReview::submit($newId, $wpReviewUser);
            flash('success', '已提交审核，审核通过后前端才会显示。');
            redirect('admin/index.php?page=posts' . $selfSuffix);
        }
        flash('success', $data['status'] === 'published' ? '文章已发布。' : '文章已保存。');
        if ($data['status'] === 'published') {
            wp_after_publish_redirect($slug, (int)$newId, $selfSuffix);
        }
        redirect('admin/index.php?page=post_edit&id=' . $newId . $selfSuffix);
    }
    redirect('admin/index.php?page=post_edit&id=' . ($post['id'] ?? $newId) . $selfSuffix);
}

ob_start();
$isNew = $post === null;
$publishedAtLocal = date('Y-m-d\TH:i');
if ($post && !empty($post['published_at'] ?: $post['created_at'])) {
    $ts = strtotime((string)($post['published_at'] ?: $post['created_at']));
    if ($ts) {
        $publishedAtLocal = date('Y-m-d\TH:i', $ts);
    }
}
$editorModeLabels = ['rich' => '富文本', 'markdown' => 'Markdown', 'bbcode' => 'BBCode', 'yitext' => '易文本'];
$initialContentType = (string)($post['content_type'] ?? 'html');
$initialEditorMode = $initialContentType === 'html' ? 'rich' : $initialContentType;
if (!isset($editorModeLabels[$initialEditorMode])) {
    $initialEditorMode = 'rich';
    $initialContentType = 'html';
}
?>
<div class="post-editor-layout">
    <script>window.WP_FRONTEND_URL = <?php echo json_encode(url(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;</script>
    <form method="post" action="" enctype="multipart/form-data" id="post-form">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="id" value="<?php echo $id; ?>">
        <input type="hidden" name="status" id="post-status" value="<?php echo e($post['status'] ?? 'draft'); ?>">
        <input type="hidden" name="content" id="post-content">
        <input type="hidden" name="content_type" id="post-content-type" value="<?php echo e($initialContentType); ?>">
        <input type="hidden" name="slug" id="post-slug" value="<?php echo e($post['slug'] ?? ''); ?>">
        <input type="hidden" name="excerpt" id="post-excerpt" value="<?php echo e($post['excerpt'] ?? ''); ?>">
        <input type="hidden" name="category_id" id="post-category" value="<?php echo e($post['category_id'] ?? 0); ?>">
        <input type="hidden" name="comment_status" id="post-comment-status" value="<?php echo e($post['comment_status'] ?? 'open'); ?>">
        <?php $wpAccessCfg = \App\Models\PostAccess::config($post ?: []); ?>
        <input type="hidden" name="access_type" id="post-access-type" value="<?php echo e($wpAccessCfg['type']); ?>">
        <input type="hidden" name="access_password" id="post-access-password" value="<?php echo e($wpAccessCfg['password']); ?>">
        <input type="hidden" name="access_price" id="post-access-price" value="<?php echo e((string)$wpAccessCfg['price']); ?>">
        <input type="hidden" name="access_time_start" id="post-access-time-start" value="<?php echo e($wpAccessCfg['time_start']); ?>">
        <input type="hidden" name="access_time_end" id="post-access-time-end" value="<?php echo e($wpAccessCfg['time_end']); ?>">
        <input type="hidden" name="access_roles" id="post-access-roles" value="<?php echo e(implode(',', $wpAccessCfg['roles'])); ?>">
        <input type="hidden" name="access_users" id="post-access-users" value="<?php echo e(implode(',', $wpAccessCfg['users'])); ?>">
        <input type="hidden" name="cover" id="post-cover" value="<?php echo e($post['cover'] ?? ''); ?>">
        <input type="file" name="cover" id="cover-file-input" accept="image/*" style="display:none;">
        <div id="post-tags-container">
            <?php foreach ($selectedTags as $tid): ?>
                <input type="hidden" name="tag_ids[]" value="<?php echo $tid; ?>">
            <?php endforeach; ?>
        </div>

        <?php if ($hasUnpublishedDraft): ?>
        <div class="draft-banner">
            <span class="draft-banner-dot"></span>
            <span>这篇文章有<strong>未发布的更新</strong>，当前显示的是最新编辑内容，线上仍为已发布版本。</span>
            <button type="button" class="btn btn-sm btn-primary" onclick="wp_publish_now()">发布更新</button>
        </div>
        <?php endif; ?>

        <!-- 移动端发布信息：点击顶栏「发布」后从顶部滑出，选择分类与标签后点纸飞机发布 -->
        <div class="mobile-post-meta" id="mobile-post-meta">
            <div class="mobile-post-meta-bar">
                <strong>发布设置</strong>
                <button type="button" class="mobile-post-meta-close" onclick="wp_mobile_meta_close()" aria-label="收起">×</button>
            </div>
            <div id="mobile-post-meta-body"></div>
            <div class="mobile-post-meta-foot">
                <button type="button" class="mobile-post-meta-send" onclick="wp_mobile_meta_publish()" title="发布" aria-label="发布">
                    <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M21 3l-18 9l7 2l2 7l9 -18z"/><path d="M10 14l11 -11"/></svg>
                </button>
            </div>
        </div>
        <!-- 点击面板外的空白区域收起发布面板 -->
        <div class="mobile-post-meta-backdrop" onclick="wp_mobile_meta_close()"></div>
        <div class="editor-body-wrap">
            <div class="toolbar">
                <button type="button" class="insert-toggle" onclick="wp_toggle_insert_panel()" title="插入">
                    <svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><path fill="currentColor" fill-rule="evenodd" d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Zm1.2 5h-2.4v3.8H7v2.4h3.8V17h2.4v-3.8H17v-2.4h-3.8V7Z"/></svg>
                </button>
                <span class="toolbar-divider"></span>
                <button type="button" onclick="wp_exec('undo')" title="撤销" aria-label="撤销">
                    <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="currentColor" d="M9 7V3L2 9l7 6v-4c4.4 0 7.5 1.5 10 5-1-6-4-9-10-9z"/></svg>
                </button>
                <button type="button" onclick="wp_exec('redo')" title="重做" aria-label="重做">
                    <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="currentColor" d="M17.65 6.35C16.2 4.9 14.21 4 12 4a8 8 0 1 0 8 8h-2a6 6 0 1 1-1.76-4.24L13 11h8V3l-3.35 3.35z"/></svg>
                </button>
                <button type="button" onclick="wp_exec('bold')" title="加粗"><strong>B</strong></button>
                <button type="button" onclick="wp_exec('italic')" title="斜体"><em>I</em></button>
                <button type="button" onclick="wp_exec('underline')" title="下划线"><u>U</u></button>
                <button type="button" onclick="wp_exec('strikeThrough')" title="删除线"><s>S</s></button>
                <button type="button" class="heading-toggle" onclick="wp_toggle_heading_panel()" title="标题" aria-label="标题"><?php echo wp_icon_svg('heading', 17); ?></button>
                <button type="button" onclick="wp_toggle_size_panel()" title="字号">A<sup>+</sup></button>
                <button type="button" onclick="wp_exec('superscript')" title="上角标">x<sup>2</sup></button>
                <button type="button" onclick="wp_exec('subscript')" title="下角标">x<sub>2</sub></button>
                <button type="button" onclick="wp_exec('insertUnorderedList')" title="无序列表" aria-label="无序列表">
                    <svg viewBox="0 0 24 24" width="17" height="17" aria-hidden="true"><path fill="currentColor" d="M3 4.5a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3zm0 5.5a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3zm0 5.5a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3zM9 5h12v2H9V5zm0 6h12v2H9v-2zm0 6h12v2H9v-2z"/></svg>
                </button>
                <button type="button" onclick="wp_exec('insertOrderedList')" title="有序列表" aria-label="有序列表">
                    <svg viewBox="0 0 24 24" width="17" height="17" aria-hidden="true"><path fill="currentColor" d="M9 5h12v2H9V5zm0 6h12v2H9v-2zm0 6h12v2H9v-2z"/><text x="1" y="7.5" fill="currentColor" font-size="7" font-family="Arial,sans-serif" font-weight="700">1</text><text x="1" y="13.5" fill="currentColor" font-size="7" font-family="Arial,sans-serif" font-weight="700">2</text><text x="1" y="19.5" fill="currentColor" font-size="7" font-family="Arial,sans-serif" font-weight="700">3</text></svg>
                </button>
                <button type="button" onclick="wp_exec('justifyLeft')" title="居左">
                    <svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M3 5h18v2H3V5zm0 4h12v2H3V9zm0 4h18v2H3v-2zm0 4h12v2H3v-2z"/></svg>
                </button>
                <button type="button" onclick="wp_exec('justifyCenter')" title="居中">
                    <svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M3 5h18v2H3V5zm4 4h10v2H7V9zm-4 4h18v2H3v-2zm4 4h10v2H7v-2z"/></svg>
                </button>
                <button type="button" onclick="wp_exec('justifyRight')" title="居右">
                    <svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M3 5h18v2H3V5zm6 4h12v2H9V9zm-6 4h18v2H3v-2zm6 4h12v2H9v-2z"/></svg>
                </button>
                <button type="button" onclick="wp_toggle_emoji_panel()" title="表情">
                    <svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm0 18a8 8 0 1 1 0-16 8 8 0 0 1 0 16zM8.5 9a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3zm7 0a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3zM7 14h10a5 5 0 0 1-10 0z"/></svg>
                </button>
                <button type="button" onclick="wp_exec('insertHorizontalRule')" title="分隔线">—</button>
                <button type="button" class="color-toggle" onclick="wp_toggle_color_panel('fore')" title="字体颜色">
                    <svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M11 3L5.5 17h2.2l1.2-3h6.2l1.2 3h2.2L13 3h-2zm-1.1 8.5L12 5.6l2.1 5.9H9.9zM4 19h16v3H4z"/></svg>
                </button>
                <button type="button" class="color-toggle" onclick="wp_toggle_color_panel('back')" title="背景高亮">
                    <svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M16.5 3.5l4 4L9 19H5v-4L16.5 3.5zM3 21h18v2H3v-2z"/></svg>
                </button>
                <button type="button" onclick="wp_exec('removeFormat')" title="清除格式" aria-label="清除格式">
                    <svg viewBox="0 0 24 24" width="17" height="17" aria-hidden="true"><path fill="currentColor" d="M9 3h6l1 2h4v2H4V5h4l1-2zm-3 6h12l-1 12H7L6 9zm4 2v8h1.5v-8H10zm3 0v8h1.5v-8H13z"/></svg>
                </button>
                <button type="button" onclick="wp_open_code_panel()" title="代码块" aria-label="代码块"><?php echo wp_icon_svg('code', 17); ?></button>
                <button type="button" onclick="wp_insert_collapse()" title="折叠" aria-label="折叠"><?php echo wp_icon_svg('chevrons-down', 17); ?></button>
                <button type="button" onclick="wp_exec('formatBlock','<blockquote>')" title="引用" aria-label="引用"><?php echo wp_icon_svg('quote', 17); ?></button>
                <button type="button" class="heading-toggle" onclick="wp_toggle_text_spacing_panel('line-height')" title="行高" aria-label="行高"><?php echo wp_icon_svg('line-height', 17); ?></button>
                <button type="button" class="heading-toggle" onclick="wp_toggle_text_spacing_panel('letter-spacing')" title="字间距" aria-label="字间距"><?php echo wp_icon_svg('arrows-horizontal', 17); ?></button>
                <button type="button" onclick="wp_toggle_link_panel()" title="链接" aria-label="链接"><?php echo wp_icon_svg('link', 17); ?></button>
                <button type="button" onclick="wp_open_image_panel()" title="图片" aria-label="图片"><?php echo wp_icon_svg('photo', 17); ?></button>

                <span class="toolbar-spacer"></span>

                <button type="button" class="preview-toggle" id="preview-toggle" onclick="wp_toggle_preview()" title="实时预览" aria-label="实时预览"><?php echo wp_icon_svg('eye', 17); ?></button>
                <button type="button" class="outline-toggle" onclick="wp_toggle_outline()" title="侧边栏大纲">
                    <svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M3 5h13v2H3V5zm0 6h13v2H3v-2zm0 6h8v2H3v-2zm15 0h3v2h-3v-2zm0-6h3v2h-3v-2zm0-6h3v2h-3V5z"/></svg>
                </button>
            </div>

            <!-- 标题面板（H1-H10） -->
            <div class="heading-panel" id="heading-panel" style="display:none;">
                <?php for ($hi = 1; $hi <= 10; $hi++): ?>
                    <button type="button" class="heading-item h<?php echo $hi; ?>" onclick="wp_set_heading(<?php echo $hi; ?>)">H<?php echo $hi; ?></button>
                <?php endfor; ?>
            </div>

            <div class="heading-panel" id="line-height-panel" style="display:none;">
                <span class="spacing-panel-label">行高</span>
                <?php foreach (['1', '1.15', '1.5', '1.75', '2', '2.5', '3'] as $lineHeight): ?>
                    <button type="button" class="heading-item" onclick="wp_set_line_height('<?php echo $lineHeight; ?>')"><?php echo $lineHeight; ?></button>
                <?php endforeach; ?>
            </div>
            <div class="heading-panel" id="letter-spacing-panel" style="display:none;">
                <span class="spacing-panel-label">字间距</span>
                <?php foreach (['0', '0.5', '1', '2', '3', '4', '5'] as $letterSpacing): ?>
                    <button type="button" class="heading-item" onclick="wp_set_letter_spacing('<?php echo $letterSpacing; ?>')"><?php echo $letterSpacing; ?>px</button>
                <?php endforeach; ?>
            </div>

            <!-- 颜色面板（字体颜色 / 背景高亮） -->
            <div class="color-panel" id="color-panel" style="display:none;"></div>

            <!-- 字号面板 -->
            <div class="size-panel" id="size-panel" style="display:none;"></div>

            <!-- 插入面板（二级工具栏） -->
            <div class="insert-panel" id="insert-panel" style="display:none;">
                <button type="button" class="insert-item" onclick="wp_open_insert('attachment')">
                    <span class="insert-icon"><svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M16.5 6v11.5c0 2.2-1.8 4-4 4s-4-1.8-4-4V5a2.5 2.5 0 0 1 5 0v10.5c0 .8-.7 1.5-1.5 1.5s-1.5-.7-1.5-1.5V6H9v9.5a3.5 3.5 0 0 0 7 0V5a5 5 0 0 0-10 0v12.5a6.5 6.5 0 0 0 13 0V6h-2.5z"/></svg></span><span>附件</span>
                </button>
                <button type="button" class="insert-item" onclick="wp_open_insert('video')">
                    <span class="insert-icon"><svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M17 10.5V7a1 1 0 0 0-1-1H4a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-3.5l4 4v-11l-4 4z"/></svg></span><span>视频</span>
                </button>
                <button type="button" class="insert-item" onclick="wp_open_insert('image')">
                    <span class="insert-icon"><svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M21 19V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2zM8.5 13.5l2.5 3 3.5-4.5 4.5 6H5l3.5-4.5z"/></svg></span><span>照片</span>
                </button>
                <button type="button" class="insert-item" onclick="wp_open_insert('audio')">
                    <span class="insert-icon"><svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M12 3v10.55A4 4 0 1 0 14 17V7h4V3h-6z"/></svg></span><span>音频</span>
                </button>
                <button type="button" class="insert-item" onclick="wp_open_insert('html')">
                    <span class="insert-icon"><svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M9.4 6L3 12l6.4 6 1.4-1.4L5.8 12l5-5L9.4 6zm5.2 0l-1.4 1.4 5 5-5 5L14.6 18 21 12l-6.4-6z"/></svg></span><span>HTML</span>
                </button>
                <button type="button" class="insert-item" onclick="wp_open_insert('timeline')">
                    <span class="insert-icon"><svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M12 2a2 2 0 0 1 2 2v3.2l5.5 3.2V17a2 2 0 0 1-2 2h-3v-2h3v-5.8L12 9 6.5 12.2V18h3v2h-3a2 2 0 0 1-2-2v-6.6l5.5-3.2V4a2 2 0 0 1 2-2z"/></svg></span><span>时间线</span>
                </button>
                <button type="button" class="insert-item" onclick="wp_open_insert('gate')">
                    <span class="insert-icon"><svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M12 2a5 5 0 0 0-5 5v3H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2h-1V7a5 5 0 0 0-5-5zm0 2a3 3 0 0 1 3 3v3H9V7a3 3 0 0 1 3-3zm0 10a2 2 0 0 1 1 3.72V19h-2v-1.28A2 2 0 0 1 12 14z"/></svg></span><span>区域权限</span>
                </button>
            </div>

            <!-- 表情面板（横向滚动 / 拖动） -->
            <div class="emoji-panel" id="emoji-panel" style="display:none;">
                <div class="emoji-scroller"></div>
            </div>

            <!-- 链接样式二级面板 -->
            <div class="link-style-panel" id="link-style-panel" style="display:none;">
                <button type="button" class="link-style-item" onclick="wp_choose_link_style('plain')">
                    <span class="link-style-icon"><?php echo wp_icon_svg('link', 17); ?></span>
                    <span class="link-style-text"><strong>普通链接</strong><small>蓝色文字，随正文排版</small></span>
                </button>
                <button type="button" class="link-style-item" onclick="wp_choose_link_style('mini')">
                    <span class="link-style-icon"><?php echo wp_icon_svg('list', 17); ?></span>
                    <span class="link-style-text"><strong>小模块</strong><small>一行：图片 + 名称 + 箭头</small></span>
                </button>
                <button type="button" class="link-style-item" onclick="wp_choose_link_style('row')">
                    <span class="link-style-icon"><?php echo wp_icon_svg('file-text', 17); ?></span>
                    <span class="link-style-text"><strong>大模块</strong><small>加厚一行：图片 + 名称 + 注释</small></span>
                </button>
                <button type="button" class="link-style-item" onclick="wp_choose_link_style('grid')">
                    <span class="link-style-icon"><?php echo wp_icon_svg('category', 17); ?></span>
                    <span class="link-style-text"><strong>超大模块</strong><small>正方形：上图下文字</small></span>
                </button>
            </div>

            <!-- 标题 -->
            <div class="editor-title-wrap">
                <input type="text" name="title" id="post-title-input" class="editor-title-input"
                       value="<?php echo e($post['title'] ?? ''); ?>"
                       placeholder="输入文章标题..." required autofocus>
            </div>

            <!-- 富文本模式 -->
            <div class="editor-pane <?php echo $initialEditorMode === 'rich' ? 'active' : ''; ?>" data-mode="rich">
                <div id="rich-editor" class="rich-editor" contenteditable="true" data-placeholder="开始写作..."><?php echo $post['content'] ?? ''; ?></div>
            </div>

            <!-- 源码模式（markdown / bbcode / yitext 共用） -->
            <div class="editor-pane <?php echo $initialEditorMode !== 'rich' ? 'active' : ''; ?>" data-mode="source">
                <div class="source-split" id="source-split">
                    <textarea id="source-editor" class="source-editor" placeholder="开始写作..."><?php echo e($post['content'] ?? ''); ?></textarea>
                    <div class="source-preview" id="source-preview"></div>
                </div>
            </div>
        </div>
    </form>

    <!-- 插入弹窗 -->
    <div class="modal-overlay" id="insert-modal" style="display:none;">
        <div class="modal" style="width:440px;">
            <div class="modal-header">
                <span class="card-title" id="insert-modal-title">插入</span>
                <button type="button" class="modal-close" onclick="wp_close_insert()">×</button>
            </div>
            <div class="modal-body" id="insert-modal-body"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="wp_close_insert()">取消</button>
                <button type="button" class="btn btn-primary" onclick="wp_confirm_insert()">插入</button>
            </div>
        </div>
    </div>

    <!-- 链接/图片地址内置面板 -->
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

    <!-- 链接块（小 / 大 / 超大模块）设置面板 -->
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

    <!-- 代码块面板 -->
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

    <!-- 大纲 / 档案侧边栏 -->
    <aside class="outline-sidebar" id="outline-sidebar" style="display:none;">
        <div class="outline-resizer" id="outline-resizer" title="拖拽调整侧栏宽度" role="separator" aria-label="调整侧栏宽度" aria-orientation="vertical"></div>
        <div class="outline-head">
            <div class="outline-tabs">
                <button type="button" class="outline-tab active" id="outline-tab-outline" onclick="wp_sidebar_show('outline')">大纲</button>
                <button type="button" class="outline-tab" id="outline-tab-archive" onclick="wp_sidebar_show('archive')">档案</button>
                <button type="button" class="outline-tab" id="outline-tab-preview" onclick="wp_sidebar_show('preview')">预览</button>
            </div>
            <div class="outline-head-actions">
                <button type="button" class="outline-side-btn" onclick="wp_toggle_outline_side()" title="切换左右位置" aria-label="切换左右位置">
                    <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M8 6h9l-2.5-2.5L16 2l5 5-5 5-1.5-1.5L17 8H8V6zm8 12H7l2.5 2.5L8 22l-5-5 5-5 1.5 1.5L7 16h9v2z"/></svg>
                </button>
                <button type="button" class="outline-side-btn" onclick="wp_toggle_outline_vertical()" title="切换上下位置" aria-label="切换上下位置">
                    <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M9 2l5 5h-3v6H7V7H4l5-5zm6 20l-5-5h3v-6h4v6h3l-5 5z"/></svg>
                </button>
                <button type="button" class="modal-close" onclick="wp_toggle_outline()">×</button>
            </div>
        </div>
        <div class="outline-body" id="outline-body">
            <p class="outline-empty">暂无标题</p>
        </div>
        <div class="outline-body archive-body" id="archive-body" style="display:none;">
            <?php
            $archiveAuthor = $post['author_name'] ?? (Auth::user()['nickname'] ?? '');
            $archiveCreated = $post ? (string)($post['created_at'] ?? '') : '';
            $archivePublished = $post ? (string)($post['published_at'] ?? '') : '';
            ?>
            <div class="archive-field">
                <span class="archive-label">标题</span>
                <span class="archive-value" id="archive-title"><?php echo $post ? e((string)$post['title']) : '未命名文章'; ?></span>
            </div>
            <div class="archive-field">
                <span class="archive-label">字数</span>
                <span class="archive-value" id="archive-words">—</span>
            </div>
            <div class="archive-field">
                <span class="archive-label">创作时间</span>
                <span class="archive-value"><?php echo $archiveCreated !== '' ? e($archiveCreated) : '—'; ?></span>
            </div>
            <div class="archive-field">
                <span class="archive-label">发布时间</span>
                <span class="archive-value"><?php echo $archivePublished !== '' ? e($archivePublished) : '未发布'; ?></span>
            </div>
            <div class="archive-field">
                <span class="archive-label">作者</span>
                <span class="archive-value"><?php echo e($archiveAuthor ?: '—'); ?></span>
            </div>
            <div class="archive-field">
                <span class="archive-label">分类</span>
                <span class="archive-value" id="archive-category"><?php echo e($post['category_name'] ?? '—'); ?></span>
            </div>
        </div>
        <div class="outline-body preview-body" id="preview-body" style="display:none;">
            <article class="sidebar-preview-article" id="sidebar-preview-article"></article>
        </div>
    </aside>
</div>

<!-- 历史版本弹窗 -->
<div class="modal-overlay" id="revision-modal" style="display:none;">
    <div class="modal revision-modal">
        <div class="modal-header">
            <span class="card-title">历史版本</span>
            <button type="button" class="modal-close" onclick="wp_close_modal('revision-modal')">×</button>
        </div>
        <div class="modal-body">
            <div class="revision-layout">
                <div class="revision-list-panel">
                    <div class="revision-list-heading">选择旧版本与新版本</div>
                    <div class="revision-column-labels"><span>旧版</span><span>新版</span><span>保存记录</span></div>
                    <div id="revision-list"><p class="outline-empty">正在加载...</p></div>
                </div>
                <div class="revision-diff-panel">
                    <div class="revision-diff-head">
                        <span id="revision-diff-title">版本差异</span>
                        <span class="revision-legend"><span class="revision-legend-add">新增</span><span class="revision-legend-del">删除</span></span>
                    </div>
                    <div class="revision-diff" id="revision-diff"><p class="outline-empty">请选择两个版本进行对比</p></div>
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <span class="hint revision-footer-hint">每次手动保存草稿或发布时记录，自动保存不记录。</span>
            <button type="button" class="btn btn-secondary" onclick="wp_close_modal('revision-modal')">关闭</button>
            <button type="button" class="btn btn-primary" id="revision-compare-btn" onclick="wp_compare_revisions()">对比所选版本</button>
        </div>
    </div>
</div>

<!-- 发布设置弹窗 -->
<div class="modal-overlay" id="publish-modal" style="display:none;">
    <div class="modal">
        <div class="modal-header">
            <span class="card-title">发布设置</span>
            <button type="button" class="modal-close" onclick="wp_close_publish()">×</button>
        </div>
        <div class="modal-body">
            <div id="publish-meta-primary">
            <div class="form-group">
                <label>分类</label>
                <select id="publish-category">
                    <option value="0">未分类</option>
                    <?php foreach ($categories as $c): ?>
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
            <script>
            window.WP_ALL_TAGS = <?php echo json_encode(array_values(array_map(
                fn($t) => ['id' => (int)$t['id'], 'name' => (string)$t['name']],
                $allTags ?: []
            )), JSON_UNESCAPED_UNICODE); ?>;
            window.WP_SELECTED_TAG_IDS = <?php echo json_encode(array_values(array_map('intval', $selectedTags)), JSON_UNESCAPED_UNICODE); ?>;
            </script>
            </div>
            <div class="form-group">
                <label>摘要（可选）</label>
                <textarea id="publish-excerpt" rows="3" placeholder="文章摘要，留空则自动截取"></textarea>
            </div>
            <div class="form-group">
                <label>封面图</label>
                <div class="media-field">
                <div class="upload-zone upload-zone-cover <?php echo empty($post['cover']) ? '' : 'has-cover'; ?>" id="upload-zone-cover" onclick="wp_toggle_upload_panel('cover')">
                    <span class="upload-zone-plus">+</span>
                    <span class="upload-zone-text">选择封面图</span>
                    <div class="media-preview-wrap" id="media-wrap-cover" onclick="event.stopPropagation()" style="<?php echo empty($post['cover']) ? 'display:none;' : ''; ?>">
                        <img src="<?php echo !empty($post['cover']) ? e(url($post['cover'])) : ''; ?>" id="publish-cover-preview" style="<?php echo empty($post['cover']) ? 'display:none;' : ''; ?>">
                        <button type="button" class="media-dots-btn" onclick="wp_toggle_media_menu(event,'cover')" title="更多操作" aria-label="更多操作">
                            <svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M5 10a2 2 0 1 1 0 4 2 2 0 0 1 0-4zm7 0a2 2 0 1 1 0 4 2 2 0 0 1 0-4zm7 0a2 2 0 1 1 0 4 2 2 0 0 1 0-4z"></path></svg>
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
                <!-- 上传面板 -->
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
                <label>阅读权限</label>
                <select id="publish-access-type" onchange="wp_publish_access_toggle()">
                    <?php foreach (\App\Models\PostAccess::TYPES as $accessKey => $accessLabel): ?>
                        <option value="<?php echo e($accessKey); ?>"><?php echo e($accessLabel); ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="hint">管理员与作者本人不受限制；正文区域权限在编辑器「插入 → 区域权限」中设置。</span>
            </div>
            <div class="form-group" data-publish-access="password">
                <label>暗号</label>
                <input type="text" id="publish-access-password" placeholder="例如 123，或一句话，如「忽有故人心上过」">
                <span class="hint">访客输入正确暗号后才能阅读。</span>
            </div>
            <div class="form-group" data-publish-access="paid">
                <label>阅读价格（元）</label>
                <input type="number" id="publish-access-price" min="0" step="0.01" placeholder="例如 5">
                <span class="hint">需登录后用虚拟货币余额支付，支付成功即永久可读。</span>
            </div>
            <div class="form-group" data-publish-access="time">
                <label>开放时间段</label>
                <div style="display:flex; gap:8px; align-items:center;">
                    <input type="time" id="publish-access-time-start" value="08:00">
                    <span>~</span>
                    <input type="time" id="publish-access-time-end" value="18:00">
                </div>
                <span class="hint">例如限制为 08:00 ~ 18:00；支持跨零点，如 22:00 ~ 06:00。留空表示不限。</span>
            </div>
            <div class="form-group" data-publish-access="role">
                <label>允许的用户组（逗号分隔）</label>
                <input type="text" id="publish-access-roles" placeholder="例如 editor,author">
                <span class="hint">可用用户组：<?php echo e(implode('、', array_map(
                    static fn ($row) => $row['name'] . '（' . $row['slug'] . '）',
                    \App\Models\Role::all()
                ))); ?></span>
                <label style="margin-top:8px; display:block;">指定用户（用户名或 ID，逗号分隔）</label>
                <input type="text" id="publish-access-users" placeholder="例如 admin, 3">
            </div>
            <div class="form-group">
                <label>发布时间</label>
                <input type="datetime-local" id="publish-published-at"
                       value="<?php echo e($publishedAtLocal); ?>">
                <span class="hint">默认首次发布时间，可自行修改。</span>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="wp_close_publish()">取消</button>
            <button type="button" class="btn btn-primary" onclick="wp_save_publish_settings()">保存</button>
        </div>
    </div>
</div>
<?php
$content = ob_get_clean();

// 顶栏按钮：大预览 + 编辑器模式 + 返回 + 保存草稿 + 发布
$editorModeAction = '<div class="editor-mode-switch">'
    . '<button type="button" class="btn btn-sm btn-secondary editor-mode-current" onclick="wp_toggle_editor_mode_panel(event)">'
    . '<span id="editor-mode-current-label">' . e($editorModeLabels[$initialEditorMode]) . '</span><span aria-hidden="true">▾</span></button>'
    . '<div class="editor-mode-menu" id="editor-mode-menu" style="display:none;">';
foreach ($editorModeLabels as $mode => $label) {
    $editorModeAction .= '<button type="button" class="editor-tab ' . ($initialEditorMode === $mode ? 'active' : '') . '"'
        . ' data-mode="' . e($mode) . '" onclick="wp_choose_editor_mode(\'' . e($mode) . '\')">' . e($label) . '</button>';
}
$editorModeAction .= '</div></div>';
// 移动端管理中心把次要操作收进「更多」面板；桌面端 display:contents 仍按原顺序排成一行
$editorMoreActions = '<button type="button" class="btn btn-sm btn-secondary" onclick="wp_open_large_preview()">预览</button>'
    . $editorModeAction
    . '<button type="button" class="btn btn-sm btn-secondary" onclick="wp_open_revisions()">历史版本</button>'
    . '<button type="button" class="btn btn-sm btn-secondary" onclick="wp_save_draft()">保存草稿</button>'
    . '<button type="button" class="btn btn-sm btn-secondary" onclick="wp_open_publish()">设定</button>';
$topbarAction = '<div class="topbar-more">'
    . '<button type="button" class="btn btn-sm btn-secondary topbar-more-toggle" onclick="wp_toggle_topbar_more(event)" title="更多" aria-label="更多">⋯</button>'
    . '<div class="topbar-more-panel" id="topbar-more-panel">' . $editorMoreActions . '</div>'
    . '</div>'
    . '<a href="' . url('admin/index.php?page=posts' . $selfSuffix) . '" class="btn btn-sm btn-secondary topbar-icon-btn" title="返回列表" aria-label="返回列表">'
    . '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M9 14l-4 -4l4 -4"/><path d="M5 10h11a4 4 0 1 1 0 8h-1"/></svg></a>'
    . '<span class="save-state-wrap"><button type="button" class="btn btn-sm btn-primary" onclick="wp_mobile_publish()">发布</button><span class="save-state-dot" id="save-state-dot" title="已保存"></span></span>';

admin_render_content($content);
