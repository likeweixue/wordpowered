<?php
/**
 * 文章翻译：语言列表 + 三栏翻译面板（语言 / 中文原文 / 译文）
 */

declare(strict_types=1);

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Models\Post;
use App\Models\PostTranslation;

$pageTitle = '翻译';

$languages = PostTranslation::languages();
$langFilter = (int)($_GET['lang'] ?? 0);
$search = trim((string)($_GET['q'] ?? ''));
$pageNum = max(1, (int)($_GET['p'] ?? 1));
$perPage = 20;
$editPostId = (int)($_GET['edit'] ?? 0);

// 处理提交
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        flash('error', 'CSRF 校验失败。');
        redirect('admin/index.php?page=translations');
    }
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save_translation') {
        $postId = (int)($_POST['post_id'] ?? 0);
        $languageId = (int)($_POST['language_id'] ?? 0);
        $language = PostTranslation::language($languageId);
        if ($postId <= 0 || $language === null || (int)$language['is_source'] === 1) {
            flash('error', '参数不正确，无法保存译文。');
            redirect('admin/index.php?page=translations');
        }
        PostTranslation::save($postId, $languageId, [
            'title'   => trim((string)($_POST['title'] ?? '')),
            'excerpt' => trim((string)($_POST['excerpt'] ?? '')),
            'content' => (string)($_POST['content'] ?? ''),
        ], Auth::id());
        flash('success', '「' . $language['name'] . '」译文已保存。');
        redirect('admin/index.php?page=translations&edit=' . $postId . '&lang=' . $languageId);
    }

    if ($action === 'delete_translation') {
        $postId = (int)($_POST['post_id'] ?? 0);
        $languageId = (int)($_POST['language_id'] ?? 0);
        PostTranslation::delete($postId, $languageId);
        flash('success', '该语言的译文已删除。');
        redirect('admin/index.php?page=translations&edit=' . $postId . '&lang=' . $languageId);
    }

    if ($action === 'add_language') {
        $name = trim((string)($_POST['name'] ?? ''));
        $code = trim((string)($_POST['code'] ?? ''));
        if ($name === '' || $code === '') {
            flash('error', '请填写语言名称与代码。');
        } elseif (preg_match('/^[a-zA-Z]{2,3}(-[a-zA-Z0-9]{2,8})?$/', $code) !== 1) {
            flash('error', '语言代码格式不正确，例如 en、ja、zh-TW。');
        } else {
            $exists = Database::fetch('SELECT id FROM post_languages WHERE code = ? LIMIT 1', [$code]);
            if ($exists !== null) {
                flash('error', '该语言代码已存在。');
            } else {
                PostTranslation::addLanguage($name, $code);
                flash('success', '语言已添加。');
            }
        }
        redirect('admin/index.php?page=translations');
    }

    if ($action === 'delete_language') {
        $languageId = (int)($_POST['language_id'] ?? 0);
        $language = PostTranslation::language($languageId);
        if ($language !== null && (int)$language['is_source'] === 1) {
            flash('error', '原文语言不能删除。');
        } else {
            PostTranslation::deleteLanguage($languageId);
            flash('success', '语言及其译文已删除。');
        }
        redirect('admin/index.php?page=translations');
    }

    redirect('admin/index.php?page=translations');
}

// 列表查询
$where = '1=1';
$params = [];
if ($search !== '') {
    $where .= ' AND p.title LIKE ?';
    $params[] = '%' . $search . '%';
}
if ($langFilter > 0) {
    $where .= ' AND EXISTS (SELECT 1 FROM post_translations t WHERE t.post_id = p.id AND t.language_id = ? AND t.content IS NOT NULL AND t.content <> \'\')';
    $params[] = $langFilter;
}
$total = 0;
$posts = [];
try {
    $total = (int)(Database::fetch('SELECT COUNT(*) AS c FROM posts p WHERE ' . $where, $params)['c'] ?? 0);
    $offset = ($pageNum - 1) * $perPage;
    $posts = Database::fetchAll(
        'SELECT p.id, p.title, p.slug, p.status, p.created_at, p.updated_at, u.nickname AS author_name
         FROM posts p LEFT JOIN users u ON u.id = p.author_id
         WHERE ' . $where . '
         ORDER BY p.id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset,
        $params
    );
} catch (\Throwable $e) {
    $posts = [];
}
$totalPages = max(1, (int)ceil($total / $perPage));

// 各文章已有的译文语言
$translated = [];
try {
    foreach (Database::fetchAll('SELECT post_id, language_id FROM post_translations WHERE content IS NOT NULL AND content <> \'\'') as $row) {
        $translated[(int)$row['post_id']][(int)$row['language_id']] = true;
    }
} catch (\Throwable $e) {
    $translated = [];
}

// 编辑面板
$editPost = null;
$translations = [];
$currentLanguage = null;
$currentTranslation = null;
if ($editPostId > 0) {
    $editPost = Post::find($editPostId);
    if ($editPost !== null) {
        $translations = PostTranslation::forPost($editPostId);
        $langId = (int)($_GET['lang'] ?? 0);
        foreach ($languages as $lang) {
            if ((int)$lang['is_source'] === 1) {
                continue;
            }
            if ($currentLanguage === null || (int)$lang['id'] === $langId) {
                $currentLanguage = $lang;
            }
            if ((int)$lang['id'] === $langId) {
                break;
            }
        }
        if ($currentLanguage !== null) {
            $currentTranslation = $translations[(int)$currentLanguage['id']] ?? null;
        }
    }
}

ob_start();
?>
<style>
.tr-lang-bar { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 14px; }
.tr-lang-chip {
    display: inline-flex; align-items: center; gap: 6px; padding: 5px 10px;
    border: 1px solid var(--cf-border); background: var(--cf-surface);
    color: var(--cf-text); font-size: 13px; text-decoration: none;
}
.tr-lang-chip.is-source { color: var(--cf-text-muted); }
.tr-lang-chip.is-active { border-color: var(--cf-primary); font-weight: 600; }
.tr-lang-chip code { font-size: 11px; color: var(--cf-text-muted); }
.tr-lang-del { border: 0; background: none; color: #b91c1c; cursor: pointer; font-size: 13px; padding: 0 2px; }
.tr-toolbar { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 14px; }
.tr-add-form { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
.tr-add-form input[type="text"] { width: 120px; }
.tr-badges { display: flex; gap: 4px; flex-wrap: wrap; }
.tr-badge { padding: 1px 7px; font-size: 12px; background: var(--cf-sidebar-active); color: var(--cf-text-muted); }
.tr-badge.on { background: #e6f7ee; color: #1a7f37; }
html.dark-mode .tr-badge.on { background: #17301f; color: #7ee2a8; }

/* 三栏翻译面板 */
#tr-overlay {
    position: fixed; inset: 0; z-index: 2000; padding: 20px;
    background: rgba(0, 0, 0, .38);
    display: flex; align-items: center; justify-content: center;
}
#tr-panel {
    display: flex; flex-direction: column; width: min(1320px, 100%); height: 100%;
    background: var(--cf-surface); border: 1px solid var(--cf-border);
    box-shadow: 0 24px 60px rgba(0, 0, 0, .22);
}
.tr-panel-head {
    display: flex; align-items: center; justify-content: space-between; gap: 12px;
    padding: 12px 16px; border-bottom: 1px solid var(--cf-border); flex-shrink: 0;
}
.tr-panel-title { font-size: 15px; font-weight: 700; }
.tr-panel-body { flex: 1; min-height: 0; display: grid; grid-template-columns: 190px 1fr 1fr; }
.tr-col { min-width: 0; overflow-y: auto; padding: 14px 16px; border-right: 1px solid var(--cf-border); }
.tr-col:last-child { border-right: 0; display: flex; flex-direction: column; }
.tr-col-title {
    font-size: 12px; font-weight: 700; letter-spacing: .3px;
    color: var(--cf-text-muted); margin-bottom: 10px;
}
.tr-lang-list { display: flex; flex-direction: column; gap: 4px; }
.tr-lang-item {
    display: block; padding: 8px 10px; font-size: 13px; color: var(--cf-text);
    text-decoration: none; border: 1px solid transparent;
}
.tr-lang-item:hover { background: var(--cf-sidebar-active); text-decoration: none; }
.tr-lang-item.is-active { background: var(--cf-sidebar-active); border-color: var(--cf-primary); font-weight: 600; }
.tr-lang-item.is-source { color: var(--cf-text-muted); }
.tr-lang-state { display: block; font-size: 11px; color: var(--cf-text-muted); font-weight: 400; }
.tr-source-title { font-size: 20px; font-weight: 700; line-height: 1.5; margin-bottom: 12px; }
.tr-source-body { font-size: 14px; line-height: 1.85; color: var(--cf-text); word-break: break-word; }
.tr-source-body img { max-width: 100%; height: auto; }
.tr-form { display: flex; flex-direction: column; gap: 10px; flex: 1; min-height: 0; }
.tr-form input[type="text"] { width: 100%; }
.tr-form textarea { width: 100%; font-size: 14px; line-height: 1.8; min-height: 90px; resize: vertical; }
.tr-form textarea.tr-content { flex: 1; min-height: 240px; }
.tr-form-foot { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-top: 4px; }
.tr-hint { font-size: 12px; color: var(--cf-text-muted); line-height: 1.6; }
@media (max-width: 900px) {
    #tr-overlay { padding: 0; }
    #tr-panel { height: 100%; }
    .tr-panel-body { grid-template-columns: 1fr; overflow-y: auto; }
    .tr-col { border-right: 0; border-bottom: 1px solid var(--cf-border); overflow: visible; }
}
</style>

<div class="tr-lang-bar">
    <span class="tr-hint">语言：</span>
    <?php foreach ($languages as $lang): ?>
        <?php if ((int)$lang['is_source'] === 1): ?>
            <span class="tr-lang-chip is-source"><?php echo e($lang['name']); ?> <code>原文</code></span>
        <?php else: ?>
            <span class="tr-lang-chip">
                <a href="<?php echo url('admin/index.php?page=translations&lang=' . (int)$lang['id']); ?>" style="color:inherit;text-decoration:none;"><?php echo e($lang['name']); ?></a>
                <code><?php echo e($lang['code']); ?></code>
                <form method="post" action="" style="margin:0;" onsubmit="return wp_confirm('删除该语言及其全部译文？')">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="delete_language">
                    <input type="hidden" name="language_id" value="<?php echo (int)$lang['id']; ?>">
                    <button type="submit" class="tr-lang-del" title="删除语言">×</button>
                </form>
            </span>
        <?php endif; ?>
    <?php endforeach; ?>
    <form method="post" action="" class="tr-add-form">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="add_language">
        <input type="text" name="name" placeholder="语言名称" required>
        <input type="text" name="code" placeholder="代码，如 en" required>
        <button type="submit" class="btn btn-sm btn-secondary">添加语言</button>
    </form>
</div>

<form method="get" action="<?php echo url('admin/index.php'); ?>" class="tr-toolbar">
    <input type="hidden" name="page" value="translations">
    <input type="text" name="q" value="<?php echo e($search); ?>" placeholder="搜索文章标题" class="search-input-sm" style="width:220px;">
    <div class="wp-select">
        <select name="lang" class="search-input-sm" style="width:auto;" onchange="this.form.submit()">
            <option value="0">全部语言</option>
            <?php foreach ($languages as $lang): ?>
                <?php if ((int)$lang['is_source'] === 1) { continue; } ?>
                <option value="<?php echo (int)$lang['id']; ?>" <?php echo $langFilter === (int)$lang['id'] ? 'selected' : ''; ?>><?php echo e($lang['name']); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn btn-sm btn-secondary">筛选</button>
    <?php if ($langFilter > 0 || $search !== ''): ?>
        <a href="<?php echo url('admin/index.php?page=translations'); ?>" class="btn btn-sm btn-secondary">重置</a>
    <?php endif; ?>
</form>

<div class="card">
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>文章</th>
                    <th style="width:90px;">状态</th>
                    <th style="width:260px;">语言</th>
                    <th style="width:110px;">操作</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$posts): ?>
                <tr><td colspan="4" style="text-align:center; color:var(--cf-text-muted); padding:24px;">暂无文章</td></tr>
            <?php endif; ?>
            <?php foreach ($posts as $p): ?>
                <tr>
                    <td>
                        <div style="font-weight:600;"><?php echo e($p['title']); ?></div>
                        <div class="hint" style="margin:2px 0 0;"><?php echo e((string)($p['author_name'] ?? '')); ?> · <?php echo e((string)$p['created_at']); ?></div>
                    </td>
                    <td>
                        <span class="badge <?php echo $p['status'] === 'published' ? 'badge-green' : 'badge-gray'; ?>">
                            <?php echo $p['status'] === 'published' ? '已发布' : '草稿'; ?>
                        </span>
                    </td>
                    <td>
                        <div class="tr-badges">
                            <?php foreach ($languages as $lang): ?>
                                <?php if ((int)$lang['is_source'] === 1) { continue; } ?>
                                <?php $has = !empty($translated[(int)$p['id']][(int)$lang['id']]); ?>
                                <span class="tr-badge <?php echo $has ? 'on' : ''; ?>"><?php echo e($lang['name']); ?></span>
                            <?php endforeach; ?>
                        </div>
                    </td>
                    <td>
                        <a href="<?php echo url('admin/index.php?page=translations&edit=' . (int)$p['id'] . ($langFilter > 0 ? '&lang=' . $langFilter : '')); ?>" class="btn btn-sm btn-secondary">翻译</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($totalPages > 1): ?>
    <div class="pagination" style="padding:12px 0;">
        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
            <a href="<?php echo url('admin/index.php?page=translations&p=' . $i . ($langFilter > 0 ? '&lang=' . $langFilter : '') . ($search !== '' ? '&q=' . rawurlencode($search) : '')); ?>"
               class="<?php echo $i === $pageNum ? 'current' : ''; ?>"><?php echo $i; ?></a>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
</div>

<?php if ($editPost !== null): ?>
<div id="tr-overlay">
    <div id="tr-panel">
        <div class="tr-panel-head">
            <div>
                <div class="tr-panel-title">翻译：<?php echo e($editPost['title']); ?></div>
                <div class="tr-hint">左侧选择语言，中间为中文原文，右侧填写译文（支持 Markdown）。</div>
            </div>
            <a href="<?php echo url('admin/index.php?page=translations' . ($langFilter > 0 ? '&lang=' . $langFilter : '')); ?>" class="btn btn-sm btn-secondary">关闭</a>
        </div>
        <div class="tr-panel-body">
            <div class="tr-col">
                <div class="tr-col-title">语言</div>
                <div class="tr-lang-list">
                    <span class="tr-lang-item is-source is-active" style="cursor:default;">
                        简体中文
                        <span class="tr-lang-state">中文原文</span>
                    </span>
                    <?php foreach ($languages as $lang): ?>
                        <?php if ((int)$lang['is_source'] === 1) { continue; } ?>
                        <?php $hasText = !empty($translations[(int)$lang['id']]['content']); ?>
                        <a class="tr-lang-item <?php echo $currentLanguage !== null && (int)$currentLanguage['id'] === (int)$lang['id'] ? 'is-active' : ''; ?>"
                           href="<?php echo url('admin/index.php?page=translations&edit=' . (int)$editPost['id'] . '&lang=' . (int)$lang['id']); ?>">
                            <?php echo e($lang['name']); ?>
                            <span class="tr-lang-state"><?php echo e($lang['code']); ?> · <?php echo $hasText ? '已翻译' : '未翻译'; ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="tr-col">
                <div class="tr-col-title">中文原文</div>
                <div class="tr-source-title"><?php echo e($editPost['title']); ?></div>
                <div class="tr-source-body">
                    <?php echo render_content((string)$editPost['content'], (string)($editPost['content_type'] ?? 'html')); ?>
                </div>
            </div>
            <div class="tr-col">
                <?php if ($currentLanguage === null): ?>
                    <div class="tr-col-title">译文</div>
                    <p class="tr-hint">请先添加目标语言，再开始翻译。</p>
                <?php else: ?>
                    <div class="tr-col-title">译文 · <?php echo e($currentLanguage['name']); ?></div>
                    <form method="post" action="<?php echo url('admin/index.php?page=translations&edit=' . (int)$editPost['id'] . '&lang=' . (int)$currentLanguage['id']); ?>" class="tr-form">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="save_translation">
                        <input type="hidden" name="post_id" value="<?php echo (int)$editPost['id']; ?>">
                        <input type="hidden" name="language_id" value="<?php echo (int)$currentLanguage['id']; ?>">
                        <input type="text" name="title" value="<?php echo e((string)($currentTranslation['title'] ?? '')); ?>" placeholder="译文标题">
                        <textarea name="excerpt" rows="2" placeholder="译文摘要（可选）"><?php echo e((string)($currentTranslation['excerpt'] ?? '')); ?></textarea>
                        <textarea name="content" class="tr-content" placeholder="在这里输入 <?php echo e($currentLanguage['name']); ?> 译文，支持 Markdown"><?php echo e((string)($currentTranslation['content'] ?? '')); ?></textarea>
                        <div class="tr-form-foot">
                            <button type="submit" class="btn btn-sm btn-primary">保存译文</button>
                            <?php if (!empty($currentTranslation['content'])): ?>
                                <span class="tr-hint">上次更新：<?php echo e((string)($currentTranslation['updated_at'] ?? '')); ?></span>
                            <?php endif; ?>
                        </div>
                    </form>
                    <?php if ($currentTranslation !== null): ?>
                    <form method="post" action="<?php echo url('admin/index.php?page=translations&edit=' . (int)$editPost['id'] . '&lang=' . (int)$currentLanguage['id']); ?>" style="margin-top:10px;" onsubmit="return wp_confirm('删除该语言的译文？')">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="delete_translation">
                        <input type="hidden" name="post_id" value="<?php echo (int)$editPost['id']; ?>">
                        <input type="hidden" name="language_id" value="<?php echo (int)$currentLanguage['id']; ?>">
                        <button type="submit" class="btn btn-sm btn-danger">删除该译文</button>
                    </form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
<?php
$content = ob_get_clean();
admin_render_content($content);
