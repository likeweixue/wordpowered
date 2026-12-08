<?php
/**
 * 页面编辑 / 新建
 */

declare(strict_types=1);

use App\Models\Page;
use App\Core\Auth;
use App\Core\Csrf;

$pageTitle = '编辑页面';

$id = (int)($_GET['id'] ?? 0);
$page = $id > 0 ? Page::find($id) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        flash('error', 'CSRF 校验失败。');
    } else {
        $title = trim($_POST['title'] ?? '');
        $slug = trim($_POST['slug'] ?? '') ?: preg_replace('/[^a-zA-Z0-9\x{4e00}-\x{9fa5}-]+/u', '-', $title);
        $slug = trim($slug, '-') ?: 'page-' . time();
        $content = $_POST['content'] ?? '';
        $status = $_POST['status'] ?? 'published';

        $data = ['title' => $title, 'slug' => $slug, 'content' => $content, 'status' => $status];
        if ($page) {
            Page::update($page['id'], $data);
            flash('success', '页面已更新。');
            redirect('admin/index.php?page=page_edit&id=' . $page['id']);
        } else {
            $data['author_id'] = Auth::id();
            $newId = Page::create($data);
            flash('success', '页面已创建。');
            redirect('admin/index.php?page=page_edit&id=' . $newId);
        }
    }
    redirect('admin/index.php?page=pages');
}

ob_start();
?>
<div class="post-editor-layout">
    <form method="post" action="" id="post-form">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="id" value="<?php echo $id; ?>">
        <input type="hidden" name="content" id="post-content">
        <input type="hidden" name="slug" id="post-slug" value="<?php echo e($page['slug'] ?? ''); ?>">
        <input type="hidden" name="status" id="post-status" value="<?php echo e($page['status'] ?? 'published'); ?>">

        <div class="editor-body-wrap">
            <div class="toolbar">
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
                <button type="button" onclick="wp_exec('insertUnorderedList')" title="无序列表" aria-label="无序列表">
                    <svg viewBox="0 0 24 24" width="17" height="17" aria-hidden="true"><path fill="currentColor" d="M3 4.5a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3zm0 5.5a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3zm0 5.5a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3zM9 5h12v2H9V5zm0 6h12v2H9v-2zm0 6h12v2H9v-2z"/></svg>
                </button>
                <button type="button" onclick="wp_exec('insertOrderedList')" title="有序列表" aria-label="有序列表">
                    <svg viewBox="0 0 24 24" width="17" height="17" aria-hidden="true"><path fill="currentColor" d="M9 5h12v2H9V5zm0 6h12v2H9v-2zm0 6h12v2H9v-2z"/><text x="1" y="7.5" fill="currentColor" font-size="7" font-family="Arial,sans-serif" font-weight="700">1</text><text x="1" y="13.5" fill="currentColor" font-size="7" font-family="Arial,sans-serif" font-weight="700">2</text><text x="1" y="19.5" fill="currentColor" font-size="7" font-family="Arial,sans-serif" font-weight="700">3</text></svg>
                </button>
                <button type="button" onclick="wp_exec('insertHorizontalRule')" title="分隔线">—</button>
                <button type="button" onclick="wp_exec('removeFormat')" title="清除格式" aria-label="清除格式">
                    <svg viewBox="0 0 24 24" width="17" height="17" aria-hidden="true"><path fill="currentColor" d="M9 3h6l1 2h4v2H4V5h4l1-2zm-3 6h12l-1 12H7L6 9zm4 2v8h1.5v-8H10zm3 0v8h1.5v-8H13z"/></svg>
                </button>
                <button type="button" onclick="wp_open_code_panel()" title="代码块" aria-label="代码块"><?php echo wp_icon_svg('code', 17); ?></button>
                <button type="button" onclick="wp_insert_collapse()" title="折叠" aria-label="折叠"><?php echo wp_icon_svg('chevrons-down', 17); ?></button>
                <button type="button" onclick="wp_exec('formatBlock','<blockquote>')" title="引用" aria-label="引用"><?php echo wp_icon_svg('quote', 17); ?></button>
                <button type="button" class="heading-toggle" onclick="wp_toggle_heading_panel()" title="标题" aria-label="标题"><?php echo wp_icon_svg('heading', 17); ?></button>
                <button type="button" class="heading-toggle" onclick="wp_toggle_text_spacing_panel('line-height')" title="行高" aria-label="行高"><?php echo wp_icon_svg('line-height', 17); ?></button>
                <button type="button" class="heading-toggle" onclick="wp_toggle_text_spacing_panel('letter-spacing')" title="字间距" aria-label="字间距"><?php echo wp_icon_svg('arrows-horizontal', 17); ?></button>
                <button type="button" onclick="wp_open_link_panel()" title="链接" aria-label="链接"><?php echo wp_icon_svg('link', 17); ?></button>
                <button type="button" onclick="wp_open_image_panel()" title="图片" aria-label="图片"><?php echo wp_icon_svg('photo', 17); ?></button>

                <span class="toolbar-spacer"></span>

                <button type="button" class="preview-toggle" id="preview-toggle" onclick="wp_toggle_preview()" title="实时预览">
                    <svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M12 4C6 4 1.5 8 1.5 12S6 20 12 20s10.5-4 10.5-8S18 4 12 4zm0 13a5 5 0 1 1 0-10 5 5 0 0 1 0 10zm0-8a3 3 0 1 0 0 6 3 3 0 0 0 0-6z"/></svg>
                </button>
                <button type="button" class="editor-tab active" data-mode="rich" onclick="wp_switch_editor('rich')">富文本</button>
                <button type="button" class="editor-tab" data-mode="markdown" onclick="wp_switch_editor('markdown')">Markdown</button>
                <button type="button" class="editor-tab" data-mode="bbcode" onclick="wp_switch_editor('bbcode')">BBCode</button>
                <button type="button" class="editor-tab" data-mode="yitext" onclick="wp_switch_editor('yitext')">易文本</button>
            </div>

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

            <div class="editor-title-wrap">
                <input type="text" name="title" id="post-title-input" class="editor-title-input"
                       value="<?php echo e($page['title'] ?? ''); ?>"
                       placeholder="输入页面标题..." required autofocus>
            </div>

            <div class="editor-pane active" data-mode="rich">
                <div id="rich-editor" class="rich-editor" contenteditable="true" data-placeholder="开始写作..."><?php echo $page['content'] ?? ''; ?></div>
            </div>

            <div class="editor-pane" data-mode="source">
                <div class="source-split" id="source-split">
                    <textarea id="source-editor" class="source-editor" placeholder="开始写作..."><?php echo e($page['content'] ?? ''); ?></textarea>
                    <div class="source-preview" id="source-preview"></div>
                </div>
            </div>
        </div>
    </form>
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
<?php
$content = ob_get_clean();

$topbarAction = '<a href="' . url('admin/index.php?page=pages') . '" class="btn btn-sm btn-secondary">返回</a>'
    . '<button type="button" class="btn btn-sm btn-primary" onclick="wp_sync_content(); document.getElementById(\'post-form\').submit();">保存</button>';

admin_render_content($content);
