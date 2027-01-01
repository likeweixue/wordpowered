<?php
/**
 * 编辑器弹窗：链接地址 / 链接模块 / 代码块
 * 供商品编辑页、评价编辑等复用
 */
?>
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
