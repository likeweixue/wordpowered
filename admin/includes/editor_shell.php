<?php
/**
 * 商品详情编辑器外壳（与文章编辑器一致）
 *
 * 依赖变量：
 *   $esContent  正文原文
 *   $esMode     rich / markdown / bbcode / yitext
 *
 * 说明：复用文章编辑器的元素 id（rich-editor / source-editor / source-preview /
 * heading-panel / color-panel 等），因此同一页面只允许出现一次。
 */
$esMode = $esMode ?? 'rich';
$esIsRich = $esMode === 'rich';
if (!function_exists('wp_icon_svg')) {
    require_once __DIR__ . '/icons.php';
}
?>
<div class="editor-body-wrap wp-product-editor-wrap">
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
        <button type="button" onclick="wp_pd_image()" title="图片" aria-label="图片"><?php echo wp_icon_svg('photo', 17); ?></button>

        <span class="toolbar-spacer"></span>

        <button type="button" class="preview-toggle" id="preview-toggle" onclick="wp_toggle_preview()" title="实时预览" aria-label="实时预览"><?php echo wp_icon_svg('eye', 17); ?></button>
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

    <!-- 表情面板 -->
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

    <!-- 富文本模式 -->
    <div class="editor-pane <?php echo $esIsRich ? 'active' : ''; ?>" data-mode="rich">
        <div id="rich-editor" class="rich-editor" contenteditable="true" data-placeholder="开始写作..."><?php echo $esContent; ?></div>
    </div>

    <!-- 源码模式（markdown / bbcode / yitext 共用） -->
    <div class="editor-pane <?php echo $esIsRich ? '' : 'active'; ?>" data-mode="source">
        <div class="source-split" id="source-split">
            <textarea id="source-editor" class="source-editor" placeholder="开始写作..."><?php echo e($esContent); ?></textarea>
            <div class="source-preview" id="source-preview"></div>
        </div>
    </div>
</div>
