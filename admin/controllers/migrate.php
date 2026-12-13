<?php
/**
 * 数据迁移：把其他博客的备份合并到当前站点
 */

declare(strict_types=1);

use App\Core\Auth;
use App\Core\Csrf;
use App\Services\Migrator;

if (!Auth::isSuperAdmin()) {
    flash('error', '仅超级管理员可以执行数据迁移。');
    redirect('admin/index.php?page=settings');
}

$pageTitle = '迁移';

Migrator::cleanupStale();

if (!isset($_SESSION['migrate_tokens']) || !is_array($_SESSION['migrate_tokens'])) {
    $_SESSION['migrate_tokens'] = [];
}

// 清理过期的迁移令牌（6 小时）
if (!empty($_SESSION['migrate_tokens'])) {
    foreach ($_SESSION['migrate_tokens'] as $t => $ts) {
        if (time() - (int)$ts > 21600) {
            unset($_SESSION['migrate_tokens'][$t]);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        flash('error', 'CSRF 校验失败，请重试。');
        redirect('admin/index.php?page=migrate');
    }

    $action = (string)($_POST['action'] ?? '');

    if ($action === 'upload') {
        $source = (string)($_POST['source'] ?? 'auto');
        $rssUrl = trim((string)($_POST['rss_url'] ?? ''));
        $file = $_FILES['backup'] ?? null;
        $hasFile = is_array($file) && (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

        $error = '';
        if ($hasFile && (int)$file['error'] !== UPLOAD_ERR_OK) {
            $error = match ((int)$file['error']) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => '文件超过服务器上传限制（php.ini 的 upload_max_filesize / post_max_size）。',
                UPLOAD_ERR_PARTIAL => '文件只上传了一部分，请重试。',
                default => '文件上传失败，错误码：' . (int)$file['error'],
            };
        } elseif (!$hasFile && $rssUrl === '') {
            $error = '请选择备份文件，或填写 RSS 地址。';
        }

        if ($error !== '') {
            flash('error', $error);
            redirect('admin/index.php?page=migrate');
        }

        $res = Migrator::begin(
            $hasFile ? (string)$file['tmp_name'] : '',
            $hasFile ? (string)$file['name'] : '',
            $source,
            $rssUrl
        );
        if (!$res['ok']) {
            flash('error', $res['error'] ?? '解析失败。');
        } else {
            $preview = $res['preview'];
            $preview['token'] = $res['token'];
            $_SESSION['migrate_preview'] = $preview;
            $_SESSION['migrate_tokens'][$res['token']] = time();
            unset($_SESSION['migrate_result']);
            flash('success', '解析完成，请核对预览后开始导入。');
        }
        redirect('admin/index.php?page=migrate');
    }

    if ($action === 'import') {
        $token = (string)($_POST['token'] ?? '');
        $tokens = $_SESSION['migrate_tokens'] ?? [];
        if (!preg_match('/^[a-f0-9]{32}$/', $token) || !isset($tokens[$token])) {
            flash('error', '迁移会话已过期，请重新上传备份文件。');
            redirect('admin/index.php?page=migrate');
        }

        try {
            $result = Migrator::import($token, [
                'overwrite' => !empty($_POST['overwrite']),
                'comments'  => !empty($_POST['import_comments']),
                'images'    => !empty($_POST['import_images']),
            ], Auth::id());
        } catch (Throwable $e) {
            flash('error', '导入失败：' . $e->getMessage());
            redirect('admin/index.php?page=migrate');
        }

        $_SESSION['migrate_result'] = $result;
        unset($_SESSION['migrate_preview'], $_SESSION['migrate_tokens'][$token]);
        flash('success', '迁移完成：新建 ' . $result['posts_created'] . ' 篇文章、' . $result['pages_created'] . ' 个页面。');
        redirect('admin/index.php?page=migrate');
    }

    if ($action === 'discard') {
        $token = (string)($_POST['token'] ?? '');
        $tokens = $_SESSION['migrate_tokens'] ?? [];
        if (preg_match('/^[a-f0-9]{32}$/', $token) && isset($tokens[$token])) {
            Migrator::discard($token);
            unset($_SESSION['migrate_tokens'][$token]);
        }
        unset($_SESSION['migrate_preview']);
        flash('success', '已取消本次迁移。');
        redirect('admin/index.php?page=migrate');
    }

    redirect('admin/index.php?page=migrate');
}

// 读取预览 / 结果
$preview = $_SESSION['migrate_preview'] ?? null;
$tokens = $_SESSION['migrate_tokens'] ?? [];
if (!is_array($preview) || empty($preview['token']) || !isset($tokens[$preview['token']])) {
    $preview = null;
    unset($_SESSION['migrate_preview']);
}
$result = $_SESSION['migrate_result'] ?? null;
unset($_SESSION['migrate_result']);

$formSource = is_array($preview) ? (string)($preview['source'] ?? 'auto') : 'auto';
$sourceNotes = [
    'auto'      => '不确定格式时选它，自动检测备份类型',
    'wordpress' => 'WordPress 后台「工具 → 导出」的 XML',
    'halo'      => 'Halo 导出的 JSON 或 Markdown 压缩包',
    'hexo'      => 'source/_posts 打包成 zip',
    'typecho'   => 'Typecho 后台备份的 XML 文件',
    'rss'       => '填写 RSS 地址，或上传 .xml / .rss',
];

$countLabels = [
    'posts'      => '文章',
    'pages'      => '页面',
    'categories' => '分类',
    'tags'       => '标签',
    'comments'   => '评论',
    'images'     => '图片',
];

ob_start();
?>
<style>
#migrate-page .migrate-sources { display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 10px; margin-bottom: 6px; }
#migrate-page .migrate-source { position: relative; display: block; padding: 12px 14px; border: 1px solid var(--cf-border); border-radius: 6px; background: var(--cf-surface); cursor: pointer; transition: border-color .15s, box-shadow .15s; }
#migrate-page .migrate-source input { position: absolute; opacity: 0; pointer-events: none; }
#migrate-page .migrate-source:hover { border-color: #b9b9b9; }
#migrate-page .migrate-source.active { border-color: var(--cf-primary); box-shadow: 0 0 0 1px var(--cf-primary) inset; }
#migrate-page .migrate-source-name { display: block; font-weight: 600; font-size: 14px; margin-bottom: 2px; }
#migrate-page .migrate-source-desc { display: block; font-size: 12px; color: var(--cf-text-muted); line-height: 1.5; }
#migrate-page .migrate-steps { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; margin: 4px 0 18px; }
#migrate-page .migrate-step { padding: 12px 14px; border: 1px dashed var(--cf-border); border-radius: 6px; }
#migrate-page .migrate-step b { display: block; font-size: 13px; margin-bottom: 2px; }
#migrate-page .migrate-step span { font-size: 12px; color: var(--cf-text-muted); }
#migrate-page .migrate-samples { margin: 10px 0 0 18px; color: var(--cf-text-muted); font-size: 13px; }
#migrate-page .migrate-samples li { margin-bottom: 2px; }
#migrate-page .migrate-file-name { font-size: 12px; color: var(--cf-text-muted); margin-top: 4px; word-break: break-all; }
#migrate-page .migrate-actions { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
#migrate-page .migrate-subcard { border: 1px solid var(--cf-border); border-radius: 6px; padding: 14px 16px; margin-bottom: 16px; background: var(--cf-bg); }
#migrate-page .migrate-subcard h3 { font-size: 14px; margin-bottom: 10px; }
#migrate-page .migrate-warn { padding: 10px 14px; border: 1px solid #f5d9a8; background: #fef7e7; color: #8a5b00; border-radius: 4px; font-size: 13px; margin-bottom: 12px; }
#migrate-page .migrate-warn ul { margin: 4px 0 0 18px; }
html.dark-mode #migrate-page .migrate-warn { background: #2d2616; border-color: #5c4a1e; color: #e8c477; }
</style>

<div id="migrate-page">
    <?php if (is_array($result)): ?>
        <div class="card">
            <div class="card-header"><span class="card-title">迁移结果</span></div>
            <div class="stat-grid" style="margin-bottom:0;">
                <div class="stat-card"><div class="stat-info"><div class="stat-value"><?php echo (int)$result['posts_created']; ?></div><div class="stat-label">新建文章</div></div></div>
                <div class="stat-card"><div class="stat-info"><div class="stat-value"><?php echo (int)$result['posts_updated']; ?></div><div class="stat-label">更新文章</div></div></div>
                <div class="stat-card"><div class="stat-info"><div class="stat-value"><?php echo (int)$result['posts_skipped']; ?></div><div class="stat-label">跳过文章</div></div></div>
                <div class="stat-card"><div class="stat-info"><div class="stat-value"><?php echo (int)$result['pages_created']; ?></div><div class="stat-label">新建页面</div></div></div>
                <div class="stat-card"><div class="stat-info"><div class="stat-value"><?php echo (int)$result['pages_updated']; ?></div><div class="stat-label">更新页面</div></div></div>
                <div class="stat-card"><div class="stat-info"><div class="stat-value"><?php echo (int)$result['comments_imported']; ?></div><div class="stat-label">导入评论</div></div></div>
                <div class="stat-card"><div class="stat-info"><div class="stat-value"><?php echo (int)$result['images_imported']; ?></div><div class="stat-label">导入图片</div></div></div>
                <div class="stat-card"><div class="stat-info"><div class="stat-value"><?php echo (int)$result['categories_created'] + (int)$result['tags_created']; ?></div><div class="stat-label">新分类 / 标签</div></div></div>
            </div>
            <?php if (!empty($result['warnings'])): ?>
                <div class="migrate-warn" style="margin-top:16px;">
                    <b>提示</b>
                    <ul>
                        <?php foreach (array_unique($result['warnings']) as $warning): ?>
                            <li><?php echo e($warning); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            <div class="migrate-actions" style="margin-top:16px;">
                <a href="<?php echo url('admin/index.php?page=posts'); ?>" class="btn btn-primary">查看文章</a>
                <a href="<?php echo url('admin/index.php?page=migrate'); ?>" class="btn btn-secondary">再迁移一个站点</a>
            </div>
        </div>
    <?php endif; ?>

    <?php if (is_array($preview)): ?>
        <?php $counts = $preview['counts'] ?? []; ?>
        <div class="card">
            <div class="card-header">
                <span class="card-title">预览：<?php echo e($preview['source_label'] ?? ''); ?></span>
                <span class="badge badge-blue"><?php echo e($preview['file_name'] ?? ''); ?></span>
            </div>
            <div class="stat-grid">
                <?php foreach ($countLabels as $key => $label): ?>
                    <div class="stat-card">
                        <div class="stat-info">
                            <div class="stat-value"><?php echo (int)($counts[$key] ?? 0); ?></div>
                            <div class="stat-label"><?php echo e($label); ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if (!empty($preview['samples'])): ?>
                <p style="margin-top:14px; font-size:13px; color:var(--cf-text-muted);">文章示例：</p>
                <ul class="migrate-samples">
                    <?php foreach ($preview['samples'] as $sample): ?>
                        <li><?php echo e($sample); ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <?php if (!empty($preview['warnings'])): ?>
                <div class="migrate-warn" style="margin-top:14px;">
                    <b>解析提示</b>
                    <ul>
                        <?php foreach ($preview['warnings'] as $warning): ?>
                            <li><?php echo e($warning); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="migrate-subcard" style="margin-top:16px;">
                <h3>导入选项</h3>
                <div class="checkbox-wrap">
                    <label class="checkbox"><input type="checkbox" name="overwrite" value="1" form="migrate-import-form"> 覆盖同名文章 / 页面（按 slug 匹配）</label>
                    <label class="checkbox"><input type="checkbox" name="import_comments" value="1" checked form="migrate-import-form"> 导入已审核评论</label>
                    <label class="checkbox"><input type="checkbox" name="import_images" value="1" checked form="migrate-import-form"> 导入压缩包内图片并替换正文链接</label>
                </div>
                <p class="hint" style="margin-top:8px;">默认跳过已存在的同名文章；分类和标签按 slug 自动合并，不会重复创建。</p>
            </div>

            <div class="migrate-actions">
                <form method="post" action="" id="migrate-import-form">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="import">
                    <input type="hidden" name="token" value="<?php echo e($preview['token']); ?>">
                    <button type="submit" class="btn btn-primary">开始导入</button>
                </form>
                <form method="post" action="">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="discard">
                    <input type="hidden" name="token" value="<?php echo e($preview['token']); ?>">
                    <button type="submit" class="btn btn-secondary" onclick="return wp_confirm('取消本次迁移？已上传的备份会被清理。')">取消</button>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!is_array($preview)): ?>
        <div class="card">
            <div class="card-header"><span class="card-title">从其他博客迁移</span></div>
            <p style="color:var(--cf-text-muted); font-size:13px; margin-bottom:16px;">
                上传原博客的备份包，系统会先解析并预览，再合并到当前站点。文章、页面、分类、标签会自动去重；
                图片与评论是否导入可在预览后选择。
            </p>
            <div class="migrate-steps">
                <div class="migrate-step"><b>1. 上传备份</b><span>选择来源并上传 zip / xml / json</span></div>
                <div class="migrate-step"><b>2. 核对预览</b><span>确认文章、分类、评论等数量</span></div>
                <div class="migrate-step"><b>3. 合并导入</b><span>写入当前站点，同名内容按选项处理</span></div>
            </div>

            <form method="post" action="" enctype="multipart/form-data" id="migrate-upload-form">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="upload">

                <div class="form-group">
                    <label>备份来源</label>
                    <div class="migrate-sources">
                        <?php foreach (Migrator::SOURCES as $key => $label): ?>
                            <label class="migrate-source <?php echo $formSource === $key ? 'active' : ''; ?>">
                                <input type="radio" name="source" value="<?php echo e($key); ?>" <?php echo $formSource === $key ? 'checked' : ''; ?>>
                                <span class="migrate-source-name"><?php echo e($label); ?></span>
                                <span class="migrate-source-desc"><?php echo e($sourceNotes[$key] ?? ''); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="form-group">
                    <label for="migrate-file">备份文件</label>
                    <input type="file" id="migrate-file" name="backup" accept=".zip,.xml,.json,.rss,.md,.txt">
                    <div class="migrate-file-name" id="migrate-file-name"></div>
                    <div class="hint">支持 .zip 压缩包（可包含图片）、WordPress WXR XML、Halo JSON、Hexo / Halo Markdown、Typecho XML、RSS / Atom。最大 <?php echo Migrator::maxUploadMb(); ?>MB。</div>
                </div>

                <div class="form-group">
                    <label for="migrate-rss-url">或填写 RSS 地址</label>
                    <input type="url" id="migrate-rss-url" name="rss_url" placeholder="https://旧站点.com/feed" autocomplete="off">
                    <div class="hint">适合只想搬运文章的场景：系统会直接抓取该 RSS / Atom 源，仅导入文章与分类标签，不含评论与图片。</div>
                </div>

                <button type="submit" class="btn btn-primary">上传并解析</button>
            </form>
        </div>

        <div class="card">
            <div class="card-header"><span class="card-title">各来源怎么导出</span></div>
            <div class="table-wrap">
                <table class="data-table">
                    <thead><tr><th style="width:130px;">来源</th><th>在原站点操作</th><th>上传什么</th></tr></thead>
                    <tbody>
                        <tr>
                            <td><b>WordPress</b></td>
                            <td>后台「工具 → 导出 → 所有内容」下载 XML</td>
                            <td><code>.xml</code>（含评论、分类、标签）</td>
                        </tr>
                        <tr>
                            <td><b>Halo</b></td>
                            <td>后台「迁移 / 备份」导出 JSON，或导出 Markdown</td>
                            <td><code>.zip</code> / <code>.json</code> / <code>.md</code></td>
                        </tr>
                        <tr>
                            <td><b>Hexo</b></td>
                            <td>把 <code>source/_posts</code>（可含 images）打包为 zip</td>
                            <td><code>.zip</code></td>
                        </tr>
                        <tr>
                            <td><b>Typecho</b></td>
                            <td>后台「备份」导出 XML</td>
                            <td><code>.xml</code></td>
                        </tr>
                        <tr>
                            <td><b>RSS</b></td>
                            <td>复制旧站点 RSS / Atom 地址，或另存 XML</td>
                            <td><code>.xml</code> 或 RSS 地址</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="hint" style="margin-top:12px;">Halo 的 <code>.db</code> 数据库文件、WordPress 的 SQL 备份无法直接读取，请先从原后台导出上面的格式。导入完成后建议在「备份」中为当前站点创建一次备份。</p>
        </div>
    <?php endif; ?>
</div>

<script>
(function () {
    var page = document.getElementById('migrate-page');
    if (!page) { return; }

    page.querySelectorAll('.migrate-source input[type="radio"]').forEach(function (input) {
        input.addEventListener('change', function () {
            page.querySelectorAll('.migrate-source').forEach(function (el) {
                el.classList.remove('active');
            });
            input.closest('.migrate-source').classList.add('active');
        });
    });

    var file = document.getElementById('migrate-file');
    var name = document.getElementById('migrate-file-name');
    if (file && name) {
        file.addEventListener('change', function () {
            name.textContent = file.files && file.files[0] ? '已选择：' + file.files[0].name : '';
        });
    }
})();
</script>
<?php
$content = ob_get_clean();
admin_render_content($content);
