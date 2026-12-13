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
        if (!isset(Migrator::SOURCES[$source])) {
            $source = 'auto';
        }
        $backUrl = 'admin/index.php?page=migrate' . ($source !== 'auto' ? '&source=' . rawurlencode($source) : '');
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
            redirect($backUrl);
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

$selectedSource = (string)($_GET['source'] ?? 'auto');
if (!isset(Migrator::SOURCES[$selectedSource])) {
    $selectedSource = 'auto';
}

$maxMb = Migrator::maxUploadMb();
$sourceMeta = [
    'auto' => [
        'title'  => '自动识别备份格式',
        'desc'   => '不确定原博客用的是什么程序时选这里。上传 zip、XML 或 JSON，系统会自动判断是 WordPress、Halo、Hexo、Typecho 还是 RSS。',
        'accept' => '.zip,.xml,.json,.rss,.md,.txt',
        'hint'   => '支持整站 zip、WXR XML、Halo JSON、Markdown 目录包和 RSS XML，最大 ' . $maxMb . 'MB。',
        'steps'  => [
            ['准备备份', '从原博客导出 XML / JSON / Markdown，或直接打包整站文件'],
            ['上传解析', '系统自动识别格式，并统计文章、分类、评论与图片数量'],
            ['预览导入', '核对预览后选择是否覆盖同名、是否导入评论和图片'],
        ],
    ],
    'wordpress' => [
        'title'  => '从 WordPress 迁移',
        'desc'   => '读取 WordPress 导出的 WXR XML，导入文章、页面、分类、标签与已审核评论。',
        'accept' => '.xml,.zip',
        'hint'   => '上传导出的 .xml；如需迁移图片，把 XML 与 wp-content/uploads 目录一起打成 zip。最大 ' . $maxMb . 'MB。',
        'steps'  => [
            ['导出内容', '原站后台进入「工具 → 导出」，选择「所有内容」并下载 XML'],
            ['可选：带上图片', '把 XML 与 wp-content/uploads 放在同一文件夹后压缩为 zip'],
            ['上传导入', '上传后核对文章、页面与评论数量，再确认导入'],
        ],
    ],
    'halo' => [
        'title'  => '从 Halo 迁移',
        'desc'   => '支持 Halo 导出的 JSON 备份，或包含 Markdown 文章的压缩包。Halo 的 .db 数据库备份无法直接读取。',
        'accept' => '.zip,.json,.md',
        'hint'   => '上传 Halo 导出的 .json 或 Markdown 压缩包；如果只有 .db，请先在 Halo 后台导出 Markdown 或 JSON。',
        'steps'  => [
            ['导出数据', 'Halo 后台进入「迁移 / 备份」，导出 JSON 或 Markdown'],
            ['打包上传', '可直接上传 JSON，或把 Markdown 文章目录压缩为 zip'],
            ['上传导入', '确认文章、分类与标签数量后导入'],
        ],
    ],
    'hexo' => [
        'title'  => '从 Hexo 迁移',
        'desc'   => '读取 Hexo 的 Markdown 文章（source/_posts），解析 front matter 中的标题、日期、分类、标签与封面。',
        'accept' => '.zip,.md',
        'hint'   => '把 source/_posts 目录（可连同 source/images）打包成 zip 上传。',
        'steps'  => [
            ['整理目录', '找到 Hexo 站点的 source/_posts，可一并带上 source/images'],
            ['压缩打包', '把上述目录压缩成 zip（保留目录结构）'],
            ['上传导入', '预览确认文章与分类标签后导入'],
        ],
    ],
    'typecho' => [
        'title'  => '从 Typecho 迁移',
        'desc'   => '读取 Typecho 后台备份的 XML，导入文章、分类与标签。',
        'accept' => '.xml,.zip',
        'hint'   => '上传 Typecho 后台「备份」导出的 XML 文件。',
        'steps'  => [
            ['导出备份', 'Typecho 后台进入「备份」，下载 XML 备份文件'],
            ['上传解析', '上传 XML，系统会解析文章、分类与标签'],
            ['预览导入', '核对预览后确认导入'],
        ],
    ],
    'rss' => [
        'title'  => '通过 RSS / Atom 迁移',
        'desc'   => '直接填写旧站 RSS 地址，或上传 RSS XML。适合只搬运文章与分类标签，不含评论与图片。',
        'accept' => '.xml,.rss',
        'hint'   => '填写 RSS 地址即可在线抓取；也可以上传导出的 .xml / .rss 文件。',
        'steps'  => [
            ['找到 RSS', '在旧站页脚或浏览器地址栏找到 /feed、/rss 等地址'],
            ['填写或上传', '粘贴地址后点击上传并解析，或上传 RSS XML 文件'],
            ['预览导入', '确认文章列表后导入，正文中的外链图片会保留'],
        ],
    ],
];
$sourceInfo = $sourceMeta[$selectedSource];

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
#migrate-page .migrate-source-title { font-size: 17px; margin: 0 0 4px; }
#migrate-page .migrate-source-desc { font-size: 13px; color: var(--cf-text-muted); line-height: 1.7; margin-bottom: 18px; max-width: 820px; }
#migrate-page .migrate-steps { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; margin: 0; }
#migrate-page .migrate-notes { margin: 0 0 0 18px; color: var(--cf-text-muted); font-size: 13px; line-height: 1.8; }
#migrate-page .migrate-notes li { margin-bottom: 4px; }
#migrate-page .migrate-notes b { color: var(--cf-text); }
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
            <div class="theme-tabs">
                <?php foreach (Migrator::SOURCES as $key => $label): ?>
                    <a href="<?php echo url('admin/index.php?page=migrate&source=' . $key); ?>" class="theme-tab <?php echo $selectedSource === $key ? 'active' : ''; ?>"><?php echo e($label); ?></a>
                <?php endforeach; ?>
            </div>

            <h2 class="migrate-source-title"><?php echo e($sourceInfo['title']); ?></h2>
            <p class="migrate-source-desc"><?php echo e($sourceInfo['desc']); ?></p>

            <form method="post" action="" enctype="multipart/form-data" id="migrate-upload-form">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="upload">
                <input type="hidden" name="source" value="<?php echo e($selectedSource); ?>">

                <?php if ($selectedSource === 'rss'): ?>
                    <div class="form-group">
                        <label for="migrate-rss-url">RSS / Atom 地址</label>
                        <input type="url" id="migrate-rss-url" name="rss_url" placeholder="https://旧站点.com/feed" autocomplete="off">
                        <div class="hint">填写地址后无需再上传文件，系统会实时抓取该源；仅导入文章与分类标签。</div>
                    </div>
                <?php endif; ?>

                <div class="form-group">
                    <label for="migrate-file"><?php echo $selectedSource === 'rss' ? '或上传 RSS 文件' : '备份文件'; ?></label>
                    <input type="file" id="migrate-file" name="backup" accept="<?php echo e($sourceInfo['accept']); ?>">
                    <div class="migrate-file-name" id="migrate-file-name"></div>
                    <div class="hint"><?php echo e($sourceInfo['hint']); ?></div>
                </div>

                <button type="submit" class="btn btn-primary">上传并解析</button>
                <?php if ($selectedSource !== 'rss'): ?>
                    <p class="hint" style="margin-top:10px;">没有备份文件？切换到「RSS / Atom」，可以直接填写旧站 RSS 地址迁移文章。</p>
                <?php endif; ?>
            </form>

            <div class="migrate-subcard" style="margin-top:20px; margin-bottom:0;">
                <h3>导出步骤</h3>
                <div class="migrate-steps">
                    <?php foreach ($sourceInfo['steps'] as $index => $step): ?>
                        <div class="migrate-step">
                            <b><?php echo $index + 1; ?>. <?php echo e($step[0]); ?></b>
                            <span><?php echo e($step[1]); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><span class="card-title">迁移说明</span></div>
            <ul class="migrate-notes">
                <li><b>合并规则：</b>分类与标签按 slug 合并；文章与页面按 slug 去重，默认跳过同名，可在预览时勾选覆盖。</li>
                <li><b>评论：</b>仅导入已审核评论，按作者、时间和内容去重。</li>
                <li><b>图片：</b>只迁移压缩包内的本地图片，复制到 uploads/import 后替换正文链接；外链图片保持原样。</li>
                <li><b>不会导入：</b>Halo 的 .db、WordPress 的 SQL 备份、用户账号与站点设置。</li>
                <li><b>建议：</b>导入前先在「备份」中为当前站点创建一次备份，确认内容无误后再继续整理。</li>
            </ul>
        </div>
    <?php endif; ?>
</div>

<script>
(function () {
    var page = document.getElementById('migrate-page');
    if (!page) { return; }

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
