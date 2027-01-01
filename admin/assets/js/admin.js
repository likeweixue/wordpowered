/**
 * Wordpowered 后台脚本
 */

// 富文本编辑器工具栏
var wp_editor_range = null;

function wp_remember_editor_selection() {
    var rich = document.getElementById('rich-editor');
    var sel = window.getSelection();
    if (!rich || !sel || sel.rangeCount === 0) return;
    var range = sel.getRangeAt(0);
    if (rich.contains(range.commonAncestorContainer)) {
        wp_editor_range = range.cloneRange();
    }
}

function wp_restore_editor_selection() {
    var rich = document.getElementById('rich-editor');
    if (!rich) return null;
    rich.focus({ preventScroll: true });
    var sel = window.getSelection();
    var range = wp_editor_range;
    if (!range || !rich.contains(range.commonAncestorContainer)) {
        range = document.createRange();
        range.selectNodeContents(rich);
        range.collapse(false);
    }
    sel.removeAllRanges();
    sel.addRange(range);
    return range;
}

function wp_exec(cmd, value) {
    if (wp_current_mode === 'rich') wp_restore_editor_selection();
    document.execCommand(cmd, false, value || null);
    wp_remember_editor_selection();
}

// ===== 富文本左边缘：点击选中整行（类似 Word 的行选择）=====
var wp_gutter_block = null;
var WP_GUTTER_WIDTH = 20;

function wp_editor_block_at(rich, x, y) {
    var range = null;
    if (document.caretRangeFromPoint) {
        range = document.caretRangeFromPoint(x, y);
    } else if (document.caretPositionFromPoint) {
        var pos = document.caretPositionFromPoint(x, y);
        if (pos) {
            range = document.createRange();
            range.setStart(pos.offsetNode, pos.offset);
            range.collapse(true);
        }
    }
    if (!range) { return null; }
    var node = range.startContainer;
    if (node.nodeType === 3) { node = node.parentNode; }
    while (node && node !== rich) {
        if (node.nodeType === 1 && /^(P|H1|H2|H3|H4|H5|H6|LI|BLOCKQUOTE|PRE|DIV|FIGURE|TABLE|UL|OL)$/.test(node.tagName)) {
            return node;
        }
        node = node.parentNode;
    }
    return null;
}

function wp_editor_in_gutter(rich, e) {
    var rect = rich.getBoundingClientRect();
    return e.clientX >= rect.left && e.clientX - rect.left <= WP_GUTTER_WIDTH &&
        e.clientY >= rect.top && e.clientY <= rect.bottom;
}

function wp_editor_gutter_block(rich, e) {
    return wp_editor_block_at(rich, rich.getBoundingClientRect().left + WP_GUTTER_WIDTH + 8, e.clientY);
}

document.addEventListener('mousemove', function (e) {
    var rich = document.getElementById('rich-editor');
    if (!rich || typeof wp_current_mode === 'undefined' || wp_current_mode !== 'rich') { return; }
    var inGutter = wp_editor_in_gutter(rich, e);
    var block = inGutter ? wp_editor_gutter_block(rich, e) : null;
    rich.classList.toggle('wp-gutter-cursor', inGutter);
    if (block === wp_gutter_block) {
        return;
    }
    if (wp_gutter_block) { wp_gutter_block.classList.remove('wp-line-hover'); }
    wp_gutter_block = block;
    if (block) { block.classList.add('wp-line-hover'); }
});

document.addEventListener('mousedown', function (e) {
    var rich = document.getElementById('rich-editor');
    if (!rich || typeof wp_current_mode === 'undefined' || wp_current_mode !== 'rich') { return; }
    if (!wp_editor_in_gutter(rich, e)) { return; }
    var block = wp_editor_gutter_block(rich, e);
    if (!block) { return; }
    e.preventDefault();
    rich.focus({ preventScroll: true });
    var range = document.createRange();
    range.selectNodeContents(block);
    var sel = window.getSelection();
    sel.removeAllRanges();
    sel.addRange(range);
    wp_remember_editor_selection();
});

// 个人中心标签页切换（个人信息 / 通知设置 / 登录设备 / 通知）
function wp_switch_profile_tab(tabEl) {
    var tabs = document.querySelectorAll('.profile-tabs .theme-tab');
    tabs.forEach(function (t) { t.classList.toggle('active', t === tabEl); });
    var panels = document.querySelectorAll('.profile-panel');
    var target = tabEl.getAttribute('data-panel');
    panels.forEach(function (p) {
        p.style.display = (p.id === target) ? '' : 'none';
    });
    try { sessionStorage.setItem('wp_profile_tab', target); } catch (e) { /* 忽略 */ }
    wp_store_sync_topbar(target);
}

// 商店视图：按面板切换顶栏「新建地址 / 新建工单」按钮
function wp_store_sync_topbar(panel) {
    var addressBtn = document.getElementById('store-new-address-btn');
    var ticketBtn = document.getElementById('store-new-ticket-btn');
    if (addressBtn) { addressBtn.style.display = (panel === 'panel-addresses') ? '' : 'none'; }
    if (ticketBtn) { ticketBtn.style.display = (panel === 'panel-aftersales') ? '' : 'none'; }
}

// 虚拟货币充值：按支付方式显示对应收款码
function wp_wallet_pick_method(method) {
    var items = document.querySelectorAll('.wallet-qr-item');
    items.forEach(function (item) {
        item.style.display = (item.getAttribute('data-method') === method) ? '' : 'none';
    });
}

// 虚拟货币：按设置频率决定是否需要先展示协议面板
function wp_wallet_today() {
    var d = new Date();
    return d.getFullYear() + '-' + (d.getMonth() + 1) + '-' + d.getDate();
}

function wp_wallet_agreement_needed(modal) {
    var freq = modal.getAttribute('data-freq') || 'always';
    if (freq === 'never') { return false; }
    if (freq === 'always') { return true; }
    var key = 'wp_wallet_agreement_' + (modal.getAttribute('data-version') || '');
    try {
        if (freq === 'once') { return !localStorage.getItem(key); }
        if (freq === 'daily') { return localStorage.getItem(key) !== wp_wallet_today(); }
        if (freq === 'session') { return sessionStorage.getItem(key) !== '1'; }
    } catch (e) { return true; }
    return true;
}

// 虚拟货币：面板显隐（充值 / 退款都用铺满屏幕的浮层面板）
function wp_wallet_overlay_open_count() {
    var count = 0;
    document.querySelectorAll('.wp-agreement-overlay').forEach(function (el) {
        if (window.getComputedStyle(el).display !== 'none') { count++; }
    });
    return count;
}

function wp_wallet_sync_body_lock() {
    if (wp_wallet_overlay_open_count() > 0) {
        document.body.classList.add('wp-agreement-open');
    } else {
        document.body.classList.remove('wp-agreement-open');
    }
}

function wp_wallet_open_panel(id) {
    var box = document.getElementById(id);
    if (!box) { return; }
    box.style.display = 'flex';
    document.body.classList.add('wp-agreement-open');
    if (id === 'wallet-recharge-box') { wp_wallet_focus_recharge(); }
}

function wp_wallet_close_panel(id) {
    var box = document.getElementById(id);
    if (box) { box.style.display = 'none'; }
    wp_wallet_sync_body_lock();
}

// 点击浮层背景（非面板内容）关闭
function wp_wallet_overlay_click(e, id) {
    if (e.target === e.currentTarget) { wp_wallet_close_panel(id); }
}

function wp_wallet_start_recharge() {
    var modal = document.getElementById('wallet-agreement-modal');
    if (modal && wp_wallet_agreement_needed(modal)) {
        window._wp_wallet_pending_panel = 'wallet-recharge-box';
        modal.style.display = 'flex';
        document.body.classList.add('wp-agreement-open');
        return;
    }
    wp_wallet_open_panel('wallet-recharge-box');
}

function wp_wallet_focus_recharge() {
    var box = document.getElementById('wallet-recharge-box');
    if (!box) { return; }
    var input = box.querySelector('input[name="amount"]');
    if (input) { setTimeout(function () { input.focus(); }, 120); }
}

function wp_wallet_agreement_close() {
    var modal = document.getElementById('wallet-agreement-modal');
    if (modal) { modal.style.display = 'none'; }
    window._wp_wallet_pending_panel = null;
    wp_wallet_sync_body_lock();
}

function wp_wallet_agreement_accept() {
    var modal = document.getElementById('wallet-agreement-modal');
    if (modal) {
        var freq = modal.getAttribute('data-freq') || 'always';
        var key = 'wp_wallet_agreement_' + (modal.getAttribute('data-version') || '');
        try {
            if (freq === 'once') { localStorage.setItem(key, '1'); }
            else if (freq === 'daily') { localStorage.setItem(key, wp_wallet_today()); }
            else if (freq === 'session') { sessionStorage.setItem(key, '1'); }
        } catch (e) { /* 忽略 */ }
    }
    var panel = window._wp_wallet_pending_panel || 'wallet-recharge-box';
    wp_wallet_agreement_close();
    var pending = window._wp_wallet_pending_form;
    window._wp_wallet_pending_form = null;
    if (pending) {
        pending.submit();
        return;
    }
    wp_wallet_open_panel(panel);
}

// 提交充值前：未确认协议时先弹出协议面板
function wp_wallet_recharge_submit(form) {
    var modal = document.getElementById('wallet-agreement-modal');
    if (modal && wp_wallet_agreement_needed(modal)) {
        window._wp_wallet_pending_form = form;
        window._wp_wallet_pending_panel = 'wallet-recharge-box';
        modal.style.display = 'flex';
        document.body.classList.add('wp-agreement-open');
        return false;
    }
    return true;
}

document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') { return; }
    var agreement = document.getElementById('wallet-agreement-modal');
    if (agreement && agreement.style.display === 'flex') { wp_wallet_agreement_close(); return; }
    var panels = document.querySelectorAll('.wp-agreement-overlay');
    for (var i = panels.length - 1; i >= 0; i--) {
        var el = panels[i];
        if (el.id && el.id !== 'wallet-agreement-modal' && window.getComputedStyle(el).display !== 'none') {
            wp_wallet_close_panel(el.id);
            return;
        }
    }
});

// 虚拟货币退款：实时估算手续费
function wp_wallet_refund_calc() {
    var input = document.getElementById('wallet-refund-amount');
    var box = document.getElementById('wallet-refund-fee');
    if (!input || !box) { return; }
    var amount = parseFloat(input.value || '0');
    if (isNaN(amount) || amount < 0) { amount = 0; }
    var enabled = box.getAttribute('data-fee-enabled') === '1';
    var rate = parseFloat(box.getAttribute('data-fee-rate') || '0');
    if (isNaN(rate)) { rate = 0; }
    var fee = enabled ? Math.round(amount * rate) / 100 : 0;
    if (fee > amount) { fee = amount; }
    box.textContent = '手续费 ¥' + fee.toFixed(2) + '，实退 ¥' + (amount - fee).toFixed(2);
}

function wp_wallet_refund_submit() {
    var form = document.getElementById('wallet-refund-form');
    var input = document.getElementById('wallet-refund-amount');
    if (!form || !input) { return true; }
    var amount = parseFloat(input.value || '0');
    var max = parseFloat(input.getAttribute('max') || '0');
    if (isNaN(amount) || amount <= 0) {
        wp_alert('请填写正确的退款金额。');
        return false;
    }
    if (max > 0 && amount > max) {
        wp_alert('退款金额不能超过可退余额 ¥' + max.toFixed(2) + '。');
        return false;
    }
    wp_confirm_dialog('确认申请退款 ¥' + amount.toFixed(2) + '？提交后需等待站长审核。', function () {
        form.submit();
    });
    return false;
}

// 后台搜索：放大镜展开 / 收起
function wp_toggle_search(btn) {
    var form = btn.closest('.wp-search');
    if (!form) { return; }
    var input = form.querySelector('.wp-search-input');
    if (form.classList.toggle('open') && input) {
        input.focus();
    }
}

// 移动端左侧菜单抽屉：顶栏三条杠开关，遮罩 / Esc 收起
function wp_mobile_nav_toggle() {
    document.body.classList.toggle('mobile-nav-open');
}

function wp_mobile_nav_close() {
    document.body.classList.remove('mobile-nav-open');
}

document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { wp_mobile_nav_close(); }
});
window.addEventListener('resize', function () {
    if (window.matchMedia('(min-width: 768px)').matches) { wp_mobile_nav_close(); }
});

// 移动端管理中心：顶栏「更多」面板（固定定位，避开顶栏横向滚动造成的裁剪）
function wp_toggle_topbar_more(e) {
    if (e) { e.stopPropagation(); }
    var wrap = document.querySelector('.topbar-more');
    if (!wrap) return;
    var panel = wrap.querySelector('.topbar-more-panel');
    var toggle = wrap.querySelector('.topbar-more-toggle');
    if (!panel || !toggle) return;
    var open = wrap.classList.toggle('open');
    if (!open) {
        panel.style.left = '';
        panel.style.top = '';
        panel.style.width = '';
        return;
    }
    var rect = toggle.getBoundingClientRect();
    var width = Math.min(200, window.innerWidth - 24);
    var left = Math.min(Math.max(12, rect.right - width), window.innerWidth - width - 12);
    panel.style.width = width + 'px';
    panel.style.left = left + 'px';
    panel.style.top = (rect.bottom + 8) + 'px';
}

document.addEventListener('click', function (e) {
    var wrap = document.querySelector('.topbar-more');
    if (!wrap || !wrap.classList.contains('open')) return;
    if (e.target.closest('.topbar-more-toggle')) return;
    wrap.classList.remove('open');
});

// 通用面板显隐（写说说、创建备份等）
function wp_toggle_panel(id) {
    var el = document.getElementById(id);
    if (!el) { return; }
    var hidden = el.style.display === 'none';
    el.style.display = hidden ? '' : 'none';
    if (id === 'say-compose') {
        document.body.classList.toggle('say-composing', hidden);
    }
    if (hidden) {
        var focusable = el.querySelector('textarea, input[type="text"]');
        if (focusable) { focusable.focus(); }
    }
}

// 移动端说说：首次点击纸飞机打开写作面板，写作中再次点击直接发布
function wp_mobile_say_action(btn) {
    var compose = document.getElementById('say-compose');
    if (!compose) return;
    if (compose.style.display === 'none') {
        wp_toggle_panel('say-compose');
        if (btn) {
            btn.title = '发布说说';
            btn.setAttribute('aria-label', '发布说说');
        }
        return;
    }
    var form = compose.querySelector('form');
    if (form && form.reportValidity()) {
        form.submit();
    }
}

// 弹窗显隐
function wp_close_modal(id) {
    var el = document.getElementById(id);
    if (el) { el.style.display = 'none'; }
}

// 概述：信息表格 与 许可证 切换
function wp_toggle_license() {
    var table = document.getElementById('overview-table');
    var panel = document.getElementById('license-panel');
    var btn = document.getElementById('license-toggle-btn');
    if (!table || !panel) { return; }
    var showingLicense = panel.style.display !== 'none';
    panel.style.display = showingLicense ? 'none' : '';
    table.style.display = showingLicense ? '' : 'none';
    if (btn) { btn.textContent = showingLicense ? '许可证' : '返回'; }
}

function wp_esc_html(str) {
    return String(str === null || str === undefined ? '' : str).replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
}

// ===== 颜色字段：三点菜单 → 最近颜色 / 色系色板 / 完整调色盘 =====
var WP_COLOR_FAMILIES = [
    { key: 'red', label: '红色系', colors: ['#fff1f1', '#ffd9d9', '#ffb8b8', '#fb8f8f', '#ef6464', '#d94141', '#bb2f2f', '#972424', '#741b1b', '#521313', '#3a0e0e', '#240808'] },
    { key: 'orange', label: '橙色系', colors: ['#fff5eb', '#ffe4c7', '#ffcf9b', '#ffb46a', '#f79340', '#e57a28', '#c9621c', '#a54d15', '#7f3a10', '#5c2a0c', '#3d1c08', '#241004'] },
    { key: 'yellow', label: '黄色系', colors: ['#fffbe6', '#fff3b8', '#ffe97f', '#ffdc4a', '#f5c518', '#dfa90b', '#bd8c08', '#987006', '#735405', '#523b03', '#372702', '#201601'] },
    { key: 'green', label: '绿色系', colors: ['#eefaf4', '#d1f1e1', '#a2e2c2', '#70cfa0', '#42b983', '#2d9668', '#21724f', '#185038', '#123324', '#0d261b', '#091a13', '#050f0a'] },
    { key: 'cyan', label: '青色系', colors: ['#e9fbfa', '#c6f3f1', '#93e8e4', '#5cd8d3', '#2cbdb8', '#1f9d99', '#177b78', '#125c5a', '#0d413f', '#092b2a', '#061c1b', '#030f0f'] },
    { key: 'blue', label: '蓝色系', colors: ['#edf5fd', '#cee3f8', '#9ec9f0', '#67a9e6', '#3488db', '#296db5', '#20548f', '#193d6b', '#142b4a', '#0f2038', '#0a1626', '#060e18'] },
    { key: 'purple', label: '紫色系', colors: ['#f5f0fc', '#e2d5f5', '#c8b0ea', '#aa80df', '#8b55d1', '#7040ad', '#542d88', '#3b2062', '#281743', '#1d1031', '#130a21', '#090512'] },
    { key: 'gray', label: '中性色', colors: ['#ffffff', '#f4f5f6', '#e5e7eb', '#d1d5db', '#b0b4ba', '#858a93', '#5d626b', '#3d414a', '#24272e', '#111318', '#000000', '#00000000'] }
];
var WP_COLOR_RECENT_KEY = 'wp_recent_colors';
var wp_color_popover = null;
var wp_color_active_field = null;
var wp_color_active_trigger = null;
var wp_color_hsva = { h: 0, s: 0, v: 0, a: 1 };
var wp_color_family = 'gray';

function wp_parse_hex_color(value) {
    var raw = String(value || '').trim();
    if (raw === '') {
        return { valid: true, empty: true, rgb: '#000000', alpha: 0, normalized: '' };
    }
    if (/^transparent$/i.test(raw)) {
        return { valid: true, empty: false, rgb: '#000000', alpha: 0, normalized: '#00000000' };
    }
    var match = raw.match(/^#?([0-9a-fA-F]{3}|[0-9a-fA-F]{4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/);
    if (!match) { return { valid: false }; }
    var hex = match[1].toLowerCase();
    if (hex.length === 3 || hex.length === 4) {
        hex = hex.split('').map(function (c) { return c + c; }).join('');
    }
    var alphaByte = hex.length === 8 ? parseInt(hex.slice(6, 8), 16) : 255;
    return {
        valid: true,
        empty: false,
        rgb: '#' + hex.slice(0, 6),
        alpha: Math.round(alphaByte * 100 / 255),
        normalized: '#' + hex
    };
}

function wp_format_hex_color(rgb, alpha) {
    var color = String(rgb || '#000000').toLowerCase();
    var percent = Math.max(0, Math.min(100, parseInt(alpha, 10) || 0));
    if (percent === 100) { return color.slice(0, 7); }
    var alphaHex = Math.round(percent * 255 / 100).toString(16).padStart(2, '0');
    return color.slice(0, 7) + alphaHex;
}

function wp_rgb_to_hsv(r, g, b) {
    r /= 255; g /= 255; b /= 255;
    var max = Math.max(r, g, b);
    var min = Math.min(r, g, b);
    var delta = max - min;
    var h = 0;
    if (delta) {
        if (max === r) { h = 60 * (((g - b) / delta) % 6); }
        else if (max === g) { h = 60 * ((b - r) / delta + 2); }
        else { h = 60 * ((r - g) / delta + 4); }
    }
    if (h < 0) { h += 360; }
    return { h: h, s: max ? delta / max : 0, v: max };
}

function wp_hsv_to_rgb(h, s, v) {
    var c = v * s;
    var x = c * (1 - Math.abs((h / 60) % 2 - 1));
    var m = v - c;
    var parts;
    if (h < 60) { parts = [c, x, 0]; }
    else if (h < 120) { parts = [x, c, 0]; }
    else if (h < 180) { parts = [0, c, x]; }
    else if (h < 240) { parts = [0, x, c]; }
    else if (h < 300) { parts = [x, 0, c]; }
    else { parts = [c, 0, x]; }
    return '#' + parts.map(function (part) {
        return Math.round((part + m) * 255).toString(16).padStart(2, '0');
    }).join('');
}

function wp_color_rgba(rgb, alpha) {
    return 'rgba(' + parseInt(rgb.slice(1, 3), 16) + ',' + parseInt(rgb.slice(3, 5), 16) + ',' + parseInt(rgb.slice(5, 7), 16) + ',' + alpha + ')';
}

// 最近使用颜色（本地保存，最多 9 个）
function wp_color_recent_load() {
    try {
        var list = JSON.parse(localStorage.getItem(WP_COLOR_RECENT_KEY) || '[]');
        return Array.isArray(list) ? list.filter(function (c) { return wp_parse_hex_color(c).valid; }).slice(0, 9) : [];
    } catch (e) { return []; }
}

function wp_color_recent_push(color) {
    var parsed = wp_parse_hex_color(color);
    if (!parsed.valid || parsed.empty) { return; }
    var list = wp_color_recent_load().filter(function (c) { return c !== parsed.normalized; });
    list.unshift(parsed.normalized);
    try { localStorage.setItem(WP_COLOR_RECENT_KEY, JSON.stringify(list.slice(0, 9))); } catch (e) { /* 忽略隐私模式限制 */ }
}

function wp_color_swatch_html(color, extraClass) {
    return '<button type="button"' + (extraClass ? ' class="' + extraClass + '"' : '') +
        ' data-color="' + color + '" style="background:' + color + '" title="' + color + '" aria-label="' + color + '"></button>';
}

// 取当前颜色最接近的色系
function wp_color_match_family(rgb) {
    var hsv = wp_rgb_to_hsv(parseInt(rgb.slice(1, 3), 16), parseInt(rgb.slice(3, 5), 16), parseInt(rgb.slice(5, 7), 16));
    if (hsv.s < 0.12 || hsv.v < 0.12) { return 'gray'; }
    var h = hsv.h;
    if (h < 15 || h >= 345) { return 'red'; }
    if (h < 45) { return 'orange'; }
    if (h < 70) { return 'yellow'; }
    if (h < 165) { return 'green'; }
    if (h < 195) { return 'cyan'; }
    if (h < 255) { return 'blue'; }
    return 'purple';
}

function wp_color_sync_trigger(field) {
    var trigger = field._wpColorTrigger;
    if (!trigger) { return; }
    var label = field.value === '' ? '留空（透明）' : field.value;
    trigger.setAttribute('aria-label', '选择颜色，当前 ' + label);
    trigger.title = '当前颜色：' + label;
    if (trigger.classList.contains('wp-color-trigger')) {
        var parsed = wp_parse_hex_color(field.value);
        var empty = !parsed.valid || parsed.empty || parsed.alpha === 0;
        trigger.style.setProperty('--wp-current-color', parsed.valid && !parsed.empty ? parsed.normalized : 'transparent');
        trigger.classList.toggle('is-empty', empty);
    }
}

function wp_color_commit(value, eventType) {
    if (!wp_color_active_field) { return; }
    var parsed = wp_parse_hex_color(value);
    if (!parsed.valid) { return; }
    wp_color_active_field.value = parsed.normalized;
    wp_color_sync_trigger(wp_color_active_field);
    wp_color_recent_push(parsed.normalized);
    if (eventType === 'input' || eventType === 'both') {
        wp_color_active_field.dispatchEvent(new Event('input', { bubbles: true }));
    }
    if (eventType === 'change' || eventType === 'both') {
        wp_color_active_field.dispatchEvent(new Event('change', { bubbles: true }));
    }
}

function wp_color_position_popover() {
    if (!wp_color_popover || !wp_color_active_trigger || wp_color_popover.style.display === 'none') { return; }
    if (!wp_color_active_trigger.isConnected) { wp_close_color_popover(); return; }
    var rect = wp_color_active_trigger.getBoundingClientRect();
    var pop = wp_color_popover;
    var left = rect.left;
    var top = rect.bottom + 8;
    if (left + pop.offsetWidth > window.innerWidth - 8) {
        left = window.innerWidth - pop.offsetWidth - 8;
    }
    if (top + pop.offsetHeight > window.innerHeight - 8) {
        top = rect.top - pop.offsetHeight - 8;
    }
    pop.style.left = Math.max(8, left) + 'px';
    pop.style.top = Math.max(8, top) + 'px';
}

function wp_close_color_popover() {
    if (wp_color_popover) { wp_color_popover.style.display = 'none'; }
    wp_color_active_field = null;
    wp_color_active_trigger = null;
}

function wp_color_render_family() {
    var pop = wp_color_popover;
    pop.querySelectorAll('[data-family]').forEach(function (btn) {
        btn.classList.toggle('active', btn.getAttribute('data-family') === wp_color_family);
    });
    var grid = pop.querySelector('[data-color-grid]');
    if (!grid) { return; }
    var family = WP_COLOR_FAMILIES.filter(function (f) { return f.key === wp_color_family; })[0] || WP_COLOR_FAMILIES[WP_COLOR_FAMILIES.length - 1];
    grid.innerHTML = family.colors.map(function (color) { return wp_color_swatch_html(color); }).join('');
}

// 紧凑面板：只显示色系列表
function wp_color_show_families() {
    var pop = wp_color_popover;
    pop.classList.remove('is-advanced');
    pop.classList.add('is-compact');
    var html = '<div class="wp-color-compact-head">选择色系</div>';
    html += '<div class="wp-color-families is-wrap">';
    WP_COLOR_FAMILIES.forEach(function (f) {
        html += '<button type="button" data-family="' + f.key + '">' + f.label + '</button>';
    });
    html += '</div>';
    pop.innerHTML = html;
    wp_color_render_family();
    wp_color_position_popover();
}

function wp_color_show_palette() {
    var pop = wp_color_popover;
    if (wp_color_active_field.dataset.colorCompact === '1') {
        wp_color_show_families();
        return;
    }
    pop.classList.remove('is-advanced', 'is-compact');
    var parsed = wp_parse_hex_color(wp_color_active_field.value);
    if (parsed.valid && !parsed.empty) {
        wp_color_family = wp_color_match_family(parsed.rgb);
    }
    var recents = wp_color_recent_load();
    var html = '<div class="wp-color-recent"><span class="wp-color-recent-label">最近颜色</span>' +
        (recents.length
            ? '<div class="wp-color-recent-list">' + recents.map(function (c) { return wp_color_swatch_html(c); }).join('') + '</div>'
            : '<span class="wp-color-recent-empty">暂无</span>') +
        '</div>';
    html += '<div class="wp-color-body"><div class="wp-color-swatches" data-color-grid></div><div class="wp-color-families">';
    WP_COLOR_FAMILIES.forEach(function (f) {
        html += '<button type="button" data-family="' + f.key + '">' + f.label + '</button>';
    });
    html += '</div></div>';
    html += '<div class="wp-color-footer">' +
        '<button type="button" data-color-default>恢复为默认</button>' +
        '<button type="button" data-color-more>更多颜色 ›</button></div>';
    pop.innerHTML = html;
    wp_color_render_family();
    wp_color_position_popover();
}

function wp_color_load_advanced_state() {
    var parsed = wp_parse_hex_color(wp_color_active_field.value);
    if (!parsed.valid || parsed.empty) {
        parsed = { rgb: '#000000', alpha: 100 };
    }
    var rgb = parsed.rgb;
    var hsv = wp_rgb_to_hsv(parseInt(rgb.slice(1, 3), 16), parseInt(rgb.slice(3, 5), 16), parseInt(rgb.slice(5, 7), 16));
    wp_color_hsva = { h: hsv.h, s: hsv.s, v: hsv.v, a: parsed.alpha / 100 };
}

function wp_color_sync_advanced_ui() {
    var pop = wp_color_popover;
    var state = wp_color_hsva;
    var rgb = wp_hsv_to_rgb(state.h, state.s, state.v);
    var alphaPercent = Math.round(state.a * 100);
    var hex = wp_format_hex_color(rgb, alphaPercent);
    var sv = pop.querySelector('.wp-color-sv');
    if (!sv) { return; }
    sv.style.backgroundColor = 'hsl(' + state.h + ',100%,50%)';
    pop.querySelector('.wp-color-sv-cursor').style.left = (state.s * 100) + '%';
    pop.querySelector('.wp-color-sv-cursor').style.top = ((1 - state.v) * 100) + '%';
    pop.querySelector('.wp-color-hue-range').value = String(Math.round(state.h));
    pop.querySelector('.wp-color-alpha-range').value = String(alphaPercent);
    pop.style.setProperty('--wp-color-rgb', rgb);
    pop.querySelector('.wp-color-preview i').style.background = wp_color_rgba(rgb, state.a);
    pop.querySelector('[data-color-component="hex"]').value = hex.slice(1);
    pop.querySelector('[data-color-component="r"]').value = String(parseInt(rgb.slice(1, 3), 16));
    pop.querySelector('[data-color-component="g"]').value = String(parseInt(rgb.slice(3, 5), 16));
    pop.querySelector('[data-color-component="b"]').value = String(parseInt(rgb.slice(5, 7), 16));
    pop.querySelector('[data-color-component="a"]').value = String(Math.round(state.a * 100) / 100);
}

function wp_color_update_advanced(eventType) {
    wp_color_sync_advanced_ui();
    var rgb = wp_hsv_to_rgb(wp_color_hsva.h, wp_color_hsva.s, wp_color_hsva.v);
    wp_color_commit(wp_format_hex_color(rgb, Math.round(wp_color_hsva.a * 100)), eventType);
}

function wp_color_bind_area() {
    var area = wp_color_popover.querySelector('.wp-color-sv');
    function move(e) {
        var rect = area.getBoundingClientRect();
        var x = Math.max(0, Math.min(rect.width, e.clientX - rect.left));
        var y = Math.max(0, Math.min(rect.height, e.clientY - rect.top));
        wp_color_hsva.s = rect.width ? x / rect.width : 0;
        wp_color_hsva.v = rect.height ? 1 - y / rect.height : 0;
        wp_color_update_advanced('input');
    }
    area.addEventListener('pointerdown', function (e) {
        e.preventDefault();
        area.setPointerCapture(e.pointerId);
        move(e);
    });
    area.addEventListener('pointermove', function (e) {
        if (area.hasPointerCapture(e.pointerId)) { move(e); }
    });
    area.addEventListener('pointerup', function (e) {
        if (area.hasPointerCapture(e.pointerId)) {
            move(e);
            wp_color_update_advanced('change');
        }
    });
}

function wp_color_show_advanced() {
    var pop = wp_color_popover;
    wp_color_load_advanced_state();
    pop.classList.add('is-advanced');
    pop.innerHTML = '<div class="wp-color-advanced-head"><button type="button" data-color-back aria-label="返回色板">‹</button><span>更多颜色</span></div>' +
        '<div class="wp-color-sv"><span class="wp-color-sv-cursor"></span></div>' +
        '<div class="wp-color-hue-row"><input type="range" class="wp-color-hue-range" min="0" max="360" step="1" aria-label="色相"><span class="wp-color-preview"><i></i></span></div>' +
        '<input type="range" class="wp-color-alpha-range" min="0" max="100" step="1" aria-label="不透明度">' +
        '<div class="wp-color-components">' +
            '<label><input type="text" data-color-component="hex" maxlength="8" autocomplete="off" spellcheck="false"><span>Hex</span></label>' +
            '<label><input type="number" data-color-component="r" min="0" max="255" step="1"><span>R</span></label>' +
            '<label><input type="number" data-color-component="g" min="0" max="255" step="1"><span>G</span></label>' +
            '<label><input type="number" data-color-component="b" min="0" max="255" step="1"><span>B</span></label>' +
            '<label><input type="number" data-color-component="a" min="0" max="1" step="0.01"><span>A</span></label>' +
        '</div>';
    wp_color_sync_advanced_ui();
    wp_color_bind_area();
    ['input', 'change'].forEach(function (eventType) {
        pop.querySelector('.wp-color-hue-range').addEventListener(eventType, function (e) {
            wp_color_hsva.h = parseFloat(e.target.value) || 0;
            wp_color_update_advanced(eventType);
        });
        pop.querySelector('.wp-color-alpha-range').addEventListener(eventType, function (e) {
            wp_color_hsva.a = (parseFloat(e.target.value) || 0) / 100;
            wp_color_update_advanced(eventType);
        });
    });
    pop.querySelector('[data-color-component="hex"]').addEventListener('change', function (e) {
        var parsed = wp_parse_hex_color(e.target.value);
        if (!parsed.valid || parsed.empty) {
            e.target.classList.add('is-invalid');
            e.target.setCustomValidity('请输入 3、4、6 或 8 位十六进制色号');
            return;
        }
        e.target.classList.remove('is-invalid');
        e.target.setCustomValidity('');
        var rgb = parsed.rgb;
        var hsv = wp_rgb_to_hsv(parseInt(rgb.slice(1, 3), 16), parseInt(rgb.slice(3, 5), 16), parseInt(rgb.slice(5, 7), 16));
        wp_color_hsva = { h: hsv.h, s: hsv.s, v: hsv.v, a: parsed.alpha / 100 };
        wp_color_update_advanced('change');
    });
    pop.querySelectorAll('input[type="number"]').forEach(function (input) {
        input.addEventListener('change', function () {
            var rgb = wp_hsv_to_rgb(wp_color_hsva.h, wp_color_hsva.s, wp_color_hsva.v);
            function component(name, max, fallback) {
                var el = pop.querySelector('[data-color-component="' + name + '"]');
                var value = parseFloat(el.value);
                return Number.isFinite(value) ? Math.max(0, Math.min(max, value)) : fallback;
            }
            var r = component('r', 255, parseInt(rgb.slice(1, 3), 16));
            var g = component('g', 255, parseInt(rgb.slice(3, 5), 16));
            var b = component('b', 255, parseInt(rgb.slice(5, 7), 16));
            var hsv = wp_rgb_to_hsv(r, g, b);
            wp_color_hsva = { h: hsv.h, s: hsv.s, v: hsv.v, a: component('a', 1, wp_color_hsva.a) };
            wp_color_update_advanced('change');
        });
    });
    wp_color_position_popover();
}

function wp_color_ensure_popover() {
    if (wp_color_popover) { return wp_color_popover; }
    var pop = document.createElement('div');
    pop.className = 'wp-color-popover';
    pop.style.display = 'none';
    pop.addEventListener('click', function (e) {
        e.stopPropagation();
        var preset = e.target.closest('[data-color]');
        if (preset) {
            wp_color_commit(preset.getAttribute('data-color'), 'both');
            wp_close_color_popover();
            return;
        }
        var family = e.target.closest('[data-family]');
        if (family) {
            wp_color_family = family.getAttribute('data-family');
            wp_color_render_family();
            if (wp_color_active_field.dataset.colorCompact === '1') {
                var pick = wp_color_active_field._wpColorFamilyPick;
                wp_close_color_popover();
                if (pick) { pick(wp_color_family); }
            }
            return;
        }
        if (e.target.closest('[data-color-default]')) {
            wp_color_commit(wp_color_active_field.dataset.colorDefault || '', 'both');
            wp_close_color_popover();
            return;
        }
        if (e.target.closest('[data-color-more]')) { wp_color_show_advanced(); return; }
        if (e.target.closest('[data-color-back]')) { wp_color_show_palette(); }
    });
    document.body.appendChild(pop);
    wp_color_popover = pop;
    document.addEventListener('click', function (e) {
        if (pop.style.display !== 'none' && !pop.contains(e.target) && !e.target.closest('.wp-color-trigger, .color-family-btn, .bubble-palette')) {
            wp_close_color_popover();
        }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { wp_close_color_popover(); }
    });
    document.addEventListener('scroll', wp_color_position_popover, true);
    window.addEventListener('resize', wp_color_position_popover);
    return pop;
}

function wp_open_color_popover(field, trigger) {
    var pop = wp_color_ensure_popover();
    if (wp_color_active_field === field && pop.style.display !== 'none') {
        wp_close_color_popover();
        return;
    }
    wp_color_active_field = field;
    wp_color_active_trigger = trigger;
    wp_color_show_palette();
    pop.style.display = 'block';
    wp_color_position_popover();
}

function wp_init_color_fields(scope) {
    var root = scope || document;
    root.querySelectorAll('input[type="color"][name], input[type="color"][data-module-field], input[type="color"][data-color-field]').forEach(function (field) {
        if (field.dataset.colorEnhanced === '1') { return; }
        field.dataset.colorEnhanced = '1';
        var declaredDefault = field.getAttribute('data-color-default');
        var initialValue = field.getAttribute('value');
        var initial = wp_parse_hex_color(initialValue === null ? field.value : initialValue);
        if (!initial.valid) {
            initial = { valid: true, empty: true, rgb: '#000000', alpha: 0, normalized: '' };
        }
        // 先切换为隐藏字段：原生 color 控件会把 8 位色号（含透明度）规范化成 #000000
        field.type = 'hidden';
        field.value = initial.normalized;
        // 恢复为默认使用配置声明的真实默认值，而不是当前颜色
        var declaredParsed = declaredDefault === null ? null : wp_parse_hex_color(declaredDefault);
        field.dataset.colorDefault = (declaredParsed && declaredParsed.valid) ? declaredParsed.normalized : initial.normalized;

        var anchor = field.getAttribute('data-color-anchor');
        var trigger = null;
        if (anchor) {
            trigger = root.querySelector(anchor) || document.querySelector(anchor);
        }
        if (!trigger) {
            if (field.getAttribute('data-color-no-trigger') === '1') {
                // 紧凑模式：由外部按钮触发，不自动生成三点按钮
                field._wpColorTrigger = null;
                wp_color_sync_trigger(field);
                return;
            }
            trigger = document.createElement('button');
            trigger.type = 'button';
            trigger.className = 'wp-color-trigger';
            trigger.textContent = '';
            field.parentNode.insertBefore(trigger, field);
        }
        field._wpColorTrigger = trigger;
        wp_color_sync_trigger(field);
        field.addEventListener('input', function () { wp_color_sync_trigger(field); });
        field.addEventListener('change', function () { wp_color_sync_trigger(field); });
        trigger.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            wp_open_color_popover(field, trigger);
        });
    });
}

document.addEventListener('DOMContentLoaded', function () { wp_init_color_fields(); });

// 侧栏菜单拖拽排序：按账号与视图保存到本机，不改变实际页面权限
document.addEventListener('DOMContentLoaded', function () {
    var nav = document.querySelector('.sidebar-nav[data-nav-storage]');
    if (!nav) { return; }
    var storageKey = nav.getAttribute('data-nav-storage');
    var dragged = null;
    var dropTarget = null;
    var justDropped = false;

    function sections() {
        return Array.prototype.slice.call(nav.querySelectorAll('.nav-section[data-nav-group]'));
    }
    function findSection(group) {
        var found = null;
        sections().some(function (section) {
            if (section.getAttribute('data-nav-group') === group) { found = section; return true; }
            return false;
        });
        return found;
    }
    function clearDropTarget() {
        nav.querySelectorAll('.nav-drop-before, .nav-drop-after').forEach(function (item) {
            item.classList.remove('nav-drop-before', 'nav-drop-after');
        });
        dropTarget = null;
    }
    function saveOrder() {
        var data = {};
        sections().forEach(function (section) {
            data[section.getAttribute('data-nav-group')] = Array.prototype.map.call(
                section.querySelectorAll('.nav-item[data-nav-key]'),
                function (item) { return item.getAttribute('data-nav-key'); }
            );
        });
        try { localStorage.setItem(storageKey, JSON.stringify(data)); } catch (e) {}
    }

    // 恢复保存过的顺序；新菜单或当前视图没有的菜单不会被误删或凭空添加
    try {
        var saved = JSON.parse(localStorage.getItem(storageKey) || 'null');
        if (saved && typeof saved === 'object' && !Array.isArray(saved)) {
            var current = {};
            var originalOrder = [];
            nav.querySelectorAll('.nav-item[data-nav-key]').forEach(function (item) {
                var key = item.getAttribute('data-nav-key');
                current[key] = { item: item, section: item.closest('.nav-section') };
                originalOrder.push(key);
            });
            var handled = {};
            Object.keys(saved).forEach(function (group) {
                var section = findSection(group);
                if (!section || !Array.isArray(saved[group])) { return; }
                var container = section.querySelector('.nav-items');
                saved[group].forEach(function (key) {
                    if (current[key] && !handled[key]) {
                        container.appendChild(current[key].item);
                        handled[key] = true;
                    }
                });
            });
            originalOrder.forEach(function (key) {
                if (!handled[key] && current[key].section) {
                    current[key].section.querySelector('.nav-items').appendChild(current[key].item);
                }
            });
        }
    } catch (e) {}

    nav.addEventListener('dragstart', function (e) {
        var item = e.target.closest('.nav-item[data-nav-key]');
        if (!item || !nav.contains(item)) { return; }
        dragged = item;
        item.classList.add('nav-dragging');
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', item.getAttribute('data-nav-key'));
    });
    nav.addEventListener('dragover', function (e) {
        if (!dragged) { return; }
        var item = e.target.closest('.nav-item[data-nav-key]');
        var section = (item || e.target).closest('.nav-section');
        if (!section) { return; }
        e.preventDefault();
        e.dataTransfer.dropEffect = 'move';
        if (item === dragged) { clearDropTarget(); return; }

        var position = 'after';
        if (item) {
            var rect = item.getBoundingClientRect();
            var horizontal = document.documentElement.classList.contains('sidebar-top') || document.documentElement.classList.contains('sidebar-bottom');
            position = (horizontal ? e.clientX < rect.left + rect.width / 2 : e.clientY < rect.top + rect.height / 2) ? 'before' : 'after';
        }
        var signature = (item ? item.getAttribute('data-nav-key') : 'end:' + section.getAttribute('data-nav-group')) + ':' + position;
        if (dropTarget && dropTarget.signature === signature) { return; }
        clearDropTarget();
        if (item) { item.classList.add('nav-drop-' + position); }
        dropTarget = { item: item, section: section, position: position, signature: signature };
    });
    nav.addEventListener('drop', function (e) {
        if (!dragged) { return; }
        e.preventDefault();
        if (dropTarget) {
            var container = dropTarget.section.querySelector('.nav-items');
            var reference = dropTarget.item
                ? (dropTarget.position === 'before' ? dropTarget.item : dropTarget.item.nextSibling)
                : null;
            if (reference !== dragged) {
                container.insertBefore(dragged, reference);
                saveOrder();
            }
            justDropped = true;
            setTimeout(function () { justDropped = false; }, 150);
        }
        if (dragged) { dragged.classList.remove('nav-dragging'); }
        dragged = null;
        clearDropTarget();
    });
    nav.addEventListener('dragend', function () {
        if (dragged) { dragged.classList.remove('nav-dragging'); }
        dragged = null;
        clearDropTarget();
    });
    nav.addEventListener('dragleave', function (e) {
        if (!e.relatedTarget || !nav.contains(e.relatedTarget)) { clearDropTarget(); }
    });
    nav.addEventListener('click', function (e) {
        if (!justDropped) { return; }
        var item = e.target.closest('.nav-item');
        if (item) { e.preventDefault(); e.stopPropagation(); }
        justDropped = false;
    }, true);
    nav.addEventListener('dblclick', function (e) {
        if (!e.target.closest('.nav-group')) { return; }
        e.preventDefault();
        try { localStorage.removeItem(storageKey); } catch (err) {}
        window.location.reload();
    });
});

// 侧边栏滚动位置记忆：菜单较多时切换页面不再跳回顶部
document.addEventListener('DOMContentLoaded', function () {
    var nav = document.querySelector('.sidebar-nav');
    if (!nav) { return; }
    var saved = null;
    try { saved = sessionStorage.getItem('wp_sidebar_scroll'); } catch (e) {}
    if (saved !== null && saved !== '') {
        nav.scrollTop = parseInt(saved, 10) || 0;
    } else {
        var active = nav.querySelector('.nav-item.active');
        if (active && active.scrollIntoView) { active.scrollIntoView({ block: 'nearest' }); }
    }
    nav.addEventListener('scroll', function () {
        try { sessionStorage.setItem('wp_sidebar_scroll', String(nav.scrollTop)); } catch (e) {}
    });
});

// ===== 菜单管理：三点操作菜单与编辑面板 =====
function wp_close_item_menus() {
    document.querySelectorAll('.item-menu').forEach(function (m) { m.style.display = 'none'; });
}

function wp_toggle_item_menu(e, id) {
    e.preventDefault();
    e.stopPropagation();
    var menu = document.getElementById('item-menu-' + id);
    if (!menu) return;
    var showing = menu.style.display === 'block';
    wp_close_item_menus();
    menu.style.display = showing ? 'none' : 'block';
}

function wp_edit_menu_item(id) {
    wp_close_item_menus();
    var row = document.querySelector('.menu-item-row[data-id="' + id + '"]');
    var overlay = document.getElementById('item-edit-overlay');
    if (!row || !overlay) return;
    document.getElementById('item-edit-id').value = String(id);
    document.getElementById('item-edit-title').value = row.dataset.title || '';
    document.getElementById('item-edit-url').value = row.dataset.url || '';
    document.getElementById('item-edit-target').value = row.dataset.target === '_blank' ? '_blank' : '_self';
    overlay.style.display = 'flex';
    setTimeout(function () { document.getElementById('item-edit-title').focus(); }, 30);
}

function wp_close_item_editor() {
    var overlay = document.getElementById('item-edit-overlay');
    if (overlay) { overlay.style.display = 'none'; }
}

function wp_delete_menu_item(id) {
    wp_close_item_menus();
    if (!wp_confirm('删除该菜单项？')) return;
    var form = document.getElementById('item-delete-form-' + id);
    if (form) { form.submit(); }
}

document.addEventListener('click', function (e) {
    if (!e.target.closest('.menu-item-actions')) { wp_close_item_menus(); }
});
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { wp_close_item_menus(); wp_close_item_editor(); }
});

// 个人中心：订单详情面板
function wp_open_order_modal(btn) {
    var d;
    try { d = JSON.parse(btn.getAttribute('data-order') || '{}'); } catch (e) { return; }
    var rows = [
        ['订单号', '<code>' + wp_esc_html(d.order_no) + '</code>'],
        ['商品', wp_esc_html(d.title) + ' × ' + wp_esc_html(d.quantity)],
        ['金额', '¥' + wp_esc_html(d.amount) + (parseFloat(d.discount) > 0 ? '（已优惠 ¥' + wp_esc_html(d.discount) + '）' : '')],
        ['状态', wp_esc_html(d.status)],
        ['下单时间', wp_esc_html(d.created_at)],
        ['交易单号', d.trade_no ? '<code>' + wp_esc_html(d.trade_no) + '</code>' : '未填写'],
        ['收货信息', d.address ? wp_esc_html(d.address) : '未填写'],
        ['买家备注', d.note ? wp_esc_html(d.note) : '无']
    ];
    var html = '<table class="data-table"><tbody>';
    rows.forEach(function (r) {
        html += '<tr><td style="width:96px; font-weight:600;">' + r[0] + '</td><td>' + r[1] + '</td></tr>';
    });
    html += '</tbody></table>';
    document.getElementById('order-detail-body').innerHTML = html;
    document.getElementById('order-detail-modal').style.display = 'flex';
}

// 订单发货：打开物流 / 发货内容面板
function wp_open_ship_panel() {
    var modal = document.getElementById('ship-modal');
    if (modal) { modal.style.display = 'flex'; }
}

// 取消订单面板
function wp_open_cancel_order_panel() {
    var modal = document.getElementById('cancel-order-modal');
    if (modal) { modal.style.display = 'flex'; }
}

// 订单详情：发货内容 / 物流详情切换
function wp_show_logistics() {
    var delivery = document.getElementById('order-delivery-block');
    var logistics = document.getElementById('order-logistics-block');
    if (delivery) { delivery.style.display = 'none'; }
    if (logistics) { logistics.style.display = ''; }
}

function wp_show_delivery_block() {
    var delivery = document.getElementById('order-delivery-block');
    var logistics = document.getElementById('order-logistics-block');
    var review = document.getElementById('order-review-block');
    if (logistics) { logistics.style.display = 'none'; }
    if (review) { review.style.display = 'none'; }
    if (delivery) { delivery.style.display = ''; }
}

// 订单详情：切到买家评价区
function wp_show_review_block() {
    var delivery = document.getElementById('order-delivery-block');
    var logistics = document.getElementById('order-logistics-block');
    var review = document.getElementById('order-review-block');
    if (delivery) { delivery.style.display = 'none'; }
    if (logistics) { logistics.style.display = 'none'; }
    if (review) { review.style.display = ''; }
}

// 个人中心：发货内容面板
function wp_open_delivery_modal(btn) {
    var d;
    try { d = JSON.parse(btn.getAttribute('data-delivery') || '{}'); } catch (e) { return; }
    var html = '<div class="hint" style="margin-bottom:12px;">订单 ' + wp_esc_html(d.order_no) + ' · ' + wp_esc_html(d.title) + '</div>';
    if (d.logistics) {
        html += '<table class="data-table" style="margin-bottom:16px;"><tbody>'
            + '<tr><td style="width:110px; font-weight:600;">物流公司</td><td>' + wp_esc_html(d.carrier || '—') + '</td></tr>'
            + '<tr><td style="font-weight:600;">快递单号</td><td><code>' + wp_esc_html(d.tracking_no || '—') + '</code></td></tr>'
            + (d.shipped_at ? '<tr><td style="font-weight:600;">发货时间</td><td>' + wp_esc_html(d.shipped_at) + '</td></tr>' : '')
            + '</tbody></table>'
            + '<p class="hint" style="margin-bottom:16px;">如需查看物流轨迹，请复制快递单号到快递公司官网或第三方查询平台查询。</p>';
    }
    if (d.expires_at) {
        html += '<div class="hint" style="margin-bottom:12px;">订阅有效期至 ' + wp_esc_html(d.expires_at) + (d.auto_renew ? '（已开启自动续费）' : '') + '</div>';
    }
    if (d.text) {
        html += '<div class="store-delivery-text">' + wp_esc_html(d.text).replace(/\n/g, '<br>') + '</div>';
    }
    if (d.file) {
        html += '<p style="margin-top:12px;"><a href="' + wp_esc_html(d.file) + '" target="_blank" class="btn btn-sm btn-primary">下载附件</a></p>';
    }
    if (!d.text && !d.file && !d.logistics) {
        html += '<div class="hint">站长还未填写发货内容，请联系站长。</div>';
    }
    document.getElementById('delivery-modal-body').innerHTML = html;
    document.getElementById('delivery-modal').style.display = 'flex';
}

function wp_close_delivery_modal() {
    var modal = document.getElementById('delivery-modal');
    if (modal) { modal.style.display = 'none'; }
}

// 当前语法模式（rich / markdown / bbcode / yitext）
var wp_current_mode = 'rich';

// 编辑器切换
function wp_update_editor_mode_label(mode) {
    var labels = { rich: '富文本', markdown: 'Markdown', bbcode: 'BBCode', yitext: '易文本' };
    var label = document.getElementById('editor-mode-current-label');
    if (label && labels[mode]) label.textContent = labels[mode];
}

function wp_switch_editor(mode) {
    if (['rich', 'markdown', 'bbcode', 'yitext'].indexOf(mode) === -1) return;
    var previousMode = wp_current_mode;
    wp_current_mode = mode;
    document.querySelectorAll('.editor-tab').forEach(function (t) {
        t.classList.toggle('active', t.dataset.mode === mode);
    });

    // 仅在富文本与源码模式之间切换时同步内容，源码模式互切保留当前编辑内容
    if (mode === 'rich' && previousMode !== 'rich') {
        var src = document.getElementById('source-editor');
        var rich = document.getElementById('rich-editor');
        if (src && rich && src.value !== rich.innerHTML) {
            rich.innerHTML = src.value;
        }
    } else if (mode !== 'rich' && previousMode === 'rich') {
        var rich2 = document.getElementById('rich-editor');
        var src2 = document.getElementById('source-editor');
        if (rich2 && src2) {
            var cleanHtml = wp_get_clean_rich_html();
            if (src2.value !== cleanHtml) src2.value = cleanHtml;
        }
    }

    document.querySelectorAll('.editor-pane').forEach(function (p) {
        p.classList.toggle('active', mode === 'rich' ? p.dataset.mode === 'rich' : p.dataset.mode === 'source');
    });

    var ct = document.getElementById('post-content-type');
    if (ct) ct.value = mode === 'rich' ? 'html' : mode;
    wp_update_editor_mode_label(mode);
    wp_refresh_preview();
    wp_build_sidebar_preview();
}

function wp_toggle_editor_mode_panel(event) {
    if (event) event.stopPropagation();
    var menu = document.getElementById('editor-mode-menu');
    if (menu) menu.style.display = menu.style.display === 'none' ? 'block' : 'none';
}

function wp_choose_editor_mode(mode) {
    wp_switch_editor(mode);
    var menu = document.getElementById('editor-mode-menu');
    if (menu) menu.style.display = 'none';
}

document.addEventListener('click', function (e) {
    var menu = document.getElementById('editor-mode-menu');
    if (menu && !e.target.closest('.editor-mode-switch')) menu.style.display = 'none';
});
document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    var menu = document.getElementById('editor-mode-menu');
    if (menu) menu.style.display = 'none';
});

// 预览分屏切换
function wp_toggle_preview() {
    var split = document.getElementById('source-split');
    var btn = document.getElementById('preview-toggle');
    if (!split) return;
    var isSplit = split.classList.toggle('split');
    if (btn) btn.classList.toggle('active', isSplit);
    if (isSplit) {
        wp_refresh_preview();
    }
}

// 刷新实时预览
function wp_refresh_preview() {
    var preview = document.getElementById('source-preview');
    var src = document.getElementById('source-editor');
    if (!preview || !src) return;
    var mode = wp_current_mode;
    var html = '';
    if (mode === 'markdown') html = wp_preview_markdown(src.value);
    else if (mode === 'bbcode') html = wp_preview_bbcode(src.value);
    else if (mode === 'yitext') html = wp_preview_yitext(src.value);
    preview.innerHTML = html;
}

// 简单 HTML 转义
function wp_esc(s) {
    return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

// Markdown 简版预览
function wp_preview_markdown(text) {
    var html = wp_esc(text);
    html = html.replace(/^######\s+(.+)$/gm, '<h6>$1</h6>');
    html = html.replace(/^#####\s+(.+)$/gm, '<h5>$1</h5>');
    html = html.replace(/^####\s+(.+)$/gm, '<h4>$1</h4>');
    html = html.replace(/^###\s+(.+)$/gm, '<h3>$1</h3>');
    html = html.replace(/^##\s+(.+)$/gm, '<h2>$1</h2>');
    html = html.replace(/^#\s+(.+)$/gm, '<h1>$1</h1>');
    html = html.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
    html = html.replace(/\*([^*]+)\*/g, '<em>$1</em>');
    html = html.replace(/`([^`]+)`/g, '<code>$1</code>');
    html = html.replace(/\[([^\]]+)\]\(([^)]+)\)/g, '<a href="$2">$1</a>');
    html = html.replace(/^[-*+]\s+(.+)$/gm, '<li>$1</li>');
    html = html.replace(/(<li>.*<\/li>)/s, '<ul>$1</ul>');
    html = html.replace(/\n\n/g, '<br><br>');
    return html;
}

// BBCode 简版预览
function wp_preview_bbcode(text) {
    var html = wp_esc(text);
    html = html.replace(/\[b\]([\s\S]*?)\[\/b\]/g, '<strong>$1</strong>');
    html = html.replace(/\[i\]([\s\S]*?)\[\/i\]/g, '<em>$1</em>');
    html = html.replace(/\[u\]([\s\S]*?)\[\/u\]/g, '<u>$1</u>');
    html = html.replace(/\[s\]([\s\S]*?)\[\/s\]/g, '<del>$1</del>');
    html = html.replace(/\[color=([^\]]+)\]([\s\S]*?)\[\/color\]/g, '<span style="color:$1">$2</span>');
    html = html.replace(/\[url=([^\]]+)\]([\s\S]*?)\[\/url\]/g, '<a href="$1">$2</a>');
    html = html.replace(/\[url\]([\s\S]*?)\[\/url\]/g, '<a href="$1">$1</a>');
    html = html.replace(/\[img\]([\s\S]*?)\[\/img\]/g, '<img src="$1">');
    html = html.replace(/\[quote\]([\s\S]*?)\[\/quote\]/g, '<blockquote>$1</blockquote>');
    html = html.replace(/\[code\]([\s\S]*?)\[\/code\]/g, '<pre><code>$1</code></pre>');
    html = html.replace(/\n/g, '<br>');
    return html;
}

// 易文本简版预览
function wp_preview_yitext(text) {
    var lines = text.split('\n');
    var out = [];
    for (var i = 0; i < lines.length; i++) {
        var line = lines[i];
        var t = line.trim();
        if (t === '') { out.push(''); continue; }
        var m;
        // 标题
        var titleMap = { yi:1, er:2, san:3, si:4, wu:5, liu:6, qi:6, ba:6, jiu:6, shi:6 };
        if ((m = t.match(/^(yi|er|san|si|wu|liu|qi|ba|jiu|shi)\s+(.+)$/))) {
            var lv = titleMap[m[1]];
            out.push('<h' + lv + '>' + wp_esc(m[2]) + '</h' + lv + '>');
            continue;
        }
        // 加粗 jc / 斜体 xt / 下划线 xhx / 删除线 scx / 高亮 gl
        if ((m = t.match(/^jc\s+(.+)$/))) { out.push('<strong>' + wp_esc(m[1]) + '</strong>'); continue; }
        if ((m = t.match(/^xt\s+(.+)$/))) { out.push('<em>' + wp_esc(m[1]) + '</em>'); continue; }
        if ((m = t.match(/^xhx\s+(.+)$/))) { out.push('<u>' + wp_esc(m[1]) + '</u>'); continue; }
        if ((m = t.match(/^scx?\s+(.+)$/))) { out.push('<del>' + wp_esc(m[1]) + '</del>'); continue; }
        if ((m = t.match(/^gl\s+(.+)$/))) { out.push('<mark>' + wp_esc(m[1]) + '</mark>'); continue; }
        // 引用 yy
        if ((m = t.match(/^yy\s+(.+)$/))) { out.push('<blockquote>' + wp_esc(m[1]) + '</blockquote>'); continue; }
        // 无序列表
        if ((m = t.match(/^(wxlb|d)\s+(.+)$/))) { out.push('<ul><li>' + wp_esc(m[2]) + '</li></ul>'); continue; }
        if ((m = t.match(/^yxlb\s+(.+)$/))) { out.push('<ol><li>' + wp_esc(m[1]) + '</li></ol>'); continue; }
        // 图片 tplj / 视频 splj / 音频 yplj / 附件 fjlj
        if ((m = t.match(/^(tplj|tclj|zplj)\s+(.+)$/))) {
            var parts = m[2].split('|');
            var src = parts.length > 1 ? parts[1] : parts[0];
            out.push('<img src="' + wp_esc(src) + '">'); continue;
        }
        if ((m = t.match(/^splj\s+(.+)$/))) {
            var p2 = m[1].split('|'); var s2 = p2.length > 1 ? p2[1] : p2[0];
            out.push('<video controls src="' + wp_esc(s2) + '"></video>'); continue;
        }
        if ((m = t.match(/^yplj\s+(.+)$/))) {
            var p3 = m[1].split('|'); var s3 = p3.length > 1 ? p3[1] : p3[0];
            out.push('<audio controls src="' + wp_esc(s3) + '"></audio>'); continue;
        }
        if ((m = t.match(/^fjlj\s+(.+)$/))) {
            var p4 = m[1].split('|'); var n4 = p4.length > 1 ? p4[0] : '附件'; var s4 = p4.length > 1 ? p4[1] : p4[0];
            out.push('<a href="' + wp_esc(s4) + '">📎 ' + wp_esc(n4) + '</a>'); continue;
        }
        // 分割线
        if (t === 'fgx' || t === '---' || t === '===' || t === '···' || t === '～～～') { out.push('<hr>'); continue; }
        // 提示框 tsk
        if ((m = t.match(/^tsk(?:\s+(info|success|warn|danger))?\s*(.*)$/))) {
            var type = m[1] || 'info';
            out.push('<div class="alert-box alert-' + type + '">' + wp_esc(m[2]) + '</div>'); continue;
        }
        // 普通段落
        out.push('<p>' + wp_esc(t) + '</p>');
    }
    return out.join('\n');
}

// ===== 自定义确认 / 提示面板（替代浏览器原生 confirm / alert） =====
function wp_ensure_dialog(id, showCancel) {
    var overlay = document.getElementById(id);
    if (overlay) return overlay;
    overlay = document.createElement('div');
    overlay.id = id;
    overlay.className = 'modal-overlay wp-confirm-overlay';
    overlay.style.display = 'none';
    overlay.innerHTML = '<div class="modal wp-confirm-box">' +
        '<div class="modal-header"><span class="card-title">' + (showCancel ? '操作确认' : '提示') + '</span>' +
        '<button type="button" class="modal-close" data-x>×</button></div>' +
        '<div class="modal-body"><div class="wp-confirm-msg"></div></div>' +
        '<div class="modal-footer">' +
        (showCancel ? '<button type="button" class="btn btn-secondary" data-cancel>取消</button>' : '') +
        '<button type="button" class="btn ' + (showCancel ? 'btn-danger' : 'btn-primary') + '" data-ok>' + (showCancel ? '确定' : '知道了') + '</button></div></div>';
    document.body.appendChild(overlay);
    overlay.addEventListener('click', function (e) {
        if (e.target === overlay || e.target.closest('[data-x]') || e.target.closest('[data-cancel]')) {
            overlay.style.display = 'none';
            overlay._cb = null;
        } else if (e.target.closest('[data-ok]')) {
            overlay.style.display = 'none';
            var cb = overlay._cb;
            overlay._cb = null;
            if (typeof cb === 'function') cb();
        }
    });
    return overlay;
}

// 确认面板：wp_confirm_dialog(message, onConfirm)
function wp_confirm_dialog(message, onConfirm) {
    var overlay = wp_ensure_dialog('wp-confirm-overlay', true);
    overlay.querySelector('.wp-confirm-msg').textContent = message || '确定要删除吗？此操作不可撤销。';
    overlay._cb = onConfirm;
    overlay.style.display = 'flex';
}

// 提示面板：wp_alert(message)
function wp_alert(message) {
    var overlay = wp_ensure_dialog('wp-alert-overlay', false);
    overlay.querySelector('.wp-confirm-msg').textContent = message;
    overlay._cb = null;
    overlay.style.display = 'flex';
}

// 内联 onclick/onsubmit="return wp_confirm('...')" 的自定义确认：
// 先弹面板并阻止默认行为，用户确认后重入原操作（带标记直接放行）
function wp_confirm(msg) {
    var ev = window.event;
    var el = ev ? (ev.currentTarget || ev.srcElement) : null;
    if (!el) return false;
    if (el.dataset && el.dataset.wpConfirmed === '1') {
        delete el.dataset.wpConfirmed;
        return true;
    }
    wp_confirm_dialog(msg || '确定要删除吗？此操作不可撤销。', function () {
        if (el.dataset) el.dataset.wpConfirmed = '1';
        if (el.tagName === 'FORM') {
            el.submit();
        } else if (el.tagName === 'A') {
            window.location.href = el.href;
        } else {
            // 提交按钮等：重入 click 以保留按钮 name/value（原生 form.submit 会丢失）
            el.click();
        }
        if (el.dataset) delete el.dataset.wpConfirmed;
    });
    return false;
}

// 插入图片到富文本编辑器
function wp_insert_image(url) {
    var rich = document.getElementById('rich-editor');
    if (rich) {
        rich.focus();
        document.execCommand('insertImage', false, url);
    }
}

// 点击媒体库项复制链接
function wp_copy_url(url, name) {
    var input = document.createElement('textarea');
    input.value = url;
    document.body.appendChild(input);
    input.select();
    document.execCommand('copy');
    document.body.removeChild(input);
    wp_alert('已复制「' + name + '」的链接：\n' + url);
}

// 全选复选框 + 批量操作栏
var WP_BULK_KEY = 'wp_posts_bulk_ids';

function wp_bulk_ids() {
    var ids = [];
    document.querySelectorAll('#bulk-posts-form .row-checkbox').forEach(function (cb) {
        if (cb.checked) { ids.push(String(cb.value)); }
    });
    return ids;
}

// 勾选状态写入会话，切换分类/标签/作者/可见性筛选后自动恢复
function wp_bulk_persist() {
    try {
        sessionStorage.setItem(WP_BULK_KEY, JSON.stringify(wp_bulk_ids()));
    } catch (err) { /* 忽略隐私模式下的存储异常 */ }
}

function wp_bulk_restore() {
    var form = document.getElementById('bulk-posts-form');
    if (!form) { return; }
    var saved = [];
    try {
        saved = JSON.parse(sessionStorage.getItem(WP_BULK_KEY) || '[]');
    } catch (err) { saved = []; }
    if (!Array.isArray(saved) || !saved.length) { return; }
    form.querySelectorAll('.row-checkbox').forEach(function (cb) {
        if (saved.indexOf(String(cb.value)) >= 0) { cb.checked = true; }
    });
    wp_update_bulk_bar();
}

function wp_bulk_clear() {
    try { sessionStorage.removeItem(WP_BULK_KEY); } catch (err) { /* 忽略 */ }
    document.querySelectorAll('#bulk-posts-form .row-checkbox').forEach(function (cb) { cb.checked = false; });
    var all = document.getElementById('select-all');
    if (all) { all.checked = false; }
    wp_update_bulk_bar();
}

function wp_update_bulk_bar() {
    var checked = document.querySelectorAll('.row-checkbox:checked').length;
    var bar = document.getElementById('bulk-bar');
    var count = document.getElementById('bulk-count');
    if (bar) bar.style.display = checked > 0 ? 'flex' : 'none';
    if (count) count.textContent = '已选 ' + checked + ' 项';
    wp_bulk_persist();
}
function wp_posts_has_bulk_selection() {
    if (document.querySelectorAll('#bulk-posts-form .row-checkbox:checked').length > 0) return true;
    wp_alert('请先选择文章。');
    return false;
}
function wp_posts_open_bulk_category() {
    if (!wp_posts_has_bulk_selection()) return;
    wp_open_modal('bulk-category-modal');
}
function wp_posts_open_bulk_tags() {
    if (!wp_posts_has_bulk_selection()) return;
    wp_open_modal('bulk-tags-modal');
    setTimeout(function () {
        var input = document.getElementById('bulk-tag-names');
        if (input) input.focus();
    }, 50);
}
function wp_posts_validate_bulk_tags() {
    if (!wp_posts_has_bulk_selection()) return false;
    var input = document.getElementById('bulk-tag-names');
    if (input && input.value.trim() !== '') return true;
    wp_alert('请输入至少一个标签。');
    if (input) input.focus();
    return false;
}

document.addEventListener('change', function (e) {
    if (e.target && e.target.id === 'select-all') {
        document.querySelectorAll('.row-checkbox').forEach(function (cb) {
            cb.checked = e.target.checked;
        });
        wp_update_bulk_bar();
    }
    if (e.target && e.target.classList.contains('row-checkbox')) {
        wp_update_bulk_bar();
    }
});

// 页面载入后恢复上次勾选（配合筛选条切换使用）
function wp_bulk_bind() {
    wp_bulk_restore();
    var form = document.getElementById('bulk-posts-form');
    if (form) {
        // 批量操作提交后清空，避免下一页继续带着旧勾选
        form.addEventListener('submit', function () {
            try { sessionStorage.removeItem(WP_BULK_KEY); } catch (err) { /* 忽略 */ }
        });
    }
}
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', wp_bulk_bind);
} else {
    wp_bulk_bind();
}

// 顶栏"新建"按钮：切换添加表单的显示
function wp_toggle_card(id) {
    var el = document.getElementById(id);
    if (el) {
        var hidden = el.style.display === 'none';
        el.style.display = hidden ? '' : 'none';
        if (hidden) {
            el.scrollIntoView({ behavior: 'smooth', block: 'start' });
            var firstInput = el.querySelector('input, select, textarea');
            if (firstInput) firstInput.focus();
        }
    }
}
function wp_toggle_add_category() { wp_toggle_card('add-category-card'); }
function wp_toggle_add_tag() { wp_toggle_card('add-tag-card'); }
function wp_toggle_add_user() { wp_toggle_card('add-user-card'); }

// 侧边栏折叠
var wp_sidebar_width = 232;
function wp_toggle_sidebar() {
    var pos = wp_sidebar_pos();
    if (pos === 'top' || pos === 'bottom') return; // 横向菜单栏不支持折叠
    var collapsed = document.body.classList.toggle('sidebar-collapsed');
    var sb = document.querySelector('.sidebar');
    if (sb) sb.style.width = collapsed ? '' : wp_sidebar_width + 'px';
    try { localStorage.setItem('wp_admin_sidebar_w', collapsed ? 'collapsed' : String(wp_sidebar_width)); } catch (e) { /* 忽略 */ }
}

// 侧边栏宽度拖拽：拖到足够窄时进入折叠模式，双击恢复默认宽度
function wp_init_sidebar_resizer() {
    var handle = document.getElementById('sidebar-resizer');
    var sidebar = document.querySelector('.sidebar');
    if (!handle || !sidebar) return;

    var pos = wp_sidebar_pos();
    if (pos !== 'top' && pos !== 'bottom') {
        try {
            var saved = localStorage.getItem('wp_admin_sidebar_w');
            if (saved === 'collapsed') {
                document.body.classList.add('sidebar-collapsed');
            } else if (saved) {
                var w = parseInt(saved, 10);
                if (w >= 160 && w <= 420) {
                    wp_sidebar_width = w;
                    sidebar.style.width = w + 'px';
                }
            }
        } catch (e) { /* 忽略 */ }
    }

    handle.addEventListener('dblclick', function () {
        wp_sidebar_width = 232;
        document.body.classList.remove('sidebar-collapsed');
        sidebar.style.width = '232px';
        try { localStorage.setItem('wp_admin_sidebar_w', '232'); } catch (e) { /* 忽略 */ }
    });

    handle.addEventListener('mousedown', function (e) {
        e.preventDefault();
        var startX = e.clientX;
        var startW = sidebar.getBoundingClientRect().width;
        var rightSide = document.documentElement.classList.contains('sidebar-right');
        document.body.classList.add('sidebar-resizing');

        function onMove(ev) {
            var delta = (ev.clientX - startX) * (rightSide ? -1 : 1);
            var w = startW + delta;
            if (w < 110) {
                // 拖到最窄：折叠成纯图标模式
                document.body.classList.add('sidebar-collapsed');
                sidebar.style.width = '';
                return;
            }
            document.body.classList.remove('sidebar-collapsed');
            wp_sidebar_width = Math.max(160, Math.min(420, Math.round(w)));
            sidebar.style.width = wp_sidebar_width + 'px';
        }
        function onUp() {
            document.removeEventListener('mousemove', onMove);
            document.removeEventListener('mouseup', onUp);
            document.body.classList.remove('sidebar-resizing');
            try {
                localStorage.setItem('wp_admin_sidebar_w',
                    document.body.classList.contains('sidebar-collapsed') ? 'collapsed' : String(wp_sidebar_width));
            } catch (e) { /* 忽略 */ }
        }
        document.addEventListener('mousemove', onMove);
        document.addEventListener('mouseup', onUp);
    });
}
document.addEventListener('DOMContentLoaded', wp_init_sidebar_resizer);

// 用户菜单（点击头像弹出，含退出登录）
function wp_toggle_user_menu(event) {
    if (event) event.stopPropagation();
    var pop = document.getElementById('user-menu-pop');
    if (!pop) return;
    var themePop = document.getElementById('admin-theme-pop');
    if (themePop) themePop.style.display = 'none';
    pop.style.display = pop.style.display === 'none' ? 'block' : 'none';
}

// 后台主题：日夜（白天 / 晚上 / 跟随系统 / DIY 时段）+ 色调（白色系 / 黄色系 / 护眼绿）
var WP_ADMIN_THEME_KEY = 'wp_admin_theme';

function wp_admin_theme() {
    var def = { mode: 'light', start: '08:00', end: '19:00', tone: 'default' };
    try {
        var raw = localStorage.getItem(WP_ADMIN_THEME_KEY);
        var o = raw ? (JSON.parse(raw) || {}) : null;
        if (o) {
            if (o.mode) def.mode = o.mode;
            if (o.start) def.start = o.start;
            if (o.end) def.end = o.end;
            if (o.tone) def.tone = o.tone;
        } else if (localStorage.getItem('wp_admin_dark') === '1') {
            def.mode = 'dark';
        }
    } catch (e) { /* 忽略 */ }
    return def;
}

function wp_admin_to_minutes(value) {
    var parts = String(value || '00:00').split(':');
    return (parseInt(parts[0], 10) || 0) * 60 + (parseInt(parts[1], 10) || 0);
}

function wp_admin_theme_is_dark(t) {
    if (t.mode === 'dark') return true;
    if (t.mode === 'light') return false;
    if (t.mode === 'system') {
        return !!(window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
    }
    var start = wp_admin_to_minutes(t.start || '08:00');
    var end = wp_admin_to_minutes(t.end || '19:00');
    if (start === end) return false;
    var now = new Date();
    var minutes = now.getHours() * 60 + now.getMinutes();
    // 起止之间为白色（白天），之外自动切到暗色；跨零点时段同样适用
    var dayTime = start < end ? (minutes >= start && minutes < end) : (minutes >= start || minutes < end);
    return !dayTime;
}

function wp_apply_admin_theme() {
    var t = wp_admin_theme();
    var root = document.documentElement;
    root.classList.toggle('dark-mode', wp_admin_theme_is_dark(t));
    root.classList.toggle('admin-tone-yellow', t.tone === 'yellow');
    root.classList.toggle('admin-tone-green', t.tone === 'green');
    return t;
}

function wp_admin_theme_save(t) {
    try {
        localStorage.setItem(WP_ADMIN_THEME_KEY, JSON.stringify(t));
        localStorage.setItem('wp_admin_dark', wp_admin_theme_is_dark(t) ? '1' : '0');
    } catch (e) { /* 忽略 */ }
}

function wp_sync_admin_theme_panel() {
    var pop = document.getElementById('admin-theme-pop');
    if (!pop) return;
    var t = wp_admin_theme();
    pop.querySelectorAll('.theme-mode-btn').forEach(function (btn) {
        btn.classList.toggle('active', btn.getAttribute('data-mode') === t.mode);
    });
    pop.querySelectorAll('.theme-tone-btn').forEach(function (btn) {
        btn.classList.toggle('active', btn.getAttribute('data-tone') === t.tone);
    });
    var range = document.getElementById('admin-theme-range');
    if (range) range.classList.toggle('show', t.mode === 'diy');
    var startInput = document.getElementById('admin-theme-start');
    var endInput = document.getElementById('admin-theme-end');
    if (startInput) startInput.value = t.start;
    if (endInput) endInput.value = t.end;
}

function wp_close_theme_panel() {
    var pop = document.getElementById('admin-theme-pop');
    if (pop) pop.style.display = 'none';
}

function wp_toggle_theme_panel(event) {
    if (event) event.stopPropagation();
    var pop = document.getElementById('admin-theme-pop');
    if (!pop) return;
    var willOpen = pop.style.display === 'none';
    var menu = document.getElementById('user-menu-pop');
    if (menu) menu.style.display = 'none';
    pop.style.display = willOpen ? 'block' : 'none';
    if (willOpen) wp_sync_admin_theme_panel();
}

function wp_set_admin_mode(mode) {
    var t = wp_admin_theme();
    t.mode = mode;
    wp_admin_theme_save(t);
    wp_apply_admin_theme();
    wp_sync_admin_theme_panel();
}

function wp_set_admin_tone(tone) {
    var t = wp_admin_theme();
    t.tone = tone;
    wp_admin_theme_save(t);
    wp_apply_admin_theme();
    wp_sync_admin_theme_panel();
}

function wp_set_admin_range() {
    var startInput = document.getElementById('admin-theme-start');
    var endInput = document.getElementById('admin-theme-end');
    var t = wp_admin_theme();
    if (startInput && startInput.value) t.start = startInput.value;
    if (endInput && endInput.value) t.end = endInput.value;
    t.mode = 'diy';
    wp_admin_theme_save(t);
    wp_apply_admin_theme();
    wp_sync_admin_theme_panel();
}

// 兼容旧调用：直接切到白天 / 晚上
function wp_toggle_admin_dark() {
    var t = wp_admin_theme();
    wp_set_admin_mode(wp_admin_theme_is_dark(t) ? 'light' : 'dark');
}

document.addEventListener('click', function (e) {
    var pop = document.getElementById('admin-theme-pop');
    if (!pop || pop.style.display === 'none') return;
    if (e.target.closest('#admin-theme-pop') || e.target.closest('#admin-dark-toggle')) return;
    pop.style.display = 'none';
});

document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { wp_close_theme_panel(); }
});

document.addEventListener('DOMContentLoaded', function () {
    wp_apply_admin_theme();
    wp_sync_admin_theme_panel();
    // DIY 时段每分钟检查一次；跟随系统时监听系统配色变化
    setInterval(wp_apply_admin_theme, 60000);
    if (window.matchMedia) {
        var mq = window.matchMedia('(prefers-color-scheme: dark)');
        if (mq.addEventListener) {
            mq.addEventListener('change', wp_apply_admin_theme);
        } else if (mq.addListener) {
            mq.addListener(wp_apply_admin_theme);
        }
    }
});

// 菜单栏位置：left / right / top / bottom，本地记住选择
function wp_sidebar_pos() {
    var root = document.documentElement;
    if (root.classList.contains('sidebar-top')) return 'top';
    if (root.classList.contains('sidebar-bottom')) return 'bottom';
    if (root.classList.contains('sidebar-right')) return 'right';
    return 'left';
}

function wp_apply_sidebar_pos(pos) {
    var root = document.documentElement;
    root.classList.remove('sidebar-right', 'sidebar-top', 'sidebar-bottom');
    if (pos !== 'left') root.classList.add('sidebar-' + pos);
    var sb = document.querySelector('.sidebar');
    if (pos === 'top' || pos === 'bottom') {
        // 横向排列时不适用折叠与自定义宽度
        document.body.classList.remove('sidebar-collapsed');
        if (sb) sb.style.width = '';
    } else if (sb && !document.body.classList.contains('sidebar-collapsed')) {
        sb.style.width = wp_sidebar_width + 'px';
    }
    try {
        localStorage.setItem('wp_sidebar_pos', pos);
        if (pos === 'left' || pos === 'right') localStorage.setItem('wp_sidebar_h', pos);
    } catch (e) { /* 忽略 */ }
}

// 菜单栏左右切换（照顾右手习惯）；上下布局时回到上次的左右位置
function wp_toggle_sidebar_side() {
    var pos = wp_sidebar_pos();
    if (pos === 'top' || pos === 'bottom') {
        var h = 'left';
        try { h = localStorage.getItem('wp_sidebar_h') || 'left'; } catch (e) { /* 忽略 */ }
        wp_apply_sidebar_pos(h);
        return;
    }
    wp_apply_sidebar_pos(pos === 'left' ? 'right' : 'left');
}

// 菜单栏上/下切换；当前在左右时先移到顶部
function wp_toggle_sidebar_vertical() {
    var pos = wp_sidebar_pos();
    wp_apply_sidebar_pos(pos === 'top' ? 'bottom' : pos === 'bottom' ? 'top' : 'top');
}

document.addEventListener('click', function (e) {
    var pop = document.getElementById('user-menu-pop');
    if (pop && pop.style.display !== 'none' && !e.target.closest('.user-chip') && !e.target.closest('.user-menu-pop')) {
        pop.style.display = 'none';
    }
});

// 写作沉浸模式：完全隐藏左侧菜单，顶栏按钮始终可用
function wp_toggle_editor_zen() {
    document.body.classList.toggle('editor-zen');
}

// 三点下拉菜单：使用 fixed 定位，避免被表格 overflow 裁剪
function wp_toggle_dropdown(btn) {
    var menu = btn.parentNode.querySelector('.dropdown-menu');
    if (!menu) return;
    var willOpen = !menu.classList.contains('open');
    document.querySelectorAll('.dropdown-menu.open').forEach(function (m) {
        m.classList.remove('open');
        m.style.position = '';
        m.style.left = '';
        m.style.top = '';
    });
    if (!willOpen) return;
    menu.classList.add('open');
    menu.style.position = 'fixed';
    menu.style.right = 'auto';
    var rect = btn.getBoundingClientRect();
    var width = menu.offsetWidth;
    var height = menu.offsetHeight;
    var left = Math.max(8, Math.min(rect.right - width, window.innerWidth - width - 8));
    var top = rect.bottom + 4;
    if (top + height > window.innerHeight - 8) top = Math.max(8, rect.top - height - 4);
    menu.style.left = left + 'px';
    menu.style.top = top + 'px';
}
window.addEventListener('resize', function () {
    document.querySelectorAll('.dropdown-menu.open').forEach(function (m) { m.classList.remove('open'); });
});
// 点击其他地方关闭下拉
document.addEventListener('click', function (e) {
    if (!e.target.closest('.dropdown')) {
        document.querySelectorAll('.dropdown-menu.open').forEach(function (m) {
            m.classList.remove('open');
        });
    }
});

// 主题安装弹窗
function wp_open_install_theme() {
    var modal = document.getElementById('install-theme-modal');
    if (modal) modal.style.display = 'flex';
}
function wp_close_install_theme() {
    var modal = document.getElementById('install-theme-modal');
    if (modal) modal.style.display = 'none';
}

// ===== 附件详情面板 =====
function wp_view_attachment(id, name, mime, size, time, url) {
    var modal = document.getElementById('attachment-modal');
    if (!modal) return;
    document.getElementById('att-modal-title').textContent = '附件：' + name;
    document.getElementById('att-name').textContent = name;
    document.getElementById('att-mime').textContent = mime || '—';
    document.getElementById('att-size').textContent = wp_format_bytes(size);
    document.getElementById('att-time').textContent = time;
    document.getElementById('att-url').value = url;
    // 预览
    var preview = document.getElementById('att-preview');
    if (mime && mime.indexOf('image/') === 0) {
        preview.innerHTML = '<img src="' + url + '" style="max-width:100%; max-height:260px; border-radius:6px;">';
    } else {
        preview.innerHTML = '<div style="color:#999; padding:30px 0;">此文件不支持预览</div>';
    }
    modal.style.display = 'flex';
}
function wp_close_attachment() {
    var modal = document.getElementById('attachment-modal');
    if (modal) modal.style.display = 'none';
}
function wp_copy_att_url() {
    var input = document.getElementById('att-url');
    if (!input) return;
    input.select();
    document.execCommand('copy');
    wp_alert('链接已复制');
}
function wp_format_bytes(bytes) {
    if (!bytes) return '0 B';
    var units = ['B', 'KB', 'MB', 'GB'];
    var i = 0;
    var n = bytes;
    while (n >= 1024 && i < units.length - 1) { n /= 1024; i++; }
    return n.toFixed(i === 0 ? 0 : 1) + ' ' + units[i];
}

// ===== 文件夹 =====
function wp_create_folder() {
    var modal = document.getElementById('folder-modal');
    if (modal) modal.style.display = 'flex';
}
function wp_close_folder() {
    var modal = document.getElementById('folder-modal');
    if (modal) modal.style.display = 'none';
}

// ===== 轮播图管理 =====
function wp_add_carousel_image() {
    // 弹出内置面板：输入图床链接或上传
    var box = document.createElement('div');
    box.className = 'modal-overlay';
    box.id = 'carousel-add-modal';
    box.style.display = 'flex';
    box.innerHTML = '<div class="modal" style="width:460px;">' +
        '<div class="modal-header"><span class="card-title">添加轮播图</span>' +
        '<button type="button" class="modal-close" onclick="wp_close_carousel_add()">×</button></div>' +
        '<div class="modal-body">' +
        '<div class="form-group"><label>图床链接</label>' +
        '<input type="text" id="carousel-url" placeholder="https://..."></div>' +
        '<div class="form-group"><button type="button" class="btn btn-sm btn-secondary" onclick="wp_carousel_pick_library()">从附件库选择</button></div>' +
        '<div class="form-group"><label>或上传图片</label>' +
        '<input type="file" id="carousel-file" accept="image/*"></div>' +
        '<div class="form-row">' +
        '<div class="form-group"><label>主标题（可选，大字）</label>' +
        '<input type="text" id="carousel-title" placeholder="例如：社会你麻哥"></div>' +
        '<div class="form-group"><label>副标题（可选，小字）</label>' +
        '<input type="text" id="carousel-subtitle" placeholder="例如：未来无所不能"></div>' +
        '</div>' +
        '</div>' +
        '<div class="modal-footer">' +
        '<button type="button" class="btn btn-secondary" onclick="wp_close_carousel_add()">取消</button>' +
        '<button type="button" class="btn btn-primary" onclick="wp_confirm_carousel_add()">添加</button>' +
        '</div></div>';
    document.body.appendChild(box);
}

function wp_close_carousel_add() {
    var box = document.getElementById('carousel-add-modal');
    if (box) box.remove();
}

// 轮播图：从附件库选择，选中后填入图床链接框
function wp_carousel_pick_library() {
    wp_open_media_picker(function (url) {
        var input = document.getElementById('carousel-url');
        if (input) input.value = url;
    });
}

function wp_confirm_carousel_add() {
    var urlInput = document.getElementById('carousel-url');
    var fileInput = document.getElementById('carousel-file');
    var titleInput = document.getElementById('carousel-title');
    var subtitleInput = document.getElementById('carousel-subtitle');
    var url = urlInput ? urlInput.value.trim() : '';
    var file = fileInput ? fileInput.files[0] : null;
    var title = titleInput ? titleInput.value.trim() : '';
    var subtitle = subtitleInput ? subtitleInput.value.trim() : '';
    var list = document.getElementById('carousel-img-list');

    if (file) {
        var reader = new FileReader();
        reader.onload = function (ev) {
            wp_append_carousel_item(list, { url: ev.target.result, title: title, subtitle: subtitle });
        };
        reader.readAsDataURL(file);
        var uploadInput = document.getElementById('carousel-upload-input');
        if (uploadInput) {
            var dt = new DataTransfer();
            dt.items.add(file);
            uploadInput.files = dt.files;
        }
        wp_close_carousel_add();
    } else if (url) {
        wp_append_carousel_item(list, { url: url, title: title, subtitle: subtitle });
        wp_close_carousel_add();
    } else {
        wp_alert('请填写链接或选择文件');
    }
}

function wp_append_carousel_item(list, img) {
    if (!list) return;
    var item = document.createElement('div');
    item.className = 'carousel-img-item';
    var val = JSON.stringify({ url: img.url, title: img.title || '', subtitle: img.subtitle || '' });
    item.innerHTML = '<img src="' + img.url + '" alt="">' +
        '<span class="carousel-img-title">' + (img.title || img.subtitle || '') + '</span>' +
        '<button type="button" class="btn btn-sm btn-danger" onclick="this.parentNode.remove()">删除</button>' +
        '<input type="hidden" name="carousel_images[]" value="' + val.replace(/"/g, '&quot;') + '">';
    list.appendChild(item);
}

// ===== 文章编辑页 =====
// 输出干净的正文 HTML，移除代码块/折叠块的编辑态控件
function wp_get_clean_rich_html() {
    var rich = document.getElementById('rich-editor');
    if (!rich) return '';
    var clone = rich.cloneNode(true);
    clone.querySelectorAll('.wp-code-block').forEach(function (block) {
        var pre = document.createElement('pre');
        var code = document.createElement('code');
        var lang = block.querySelector('.wp-code-lang');
        var body = block.querySelector('code');
        if (lang && lang.value) code.className = 'language-' + lang.value;
        code.innerHTML = body ? body.innerHTML : '';
        pre.appendChild(code);
        block.replaceWith(pre);
    });
    clone.querySelectorAll('details.wp-fold-block').forEach(function (details) {
        details.removeAttribute('open');
    });
    clone.querySelectorAll('[contenteditable]').forEach(function (el) {
        el.removeAttribute('contenteditable');
    });
    // 移除区域权限的编辑按钮（仅编辑器内使用，不写入正文）
    clone.querySelectorAll('.wp-gate-menu').forEach(function (el) {
        el.remove();
    });
    // 移除图片选中态样式类（拖拽得到的 width/height 内联样式保留）
    clone.querySelectorAll('img.wp-img-selected').forEach(function (img) {
        img.classList.remove('wp-img-selected');
        if (!img.getAttribute('class')) img.removeAttribute('class');
    });
    clone.querySelectorAll('audio.wp-audio-selected').forEach(function (audio) {
        audio.classList.remove('wp-audio-selected');
        if (!audio.getAttribute('class')) audio.removeAttribute('class');
    });
    // 三点按钮是编辑器控件，不能写进正文
    clone.querySelectorAll('.wp-audio-dots').forEach(function (btn) { btn.remove(); });
    clone.querySelectorAll('.wp-audio-block').forEach(function (block) {
        block.removeAttribute('data-audio-dots');
        if (!block.getAttribute('class')) block.removeAttribute('class');
    });
    return clone.innerHTML;
}

// 同步当前编辑器内容到 hidden 字段
function wp_sync_content() {
    var src = document.getElementById('source-editor');
    var hidden = document.getElementById('post-content');
    if (!hidden) return;
    if (wp_current_mode === 'rich') {
        hidden.value = wp_get_clean_rich_html();
    } else if (src) {
        hidden.value = src.value;
    }
}

// 大预览：先保存当前编辑内容，再打开前台设备预览画廊
var wp_large_preview_loading = false;
function wp_open_large_preview() {
    if (wp_large_preview_loading) return;
    var form = document.getElementById('post-form');
    var titleInput = document.getElementById('post-title-input');
    if (!form || !titleInput || !titleInput.value.trim()) {
        wp_alert('请先输入文章标题');
        return;
    }
    var previewWindow = window.open('about:blank', '_blank');
    if (!previewWindow) {
        wp_alert('浏览器拦截了预览窗口，请允许弹出窗口后重试');
        return;
    }
    wp_large_preview_loading = true;
    wp_sync_content();
    var idInput = form.querySelector('input[name="id"]');
    var token = form.querySelector('input[name="_token"]');
    var contentType = document.getElementById('post-content-type');
    var fd = new FormData();
    fd.append('action', 'autosave');
    fd.append('id', idInput ? idInput.value : '0');
    fd.append('title', titleInput.value.trim());
    fd.append('content', document.getElementById('post-content').value);
    fd.append('content_type', contentType ? contentType.value : 'html');
    if (token) fd.append('_token', token.value);

    fetch(window.location.href, {
        method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (response) {
        return response.json();
    }).then(function (res) {
        if (!res.ok || !res.id) throw new Error(res.error || '保存失败，无法生成预览');
        if (idInput) idInput.value = res.id;
        wp_set_save_state(false);
        var base = window.WP_FRONTEND_URL || '/';
        var url = base + '?post_preview=' + encodeURIComponent(res.id) + '&preview_gallery=1';
        if (!previewWindow.closed) previewWindow.location.replace(url);
    }).catch(function (err) {
        if (!previewWindow.closed) previewWindow.close();
        wp_alert(err.message || '保存失败，无法生成预览');
    }).finally(function () {
        wp_large_preview_loading = false;
    });
}

// 直接发布（不弹设置面板，分类/摘要/标签沿用当前已保存的值）
function wp_publish_now() {
    if (document.querySelector('#mobile-post-meta #publish-meta-primary')) {
        wp_apply_publish_settings();
    }
    wp_sync_content();
    var status = document.getElementById('post-status');
    if (status) status.value = 'published';
    document.getElementById('post-form').submit();
}

// 保存状态指示灯：有未保存修改为红色呼吸灯，已保存为绿色
function wp_set_save_state(dirty) {
    var dot = document.getElementById('save-state-dot');
    if (!dot) return;
    dot.classList.toggle('dirty', !!dirty);
    dot.title = dirty ? '有未保存的修改' : '已保存';
}

document.addEventListener('DOMContentLoaded', function () {
    var markDirty = function () {
        wp_set_save_state(true);
        wp_build_sidebar_preview();
    };
    ['post-title-input', 'rich-editor', 'source-editor'].forEach(function (id) {
        var el = document.getElementById(id);
        if (el) el.addEventListener('input', markDirty);
    });
    var form = document.getElementById('post-form');
    if (form) form.addEventListener('submit', function () { wp_set_save_state(false); });
});

// 移动写作页把同一组分类 / 标签字段移到顶部滑出的发布面板，桌面端仍保留在发布设置弹窗
function wp_layout_mobile_post_meta() {
    var fields = document.getElementById('publish-meta-primary');
    var target = document.getElementById('mobile-post-meta-body');
    if (!fields || !target) return;
    var marker = document.getElementById('publish-meta-home');
    if (!marker) {
        marker = document.createElement('span');
        marker.id = 'publish-meta-home';
        marker.hidden = true;
        fields.parentNode.insertBefore(marker, fields);
    }
    var mobile = document.body.classList.contains('self-mode') && window.matchMedia('(max-width: 767px)').matches;
    if (mobile && fields.parentNode !== target) {
        target.appendChild(fields);
    } else if (!mobile && fields.parentNode !== marker.parentNode) {
        marker.parentNode.insertBefore(fields, marker.nextSibling);
        var drawer = document.getElementById('mobile-post-meta');
        if (drawer) { drawer.classList.remove('is-open'); }
    }
}

// 移动端顶栏「发布」：先滑出分类与标签面板
function wp_mobile_publish() {
    var drawer = document.getElementById('mobile-post-meta');
    if (drawer && document.body.classList.contains('self-mode') && window.matchMedia('(max-width: 767px)').matches) {
        drawer.classList.add('is-open');
        return;
    }
    wp_publish_now();
}

function wp_mobile_meta_close() {
    var drawer = document.getElementById('mobile-post-meta');
    if (drawer) { drawer.classList.remove('is-open'); }
}

// 移动端发布面板里的纸飞机：同步分类与标签后正式发布
function wp_mobile_meta_publish() {
    wp_apply_publish_settings();
    wp_mobile_meta_close();
    wp_publish_now();
}
document.addEventListener('DOMContentLoaded', function () {
    wp_layout_mobile_post_meta();
    window.addEventListener('resize', wp_layout_mobile_post_meta);
});

// 打开发布设置弹窗
function wp_open_publish() {
    var modal = document.getElementById('publish-modal');
    if (!modal) return;
    // 回填当前值
    var category = document.getElementById('post-category');
    var sel = document.getElementById('publish-category');
    if (category && sel) sel.value = category.value;

    var excerpt = document.getElementById('post-excerpt');
    var exText = document.getElementById('publish-excerpt');
    if (excerpt && exText) exText.value = excerpt.value;

    var cs = document.getElementById('post-comment-status');
    var csSel = document.getElementById('publish-comment-status');
    if (cs && csSel) csSel.value = cs.value;

    wp_publish_access_fill();
    wp_publish_access_toggle();

    // 回填封面图床链接
    var coverHidden = document.getElementById('post-cover');
    var coverUrl = document.getElementById('cover-url-input');
    if (coverHidden && coverUrl) {
        var cv = coverHidden.value || '';
        if (cv && cv.indexOf('http') === 0) {
            coverUrl.value = cv;
        } else {
            coverUrl.value = '';
        }
    }

    modal.style.display = 'flex';
}

function wp_close_publish() {
    var modal = document.getElementById('publish-modal');
    if (modal) modal.style.display = 'none';
}

// 发布设置：阅读权限字段映射与显隐
function wp_publish_access_fields() {
    return [
        ['post-access-password', 'publish-access-password'],
        ['post-access-price', 'publish-access-price'],
        ['post-access-time-start', 'publish-access-time-start'],
        ['post-access-time-end', 'publish-access-time-end'],
        ['post-access-roles', 'publish-access-roles'],
        ['post-access-users', 'publish-access-users']
    ];
}

function wp_publish_access_fill() {
    wp_publish_access_fields().forEach(function (pair) {
        var hidden = document.getElementById(pair[0]);
        var input = document.getElementById(pair[1]);
        if (hidden && input) { input.value = hidden.value || ''; }
    });
}

function wp_publish_access_sync() {
    var typeEl = document.getElementById('publish-access-type');
    var hiddenType = document.getElementById('post-access-type');
    if (typeEl && hiddenType) { hiddenType.value = typeEl.value; }
    wp_publish_access_fields().forEach(function (pair) {
        var hidden = document.getElementById(pair[0]);
        var input = document.getElementById(pair[1]);
        if (hidden && input) { hidden.value = input.value || ''; }
    });
}

function wp_publish_access_toggle() {
    var typeEl = document.getElementById('publish-access-type');
    if (!typeEl) { return; }
    var type = typeEl.value;
    document.querySelectorAll('#publish-modal [data-publish-access]').forEach(function (el) {
        el.style.display = (el.getAttribute('data-publish-access') === type) ? '' : 'none';
    });
}

// 保存草稿
function wp_save_draft() {
    if (document.querySelector('#mobile-post-meta #publish-meta-primary')) {
        wp_apply_publish_settings();
    }
    wp_sync_content();
    var status = document.getElementById('post-status');
    if (status) status.value = 'draft';
    document.getElementById('post-form').submit();
}

// 把发布设置弹窗中的值同步回表单隐藏域（不提交表单）
function wp_apply_publish_settings() {
    wp_sync_cover();

    // 分类
    var sel = document.getElementById('publish-category');
    var cat = document.getElementById('post-category');
    if (sel && cat) cat.value = sel.value;
    wp_build_archive();

    // 摘要
    var exText = document.getElementById('publish-excerpt');
    var excerpt = document.getElementById('post-excerpt');
    if (exText && excerpt) excerpt.value = exText.value;

    // 评论状态
    var csSel = document.getElementById('publish-comment-status');
    var cs = document.getElementById('post-comment-status');
    if (csSel && cs) cs.value = csSel.value;

    wp_publish_access_sync();

    // 标签：重建 hidden
    var container = document.getElementById('post-tags-container');
    if (container) {
        container.innerHTML = '';
        document.querySelectorAll('#publish-tags input[type=checkbox]:checked').forEach(function (cb) {
            var input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'tag_ids[]';
            input.value = cb.value;
            container.appendChild(input);
        });
    }

    // 发布时间
    var pa = document.getElementById('publish-published-at');
    if (pa) {
        var holder = document.getElementById('post-published-at');
        if (!holder) {
            holder = document.createElement('input');
            holder.type = 'hidden';
            holder.name = 'published_at';
            holder.id = 'post-published-at';
            document.getElementById('post-form').appendChild(holder);
        }
        holder.value = pa.value ? pa.value.replace('T', ' ') : '';
    }
}

// 弹窗「保存」：仅保存设置并回到编辑界面，不发布
function wp_save_publish_settings() {
    wp_apply_publish_settings();
    wp_close_publish();
    wp_set_save_state(true);
}

// 封面文件选择预览
document.addEventListener('change', function (e) {
    if (e.target && e.target.id === 'cover-file-input') {
        var file = e.target.files[0];
        var nameEl = document.getElementById('cover-file-name');
        var preview = document.getElementById('publish-cover-preview');
        if (file) {
            if (nameEl) nameEl.textContent = file.name;
            if (preview) {
                var reader = new FileReader();
                reader.onload = function (ev) {
                    preview.src = ev.target.result;
                    preview.style.display = '';
                    wp_show_cover_preview();
                };
                reader.readAsDataURL(file);
            }
        }
    }
});

// 封面图床链接
function wp_apply_cover_url() {
    var urlInput = document.getElementById('cover-url-input');
    var preview = document.getElementById('publish-cover-preview');
    var nameEl = document.getElementById('cover-file-name');
    if (!urlInput || !preview) return;
    var url = urlInput.value.trim();
    if (!url) { wp_alert('请输入图床链接'); return; }
    preview.src = url;
    preview.style.display = '';
    wp_show_cover_preview();
    if (nameEl) nameEl.textContent = '图床链接';
    // 存储到隐藏字段
    var coverHidden = document.getElementById('post-cover');
    if (coverHidden) coverHidden.value = url;
    // 清空文件选择，避免文件上传覆盖链接
    var fileInput = document.getElementById('cover-file-input');
    if (fileInput) fileInput.value = '';
}

// 封面图预览 + 图床链接优先：发布时若填了链接则用链接
function wp_sync_cover() {
    var urlInput = document.getElementById('cover-url-input');
    var coverHidden = document.getElementById('post-cover');
    if (urlInput && urlInput.value.trim() && coverHidden) {
        coverHidden.value = urlInput.value.trim();
    }
}

// 显示封面预览区（选择文件/图床链接后调用）
function wp_show_cover_preview() {
    var wrap = document.getElementById('media-wrap-cover');
    var zone = document.getElementById('upload-zone-cover');
    if (wrap) wrap.style.display = 'block';
    if (zone) zone.classList.add('has-cover');
    wp_close_all_upload_panels();
    wp_build_sidebar_preview();
}

// 封面三点菜单：上传
function wp_media_upload_cover() {
    wp_close_all_media_menus();
    var file = document.getElementById('cover-file-input');
    if (file) file.click();
}

// 封面三点菜单：删除封面
function wp_clear_cover() {
    wp_close_all_media_menus();
    wp_confirm_dialog('确定删除封面图？', function () {
        var hidden = document.getElementById('post-cover');
        if (hidden) hidden.value = '';
        var file = document.getElementById('cover-file-input');
        if (file) file.value = '';
        var preview = document.getElementById('publish-cover-preview');
        if (preview) { preview.removeAttribute('src'); preview.style.display = 'none'; }
        var wrap = document.getElementById('media-wrap-cover');
        if (wrap) wrap.style.display = 'none';
        var zone = document.getElementById('upload-zone-cover');
        if (zone) zone.classList.remove('has-cover');
        wp_close_all_upload_panels();
        var nameEl = document.getElementById('cover-file-name');
        if (nameEl) nameEl.textContent = '';
        var urlInput = document.getElementById('cover-url-input');
        if (urlInput) urlInput.value = '';
        wp_build_sidebar_preview();
    });
}

// ===== 文章历史版本 =====
var wp_post_revisions = [];

function wp_revision_post_id() {
    var input = document.querySelector('#post-form input[name="id"]');
    return input ? parseInt(input.value, 10) || 0 : 0;
}

function wp_revision_request(action, data) {
    var postId = wp_revision_post_id();
    if (!postId) return Promise.reject(new Error('请先保存文章'));
    var fd = new FormData();
    var token = document.querySelector('#post-form input[name="_token"]');
    fd.append('_token', token ? token.value : '');
    fd.append('action', action);
    fd.append('post_id', postId);
    Object.keys(data || {}).forEach(function (key) { fd.append(key, data[key]); });
    return fetch('?page=post_edit&id=' + encodeURIComponent(postId), {
        method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (response) {
        return response.json();
    }).then(function (res) {
        if (!res.ok) throw new Error(res.error || '请求失败');
        return res;
    });
}

function wp_open_revisions() {
    wp_open_modal('revision-modal');
    var list = document.getElementById('revision-list');
    var diff = document.getElementById('revision-diff');
    var compareBtn = document.getElementById('revision-compare-btn');
    var title = document.getElementById('revision-diff-title');
    if (title) title.textContent = '版本差异';
    if (diff) diff.innerHTML = '<p class="outline-empty">请选择两个版本进行对比</p>';
    if (compareBtn) compareBtn.disabled = true;
    if (!wp_revision_post_id()) {
        if (list) list.innerHTML = '<p class="outline-empty">保存文章后即可查看历史版本</p>';
        return;
    }
    if (list) list.innerHTML = '<p class="outline-empty">正在加载...</p>';
    wp_revision_request('revision_list').then(function (res) {
        wp_post_revisions = res.revisions || [];
        wp_render_revision_list();
        if (wp_post_revisions.length >= 2) wp_compare_revisions();
    }).catch(function (err) {
        if (list) list.innerHTML = '<p class="outline-empty">' + wp_esc_html(err.message) + '</p>';
    });
}

function wp_render_revision_list() {
    var list = document.getElementById('revision-list');
    var compareBtn = document.getElementById('revision-compare-btn');
    if (!list) return;
    if (!wp_post_revisions.length) {
        list.innerHTML = '<p class="outline-empty">暂无历史版本，手动保存或发布后会记录在这里</p>';
        if (compareBtn) compareBtn.disabled = true;
        return;
    }
    var html = '';
    wp_post_revisions.forEach(function (revision, index) {
        var id = parseInt(revision.id, 10);
        var title = revision.title || '未命名文章';
        var author = revision.author_name || revision.username || '未知用户';
        var status = revision.status === 'published' ? '已发布' : '草稿';
        html += '<div class="revision-item">' +
            '<input type="radio" name="revision-old" value="' + id + '"' + (index === 1 ? ' checked' : '') + ' title="选为旧版本" aria-label="将版本 ' + id + ' 选为旧版本">' +
            '<input type="radio" name="revision-new" value="' + id + '"' + (index === 0 ? ' checked' : '') + ' title="选为新版本" aria-label="将版本 ' + id + ' 选为新版本">' +
            '<div class="revision-item-info"><strong>#' + id + ' · ' + wp_esc_html(revision.created_at) + '</strong>' +
            '<span class="revision-item-title">' + wp_esc_html(title) + '</span>' +
            '<span class="revision-item-meta">' + status + ' · ' + wp_esc_html(author) + '</span></div></div>';
    });
    list.innerHTML = html;
    if (compareBtn) compareBtn.disabled = wp_post_revisions.length < 2;
    if (wp_post_revisions.length < 2) {
        var diff = document.getElementById('revision-diff');
        if (diff) diff.innerHTML = '<p class="outline-empty">至少需要两个版本才能对比</p>';
    }
}

function wp_compare_revisions() {
    var oldChoice = document.querySelector('#revision-list input[name="revision-old"]:checked');
    var newChoice = document.querySelector('#revision-list input[name="revision-new"]:checked');
    if (!oldChoice || !newChoice || oldChoice.value === newChoice.value) {
        wp_alert('请选择两个不同的版本');
        return;
    }
    var diff = document.getElementById('revision-diff');
    var compareBtn = document.getElementById('revision-compare-btn');
    if (diff) diff.innerHTML = '<p class="outline-empty">正在计算差异...</p>';
    if (compareBtn) compareBtn.disabled = true;
    wp_revision_request('revision_diff', { old_id: oldChoice.value, new_id: newChoice.value }).then(function (res) {
        wp_render_revision_diff(res.diff);
    }).catch(function (err) {
        if (diff) diff.innerHTML = '<p class="outline-empty">' + wp_esc_html(err.message) + '</p>';
    }).finally(function () {
        if (compareBtn) compareBtn.disabled = wp_post_revisions.length < 2;
    });
}

function wp_render_revision_diff(result) {
    var container = document.getElementById('revision-diff');
    var title = document.getElementById('revision-diff-title');
    if (!container || !result) return;
    if (title) {
        title.textContent = '#' + result.old.id + ' → #' + result.new.id + ' · +' + result.additions + ' / -' + result.deletions;
    }
    var html = '';
    if (result.truncated) html += '<p class="revision-truncated">内容较长，本次仅显示前 400 段的对比结果。</p>';
    if (!result.additions && !result.deletions) html += '<p class="revision-no-change">两个版本没有文本差异。</p>';
    (result.changes || []).forEach(function (change) {
        html += '<div class="revision-diff-row ' + change.type + '">' +
            '<span class="revision-line-no">' + (change.old_line || '') + '</span>' +
            '<span class="revision-line-no">' + (change.new_line || '') + '</span>' +
            '<div class="revision-diff-text">' + (change.type === 'add' ? '+ ' : change.type === 'del' ? '− ' : '  ') + wp_esc_html(change.text) + '</div></div>';
    });
    container.innerHTML = html || '<p class="outline-empty">没有可显示的内容</p>';
}

// ===== 标签选择器：点击弹出面板、输入筛选、回车创建 =====
function wp_tags_all() { return (window.WP_ALL_TAGS || []); }

function wp_tags_selected_ids() {
    return Array.prototype.map.call(
        document.querySelectorAll('#publish-tags .tag-chip'),
        function (c) { return String(c.getAttribute('data-id')); }
    );
}

function wp_bind_tag_create() {
    var box = document.getElementById('publish-tags');
    var input = document.getElementById('tag-create-input');
    var panel = document.getElementById('tag-suggest-panel');
    if (!box || !input || !panel) return;

    // 回填已选标签
    (window.WP_SELECTED_TAG_IDS || []).forEach(function (id) {
        var t = wp_tags_all().filter(function (x) { return String(x.id) === String(id); })[0];
        if (t) wp_tag_add(t.id, t.name);
    });

    function render() {
        var q = input.value.trim().toLowerCase();
        var chosen = wp_tags_selected_ids();
        var list = wp_tags_all().filter(function (t) {
            if (chosen.indexOf(String(t.id)) !== -1) return false;
            return q === '' || String(t.name).toLowerCase().indexOf(q) !== -1;
        });
        if (!list.length) {
            panel.innerHTML = '<span class="tag-suggest-empty">' +
                (q ? '没有匹配的标签，按回车创建「' + wp_esc_html(input.value.trim()) + '」' : '暂无标签，输入后按回车创建') +
                '</span>';
        } else {
            panel.innerHTML = list.map(function (t) {
                return '<button type="button" class="tag-suggest-item" data-id="' + t.id + '">' + wp_esc_html(t.name) + '</button>';
            }).join('');
        }
        panel.style.display = 'flex';
    }
    function hide() { panel.style.display = 'none'; }

    input.addEventListener('focus', render);
    input.addEventListener('click', function (e) { e.stopPropagation(); render(); });
    input.addEventListener('input', render);
    input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            var name = input.value.trim();
            if (!name) return;
            // 已有同名标签则直接选中
            var exact = wp_tags_all().filter(function (t) {
                return String(t.name).toLowerCase() === name.toLowerCase();
            })[0];
            if (exact) {
                wp_tag_add(exact.id, exact.name);
                input.value = '';
                hide();
                return;
            }
            var token = document.querySelector('input[name="_token"]');
            var fd = new FormData();
            fd.append('action', 'create_tag');
            fd.append('tag_name', name);
            if (token) fd.append('_token', token.value);
            fetch(window.location.href, {
                method: 'POST',
                body: fd,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            }).then(function (r) { return r.json(); }).then(function (res) {
                if (res.ok) {
                    wp_tags_all().push({ id: res.id, name: res.name });
                    wp_tag_add(res.id, res.name);
                    input.value = '';
                    hide();
                } else {
                    wp_alert(res.error || '创建失败');
                }
            }).catch(function () { wp_alert('创建失败'); });
        } else if (e.key === 'Escape') {
            hide();
        }
    });
    panel.addEventListener('click', function (e) {
        var btn = e.target.closest('.tag-suggest-item');
        if (!btn) return;
        wp_tag_add(btn.getAttribute('data-id'), btn.textContent);
        input.value = '';
        hide();
    });
    box.addEventListener('click', function (e) {
        if (e.target === box) input.focus();
    });
    document.addEventListener('click', function (e) {
        if (!e.target.closest('.tag-picker')) hide();
    });
}

// 添加一个已选标签（内部保留 checkbox，供发布时收集）
function wp_tag_add(id, name) {
    var box = document.getElementById('publish-tags');
    var input = document.getElementById('tag-create-input');
    if (!box || !input) return;
    if (wp_tags_selected_ids().indexOf(String(id)) !== -1) return;
    var chip = document.createElement('span');
    chip.className = 'tag-chip';
    chip.setAttribute('data-id', String(id));
    var cb = document.createElement('input');
    cb.type = 'checkbox';
    cb.value = id;
    cb.checked = true;
    cb.style.display = 'none';
    chip.appendChild(cb);
    chip.appendChild(document.createTextNode(name));
    var rm = document.createElement('button');
    rm.type = 'button';
    rm.className = 'tag-chip-remove';
    rm.setAttribute('aria-label', '移除标签');
    rm.textContent = '×';
    rm.addEventListener('click', function (e) {
        e.stopPropagation();
        chip.remove();
    });
    chip.appendChild(rm);
    box.insertBefore(chip, input);
}

// 兼容旧调用
function wp_add_tag_pill(id, name) { wp_tag_add(id, name); }

// ===== 大纲侧边栏 =====
function wp_toggle_outline() {
    var sidebar = document.getElementById('outline-sidebar');
    if (!sidebar) return;
    var hidden = sidebar.style.display === 'none';
    sidebar.style.display = hidden ? 'flex' : 'none';
    if (hidden) {
        var preview = document.getElementById('preview-body');
        var archive = document.getElementById('archive-body');
        if (preview && preview.style.display !== 'none') {
            wp_build_sidebar_preview();
        } else if (archive && archive.style.display !== 'none') {
            wp_build_archive();
        } else {
            wp_build_outline();
        }
    }
}

// 侧边栏：大纲 / 档案 / 预览 面板切换
function wp_sidebar_show(panel) {
    var outlineBody = document.getElementById('outline-body');
    var archiveBody = document.getElementById('archive-body');
    var previewBody = document.getElementById('preview-body');
    if (!outlineBody || !archiveBody || !previewBody) return;
    outlineBody.style.display = panel === 'outline' ? '' : 'none';
    archiveBody.style.display = panel === 'archive' ? 'block' : 'none';
    previewBody.style.display = panel === 'preview' ? 'block' : 'none';
    ['outline', 'archive', 'preview'].forEach(function (name) {
        var tab = document.getElementById('outline-tab-' + name);
        if (tab) tab.classList.toggle('active', panel === name);
    });
    if (panel === 'archive') wp_build_archive();
    else if (panel === 'preview') wp_build_sidebar_preview();
    else wp_build_outline();
}

// 档案：标题与字数（去空白后统计）
function wp_build_archive() {
    var titleEl = document.getElementById('archive-title');
    var wordsEl = document.getElementById('archive-words');
    var titleInput = document.getElementById('post-title-input');
    if (titleEl) {
        var title = titleInput ? titleInput.value.trim() : '';
        titleEl.textContent = title || '未命名文章';
    }
    var text = '';
    if (wp_current_mode === 'rich') {
        var rich = document.getElementById('rich-editor');
        if (rich) text = rich.innerText || rich.textContent || '';
    } else {
        var src = document.getElementById('source-editor');
        if (src) text = src.value || '';
    }
    if (wordsEl) wordsEl.textContent = text.replace(/\s+/g, '').length + ' 字';
    var archiveCategory = document.getElementById('archive-category');
    var categoryInput = document.getElementById('post-category');
    var categorySelect = document.getElementById('publish-category');
    if (archiveCategory) {
        var categoryName = '—';
        var categoryId = categoryInput ? categoryInput.value : '';
        if (categorySelect && categoryId && categoryId !== '0') {
            var option = Array.prototype.find.call(categorySelect.options, function (item) { return item.value === categoryId; });
            if (option) categoryName = option.textContent;
        }
        archiveCategory.textContent = categoryName;
    }
}

// 预览：标题、封面与当前正文，输入时实时更新
function wp_build_sidebar_preview() {
    var body = document.getElementById('preview-body');
    var article = document.getElementById('sidebar-preview-article');
    if (!body || !article || body.style.display === 'none') return;
    var titleInput = document.getElementById('post-title-input');
    var title = titleInput ? titleInput.value.trim() : '';
    var html = '<h1 class="sidebar-preview-title">' + wp_esc_html(title || '未命名文章') + '</h1>';
    var cover = document.getElementById('publish-cover-preview');
    var coverSrc = cover && cover.style.display !== 'none' ? (cover.getAttribute('src') || '') : '';
    if (coverSrc) {
        html += '<img class="sidebar-preview-cover" src="' + wp_esc_html(cover.src || coverSrc) + '" alt="">';
    }
    var content = '';
    if (wp_current_mode === 'rich') {
        content = wp_get_clean_rich_html();
    } else {
        var src = document.getElementById('source-editor');
        var text = src ? src.value : '';
        if (wp_current_mode === 'markdown') content = wp_preview_markdown(text);
        else if (wp_current_mode === 'bbcode') content = wp_preview_bbcode(text);
        else content = wp_preview_yitext(text);
    }
    html += '<div class="sidebar-preview-content">' + (content.trim() || '<p class="sidebar-preview-empty">暂无正文内容</p>') + '</div>';
    article.innerHTML = html;
}

// 写作侧边栏位置：left / right（左右）与 top / bottom（上下），本地记住选择
function wp_outline_pos() {
    var layout = document.querySelector('.post-editor-layout');
    if (!layout) return 'right';
    if (layout.classList.contains('outline-left')) return 'left';
    if (layout.classList.contains('outline-top')) return 'top';
    if (layout.classList.contains('outline-bottom')) return 'bottom';
    return 'right';
}

function wp_apply_outline_pos(pos) {
    var layout = document.querySelector('.post-editor-layout');
    if (!layout) return;
    layout.classList.remove('outline-left', 'outline-top', 'outline-bottom');
    if (pos !== 'right') layout.classList.add('outline-' + pos);
    try {
        localStorage.setItem('wp_outline_pos', pos);
        if (pos === 'left' || pos === 'right') localStorage.setItem('wp_outline_h', pos);
    } catch (e) { /* 忽略隐私模式限制 */ }
}

// 左右往返：左右互换；当前是上下布局时，回到上次的左右位置（默认右侧）
function wp_toggle_outline_side() {
    var pos = wp_outline_pos();
    if (pos === 'top' || pos === 'bottom') {
        var h = 'right';
        try { h = localStorage.getItem('wp_outline_h') || 'right'; } catch (e) { /* 忽略 */ }
        wp_apply_outline_pos(h);
        return;
    }
    wp_apply_outline_pos(pos === 'left' ? 'right' : 'left');
}

// 上下往返：上下互换；当前是左右布局时先移到下方
function wp_toggle_outline_vertical() {
    var pos = wp_outline_pos();
    wp_apply_outline_pos(pos === 'top' ? 'bottom' : pos === 'bottom' ? 'top' : 'bottom');
}

function wp_apply_outline_width(width, persist) {
    var sidebar = document.getElementById('outline-sidebar');
    if (!sidebar) return;
    width = Math.max(220, Math.min(600, parseInt(width, 10) || 260));
    sidebar.style.setProperty('--outline-width', width + 'px');
    if (persist !== false) {
        try { localStorage.setItem('wp_outline_width', String(width)); } catch (e) { /* 忽略隐私模式限制 */ }
    }
}

function wp_init_outline_resizer() {
    var handle = document.getElementById('outline-resizer');
    var sidebar = document.getElementById('outline-sidebar');
    if (!handle || !sidebar) return;
    handle.addEventListener('pointerdown', function (e) {
        if (e.button !== 0 || ['top', 'bottom'].indexOf(wp_outline_pos()) !== -1) return;
        e.preventDefault();
        var startX = e.clientX;
        var startWidth = sidebar.getBoundingClientRect().width;
        var pos = wp_outline_pos();
        handle.setPointerCapture(e.pointerId);
        document.body.classList.add('outline-resizing');

        function onMove(moveEvent) {
            var delta = moveEvent.clientX - startX;
            wp_apply_outline_width(startWidth + (pos === 'left' ? delta : -delta), false);
        }
        function onEnd(upEvent) {
            handle.removeEventListener('pointermove', onMove);
            handle.removeEventListener('pointerup', onEnd);
            handle.removeEventListener('pointercancel', onEnd);
            if (handle.hasPointerCapture(upEvent.pointerId)) handle.releasePointerCapture(upEvent.pointerId);
            document.body.classList.remove('outline-resizing');
            wp_apply_outline_width(sidebar.getBoundingClientRect().width);
        }
        handle.addEventListener('pointermove', onMove);
        handle.addEventListener('pointerup', onEnd);
        handle.addEventListener('pointercancel', onEnd);
    });
}

document.addEventListener('DOMContentLoaded', function () {
    var width = 260;
    try {
        var pos = localStorage.getItem('wp_outline_pos');
        if (!pos) pos = localStorage.getItem('wp_outline_side') === 'left' ? 'left' : 'right';
        wp_apply_outline_pos(pos);
        width = localStorage.getItem('wp_outline_width') || 260;
    } catch (e) { /* 忽略隐私模式限制 */ }
    wp_apply_outline_width(width, false);
    wp_init_outline_resizer();
});

function wp_build_outline() {
    var body = document.getElementById('outline-body');
    if (!body) return;
    var html = '';
    var headings = [];
    if (wp_current_mode === 'rich') {
        var rich = document.getElementById('rich-editor');
        if (rich) {
            rich.querySelectorAll('h1,h2,h3,h4').forEach(function (h) {
                headings.push({ level: parseInt(h.tagName.substring(1), 10), text: h.textContent.trim() });
            });
        }
    } else {
        // 源码模式：按当前语法解析标题
        var md = document.getElementById('source-editor');
        if (md) {
            md.value.split('\n').forEach(function (line) {
                var t = line.trim();
                var m;
                if (wp_current_mode === 'yitext') {
                    var map = { yi:1, er:2, san:3, si:4, wu:5, liu:6 };
                    if ((m = t.match(/^(yi|er|san|si|wu|liu)\s+(.+)$/))) {
                        headings.push({ level: map[m[1]], text: m[2].trim() });
                    }
                } else if (wp_current_mode === 'bbcode') {
                    // bbcode 无标题语法，跳过
                } else {
                    if ((m = t.match(/^(#{1,6})\s+(.*)/))) {
                        headings.push({ level: m[1].length, text: m[2].trim() });
                    }
                }
            });
        }
    }

    if (headings.length === 0) {
        html = '<p class="outline-empty">暂无标题</p>';
    } else {
        headings.forEach(function (h) {
            html += '<a href="javascript:;" class="outline-item outline-lv' + h.level + '" onclick="wp_scroll_to_heading(this)" data-text="' + h.text.replace(/"/g, '&quot;') + '">' + h.text + '</a>';
        });
    }
    body.innerHTML = html;
}

function wp_scroll_to_heading(el) {
    var text = el.getAttribute('data-text');
    if (wp_current_mode === 'rich') {
        var rich = document.getElementById('rich-editor');
        if (rich) {
            rich.querySelectorAll('h1,h2,h3,h4').forEach(function (h) {
                if (h.textContent.trim() === text) {
                    h.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            });
        }
    } else {
        var src = document.getElementById('source-editor');
        if (src) {
            var lines = src.value.split('\n');
            for (var i = 0; i < lines.length; i++) {
                if (lines[i].indexOf(text) !== -1) {
                    var pos = lines.slice(0, i).join('\n').length;
                    src.focus();
                    src.setSelectionRange(pos, pos);
                    src.blur();
                    src.focus();
                    break;
                }
            }
        }
    }
}

// 监听正文变化，实时刷新大纲与预览
// ===== 自定义下拉选择框（美化所有 select） =====
function wp_init_custom_selects(scope) {
    scope = scope || document;
    var selects = scope.querySelectorAll('select');
    selects.forEach(function (sel) {
        var wrap = sel.closest('.wp-select');
        // 已增强（有自定义下拉展示层）则跳过；仅有 .wp-select 外壳的继续增强
        if (wrap && wrap.querySelector('.wp-select-display')) return;
        wp_build_custom_select(sel, wrap || null);
    });
}

function wp_build_custom_select(sel, existingWrap) {
    var wrap = existingWrap || document.createElement('div');
    if (!existingWrap) {
        wrap.className = 'wp-select';
        sel.parentNode.insertBefore(wrap, sel);
    }
    wrap.appendChild(sel);

    var display = document.createElement('div');
    display.className = 'wp-select-display';
    var text = document.createElement('span');
    text.className = 'wp-select-text';
    var caret = document.createElement('span');
    caret.className = 'wp-select-caret';
    caret.innerHTML = '<svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M7 10l5 5 5-5z"/></svg>';
    display.appendChild(text);
    display.appendChild(caret);
    wrap.appendChild(display);

    var dropdown = document.createElement('div');
    dropdown.className = 'wp-select-dropdown';
    wrap.appendChild(dropdown);

    var options = Array.prototype.slice.call(sel.options);
    var withSearch = options.length > 6;
    var searchInput = null;
    if (withSearch) {
        var searchWrap = document.createElement('div');
        searchWrap.className = 'wp-select-search';
        searchInput = document.createElement('input');
        searchInput.type = 'text';
        searchInput.placeholder = '输入关键词搜索';
        searchWrap.appendChild(searchInput);
        dropdown.appendChild(searchWrap);
    }
    var list = document.createElement('div');
    list.className = 'wp-select-list';
    dropdown.appendChild(list);

    function renderList(filter) {
        list.innerHTML = '';
        var f = (filter || '').trim().toLowerCase();
        var shown = 0;
        options.forEach(function (opt) {
            if (opt.value === '' && opt.textContent.trim() === '') return; // 跳过空选项占位？保留以便显示
            if (f && opt.textContent.toLowerCase().indexOf(f) === -1) return;
            shown++;
            var item = document.createElement('div');
            item.className = 'wp-select-option' + (opt.selected ? ' selected' : '');
            item.setAttribute('data-value', opt.value);
            var label = document.createElement('span');
            label.textContent = opt.textContent;
            item.appendChild(label);
            if (opt.selected) {
                var check = document.createElement('span');
                check.className = 'wp-check';
                check.innerHTML = '<svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M9 16.2l-3.5-3.5L4 14.2l5 5 11-11-1.4-1.4z"/></svg>';
                item.appendChild(check);
            }
            item.addEventListener('click', function () {
                sel.value = opt.value;
                sel.dispatchEvent(new Event('change', { bubbles: true }));
                syncText();
                closeDropdown();
            });
            list.appendChild(item);
        });
        if (shown === 0) {
            var empty = document.createElement('div');
            empty.className = 'wp-select-empty';
            empty.textContent = '无匹配项';
            list.appendChild(empty);
        }
    }

    function syncText() {
        var opt = sel.options[sel.selectedIndex];
        // data-short 用于显示更短的文案（如「全部分类」显示为「分类」）
        var short = opt && opt.dataset ? opt.dataset.short : '';
        text.textContent = opt ? (short || opt.textContent) : '';
        // 高亮更新
        list.querySelectorAll('.wp-select-option').forEach(function (it) {
            var selected = it.getAttribute('data-value') === String(sel.value);
            it.classList.toggle('selected', selected);
            var existing = it.querySelector('.wp-check');
            if (selected && !existing) {
                var check = document.createElement('span');
                check.className = 'wp-check';
                check.innerHTML = '<svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M9 16.2l-3.5-3.5L4 14.2l5 5 11-11-1.4-1.4z"/></svg>';
                it.appendChild(check);
            } else if (!selected && existing) {
                existing.remove();
            }
        });
    }

    // 面板处于可滚动容器（如移动端筛选条的横向滚动表头）时，祖先的 overflow 会把下拉裁掉，
    // 这类情况改用固定定位浮层，脱离裁剪后再按显示区位置摆正
    var floatMode = false;

    function needsFloat(node) {
        var el = node.parentNode;
        while (el && el !== document.body) {
            var cs = window.getComputedStyle(el);
            if ((cs.overflowX && cs.overflowX !== 'visible') || (cs.overflowY && cs.overflowY !== 'visible')) {
                return true;
            }
            el = el.parentNode;
        }
        return false;
    }

    function placeFloatingDropdown() {
        if (!floatMode) return;
        var anchor = display.getBoundingClientRect();
        var gap = 4;
        var margin = 8;
        var below = window.innerHeight - anchor.bottom - gap - margin;
        var above = anchor.top - gap - margin;
        var wanted = Math.min(280, dropdown.scrollHeight || 280);
        var openUp = below < wanted && above > below;
        var maxH = Math.max(140, Math.min(280, openUp ? above : below));
        dropdown.style.position = 'fixed';
        dropdown.style.right = 'auto';
        dropdown.style.width = 'auto';
        // 面板至少要比显示区宽一些，保证选项文案单行显示、不被逐字换行
        dropdown.style.minWidth = Math.max(132, Math.round(anchor.width)) + 'px';
        dropdown.style.maxWidth = (window.innerWidth - margin * 2) + 'px';
        dropdown.style.maxHeight = maxH + 'px';
        dropdown.style.left = Math.round(anchor.left) + 'px';
        if (openUp) {
            dropdown.style.top = 'auto';
            dropdown.style.bottom = (window.innerHeight - anchor.top + gap) + 'px';
        } else {
            dropdown.style.bottom = 'auto';
            dropdown.style.top = (anchor.bottom + gap) + 'px';
        }
        // 按实测宽度把面板收进视口内
        var wide = dropdown.getBoundingClientRect().width;
        var clamped = Math.min(Math.max(margin, anchor.left), Math.max(margin, window.innerWidth - wide - margin));
        dropdown.style.left = Math.round(clamped) + 'px';
    }

    function resetFloatingDropdown() {
        dropdown.style.position = '';
        dropdown.style.left = '';
        dropdown.style.right = '';
        dropdown.style.top = '';
        dropdown.style.bottom = '';
        dropdown.style.width = '';
        dropdown.style.minWidth = '';
        dropdown.style.maxWidth = '';
        dropdown.style.maxHeight = '';
    }

    // 非浮层场景：面板比显示区宽时靠右对齐，避免右侧超出视口
    function clampDropdownInViewport() {
        dropdown.style.left = '';
        dropdown.style.right = '';
        if (dropdown.getBoundingClientRect().right > window.innerWidth - 8) {
            dropdown.style.left = 'auto';
            dropdown.style.right = '0';
        }
    }

    function openDropdown() {
        closeAllSelects();
        floatMode = needsFloat(wrap);
        resetFloatingDropdown();
        wrap.classList.add('open');
        renderList(searchInput ? searchInput.value : '');
        if (floatMode) { placeFloatingDropdown(); } else { clampDropdownInViewport(); }
        if (searchInput) { setTimeout(function () { searchInput.focus(); }, 0); }
    }
    function closeDropdown() {
        wrap.classList.remove('open');
        resetFloatingDropdown();
        floatMode = false;
    }
    // 页面滚动或容器横向滚动时同步浮层位置
    wrap.wpPlaceDropdown = placeFloatingDropdown;

    display.addEventListener('click', function (e) {
        e.stopPropagation();
        if (wrap.classList.contains('open')) closeDropdown(); else openDropdown();
    });
    if (searchInput) {
        searchInput.addEventListener('click', function (e) { e.stopPropagation(); });
        searchInput.addEventListener('input', function () { renderList(searchInput.value); });
    }
    dropdown.addEventListener('click', function (e) { e.stopPropagation(); });

    sel.addEventListener('change', syncText);
    syncText();
}

function closeAllSelects() {
    document.querySelectorAll('.wp-select.open').forEach(function (s) { s.classList.remove('open'); });
}
// 固定定位的下拉浮层：页面或筛选条滚动时跟随显示区重新定位
function wp_reposition_open_selects() {
    document.querySelectorAll('.wp-select.open').forEach(function (s) {
        if (typeof s.wpPlaceDropdown === 'function') { s.wpPlaceDropdown(); }
    });
}
document.addEventListener('scroll', wp_reposition_open_selects, true);
window.addEventListener('resize', wp_reposition_open_selects);
document.addEventListener('click', closeAllSelects);
document.addEventListener('click', function (e) {
    if (e.target.closest('.media-dots-menu') || e.target.closest('.media-dots-btn')) return;
    wp_close_all_media_menus();
});

// 工具栏按钮不抢走正文焦点，避免插入位置跳回开头
document.addEventListener('mousedown', function (e) {
    if (e.target.closest('.editor-body-wrap .toolbar button, .editor-body-wrap .emoji-panel button, .editor-body-wrap .color-panel button, .editor-body-wrap .color-panel label, .editor-body-wrap .size-panel button')) {
        e.preventDefault();
    }
});

document.addEventListener('DOMContentLoaded', function () {
    wp_bind_tag_create();
    wp_init_custom_selects();
    var contentType = document.getElementById('post-content-type');
    if (contentType) {
        var initialMode = contentType.value === 'html' ? 'rich' : contentType.value;
        if (['rich', 'markdown', 'bbcode', 'yitext'].indexOf(initialMode) !== -1) {
            wp_current_mode = initialMode;
            wp_update_editor_mode_label(initialMode);
        }
    }
    var rich = document.getElementById('rich-editor');
    if (rich) {
        ['mouseup', 'keyup', 'input'].forEach(function (eventName) {
            rich.addEventListener(eventName, wp_remember_editor_selection);
        });
        rich.addEventListener('keydown', function (e) {
            // 时间线：空行再按回车 → 退出时间线（同列表的双回车退出）
            if (e.key !== 'Enter' || e.shiftKey) return;
            var sel = window.getSelection();
            if (!sel || !sel.rangeCount) return;
            var range = sel.getRangeAt(0);
            if (!range.collapsed) return;
            var node = range.startContainer;
            var host = node.nodeType === 1 ? node : node.parentElement;
            var tl = host ? host.closest('.wp-tl') : null;
            if (!tl) return;
            var block = wp_timeline_current_block(node);
            if (block && wp_block_is_empty(block)) {
                e.preventDefault();
                wp_exit_timeline(tl, block);
            }
        });
        rich.addEventListener('input', function () {
            var sidebar = document.getElementById('outline-sidebar');
            if (sidebar && sidebar.style.display !== 'none') {
                wp_build_outline();
                wp_build_archive();
            }
        });
        rich.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-code-action]');
            if (!btn) return;
            e.preventDefault();
            var block = btn.closest('.wp-code-block');
            if (!block) return;
            if (btn.getAttribute('data-code-action') === 'remove') {
                block.remove();
                return;
            }
            var code = block.querySelector('code');
            var text = code ? code.innerText : '';
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text);
            }
            btn.classList.add('copied');
            setTimeout(function () { btn.classList.remove('copied'); }, 1000);
        });
        rich.addEventListener('change', function (e) {
            var lang = e.target.closest('.wp-code-lang');
            if (!lang) return;
            var code = lang.closest('.wp-code-block').querySelector('code');
            code.className = lang.value ? 'language-' + lang.value : '';
        });
    }
    var src = document.getElementById('source-editor');
    if (src) {
        src.addEventListener('input', function () {
            var split = document.getElementById('source-split');
            if (split && split.classList.contains('split')) {
                wp_refresh_preview();
            }
            var sidebar = document.getElementById('outline-sidebar');
            if (sidebar && sidebar.style.display !== 'none') {
                wp_build_outline();
                wp_build_archive();
            }
        });
    }

    // 自动保存草稿（仅文章编辑页，每 30 秒静默保存）
    wp_init_autosave();
});

// ===== 自动保存草稿 =====
function wp_init_autosave() {
    var form = document.getElementById('post-form');
    var titleInput = document.getElementById('post-title-input');
    if (!form || !titleInput) return;

    var lastSaved = '';
    setInterval(function () {
        // 只有内容变化才保存
        wp_sync_content();
        var title = titleInput.value.trim();
        var content = document.getElementById('post-content').value;
        var snapshot = title + '|' + content;
        if (snapshot === lastSaved || title === '') return;

        var token = form.querySelector('input[name="_token"]');
        var idInput = form.querySelector('input[name="id"]');
        var ctInput = document.getElementById('post-content-type');

        var fd = new FormData();
        fd.append('action', 'autosave');
        fd.append('title', title);
        fd.append('content', content);
        fd.append('content_type', ctInput ? ctInput.value : 'html');
        fd.append('id', idInput ? idInput.value : '0');
        if (token) fd.append('_token', token.value);

        fetch(window.location.href, {
            method: 'POST', body: fd,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) { return r.json(); }).then(function (res) {
            if (res.ok) {
                lastSaved = snapshot;
                wp_set_save_state(false);
                // 如果是新文章自动保存，更新隐藏 id
                if (res.id && idInput && idInput.value === '0') {
                    idInput.value = res.id;
                }
            }
        }).catch(function () {});
    }, 30000);
}

// ===== 标题面板 =====
function wp_close_text_spacing_panels() {
    ['line-height-panel', 'letter-spacing-panel'].forEach(function (id) {
        var panel = document.getElementById(id);
        if (panel) panel.style.display = 'none';
    });
}

function wp_toggle_heading_panel() {
    var panel = document.getElementById('heading-panel');
    if (!panel) return;
    panel.style.display = panel.style.display === 'none' ? 'flex' : 'none';
    // 关闭插入面板
    var ip = document.getElementById('insert-panel');
    if (ip) ip.style.display = 'none';
    var ep = document.getElementById('emoji-panel');
    if (ep) ep.style.display = 'none';
    wp_close_text_spacing_panels();
}

function wp_toggle_text_spacing_panel(type) {
    var panel = document.getElementById(type + '-panel');
    if (!panel) return;
    var show = panel.style.display === 'none';
    wp_close_text_spacing_panels();
    ['heading-panel', 'insert-panel', 'emoji-panel', 'color-panel', 'size-panel'].forEach(function (id) {
        var other = document.getElementById(id);
        if (other) other.style.display = 'none';
    });
    if (show) panel.style.display = 'flex';
}

function wp_editor_blocks_in_range(range, rich) {
    var selector = 'p,div,h1,h2,h3,h4,h5,h6,li,blockquote,pre';
    var blocks = [];
    function addBlock(node) {
        var element = node && node.nodeType === Node.ELEMENT_NODE ? node : node && node.parentElement;
        var block = element ? element.closest(selector) : null;
        if (block && block !== rich && rich.contains(block) && blocks.indexOf(block) === -1) blocks.push(block);
    }
    if (range.collapsed) {
        addBlock(range.startContainer);
        return blocks;
    }
    var walker = document.createTreeWalker(rich, NodeFilter.SHOW_TEXT);
    var node;
    while ((node = walker.nextNode())) {
        if (range.intersectsNode(node)) addBlock(node);
    }
    if (!blocks.length) addBlock(range.startContainer);
    return blocks;
}

function wp_apply_source_style(property, value) {
    var source = document.getElementById('source-editor');
    if (!source) return;
    var start = source.selectionStart;
    var end = source.selectionEnd;
    var prefix = '<span style="' + property + ':' + value + ';">';
    var suffix = '</span>';
    var selected = source.value.substring(start, end);
    source.value = source.value.substring(0, start) + prefix + selected + suffix + source.value.substring(end);
    source.focus();
    source.setSelectionRange(start + prefix.length, start + prefix.length + selected.length);
    source.dispatchEvent(new Event('input', { bubbles: true }));
}

function wp_set_line_height(value) {
    if (wp_current_mode !== 'rich') {
        wp_apply_source_style('line-height', value);
    } else {
        var rich = document.getElementById('rich-editor');
        if (!rich) return;
        var range = wp_restore_editor_selection();
        var blocks = wp_editor_blocks_in_range(range, rich);
        if (!blocks.length) {
            document.execCommand('formatBlock', false, 'p');
            var selection = window.getSelection();
            if (selection.rangeCount) blocks = wp_editor_blocks_in_range(selection.getRangeAt(0), rich);
        }
        blocks.forEach(function (block) { block.style.lineHeight = value; });
        rich.dispatchEvent(new Event('input', { bubbles: true }));
        wp_remember_editor_selection();
    }
    var panel = document.getElementById('line-height-panel');
    if (panel) panel.style.display = 'none';
}

function wp_set_letter_spacing(value) {
    if (wp_current_mode !== 'rich') {
        wp_apply_source_style('letter-spacing', value + 'px');
    } else {
        var rich = document.getElementById('rich-editor');
        if (!rich) return;
        var range = wp_restore_editor_selection();
        if (range.collapsed) {
            var blocks = wp_editor_blocks_in_range(range, rich);
            if (!blocks.length) {
                document.execCommand('formatBlock', false, 'p');
                var selection = window.getSelection();
                if (selection.rangeCount) blocks = wp_editor_blocks_in_range(selection.getRangeAt(0), rich);
            }
            blocks.forEach(function (block) { block.style.letterSpacing = value + 'px'; });
        } else {
            var parts = [];
            var walker = document.createTreeWalker(rich, NodeFilter.SHOW_TEXT);
            var node;
            while ((node = walker.nextNode())) {
                if (!range.intersectsNode(node)) continue;
                var start = node === range.startContainer ? range.startOffset : 0;
                var end = node === range.endContainer ? range.endOffset : node.length;
                if (end > start) parts.push({ node: node, start: start, end: end });
            }
            parts.forEach(function (part) {
                var selected = document.createRange();
                selected.setStart(part.node, part.start);
                selected.setEnd(part.node, part.end);
                var span = document.createElement('span');
                span.style.letterSpacing = value + 'px';
                selected.surroundContents(span);
            });
        }
        rich.dispatchEvent(new Event('input', { bubbles: true }));
        wp_remember_editor_selection();
    }
    var panel = document.getElementById('letter-spacing-panel');
    if (panel) panel.style.display = 'none';
}

function wp_set_heading(level) {
    if (wp_current_mode === 'rich') {
        var rich = document.getElementById('rich-editor');
        if (rich) {
            rich.focus();
            document.execCommand('formatBlock', false, '<h' + level + '>');
        }
    } else {
        // 源码模式：根据语法插入对应标题标记
        var src = document.getElementById('source-editor');
        if (src) {
            var marker = '';
            if (wp_current_mode === 'markdown') marker = '#'.repeat(level) + ' ';
            else if (wp_current_mode === 'yitext') {
                var names = ['yi','er','san','si','wu','liu','qi','ba','jiu','shi'];
                marker = (names[level-1] || 'yi') + ' ';
            }
            wp_insert_text(marker);
        }
    }
    var panel = document.getElementById('heading-panel');
    if (panel) panel.style.display = 'none';
}

// ===== 链接/图片内置面板 =====
var wp_url_panel_type = 'link';

// ===== 代码块 / 折叠 =====
function wp_open_code_panel() {
    if (wp_current_mode === 'rich') {
        wp_insert_inline_code();
        return;
    }
    var panel = document.getElementById('code-panel');
    if (!panel) return;
    document.getElementById('code-lang-input').value = '';
    document.getElementById('code-content-input').value = '';
    panel.style.display = 'flex';
    document.getElementById('code-content-input').focus();
}

function wp_insert_inline_code() {
    var id = 'code' + Date.now();
    var langs = ['', 'php', 'javascript', 'html', 'css', 'python', 'java', 'sql', 'bash', 'json'];
    var options = '';
    langs.forEach(function (lang) {
        options += '<option value="' + lang + '">' + (lang || '无') + '</option>';
    });
    var html = '<div class="wp-code-block" contenteditable="false" data-code-id="' + id + '">' +
        '<div class="wp-code-block__bar">' +
        '<select class="wp-code-lang" title="代码语言">' + options + '</select>' +
        '<span class="wp-code-block__spacer"></span>' +
        '<button type="button" class="wp-code-action" data-code-action="copy" title="复制代码">' +
        '<svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M16 1H4a2 2 0 0 0-2 2v14h2V3h12V1zm3 4H8a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h11a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2zm0 16H8V7h11v14z"/></svg>' +
        '</button>' +
        '<button type="button" class="wp-code-action" data-code-action="remove" title="删除代码块">×</button>' +
        '</div><pre><code contenteditable="true"><br></code></pre></div><p><br></p>';
    wp_insert_text(html);
    var rich = document.getElementById('rich-editor');
    var block = rich ? rich.querySelector('[data-code-id="' + id + '"]') : null;
    if (block) {
        wp_init_custom_selects(block);
        var code = block.querySelector('code');
        var range = document.createRange();
        range.setStart(code, 0);
        range.collapse(true);
        var sel = window.getSelection();
        sel.removeAllRanges();
        sel.addRange(range);
        wp_remember_editor_selection();
    }
}
function wp_close_code_panel() {
    var panel = document.getElementById('code-panel');
    if (panel) panel.style.display = 'none';
}
function wp_confirm_code_panel() {
    var lang = document.getElementById('code-lang-input').value.trim();
    var code = document.getElementById('code-content-input').value;
    if (wp_current_mode === 'rich') {
        var html = '<pre><code' + (lang ? ' class="language-' + lang + '"' : '') + '>' + wp_esc(code) + '</code></pre>';
        wp_insert_text(html);
    } else {
        var marker = '';
        if (wp_current_mode === 'markdown') marker = '```' + lang + '\n' + code + '\n```';
        else if (wp_current_mode === 'bbcode') marker = '[code' + (lang ? '=' + lang : '') + ']' + code + '[/code]';
        else if (wp_current_mode === 'yitext') marker = 'dmk ' + lang + '\n' + code + '\ndmk';
        wp_insert_text(marker);
    }
    wp_close_code_panel();
}

function wp_insert_collapse() {
    if (wp_current_mode === 'rich') {
        var id = 'fold' + Date.now();
        var html = '<details class="wp-fold-block" id="' + id + '" open>' +
            '<summary>点击展开</summary>' +
            '<div class="wp-fold-content"><p><br></p></div></details><p><br></p>';
        wp_insert_text(html);
        var content = document.querySelector('#' + id + ' .wp-fold-content p');
        if (content) {
            var range = document.createRange();
            range.setStart(content, 0);
            range.collapse(true);
            var sel = window.getSelection();
            sel.removeAllRanges();
            sel.addRange(range);
            wp_remember_editor_selection();
        }
    } else {
        var marker = '';
        if (wp_current_mode === 'markdown') marker = '<details>\n<summary>点击展开</summary>\n\n折叠内容\n\n</details>';
        else if (wp_current_mode === 'bbcode') marker = '[quote]折叠内容[/quote]';
        else if (wp_current_mode === 'yitext') marker = 'zd 点击展开\n折叠内容\nzd';
        wp_insert_text(marker);
    }
}

// ===== 链接块：二级面板 + 卡片插入 =====
var wp_link_card_style = 'mini';

function wp_toggle_link_panel() {
    var panel = document.getElementById('link-style-panel');
    if (!panel) { return; }
    var willOpen = panel.style.display === 'none' || panel.style.display === '';
    ['emoji-panel', 'insert-panel'].forEach(function (id) {
        var other = document.getElementById(id);
        if (other) { other.style.display = 'none'; }
    });
    panel.style.display = willOpen ? 'flex' : 'none';
}

function wp_choose_link_style(style) {
    var panel = document.getElementById('link-style-panel');
    if (panel) { panel.style.display = 'none'; }
    if (style === 'plain') {
        wp_open_link_panel();
        return;
    }
    wp_link_card_style = style;
    var titles = { mini: '链接小模块', row: '链接大模块', grid: '链接超大模块' };
    var title = document.getElementById('link-card-title');
    if (title) { title.textContent = titles[style] || '链接模块'; }
    ['link-card-img', 'link-card-name', 'link-card-desc', 'link-card-url'].forEach(function (id) {
        var el = document.getElementById(id);
        if (el) { el.value = ''; }
    });
    var target = document.getElementById('link-card-target');
    if (target) { target.value = '_blank'; }
    wp_open_modal('link-card-panel');
    var imgInput = document.getElementById('link-card-img');
    if (imgInput) { imgInput.focus(); }
}

function wp_confirm_link_card() {
    var style = wp_link_card_style;
    var img = (document.getElementById('link-card-img').value || '').trim();
    var name = (document.getElementById('link-card-name').value || '').trim();
    var desc = (document.getElementById('link-card-desc').value || '').trim();
    var link = (document.getElementById('link-card-url').value || '').trim();
    var target = document.getElementById('link-card-target').value === '_self' ? '_self' : '_blank';

    if (name === '') { wp_alert('请填写名称。'); return; }
    if (link === '') { wp_alert('请填写链接地址。'); return; }

    // 非富文本模式退化为普通链接标记
    if (wp_current_mode !== 'rich') {
        var marker = '';
        if (wp_current_mode === 'markdown') { marker = '[' + name + '](' + link + ')'; }
        else if (wp_current_mode === 'bbcode') { marker = '[url=' + link + ']' + name + '[/url]'; }
        else { marker = name + ' ' + link; }
        wp_insert_text(marker);
        wp_close_modal('link-card-panel');
        return;
    }

    var escAttr = function (s) { return wp_esc_html(s).replace(/"/g, '&quot;'); };
    var arrow = '<svg class="wp-linkcard-arrow" viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><path fill="currentColor" d="M14 3h7v7h-2V6.41l-9.29 9.3-1.42-1.42 9.3-9.29H14V3zM5 5h6v2H7v10h10v-4h2v6H5V5z"/></svg>';
    var linkTarget = target === '_blank' ? ' target="_blank" rel="noopener"' : '';
    var media = img !== ''
        ? '<span class="wp-linkcard-media"><img src="' + escAttr(img) + '" alt=""></span>'
        : '';
    var nameHtml = wp_esc_html(name);
    var descHtml = desc !== '' ? '<span class="wp-linkcard-desc">' + wp_esc_html(desc) + '</span>' : '';
    var href = ' href="' + escAttr(link) + '"' + linkTarget;
    var html = '';

    if (style === 'mini') {
        html = '<a class="wp-linkcard wp-linkcard-mini"' + href + '>' + media +
            '<span class="wp-linkcard-name">' + nameHtml + '</span>' + arrow + '</a>';
    } else if (style === 'row') {
        html = '<a class="wp-linkcard wp-linkcard-row"' + href + '>' + media +
            '<span class="wp-linkcard-body"><strong class="wp-linkcard-name">' + nameHtml + '</strong>' + descHtml + '</span>' +
            arrow + '</a>';
    } else {
        html = '<a class="wp-linkcard wp-linkcard-grid"' + href + '>' + media +
            '<span class="wp-linkcard-body"><strong class="wp-linkcard-name">' + nameHtml + '</strong>' + descHtml + '</span></a>';
    }

    wp_insert_text(html + '<p><br></p>');
    wp_close_modal('link-card-panel');
}

function wp_open_link_panel() {
    wp_url_panel_type = 'link';
    var panel = document.getElementById('url-panel');
    var title = document.getElementById('url-panel-title');
    var label = document.getElementById('url-panel-label');
    var textGroup = document.getElementById('url-panel-text-group');
    var input = document.getElementById('url-panel-input');
    var text = document.getElementById('url-panel-text');
    if (title) title.textContent = '插入链接';
    if (label) label.textContent = '链接地址';
    if (textGroup) textGroup.style.display = '';
    if (input) input.value = '';
    if (text) text.value = '';
    if (panel) { panel.style.display = 'flex'; input.focus(); }
}
function wp_open_image_panel() {
    if (wp_current_mode === 'rich') {
        wp_open_insert('image');
        return;
    }
    wp_url_panel_type = 'image';
    var panel = document.getElementById('url-panel');
    var title = document.getElementById('url-panel-title');
    var label = document.getElementById('url-panel-label');
    var textGroup = document.getElementById('url-panel-text-group');
    var input = document.getElementById('url-panel-input');
    if (title) title.textContent = '插入图片';
    if (label) label.textContent = '图片地址';
    if (textGroup) textGroup.style.display = 'none';
    if (input) input.value = '';
    if (panel) { panel.style.display = 'flex'; input.focus(); }
}
function wp_close_url_panel() {
    var panel = document.getElementById('url-panel');
    if (panel) panel.style.display = 'none';
}
function wp_confirm_url_panel() {
    var input = document.getElementById('url-panel-input');
    var text = document.getElementById('url-panel-text');
    var url = input ? input.value.trim() : '';
    if (!url) { wp_alert('请输入地址'); return; }

    // 如果有占位符目标，替换占位符
    if (window._wp_ph_target) {
        wp_replace_ph(window._wp_ph_target, url);
        window._wp_ph_target = null;
        wp_close_url_panel();
        return;
    }

    if (wp_url_panel_type === 'image') {
        wp_exec('insertImage', url);
    } else {
        var txt = text ? text.value.trim() : '';
        if (wp_current_mode === 'rich') {
            document.execCommand('createLink', false, url);
        } else {
            // 源码模式
            var marker = '';
            if (wp_current_mode === 'markdown') marker = '[' + (txt || url) + '](' + url + ')';
            else if (wp_current_mode === 'bbcode') marker = txt ? '[url=' + url + ']' + txt + '[/url]' : '[url]' + url + '[/url]';
            else if (wp_current_mode === 'yitext') marker = 'lj ' + (txt || '') + '|' + url;
            wp_insert_text(marker);
        }
    }
    wp_close_url_panel();
}

// ===== 插入面板（加号） =====
var wp_insert_type = 'attachment';

function wp_toggle_insert_panel() {
    var panel = document.getElementById('insert-panel');
    if (panel) {
        panel.style.display = panel.style.display === 'none' ? 'flex' : 'none';
    }
    var emoji = document.getElementById('emoji-panel');
    if (emoji) emoji.style.display = 'none';
    wp_close_text_spacing_panels();
}

// 表情子面板：内容过多时支持横向滚动和鼠标拖动
function wp_toggle_emoji_panel() {
    var panel = document.getElementById('emoji-panel');
    if (!panel) return;
    var insert = document.getElementById('insert-panel');
    var heading = document.getElementById('heading-panel');
    if (insert) insert.style.display = 'none';
    if (heading) heading.style.display = 'none';
    wp_close_text_spacing_panels();
    var show = panel.style.display === 'none';
    panel.style.display = show ? 'block' : 'none';
    if (!show || panel.getAttribute('data-ready')) return;
    panel.setAttribute('data-ready', '1');
    var emojis = '😀 😃 😄 😁 😆 😅 😂 🤣 😊 😇 🙂 🙃 😉 😌 😍 🥰 😘 😗 😙 😚 😋 😛 😝 😜 🤪 🤨 🧐 🤓 😎 🤩 🥳 😏 😒 😞 😔 😟 😕 🙁 ☹️ 😣 😖 😫 😩 🥺 😢 😭 😤 😠 😡 🤬 🤯 😳 🥵 🥶 😱 😨 😰 😥 😓 🤗 🤔 🤭 🤫 🤥 😶 😐 😑 😬 🙄 😯 😦 😧 😮 😲 🥱 😴 🤤 😪 😵 🤐 🥴 🤢 🤮 🤧 😷 🤒 🤕 👍 👎 👌 ✌️ 🤞 🤟 🤘 🤙 👈 👉 👆 👇 ☝️ ✋ 🤚 🖐️ 🖖 👋 🤝 🙏 💪 ❤️ 🧡 💛 💚 💙 💜 🖤 🤍 🤎 💔 ❣️ 💕 💞 💓 💗 💖 💘 💝 ⭐ 🌟 ✨ ⚡ 🔥 🎉 🎊 ✅ ❌ 💯 🚀 🌈 ☀️ 🌙 🍎 🍉 🍓 ☕ 🍺 🎂'.split(' ');
    var scroller = panel.querySelector('.emoji-scroller');
    emojis.forEach(function (emoji) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'emoji-item';
        btn.textContent = emoji;
        btn.addEventListener('click', function () { wp_insert_text(emoji); });
        scroller.appendChild(btn);
    });
    wp_make_drag_scroll(scroller);
    scroller.addEventListener('wheel', function (e) {
        if (Math.abs(e.deltaY) > Math.abs(e.deltaX)) {
            scroller.scrollLeft += e.deltaY;
            e.preventDefault();
        }
    }, { passive: false });
}

function wp_make_drag_scroll(el) {
    var down = false, startX = 0, startScroll = 0, moved = false;
    el.addEventListener('pointerdown', function (e) {
        down = true; moved = false; startX = e.clientX; startScroll = el.scrollLeft;
        el.classList.add('dragging');
    });
    el.addEventListener('pointermove', function (e) {
        if (!down) return;
        var dx = e.clientX - startX;
        if (Math.abs(dx) > 5) moved = true;
        el.scrollLeft = startScroll - dx;
    });
    function stop() { down = false; el.classList.remove('dragging'); }
    el.addEventListener('pointerup', stop);
    el.addEventListener('pointercancel', stop);
    el.addEventListener('click', function (e) {
        if (moved) { e.preventDefault(); e.stopPropagation(); moved = false; }
    }, true);
}

// ===== 时间线插入模块 =====
function wp_timeline_panel_html() {
    return '' +
        '<div class="form-group"><label>排列方向</label>' +
        '<select id="tl-direction">' +
        '<option value="vertical-down">从上往下（默认）</option>' +
        '<option value="vertical-up">从下往上</option>' +
        '<option value="horizontal-left">从左到右</option>' +
        '<option value="horizontal-right">从右到左</option>' +
        '</select></div>' +
        '<div class="form-group"><label>时间线条目</label><div id="tl-rows"></div>' +
        '<button type="button" class="btn btn-sm btn-secondary" id="tl-add" style="margin-top:8px;">+ 添加条目</button></div>';
}

function wp_init_timeline_panel() {
    var rows = document.getElementById('tl-rows');
    if (!rows) return;
    // 默认 3 条
    for (var i = 0; i < 3; i++) {
        rows.appendChild(wp_timeline_row_html());
    }
    var add = document.getElementById('tl-add');
    if (add) add.addEventListener('click', function () { rows.appendChild(wp_timeline_row_html()); });
}

function wp_timeline_row_html() {
    var wrap = document.createElement('div');
    wrap.className = 'tl-row';
    wrap.innerHTML =
        '<input type="text" class="tl-date" placeholder="时间，如 2026-01-01">' +
        '<input type="text" class="tl-title" placeholder="标题">' +
        '<textarea class="tl-content" rows="2" placeholder="描述内容（可选）"></textarea>' +
        '<button type="button" class="btn btn-sm btn-secondary tl-remove">删除</button>';
    wrap.querySelector('.tl-remove').addEventListener('click', function () { wrap.remove(); });
    return wrap;
}

function wp_build_timeline_html(direction, items) {
    var dirClass = 'wp-tl wp-tl-' + direction;
    var html = '<div class="' + dirClass + '">';
    items.forEach(function (it) {
        html += '<div class="wp-tl-item">';
        html += '<div class="wp-tl-dot"></div>';
        html += '<div class="wp-tl-body">';
        if (it.date) html += '<div class="wp-tl-date">' + it.date + '</div>';
        if (it.title) html += '<div class="wp-tl-title">' + it.title + '</div>';
        if (it.content) html += '<div class="wp-tl-content">' + it.content + '</div>';
        html += '</div></div>';
    });
    html += '</div><p></p>';
    return html;
}

function wp_insert_timeline() {
    var direction = (document.getElementById('tl-direction') || {}).value || 'vertical-down';
    var rowEls = document.querySelectorAll('#tl-rows .tl-row');
    var items = [];
    rowEls.forEach(function (r) {
        var date = (r.querySelector('.tl-date') || {}).value || '';
        var title = (r.querySelector('.tl-title') || {}).value || '';
        var content = (r.querySelector('.tl-content') || {}).value || '';
        if (date || title || content) {
            items.push({ date: date, title: title, content: content });
        }
    });
    if (items.length === 0) { wp_alert('请至少添加一条时间线条目'); return; }
    var html = wp_build_timeline_html(direction, items);
    wp_insert_text(html);
    wp_close_insert();
}

// ===== 时间线回车退出（同列表：空行再按回车即退出时间线） =====
// 找到光标所在的、作为 .wp-tl-body 直接子元素的当前“行”
function wp_timeline_current_block(container) {
    var el = container.nodeType === 1 ? container : container.parentElement;
    while (el && el !== document.body) {
        var p = el.parentElement;
        if (p && p.classList && p.classList.contains('wp-tl-body')) return el;
        if (el.classList && el.classList.contains('wp-tl')) break;
        el = el.parentElement;
    }
    return null;
}

// 判断一个块是否为空（仅含 <br>/零宽空格/空白，且无图片等媒体）
function wp_block_is_empty(el) {
    if (!el) return false;
    if (el.querySelectorAll('img,video,audio,iframe,hr').length) return false;
    var text = (el.textContent || '').replace(/\u200B/g, '').trim();
    return text === '';
}

// 退出时间线：在 .wp-tl 后插入/复用一个空段落并把光标移入
function wp_exit_timeline(tl, blockToRemove) {
    // 仅清理空的内容行，保留 date/title 结构行
    if (blockToRemove && blockToRemove.classList &&
        !blockToRemove.classList.contains('wp-tl-date') &&
        !blockToRemove.classList.contains('wp-tl-title')) {
        blockToRemove.remove();
    }
    var parent = tl.parentNode;
    var next = tl.nextElementSibling;
    var p;
    if (next && next.tagName === 'P' && wp_block_is_empty(next)) {
        p = next;
    } else {
        p = document.createElement('p');
        p.innerHTML = '<br>';
        parent.insertBefore(p, next);
    }
    // 清理时间线内残留的空内容行（避免空行累积），保留 date/title 结构行
    var body = tl.querySelector('.wp-tl-body');
    if (body) {
        Array.from(body.children).forEach(function (child) {
            if (child.classList &&
                (child.classList.contains('wp-tl-date') || child.classList.contains('wp-tl-title'))) return;
            if (wp_block_is_empty(child)) child.remove();
        });
    }
    var range = document.createRange();
    range.setStart(p, 0);
    range.collapse(true);
    var sel = window.getSelection();
    sel.removeAllRanges();
    sel.addRange(range);
    wp_remember_editor_selection();
}

// 打开插入
function wp_open_insert(type) {
    wp_insert_type = type;
    var panel = document.getElementById('insert-panel');
    if (panel) panel.style.display = 'none';

    // 富文本模式下，图片、视频和附件直接嵌入占位符；音频需要额外的播放设置弹窗
    var mediaTypes = ['image', 'video', 'attachment'];
    if (wp_current_mode === 'rich' && mediaTypes.indexOf(type) !== -1) {
        wp_insert_placeholder(type);
        return;
    }

    var modal = document.getElementById('insert-modal');
    var title = document.getElementById('insert-modal-title');
    var body = document.getElementById('insert-modal-body');
    if (!modal) return;

    var titles = { attachment: '插入附件', video: '插入视频', image: '插入照片', audio: '插入音频', html: '插入 HTML', timeline: '插入时间线', gate: '插入区域权限' };
    if (title) title.textContent = titles[type] || '插入';

    if (type === 'gate') {
        body.innerHTML = wp_gate_panel_html();
        wp_init_custom_selects(body);
        wp_gate_toggle_fields();
    } else if (type === 'timeline') {
        body.innerHTML = wp_timeline_panel_html();
        wp_init_timeline_panel();
        wp_init_custom_selects(body);
    } else if (type === 'html') {
        body.innerHTML = '<div class="form-group"><label>HTML 代码</label><textarea id="insert-html-code" rows="6" placeholder="粘贴 HTML 代码..."></textarea></div>';
    } else if (type === 'audio' && wp_current_mode === 'rich') {
        body.innerHTML =
            '<div class="form-group"><label>音频地址</label><input type="text" id="insert-url" placeholder="https://..."></div>' +
            '<div class="form-group"><label>音频名称（可选）</label><input type="text" id="insert-desc" placeholder="例如：背景音乐"></div>' +
            '<div class="form-group"><label>上传音频</label><input type="file" id="insert-file" accept="audio/*"></div>' +
            '<div class="form-group"><button type="button" class="btn btn-sm btn-secondary" onclick="wp_choose_insert_audio()">从附件库选择</button></div>' +
            '<div class="form-group"><label>播放器对齐</label><select id="insert-audio-align"><option value="left">居左</option><option value="center" selected>居中</option><option value="right">居右</option></select></div>' +
            '<div class="form-group"><label class="switch-field"><span class="switch-field-label">自动播放</span><span class="switch"><input type="checkbox" id="insert-audio-autoplay"><span class="switch-track"></span></span></label></div>' +
            '<div class="form-group"><label class="switch-field"><span class="switch-field-label">循环播放</span><span class="switch"><input type="checkbox" id="insert-audio-loop"><span class="switch-track"></span></span></label></div>' +
            '<div class="form-group"><label class="switch-field"><span class="switch-field-label">隐藏前台播放器</span><span class="switch"><input type="checkbox" id="insert-audio-hidden"><span class="switch-track"></span></span></label></div>' +
            '<p class="hint">自动播放可能受浏览器限制，若未生效请先与页面交互。隐藏播放器后，音频仍可配合自动播放和循环播放作为背景音乐。</p>';
    } else {
        body.innerHTML =
            '<div class="form-group"><label>图床链接 / 文件地址</label><input type="text" id="insert-url" placeholder="https://..."></div>' +
            '<div class="form-group"><label>描述（可选）</label><input type="text" id="insert-desc" placeholder="文件名或说明"></div>' +
            '<div class="form-group"><label>上传文件</label><input type="file" id="insert-file"></div>' +
            '<p class="hint">上传的文件会先保存到附件库，再插入链接。</p>';
    }
    modal.style.display = 'flex';
}

// 富文本模式下插入媒体占位符
function wp_insert_placeholder(type) {
    var rich = document.getElementById('rich-editor');
    if (!rich) return;
    rich.focus();
    var pid = 'ph' + Date.now();
    var icons = {
        image: '<svg viewBox="0 0 24 24" width="22" height="22"><path fill="currentColor" d="M21 19V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2zM8.5 13.5l2.5 3 3.5-4.5 4.5 6H5l3.5-4.5z"/></svg>',
        video: '<svg viewBox="0 0 24 24" width="22" height="22"><path fill="currentColor" d="M17 10.5V7a1 1 0 0 0-1-1H4a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-3.5l4 4v-11l-4 4z"/></svg>',
        audio: '<svg viewBox="0 0 24 24" width="22" height="22"><path fill="currentColor" d="M12 3v10.55A4 4 0 1 0 14 17V7h4V3h-6z"/></svg>',
        attachment: '<svg viewBox="0 0 24 24" width="22" height="22"><path fill="currentColor" d="M16.5 6v11.5c0 2.2-1.8 4-4 4s-4-1.8-4-4V5a2.5 2.5 0 0 1 5 0v10.5c0 .8-.7 1.5-1.5 1.5s-1.5-.7-1.5-1.5V6H9v9.5a3.5 3.5 0 0 0 7 0V5a5 5 0 0 0-10 0v12.5a6.5 6.5 0 0 0 13 0V6h-2.5z"/></svg>'
    };
    var labels = { image: '插入图片', video: '插入视频', audio: '插入音频', attachment: '插入附件' };
    var html = '<div class="media-ph" contenteditable="false" data-type="' + type + '" data-ph="' + pid + '">' +
        '<div class="media-ph__icon">' + (icons[type] || '') + '</div>' +
        '<div class="media-ph__hint">' + (labels[type] || '插入') + '：上传 / 附件库 / 输入链接</div>' +
        '<div class="media-ph__actions">' +
        '<button type="button" class="btn btn-sm btn-secondary" data-act="upload">上传</button>' +
        '<button type="button" class="btn btn-sm btn-secondary" data-act="library">附件库</button>' +
        '<button type="button" class="btn btn-sm btn-secondary" data-act="link">输入链接</button>' +
        '<button type="button" class="btn btn-sm btn-secondary" data-act="cancel">取消</button>' +
        '</div>' +
        '<input type="file" class="media-ph__file" style="display:none;">' +
        '</div><p><br></p>';
    wp_insert_text(html);

    // 绑定占位符按钮
    var ph = rich.querySelector('.media-ph[data-ph="' + pid + '"]');
    if (ph) {
        ph.querySelectorAll('[data-act]').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                var act = btn.getAttribute('data-act');
                wp_handle_ph_action(ph, act);
            });
        });
        var fileInput = ph.querySelector('.media-ph__file');
        fileInput.addEventListener('change', function () {
            if (fileInput.files && fileInput.files[0]) {
                wp_upload_ph_file(ph, fileInput.files[0]);
            }
        });
    }
}

// 处理占位符按钮动作
function wp_handle_ph_action(ph, act) {
    var type = ph.getAttribute('data-type');
    if (act === 'cancel') {
        ph.remove();
    } else if (act === 'upload') {
        ph.querySelector('.media-ph__file').click();
    } else if (act === 'link') {
        wp_url_panel_type = type === 'image' ? 'image' : 'link';
        // 打开链接面板，确认后替换占位符
        var panel = document.getElementById('url-panel');
        var title = document.getElementById('url-panel-title');
        var label = document.getElementById('url-panel-label');
        var textGroup = document.getElementById('url-panel-text-group');
        var input = document.getElementById('url-panel-input');
        if (title) title.textContent = type === 'image' ? '插入图片' : '插入链接';
        if (label) label.textContent = type === 'image' ? '图片地址' : '文件地址';
        if (textGroup) textGroup.style.display = type === 'image' ? 'none' : '';
        if (input) input.value = '';
        if (panel) { panel.style.display = 'flex'; input.focus(); }
        // 记录目标占位符
        window._wp_ph_target = ph;
    } else if (act === 'library') {
        wp_open_media_picker(function (url) { wp_replace_ph(ph, url); });
    }
}

// 上传占位符文件
function wp_upload_ph_file(ph, file) {
    var token = document.querySelector('input[name="_token"]');
    var fd = new FormData();
    fd.append('file', file);
    fd.append('action', 'upload_ajax');
    if (token) fd.append('_token', token.value);
    fetch(window.location.href, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.json(); })
        .then(function (res) {
            if (res.ok && res.url) {
                wp_replace_ph(ph, res.url);
            } else {
                wp_alert(res.error || '上传失败');
            }
        })
        .catch(function () { wp_alert('上传失败'); });
}

// 替换占位符为实际内容
function wp_replace_ph(ph, url) {
    var type = ph.getAttribute('data-type');
    var html = '';
    switch (type) {
        case 'image': html = '<img src="' + url + '">'; break;
        case 'video': html = '<video src="' + url + '" controls></video>'; break;
        case 'audio': html = '<audio src="' + url + '" controls></audio>'; break;
        case 'attachment': html = '<a href="' + url + '">附件下载</a>'; break;
    }
    var span = document.createElement('span');
    span.innerHTML = html;
    ph.parentNode.replaceChild(span, ph);
}

function wp_choose_insert_audio() {
    wp_open_media_picker(function (url) {
        var input = document.getElementById('insert-url');
        if (input) {
            input.value = url;
            input.focus();
        }
    });
}

function wp_get_audio_insert_options() {
    var align = document.getElementById('insert-audio-align');
    var autoplay = document.getElementById('insert-audio-autoplay');
    var loop = document.getElementById('insert-audio-loop');
    var hidden = document.getElementById('insert-audio-hidden');
    var value = align ? align.value : 'center';
    return {
        align: ['left', 'center', 'right'].indexOf(value) !== -1 ? value : 'center',
        autoplay: !!(autoplay && autoplay.checked),
        loop: !!(loop && loop.checked),
        hidden: !!(hidden && hidden.checked)
    };
}

function wp_close_insert() {
    var modal = document.getElementById('insert-modal');
    if (modal) modal.style.display = 'none';
    wp_gate_edit_target = null;
}

// 确认插入
// 区域权限：插入面板 HTML 与切换字段显示
function wp_gate_toggle_fields() {
    var typeEl = document.getElementById('gate-type');
    if (!typeEl) { return; }
    var type = typeEl.value;
    document.querySelectorAll('#insert-modal-body [data-gate-field]').forEach(function (el) {
        el.style.display = (el.getAttribute('data-gate-field') === type) ? '' : 'none';
    });
}

function wp_gate_panel_html() {
    return '<div class="form-group"><label>权限类型</label><select id="gate-type" onchange="wp_gate_toggle_fields()">' +
        '<option value="password">暗号</option>' +
        '<option value="paid">付费（虚拟货币）</option>' +
        '<option value="time">时间段</option>' +
        '<option value="login">登录可见</option>' +
        '<option value="role">专属（用户组 / 指定用户）</option>' +
        '</select></div>' +
        '<div class="form-group" data-gate-field="password"><label>暗号</label><input type="text" id="gate-password" placeholder="例如：123 或一句话，如「忽有故人心上过」"></div>' +
        '<div class="form-group" data-gate-field="paid"><label>价格（元）</label><input type="number" id="gate-price" min="0" step="0.01" value="1"><span class="hint">用户登录后用虚拟货币余额支付后可见。</span></div>' +
        '<div class="form-group" data-gate-field="time"><label>开放时间段</label><div style="display:flex;gap:8px;align-items:center;"><input type="time" id="gate-time-start" value="08:00"><span>~</span><input type="time" id="gate-time-end" value="18:00"></div><span class="hint">留空表示不限；支持跨零点，如 22:00 ~ 06:00。</span></div>' +
        '<div class="form-group" data-gate-field="role"><label>用户组（逗号分隔）</label><input type="text" id="gate-roles" placeholder="如 editor,author"><label style="margin-top:8px;display:block;">指定用户（用户名或 ID）</label><input type="text" id="gate-users" placeholder="如 admin, 3"></div>' +
        '<div class="form-group"><label>区域内容</label><textarea id="gate-content" rows="6" placeholder="这段内容只有满足权限的用户才能看到"></textarea></div>' +
        '<p class="hint">插入后可在正文中继续编辑这块内容；权限在文章详情页生效，管理员与作者本人不受限制。</p>';
}

// 区域权限：在编辑器内为每个受限区域加右上角「⋯」按钮，可再次编辑设置
var wp_gate_edit_target = null;

function wp_gate_inner_html(gate) {
    var clone = gate.cloneNode(true);
    clone.querySelectorAll('.wp-gate-menu').forEach(function (el) { el.remove(); });
    return clone.innerHTML;
}

function wp_gate_decorate(root) {
    root = root || document.getElementById('rich-editor');
    if (!root) { return; }
    root.querySelectorAll('.wp-gate').forEach(function (gate) {
        if (gate.querySelector('.wp-gate-menu')) { return; }
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'wp-gate-menu';
        btn.setAttribute('contenteditable', 'false');
        btn.setAttribute('aria-label', '设置区域权限');
        btn.innerHTML = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true">'
            + '<circle cx="5" cy="12" r="1.7" fill="currentColor"/>'
            + '<circle cx="12" cy="12" r="1.7" fill="currentColor"/>'
            + '<circle cx="19" cy="12" r="1.7" fill="currentColor"/></svg>';
        btn.addEventListener('mousedown', function (e) {
            e.preventDefault();
            e.stopPropagation();
        });
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            wp_gate_open_editor(gate);
        });
        gate.appendChild(btn);
    });
}

function wp_gate_open_editor(gate) {
    wp_gate_edit_target = gate;
    wp_open_insert('gate');
    var title = document.getElementById('insert-modal-title');
    if (title) { title.textContent = '编辑区域权限'; }
    var type = gate.getAttribute('data-type') || 'password';
    var typeEl = document.getElementById('gate-type');
    if (typeEl) {
        typeEl.value = type;
        var wrap = typeEl.closest('.wp-select');
        if (wrap) {
            var textEl = wrap.querySelector('.wp-select-text');
            if (textEl && typeEl.options[typeEl.selectedIndex]) {
                textEl.textContent = typeEl.options[typeEl.selectedIndex].text;
            }
            wrap.querySelectorAll('.wp-select-option').forEach(function (opt) {
                opt.classList.toggle('selected', opt.getAttribute('data-value') === type);
            });
        }
    }
    var setVal = function (id, value) {
        var el = document.getElementById(id);
        if (el) { el.value = value; }
    };
    setVal('gate-password', gate.getAttribute('data-password') || '');
    setVal('gate-price', gate.getAttribute('data-price') || '0');
    setVal('gate-time-start', gate.getAttribute('data-time-start') || '');
    setVal('gate-time-end', gate.getAttribute('data-time-end') || '');
    setVal('gate-roles', gate.getAttribute('data-roles') || '');
    setVal('gate-users', gate.getAttribute('data-users') || '');
    var contentEl = document.getElementById('gate-content');
    if (contentEl) { contentEl.value = wp_gate_inner_html(gate).trim(); }
    wp_gate_toggle_fields();
}

function wp_insert_gate_block() {
    var val = function (id) {
        var el = document.getElementById(id);
        return el ? String(el.value || '') : '';
    };
    var type = val('gate-type') || 'password';
    var password = val('gate-password');
    var price = val('gate-price') || '0';
    var timeStart = val('gate-time-start');
    var timeEnd = val('gate-time-end');
    var roles = val('gate-roles');
    var users = val('gate-users');
    var content = val('gate-content');
    if (type === 'password' && password.trim() === '') { wp_alert('请填写暗号。'); return; }
    if (type === 'paid' && !(parseFloat(price) > 0)) { wp_alert('请填写付费金额。'); return; }
    if (type === 'time' && timeStart === '' && timeEnd === '') { wp_alert('请填写开放时间段。'); return; }
    if (type === 'role' && roles.trim() === '' && users.trim() === '') { wp_alert('请填写用户组或指定用户。'); return; }
    if (content.trim() === '') { wp_alert('请填写区域内容。'); return; }

    var esc = function (v) {
        return String(v).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    };
    var inner = content.split(/\n{2,}/).map(function (p) {
        return '<p>' + p.replace(/\n/g, '<br>') + '</p>';
    }).join('');

    // 编辑已有区域：更新属性与内容，不再新插入
    if (wp_gate_edit_target && document.body.contains(wp_gate_edit_target)) {
        var gate = wp_gate_edit_target;
        wp_gate_edit_target = null;
        gate.setAttribute('data-type', type);
        gate.setAttribute('data-password', password);
        gate.setAttribute('data-price', String(parseFloat(price) || 0));
        gate.setAttribute('data-time-start', timeStart);
        gate.setAttribute('data-time-end', timeEnd);
        gate.setAttribute('data-roles', roles);
        gate.setAttribute('data-users', users);
        gate.innerHTML = inner;
        wp_gate_decorate();
        wp_close_insert();
        wp_sync_content();
        return;
    }

    var gateId = 'g' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6);
    var html = '<div class="wp-gate" data-wp-gate="1" data-gate-id="' + gateId + '" data-type="' + type + '"'
        + ' data-password="' + esc(password) + '"'
        + ' data-price="' + (parseFloat(price) || 0) + '"'
        + ' data-time-start="' + esc(timeStart) + '"'
        + ' data-time-end="' + esc(timeEnd) + '"'
        + ' data-roles="' + esc(roles) + '"'
        + ' data-users="' + esc(users) + '">' + inner + '</div><p><br></p>';
    wp_insert_text(html);
    wp_close_insert();
    wp_gate_decorate();
}

function wp_confirm_insert() {
    var type = wp_insert_type;
    var mode = wp_current_mode;
    var audioOptions = type === 'audio' && mode === 'rich' ? wp_get_audio_insert_options() : null;

    if (type === 'gate') {
        wp_insert_gate_block();
        return;
    }
    if (type === 'html') {
        var code = document.getElementById('insert-html-code');
        if (code) {
            wp_insert_text(code.value);
        }
    } else if (type === 'timeline') {
        wp_insert_timeline();
        return;
    } else {
        var url = document.getElementById('insert-url');
        var desc = document.getElementById('insert-desc');
        var file = document.getElementById('insert-file');
        var u = url ? url.value.trim() : '';
        var d = desc ? desc.value.trim() : '';

        // 如果有上传文件，先上传；音频播放设置需一并传给异步回调
        if (file && file.files && file.files.length > 0) {
            wp_upload_and_insert(file.files[0], type, d, audioOptions);
            wp_close_insert();
            return;
        }
        if (!u) { wp_alert('请填写链接地址或选择文件'); return; }

        // 替换模式：直接修改已有 audio 的属性，不插入新 HTML
        if (wp_insert_replace_audio && type === 'audio' && mode === 'rich') {
            wp_apply_audio_options(wp_insert_replace_audio, u, d, audioOptions);
            wp_insert_replace_audio = null;
        } else {
            var markup = wp_build_insert_markup(type, u, d, mode, audioOptions);
            wp_insert_text(markup);
        }
    }
    wp_close_insert();
}

// 上传文件并插入
function wp_upload_and_insert(file, type, desc, audioOptions) {
    var token = document.querySelector('input[name="_token"]');
    var fd = new FormData();
    fd.append('file', file);
    if (token) fd.append('_token', token.value);
    // 复用附件上传接口（media 页的处理）
    fd.append('action', 'upload_ajax');
    fetch(window.location.href, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.json(); })
        .then(function (res) {
            if (res.ok && res.url) {
                if (wp_insert_replace_audio && type === 'audio' && wp_current_mode === 'rich') {
                    wp_apply_audio_options(wp_insert_replace_audio, res.url, desc || file.name, audioOptions);
                    wp_insert_replace_audio = null;
                    wp_close_insert();
                    wp_remember_editor_selection();
                    return;
                }
                var markup = wp_build_insert_markup(type, res.url, desc || file.name, wp_current_mode, audioOptions);
                wp_insert_text(markup);
            } else {
                wp_alert(res.error || '上传失败');
            }
        })
        .catch(function () { wp_alert('上传失败'); });
}

// 把音频选项应用到已有 audio 元素上（替换/设置路径）
function wp_apply_audio_options(audio, url, desc, options) {
    if (!audio) return;
    audio.src = url;
    if (desc) audio.setAttribute('title', desc); else audio.removeAttribute('title');
    if (options) {
        audio.autoplay = !!options.autoplay;
        audio.loop = !!options.loop;
        audio.hidden = !!options.hidden;
    }
    var align = (options && ['left', 'center', 'right'].indexOf(options.align) !== -1) ? options.align : 'left';
    var block = wp_audio_ensure_block(audio);
    if (block) {
        block.setAttribute('data-align', align);
        block.style.textAlign = align;
    }
    audio.play();
}

// 根据类型和语法模式生成插入标记
function wp_build_insert_markup(type, url, desc, mode, audioOptions) {
    if (mode === 'bbcode') {
        switch (type) {
            case 'image': return '[img]' + url + '[/img]';
            case 'video': return '[url=' + url + ']' + (desc || '视频') + '[/url]';
            case 'audio': return '[url=' + url + ']' + (desc || '音频') + '[/url]';
            case 'attachment': return '[url=' + url + ']' + (desc || '附件') + '[/url]';
        }
    } else if (mode === 'yitext') {
        switch (type) {
            case 'image': return 'tplj ' + (desc || '') + '|' + url;
            case 'video': return 'splj ' + (desc || '') + '|' + url;
            case 'audio': return 'yplj ' + (desc || '') + '|' + url;
            case 'attachment': return 'fjlj ' + (desc || '附件') + '|' + url;
        }
    } else if (mode === 'markdown') {
        switch (type) {
            case 'image': return '![' + (desc || '图片') + '](' + url + ')';
            case 'video': return '<video src="' + url + '"></video>';
            case 'audio': return '<audio src="' + url + '"></audio>';
            case 'attachment': return '[' + (desc || '附件') + '](' + url + ')';
        }
    } else {
        // 富文本模式
        switch (type) {
            case 'image': return '<img src="' + url + '" alt="' + (desc || '') + '">';
            case 'video': return '<video src="' + url + '" controls></video>';
            case 'audio':
                var audioAlign = audioOptions && ['left', 'center', 'right'].indexOf(audioOptions.align) !== -1 ? audioOptions.align : 'center';
                var audioAttrs = ' controls';
                if (audioOptions && audioOptions.autoplay) audioAttrs += ' autoplay';
                if (audioOptions && audioOptions.loop) audioAttrs += ' loop';
                if (audioOptions && audioOptions.hidden) audioAttrs += ' hidden';
                var audioTitle = desc ? ' title="' + wp_esc_html(desc) + '"' : '';
                return '<div class="wp-audio-block" data-align="' + audioAlign + '" style="text-align:' + audioAlign + ';" contenteditable="false">' +
                    '<audio src="' + wp_esc_html(url) + '"' + audioTitle + audioAttrs + '></audio></div><p><br></p>';
            case 'attachment': return '<a href="' + url + '">' + (desc || '附件') + '</a>';
        }
    }
    return url;
}

// 块级内容插入前拆分段落，避免把 pre/div/details 嵌进 p
function wp_prepare_block_range(range, rich) {
    var node = range.startContainer;
    var el = node.nodeType === 1 ? node : node.parentElement;
    if (!el) return;
    var existingBlock = el.closest('.wp-code-block, .wp-fold-block, pre');
    if (existingBlock && rich.contains(existingBlock)) {
        range.setStartAfter(existingBlock);
        range.collapse(true);
        return;
    }
    var p = el.closest('p');
    if (!p || !rich.contains(p) || p.parentNode !== rich) return;
    if (p.textContent.trim() === '' && !p.querySelector('img,video,audio,iframe')) {
        range.setStartAfter(p);
        range.collapse(true);
        return;
    }
    var tail = document.createRange();
    tail.setStart(range.startContainer, range.startOffset);
    tail.setEnd(p, p.childNodes.length);
    var nextP = p.cloneNode(false);
    nextP.appendChild(tail.extractContents());
    p.parentNode.insertBefore(nextP, p.nextSibling);
    range.setStartBefore(nextP);
    range.collapse(true);
}

// 插入文本到当前编辑器的光标位置
function wp_insert_text(text) {
    if (wp_current_mode === 'rich') {
        var rich = document.getElementById('rich-editor');
        if (!rich) return;
        var range = wp_restore_editor_selection();
        if (!range) return;
        range.deleteContents();
        if (/^\s*<(div|pre|details|table|blockquote|h[1-6]|ul|ol|hr)\b/i.test(text)) {
            wp_prepare_block_range(range, rich);
        }
        var fragment = range.createContextualFragment(text);
        var lastNode = fragment.lastChild;
        range.insertNode(fragment);
        if (lastNode) {
            range.setStartAfter(lastNode);
            range.collapse(true);
            var sel = window.getSelection();
            sel.removeAllRanges();
            sel.addRange(range);
            wp_editor_range = range.cloneRange();
        }
    } else {
        var src = document.getElementById('source-editor');
        if (src) {
            var start = src.selectionStart;
            var end = src.selectionEnd;
            src.value = src.value.substring(0, start) + text + src.value.substring(end);
            src.selectionStart = src.selectionEnd = start + text.length;
            src.focus();
            wp_refresh_preview();
        }
    }
}

// 点击弹窗遮罩关闭
document.addEventListener('click', function (e) {
    if (e.target && e.target.classList.contains('modal-overlay')) {
        e.target.style.display = 'none';
    }
});

// ===== 通用弹窗 =====
function wp_open_modal(id) {
    var modal = document.getElementById(id);
    if (modal) modal.style.display = 'flex';
}
function wp_close_modal(id) {
    var modal = document.getElementById(id);
    if (modal) modal.style.display = 'none';
}

// ===== 编辑资料弹窗 =====
function wp_open_edit_profile() {
    var modal = document.getElementById('edit-profile-modal');
    if (modal) modal.style.display = 'flex';
}
function wp_close_edit_profile() {
    var modal = document.getElementById('edit-profile-modal');
    if (modal) modal.style.display = 'none';
}

// ===== 统一上传组件（上传/附件库/链接） =====
function wp_close_all_upload_panels(except) {
    document.querySelectorAll('.upload-panel').forEach(function (panel) {
        if (panel !== except) panel.style.display = 'none';
    });
    // 链接输入行跟随上传面板一起收起，避免输入框一直占着位置
    document.querySelectorAll('.upload-link-row').forEach(function (row) {
        var keep = !!(except && except.parentNode && except.parentNode.contains(row));
        if (!keep) row.style.display = 'none';
    });
}
function wp_toggle_upload_panel(name) {
    var panel = document.getElementById('upload-panel-' + name);
    if (!panel) return;
    var showing = panel.style.display !== 'none';
    wp_close_all_upload_panels(panel);
    panel.style.display = showing ? 'none' : 'flex';
}
function wp_show_link_input(name) {
    var panel = document.getElementById('upload-panel-' + name);
    wp_close_all_upload_panels(panel);
    if (panel) panel.style.display = 'flex';
    var row = document.getElementById('upload-link-row-' + name);
    if (row) {
        row.style.display = 'flex';
        var input = row.querySelector('input');
        if (input) input.focus();
    }
}
document.addEventListener('click', function (e) {
    if (!e.target.closest('.media-field, .upload-zone, .upload-panel')) wp_close_all_upload_panels();
});
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        wp_close_all_upload_panels();
        wp_close_cover_menus();
        var picker = document.getElementById('wp-media-picker-modal');
        if (picker && picker.style.display !== 'none') wp_close_media_picker();
    }
});
// ===== 附件库选择器：当前页面弹窗，点选后回传 URL =====
function wp_open_media_picker(callback) {
    window._wp_media_picker_cb = callback;
    var box = document.getElementById('wp-media-picker-modal');
    if (!box) {
        box = document.createElement('div');
        box.className = 'modal-overlay media-picker-overlay';
        box.id = 'wp-media-picker-modal';
        box.innerHTML = '<div class="modal media-picker-modal">' +
            '<div class="modal-header"><span class="card-title">选择附件</span>' +
            '<button type="button" class="modal-close" onclick="wp_close_media_picker()" aria-label="关闭">×</button></div>' +
            '<iframe class="media-picker-frame" title="附件库" src="about:blank"></iframe></div>';
        document.body.appendChild(box);
        box.addEventListener('click', function (e) {
            if (e.target === box) wp_close_media_picker();
        });
    }
    box.querySelector('iframe').src = '?page=media&picker=1&embed=1';
    box.style.display = 'flex';
}
function wp_close_media_picker() {
    var box = document.getElementById('wp-media-picker-modal');
    if (box) {
        box.style.display = 'none';
        box.querySelector('iframe').src = 'about:blank';
    }
    window._wp_media_picker_cb = null;
}
function wp_media_picker_select(url) {
    var cb = window._wp_media_picker_cb;
    var box = document.getElementById('wp-media-picker-modal');
    if (box) {
        box.style.display = 'none';
        box.querySelector('iframe').src = 'about:blank';
    }
    window._wp_media_picker_cb = null;
    if (typeof cb === 'function') cb(url);
}
// media 页 picker 模式下点击附件：嵌入弹窗时直接回传父页面
function wp_pick_attachment(url) {
    if (window.parent !== window && typeof window.parent.wp_media_picker_select === 'function') {
        window.parent.wp_media_picker_select(url);
        return;
    }
    if (window.opener && typeof window.opener.wp_media_picker_select === 'function') {
        window.opener.wp_media_picker_select(url);
        window.close();
    }
}

// 通用附件上传，供不依赖文章保存接口的页面使用
function wp_upload_media_file(callback, accept) {
    var input = document.createElement('input');
    input.type = 'file';
    input.accept = accept || '';
    input.style.display = 'none';
    document.body.appendChild(input);
    input.addEventListener('change', function () {
        var file = input.files && input.files[0];
        if (!file) { input.remove(); return; }
        var token = document.querySelector('input[name="_token"]');
        var fd = new FormData();
        fd.append('file', file);
        fd.append('action', 'upload_ajax');
        if (token) fd.append('_token', token.value);
        fetch('?page=media&picker=1&embed=1', {
            method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) { return r.json(); }).then(function (res) {
            if (res.ok && res.url) {
                if (typeof callback === 'function') callback(res.url);
            } else {
                wp_alert(res.error || '上传失败');
            }
        }).catch(function () { wp_alert('上传失败'); }).finally(function () { input.remove(); });
    });
    input.click();
}

function wp_open_attachment_library(name) {
    // 打开附件库选择器，点选图片后回填
    wp_close_all_upload_panels();
    wp_open_media_picker(function (url) {
        if (name === 'cover') {
            var urlInput = document.getElementById('cover-url-input');
            if (urlInput) { urlInput.value = url; wp_apply_cover_url(); }
            return;
        }
        wp_apply_media_url(name, name + '-input', 'media-preview-' + name, url);
    });
}

// 通用媒体选择：图床链接写入隐藏字段并预览（可直接传 url，或从链接输入框读取）
function wp_apply_media_url(name, hiddenId, previewId, url) {
    if (typeof url !== 'string' || !url) {
        var row = document.getElementById('upload-link-row-' + name);
        var input = row ? row.querySelector('input') : null;
        if (!input) return;
        url = input.value.trim();
    }
    if (!url) { wp_alert('请输入图片链接'); return; }
    var hidden = document.getElementById(hiddenId);
    if (hidden) hidden.value = url;
    var preview = document.getElementById(previewId);
    if (preview) { preview.src = url; preview.style.display = ''; }
    var file = document.getElementById('media-file-' + name);
    if (file) file.value = '';
    var nameEl = document.getElementById('media-name-' + name);
    if (nameEl) nameEl.textContent = '图床链接';
    wp_media_sync_state(name);
    // 应用链接后收起输入行，避免一直占着位置
    var linkRow = document.getElementById('upload-link-row-' + name);
    if (linkRow) { linkRow.style.display = 'none'; }
    wp_close_all_upload_panels();
}

// 通用媒体选择：本地文件预览
function wp_media_file_change(name, hiddenId, previewId) {
    wp_close_all_upload_panels();
    var input = document.getElementById('media-file-' + name);
    var file = input && input.files ? input.files[0] : null;
    if (!file) return;
    var hidden = document.getElementById(hiddenId);
    if (hidden) hidden.value = '';
    var nameEl = document.getElementById('media-name-' + name);
    if (nameEl) nameEl.textContent = file.name;
    var preview = document.getElementById(previewId);
    if (preview && file.type.indexOf('image/') === 0) {
        var reader = new FileReader();
        reader.onload = function (ev) { preview.src = ev.target.result; preview.style.display = ''; wp_media_sync_state(name); };
        reader.readAsDataURL(file);
    }
}

// 同步媒体字段的空/有图状态（切换上传区与预览区显隐）
function wp_media_sync_state(name) {
    var hidden = document.getElementById(name + '-input');
    var preview = document.getElementById('media-preview-' + name);
    var src = preview ? (preview.getAttribute('src') || '') : '';
    var has = !!(hidden && hidden.value.trim()) || !!src;
    var zone = document.getElementById('media-zone-' + name);
    var wrap = document.getElementById('media-wrap-' + name);
    if (zone) zone.style.display = has ? 'none' : '';
    if (wrap) wrap.style.display = has ? '' : 'none';
}

// 关闭所有媒体三点菜单
function wp_close_all_media_menus() {
    document.querySelectorAll('.media-dots-menu').forEach(function (m) { m.style.display = 'none'; });
}

function wp_toggle_media_menu(e, name) {
    if (e) { e.stopPropagation(); e.preventDefault(); }
    var menu = document.getElementById('media-menu-' + name);
    if (!menu) return;
    var willShow = menu.style.display !== 'block';
    wp_close_all_media_menus();
    menu.style.display = willShow ? 'block' : 'none';
    if (willShow) {
        var trans = menu.querySelector('.media-transload');
        if (trans) {
            var previewEl = name === 'cover'
                ? document.getElementById('publish-cover-preview')
                : document.getElementById('media-preview-' + name);
            trans.style.display = wp_is_external_image(previewEl ? previewEl.getAttribute('src') : '') ? '' : 'none';
        }
    }
}

// 转存当前图片（封面或设置页媒体字段）
function wp_media_transload(name) {
    wp_close_all_media_menus();
    if (name === 'cover') {
        var coverPreview = document.getElementById('publish-cover-preview');
        var coverInput = document.getElementById('cover-url-input');
        var coverSrc = coverPreview ? coverPreview.getAttribute('src') : (coverInput ? coverInput.value : '');
        wp_transload_image(coverSrc, function (url) {
            if (coverInput) coverInput.value = url;
            wp_apply_cover_url();
        });
        return;
    }
    var input = document.getElementById(name + '-input');
    var preview = document.getElementById('media-preview-' + name);
    var src = preview && preview.getAttribute('src') ? preview.getAttribute('src') : (input ? input.value : '');
    wp_transload_image(src, function (url) {
        wp_apply_media_url(name, name + '-input', 'media-preview-' + name, url);
    });
}

function wp_media_upload(name) {
    wp_close_all_media_menus();
    var file = document.getElementById('media-file-' + name);
    if (file) file.click();
}

function wp_media_link(name) {
    wp_close_all_media_menus();
    wp_show_link_input(name);
}

function wp_media_delete(name) {
    wp_close_all_media_menus();
    wp_confirm_dialog('确定删除该图片？', function () {
        var hidden = document.getElementById(name + '-input');
        if (hidden) hidden.value = '';
        var file = document.getElementById('media-file-' + name);
        if (file) file.value = '';
        var preview = document.getElementById('media-preview-' + name);
        if (preview) { preview.removeAttribute('src'); preview.style.display = 'none'; }
        var nameEl = document.getElementById('media-name-' + name);
        if (nameEl) nameEl.textContent = '';
        var row = document.getElementById('upload-link-row-' + name);
        if (row) row.style.display = 'none';
        wp_media_sync_state(name);
    });
}

/* ==================================================================
 * 编辑器增强：字体颜色/背景高亮、选中文字浮动工具栏、图片选中与拖拽
 * ================================================================== */

// 应用字体颜色 / 背景高亮
function wp_apply_editor_color(kind, color) {
    var rich = document.getElementById('rich-editor');
    if (!rich) return;
    var parsed = wp_parse_hex_color(color);
    if (parsed.valid && !parsed.empty) {
        color = parsed.normalized;
        if (color.length === 9) {
            var r = parseInt(color.slice(1, 3), 16);
            var g = parseInt(color.slice(3, 5), 16);
            var b = parseInt(color.slice(5, 7), 16);
            var a = Math.round(parseInt(color.slice(7, 9), 16) / 2.55) / 100;
            color = 'rgba(' + r + ',' + g + ',' + b + ',' + a + ')';
        }
    }
    wp_restore_editor_selection();
    if (kind === 'fore') {
        document.execCommand('foreColor', false, color);
    } else {
        // 高亮：现代浏览器用 hiliteColor，旧内核回退 backColor
        if (!document.execCommand('hiliteColor', false, color)) {
            document.execCommand('backColor', false, color);
        }
    }
    wp_remember_editor_selection();
}

// 工具栏颜色面板
// 工具栏颜色面板：显示所选色系的颜色，右侧三点切换色系
var WP_EDITOR_FAMILY = { fore: 'gray', back: 'yellow' };

function wp_render_color_panel(kind) {
    var panel = document.getElementById('color-panel');
    if (!panel) return;
    panel.dataset.kind = kind;
    var familyKey = WP_EDITOR_FAMILY[kind] || 'gray';
    var family = WP_COLOR_FAMILIES.filter(function (f) { return f.key === familyKey; })[0] || WP_COLOR_FAMILIES[WP_COLOR_FAMILIES.length - 1];
    var html = '<span class="color-panel-label">' + (kind === 'fore' ? '字体颜色' : '背景高亮') + '</span>';
    family.colors.forEach(function (c) {
        html += '<button type="button" class="color-swatch" style="background:' + c + ';" title="' + c + '" onclick="wp_apply_editor_color(\'' + kind + '\',\'' + c + '\')"></button>';
    });
    if (kind === 'back') {
        html += '<button type="button" class="color-clear" onclick="wp_apply_editor_color(\'back\',\'transparent\')">清除高亮</button>';
    }
    html += '<button type="button" class="color-family-btn" title="选择色系" aria-label="选择色系" onclick="wp_open_editor_family_panel(\'' + kind + '\', this)">•••</button>';
    panel.innerHTML = html;
}

function wp_toggle_color_panel(kind) {
    var panel = document.getElementById('color-panel');
    if (!panel) return;
    if (panel.style.display !== 'none' && panel.dataset.kind === kind) {
        panel.style.display = 'none';
        return;
    }
    wp_render_color_panel(kind);
    panel.style.display = 'flex';
}

// 只显示色系列表的紧凑面板
function wp_open_editor_family_panel(kind, trigger) {
    var field = document.getElementById('wp-editor-family-field');
    if (!field) {
        field = document.createElement('input');
        field.type = 'color';
        field.id = 'wp-editor-family-field';
        field.setAttribute('data-color-field', '');
        field.setAttribute('data-color-compact', '1');
        field.setAttribute('data-color-no-trigger', '1');
        field.setAttribute('value', '#000000');
        document.body.appendChild(field);
        wp_init_color_fields(document.body);
    }
    field._wpColorFamilyPick = function (family) {
        WP_EDITOR_FAMILY[kind] = family;
        wp_render_color_panel(kind);
        var panel = document.getElementById('color-panel');
        if (panel) { panel.style.display = 'flex'; }
    };
    wp_open_color_popover(field, trigger);
}

// ===== 选中文字浮动工具栏 =====
var wp_bubble = null;

function wp_ensure_bubble() {
    if (wp_bubble) return wp_bubble;
    wp_bubble = document.createElement('div');
    wp_bubble.id = 'wp-bubble-toolbar';
    wp_bubble.style.display = 'none';
    var btns = [
        ['加粗', "wp_exec('bold')", '<strong>B</strong>'],
        ['斜体', "wp_exec('italic')", '<em>I</em>'],
        ['下划线', "wp_exec('underline')", '<u>U</u>'],
        ['删除线', "wp_exec('strikeThrough')", '<s>S</s>']
    ];
    // H（标题）按钮在加粗左边
    var html = '<button type="button" title="标题" onclick="wp_bubble_toggle_row(\'h\')"><strong>H</strong></button>';
    btns.forEach(function (b) {
        html += '<button type="button" title="' + b[0] + '" onclick="' + b[1] + '">' + b[2] + '</button>';
    });
    // 字号按钮在删除线右边
    html += '<button type="button" title="字号" onclick="wp_bubble_toggle_row(\'size\')">A<sup>+</sup></button>';
    html += '<button type="button" title="链接" onclick="wp_open_link_panel()">链接</button>';
    html += '<button type="button" title="清除格式" onclick="wp_exec(\'removeFormat\')">清除</button>';
    // 字体颜色 / 高亮 快捷色点
    html += '<span class="bubble-divider"></span>';
    ['#e5484d', '#f6821f', '#3b82f6', '#1c1c1e'].forEach(function (c) {
        html += '<button type="button" class="bubble-color" title="字体颜色 ' + c + '" style="color:' + c + ';" onclick="wp_apply_editor_color(\'fore\',\'' + c + '\')">A</button>';
    });
    ['#fef08a', '#bbf7d0', '#bfdbfe', '#fecaca'].forEach(function (c) {
        html += '<button type="button" class="bubble-mark" title="高亮" style="background:' + c + ';" onclick="wp_apply_editor_color(\'back\',\'' + c + '\')"></button>';
    });
    // 高亮最右侧的调色盘入口
    html += '<button type="button" class="bubble-palette" id="wp-bubble-palette" title="更多高亮颜色" aria-label="更多高亮颜色">' +
        '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="1.8" d="M12 3a9 9 0 1 0 0 18h1.3a1.7 1.7 0 0 0 1.1-3c-.6-.5-.2-1.5.6-1.5h1.5A4.5 4.5 0 0 0 21 12a9 9 0 0 0-9-9Z"/><circle cx="7.5" cy="10" r="1" fill="currentColor"/><circle cx="10" cy="6.8" r="1" fill="currentColor"/><circle cx="14" cy="6.8" r="1" fill="currentColor"/><circle cx="17" cy="9.5" r="1" fill="currentColor"/></svg></button>' +
        '<input type="color" class="bubble-palette-field" data-color-field data-color-anchor="#wp-bubble-palette" data-color-default="#fecaca" value="#fecaca" style="display:none;">';
    // 标题级别行（H1-H6 / 正文）
    var hRow = '<span class="bubble-h-row" data-row="h">';
    for (var hl = 1; hl <= 6; hl++) {
        hRow += '<button type="button" onclick="wp_bubble_set_heading(' + hl + ')">H' + hl + '</button>';
    }
    hRow += '<button type="button" title="正文" onclick="wp_bubble_set_heading(0)">正文</button></span>';
    html += hRow;
    // 字号行
    var sRow = '<span class="bubble-h-row" data-row="size">';
    [12, 14, 16, 18, 20, 24, 28, 32].forEach(function (s) {
        sRow += '<button type="button" onclick="wp_bubble_set_size(' + s + ')">' + s + '</button>';
    });
    sRow += '</span>';
    html += sRow;
    wp_bubble.innerHTML = html;
    // 不抢走选区焦点
    wp_bubble.addEventListener('mousedown', function (e) { e.preventDefault(); });
    document.body.appendChild(wp_bubble);
    // 调色盘按钮绑定色板，选中后直接应用为高亮色
    wp_init_color_fields(wp_bubble);
    var bubbleColor = wp_bubble.querySelector('.bubble-palette-field');
    if (bubbleColor) {
        bubbleColor.addEventListener('change', function () {
            if (bubbleColor.value) { wp_apply_editor_color('back', bubbleColor.value); }
        });
    }
    return wp_bubble;
}

function wp_hide_bubble() {
    if (wp_bubble) wp_bubble.style.display = 'none';
}

// 浮动工具栏：展开/收起标题行或字号行（互斥）
function wp_bubble_toggle_row(row) {
    if (!wp_bubble) return;
    wp_bubble.querySelectorAll('.bubble-h-row').forEach(function (r) {
        r.classList.toggle('open', r.getAttribute('data-row') === row && !r.classList.contains('open'));
    });
    wp_update_bubble();
}

function wp_bubble_close_rows() {
    if (!wp_bubble) return;
    wp_bubble.querySelectorAll('.bubble-h-row').forEach(function (r) { r.classList.remove('open'); });
}

function wp_bubble_set_heading(level) {
    if (level === 0) {
        wp_restore_editor_selection();
        document.execCommand('formatBlock', false, '<p>');
    } else {
        wp_set_heading(level);
    }
    wp_bubble_close_rows();
    wp_remember_editor_selection();
    wp_update_bubble();
}

function wp_bubble_set_size(px) {
    wp_apply_font_size(px);
    wp_bubble_close_rows();
    wp_update_bubble();
}

// 设置字号：借 execCommand fontSize=7 占位，再替换为真实的 span font-size
function wp_apply_font_size(px) {
    var rich = document.getElementById('rich-editor');
    if (!rich) return;
    wp_restore_editor_selection();
    document.execCommand('fontSize', false, '7');
    rich.querySelectorAll('font[size="7"]').forEach(function (font) {
        var span = document.createElement('span');
        span.style.fontSize = px + 'px';
        span.innerHTML = font.innerHTML;
        font.replaceWith(span);
    });
    wp_remember_editor_selection();
}

// 主工具栏字号面板
function wp_toggle_size_panel() {
    var panel = document.getElementById('size-panel');
    if (!panel) return;
    if (panel.style.display !== 'none') { panel.style.display = 'none'; return; }
    var html = '<span class="size-panel-label">字号</span>';
    [12, 14, 16, 18, 20, 24, 28, 32].forEach(function (s) {
        html += '<button type="button" class="size-item" onclick="wp_apply_font_size(' + s + ');">' + s + 'px</button>';
    });
    panel.innerHTML = html;
    panel.style.display = 'flex';
    // 关闭其他工具栏面板
    var cp = document.getElementById('color-panel'); if (cp) cp.style.display = 'none';
    var hp = document.getElementById('heading-panel'); if (hp) hp.style.display = 'none';
    wp_close_text_spacing_panels();
}

function wp_update_bubble() {
    var rich = document.getElementById('rich-editor');
    if (!rich || wp_current_mode !== 'rich') { wp_hide_bubble(); return; }
    var sel = window.getSelection();
    if (!sel || sel.rangeCount === 0 || sel.isCollapsed) { wp_hide_bubble(); return; }
    var range = sel.getRangeAt(0);
    var host = range.commonAncestorContainer;
    host = host.nodeType === 1 ? host : host.parentElement;
    if (!host || !rich.contains(host)) { wp_hide_bubble(); return; }
    var text = sel.toString().trim();
    if (!text) { wp_hide_bubble(); return; }
    var rect = range.getBoundingClientRect();
    if (!rect || (rect.width === 0 && rect.height === 0)) { wp_hide_bubble(); return; }
    var bubble = wp_ensure_bubble();
    bubble.style.display = 'flex';
    var bw = bubble.offsetWidth, bh = bubble.offsetHeight;
    var left = rect.left + rect.width / 2 - bw / 2;
    left = Math.max(8, Math.min(left, window.innerWidth - bw - 8));
    var top = rect.top - bh - 8;
    if (top < 8) top = rect.bottom + 8; // 上方空间不足时放到选区下方
    bubble.style.left = left + 'px';
    bubble.style.top = top + 'px';
}

// ===== 编辑器图片：选中框 + 拖拽调整大小 + 三点菜单 =====
var wp_active_img = null;
var wp_img_overlay = null;
var wp_img_menu = null;

function wp_ensure_img_overlay() {
    if (wp_img_overlay) return;
    wp_img_overlay = document.createElement('div');
    wp_img_overlay.id = 'wp-img-overlay';
    wp_img_overlay.style.display = 'none';
    wp_img_overlay.innerHTML =
        '<span class="img-handle" data-dir="nw"></span>' +
        '<span class="img-handle" data-dir="ne"></span>' +
        '<span class="img-handle" data-dir="sw"></span>' +
        '<span class="img-handle" data-dir="se"></span>' +
        '<button type="button" class="img-dots-btn" title="更多操作" aria-label="更多操作">' +
        '<svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M5 10a2 2 0 1 1 0 4 2 2 0 0 1 0-4zm7 0a2 2 0 1 1 0 4 2 2 0 0 1 0-4zm7 0a2 2 0 1 1 0 4 2 2 0 0 1 0-4z"/></svg></button>';
    document.body.appendChild(wp_img_overlay);

    // 拖拽手柄
    wp_img_overlay.querySelectorAll('.img-handle').forEach(function (h) {
        h.addEventListener('mousedown', function (e) {
            if (!wp_active_img) return;
            e.preventDefault();
            e.stopPropagation();
            wp_img_start_resize(e, h.getAttribute('data-dir'));
        });
    });
    // 三点按钮
    wp_img_overlay.querySelector('.img-dots-btn').addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        wp_toggle_img_menu();
    });

    // 图片操作菜单
    wp_img_menu = document.createElement('div');
    wp_img_menu.id = 'wp-img-menu';
    wp_img_menu.style.display = 'none';
    wp_img_menu.innerHTML =
        '<button type="button" data-act="link">替换链接</button>' +
        '<button type="button" data-act="upload">上传新照片</button>' +
        '<button type="button" data-act="library">从附件库选择</button>' +
        '<button type="button" data-act="transload">转存到附件库</button>' +
        '<button type="button" data-act="delete" class="danger">删除图片</button>';
    document.body.appendChild(wp_img_menu);
    wp_img_menu.addEventListener('click', function (e) {
        var btn = e.target.closest('button[data-act]');
        if (!btn || !wp_active_img) return;
        var act = btn.getAttribute('data-act');
        wp_img_menu.style.display = 'none';
        wp_img_menu_action(act);
    });
}

function wp_position_img_overlay() {
    if (!wp_active_img || !wp_img_overlay) return;
    var rect = wp_active_img.getBoundingClientRect();
    if (rect.width === 0 && rect.height === 0) { wp_deselect_editor_image(); return; }
    wp_img_overlay.style.left = rect.left + 'px';
    wp_img_overlay.style.top = rect.top + 'px';
    wp_img_overlay.style.width = rect.width + 'px';
    wp_img_overlay.style.height = rect.height + 'px';
    if (wp_img_menu && wp_img_menu.style.display !== 'none') {
        wp_img_menu.style.left = Math.min(rect.right + 6, window.innerWidth - 170) + 'px';
        wp_img_menu.style.top = Math.max(8, rect.top - 4) + 'px';
    }
}

function wp_select_editor_image(img) {
    wp_ensure_img_overlay();
    if (wp_active_img && wp_active_img !== img) wp_active_img.classList.remove('wp-img-selected');
    wp_active_img = img;
    img.classList.add('wp-img-selected');
    wp_img_overlay.style.display = 'block';
    wp_position_img_overlay();
    wp_hide_bubble();
}

function wp_deselect_editor_image() {
    if (wp_active_img) wp_active_img.classList.remove('wp-img-selected');
    wp_active_img = null;
    if (wp_img_overlay) wp_img_overlay.style.display = 'none';
    if (wp_img_menu) wp_img_menu.style.display = 'none';
}

// 拖拽调整大小（保持纵横比，se/ne/sw/nw 四角均可）
function wp_img_start_resize(e, dir) {
    var img = wp_active_img;
    if (!img) return;
    var startX = e.clientX, startY = e.clientY;
    var startW = img.offsetWidth, startH = img.offsetHeight;
    var ratio = startH > 0 && startW > 0 ? startH / startW : 0;
    var maxW = img.closest('#rich-editor') ? img.closest('#rich-editor').clientWidth : 2000;
    function onMove(ev) {
        var dx = ev.clientX - startX;
        var dy = ev.clientY - startY;
        var delta = (dir === 'se' || dir === 'ne') ? dx : -dx;
        if (dir === 'ne' || dir === 'nw') delta = Math.abs(dx) > Math.abs(dy) ? delta : -dy;
        var newW = Math.max(40, Math.min(startW + delta, maxW));
        img.style.width = newW + 'px';
        img.style.height = ratio ? Math.round(newW * ratio) + 'px' : 'auto';
        wp_position_img_overlay();
    }
    function onUp() {
        document.removeEventListener('mousemove', onMove);
        document.removeEventListener('mouseup', onUp);
        wp_remember_editor_selection();
    }
    document.addEventListener('mousemove', onMove);
    document.addEventListener('mouseup', onUp);
}

// 附件库：转存保存位置设置
function wp_open_transload_settings() {
    var modal = document.getElementById('transload-settings-modal');
    if (modal) modal.style.display = 'flex';
}
function wp_close_transload_settings() {
    var modal = document.getElementById('transload-settings-modal');
    if (modal) modal.style.display = 'none';
}

// 图床图片转存：下载远程图片到附件库
function wp_is_external_image(url) {
    if (!url || !/^https?:\/\//i.test(url)) return false;
    try {
        return new URL(url, window.location.href).host !== window.location.host;
    } catch (e) {
        return false;
    }
}
function wp_transload_notice(text, sticky) {
    var el = document.getElementById('wp-transload-toast');
    if (!el) {
        el = document.createElement('div');
        el.id = 'wp-transload-toast';
        el.className = 'wp-transload-toast';
        document.body.appendChild(el);
    }
    clearTimeout(el._hideTimer);
    el.textContent = text;
    el.classList.add('is-show');
    if (!sticky) {
        el._hideTimer = setTimeout(function () { el.classList.remove('is-show'); }, 2800);
    }
}
function wp_transload_image(url, onDone) {
    if (!wp_is_external_image(url)) {
        wp_alert('该图片不是外部图床链接，无需转存。');
        return;
    }
    var token = document.querySelector('input[name="_token"]');
    var fd = new FormData();
    fd.append('url', url);
    if (token) fd.append('_token', token.value);
    var endpoint = window.WP_TRANSLOAD_URL || 'transload.php';
    wp_transload_notice('正在转存图片，请稍候…', true);
    fetch(endpoint, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) {
            return r.json().catch(function () {
                return { ok: false, error: '接口返回异常，请稍后重试。' };
            });
        })
        .then(function (res) {
            if (!res.ok) {
                wp_transload_notice(res.error || '转存失败', false);
                return;
            }
            wp_transload_notice('已转存到附件库', false);
            if (typeof onDone === 'function') onDone(res.url, res);
        })
        .catch(function () {
            wp_transload_notice('转存失败，请检查网络后重试', false);
        });
}

function wp_toggle_img_menu() {
    if (!wp_img_menu) return;
    var showing = wp_img_menu.style.display !== 'none';
    if (!showing && wp_active_img) {
        var trans = wp_img_menu.querySelector('[data-act="transload"]');
        if (trans) trans.style.display = wp_is_external_image(wp_active_img.getAttribute('src')) ? '' : 'none';
    }
    wp_img_menu.style.display = showing ? 'none' : 'block';
    wp_position_img_overlay();
}

function wp_img_menu_action(act) {
    var img = wp_active_img;
    if (!img) return;
    if (act === 'delete') {
        img.remove();
        wp_deselect_editor_image();
        wp_remember_editor_selection();
    } else if (act === 'link') {
        wp_img_link_dialog(img);
    } else if (act === 'upload') {
        wp_img_upload_replace(img);
    } else if (act === 'library') {
        wp_open_media_picker(function (url) {
            if (wp_active_img) { wp_active_img.src = url; wp_position_img_overlay(); }
        });
    } else if (act === 'transload') {
        wp_transload_image(img.getAttribute('src'), function (url) {
            img.src = url;
            wp_position_img_overlay();
            wp_remember_editor_selection();
        });
    }
}

// 替换链接弹窗
function wp_img_link_dialog(img) {
    var box = document.createElement('div');
    box.className = 'modal-overlay';
    box.style.display = 'flex';
    box.innerHTML = '<div class="modal" style="width:440px;">' +
        '<div class="modal-header"><span class="card-title">替换图片链接</span>' +
        '<button type="button" class="modal-close" onclick="this.closest(\'.modal-overlay\').remove()">×</button></div>' +
        '<div class="modal-body"><div class="form-group"><label>新图片地址</label>' +
        '<input type="text" id="img-replace-url" placeholder="https://..." value="' + (img.getAttribute('src') || '').replace(/"/g, '&quot;') + '"></div></div>' +
        '<div class="modal-footer">' +
        '<button type="button" class="btn btn-secondary" onclick="this.closest(\'.modal-overlay\').remove()">取消</button>' +
        '<button type="button" class="btn btn-primary" id="img-replace-ok">确定</button></div></div>';
    document.body.appendChild(box);
    box.querySelector('#img-replace-ok').addEventListener('click', function () {
        var url = box.querySelector('#img-replace-url').value.trim();
        if (!url) { wp_alert('请输入图片地址'); return; }
        img.src = url;
        box.remove();
        wp_position_img_overlay();
        wp_remember_editor_selection();
    });
}

// 上传新照片替换（走文章页的 upload_ajax 接口）
function wp_img_upload_replace(img) {
    var input = document.createElement('input');
    input.type = 'file';
    input.accept = 'image/*';
    input.style.display = 'none';
    document.body.appendChild(input);
    input.addEventListener('change', function () {
        var file = input.files && input.files[0];
        if (!file) { input.remove(); return; }
        var token = document.querySelector('input[name="_token"]');
        var fd = new FormData();
        fd.append('file', file);
        fd.append('action', 'upload_ajax');
        if (token) fd.append('_token', token.value);
        fetch(window.location.href, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (res.ok && res.url) {
                    img.src = res.url;
                    wp_position_img_overlay();
                    wp_remember_editor_selection();
                } else {
                    wp_alert(res.error || '上传失败');
                }
            })
            .catch(function () { wp_alert('上传失败'); })
            .finally(function () { input.remove(); });
    });
    input.click();
}

// 绑定编辑器图片点击 / 浮动工具栏 / 位置跟随
document.addEventListener('DOMContentLoaded', function () {
    var rich = document.getElementById('rich-editor');
    if (!rich) return;

    rich.addEventListener('click', function (e) {
        if (e.target && e.target.tagName === 'IMG') {
            e.preventDefault();
            wp_select_editor_image(e.target);
        } else {
            wp_deselect_editor_image();
        }
    });

    // 选中文字 → 浮动工具栏
    rich.addEventListener('mouseup', function () { setTimeout(wp_update_bubble, 10); });
    rich.addEventListener('keyup', function () { setTimeout(wp_update_bubble, 10); });
    document.addEventListener('selectionchange', function () {
        var sel = window.getSelection();
        if (!sel || sel.isCollapsed) { wp_hide_bubble(); return; }
        wp_update_bubble();
    });

    // 点击空白 / 按 Esc 取消图片选中
    document.addEventListener('click', function (e) {
        if (!wp_active_img) return;
        if (e.target.closest('#wp-img-overlay') || e.target.closest('#wp-img-menu')) return;
        if (e.target.tagName === 'IMG' && rich.contains(e.target)) return;
        wp_deselect_editor_image();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { wp_deselect_editor_image(); wp_hide_bubble(); }
    });

    // 滚动/缩放时跟随图片
    window.addEventListener('scroll', function () { if (wp_active_img) wp_position_img_overlay(); }, true);
    window.addEventListener('resize', function () { if (wp_active_img) wp_position_img_overlay(); });
    // 输入导致图片位置变化时跟随
    rich.addEventListener('input', function () { if (wp_active_img) wp_position_img_overlay(); });
});

// ===== 编辑器音频：右上角三点菜单 =====
var wp_active_audio = null;
var wp_audio_menu = null;
var WP_AUDIO_DOTS_ICON = '<span style="font-size:15px;font-weight:700;line-height:1;">…</span>';
var WP_AUDIO_PLAY_ICON = '<svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M8 5v14l11-7z"/></svg>';
var WP_AUDIO_PAUSE_ICON = '<svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M6 5h4v14H6zm8 0h4v14h-4z"/></svg>';
var WP_AUDIO_PLACEHOLDER = '___WP_AUDIO_MENU_BUTTON___';

function wp_audio_get_block(audio) {
    if (!audio) return null;
    var block = audio.closest('.wp-audio-block');
    var rich = document.getElementById('rich-editor');
    return block && rich && rich.contains(block) ? block : null;
}

// 旧文章中的 audio 没有外层容器，在选中时自动补齐
function wp_audio_ensure_block(audio) {
    var existing = wp_audio_get_block(audio);
    if (existing) {
        existing.setAttribute('contenteditable', 'false');
        return existing;
    }
    var rich = document.getElementById('rich-editor');
    if (!rich || !audio || !rich.contains(audio) || !audio.parentNode) return null;
    var parent = audio.parentNode;
    var inParagraph = !!audio.closest('p');
    var block = document.createElement(inParagraph ? 'span' : 'div');
    block.className = 'wp-audio-block';
    block.setAttribute('data-align', 'left');
    block.setAttribute('contenteditable', 'false');
    block.style.display = 'block';
    block.style.textAlign = 'left';
    if (!inParagraph && parent.nodeType === 1 && parent.tagName === 'SPAN' && parent.childNodes.length === 1 && parent.parentNode) {
        parent.parentNode.insertBefore(block, parent);
        block.appendChild(audio);
        parent.remove();
    } else {
        parent.insertBefore(block, audio);
        block.appendChild(audio);
    }
    return block;
}

function wp_audio_get_alignment(audio) {
    var block = wp_audio_get_block(audio);
    var value = block ? (block.getAttribute('data-align') || block.style.textAlign) : '';
    return ['left', 'center', 'right'].indexOf(value) !== -1 ? value : 'left';
}

function wp_ensure_audio_menu() {
    if (wp_audio_menu) return;
    wp_audio_menu = document.createElement('div');
    wp_audio_menu.id = 'wp-audio-menu';
    wp_audio_menu.setAttribute('role', 'menu');
    wp_audio_menu.style.display = 'none';
    document.body.appendChild(wp_audio_menu);
    wp_audio_menu.addEventListener('mousedown', function (e) { e.preventDefault(); });
    wp_audio_menu.addEventListener('click', function (e) {
        var item = e.target.closest ? e.target.closest('[data-audio-item]') : null;
        if (!item || !wp_active_audio) return;
        var act = item.getAttribute('data-audio-item');
        wp_audio_menu_action(act, item);
    });
}

function wp_audio_build_menu_html(audio) {
    var playing = !audio.paused;
    var autoplay = !!audio.autoplay;
    var loop = !!audio.loop;
    var hidden = !!audio.hidden;
    var align = wp_audio_get_alignment(audio);
    function check(on) { return '<span class="audio-menu-check">' + (on ? '✓' : '') + '</span>'; }
    var html = '';
    html += '<button type="button" data-audio-item="play" class="audio-menu-item">' +
        '<span class="audio-menu-icon">' + (playing ? WP_AUDIO_PAUSE_ICON : WP_AUDIO_PLAY_ICON) + '</span>' +
        '<span class="audio-menu-label">' + (playing ? '暂停' : '播放') + '</span>' +
        '<span class="audio-menu-value">' + (playing ? '正在播放' : '已暂停') + '</span></button>';
    html += '<button type="button" data-audio-item="autoplay" class="audio-menu-item">' +
        '<span class="audio-menu-icon"><svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M12 4a8 8 0 1 0 7.7 10h-2.1A6 6 0 1 1 12 6c1.7 0 3.2.7 4.3 1.8L13 11h7V4l-2.4 2.4A8 8 0 0 0 12 4z"/></svg></span>' +
        '<span class="audio-menu-label">自动播放</span>' + check(autoplay) + '</button>';
    html += '<button type="button" data-audio-item="loop" class="audio-menu-item">' +
        '<span class="audio-menu-icon"><svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M17 2l4 4-4 4V7H7a3 3 0 0 0-3 3v2H2v-2a5 5 0 0 1 5-5h10V2zm-10 20-4-4 4-4v3h10a3 3 0 0 0 3-3v-2h2v2a5 5 0 0 1-5 5H7v3z"/></svg></span>' +
        '<span class="audio-menu-label">循环播放</span>' + check(loop) + '</button>';
    html += '<div class="audio-menu-separator"></div>';
    html += '<div class="audio-menu-subtitle">位置</div>';
    ['left', 'center', 'right'].forEach(function (v) {
        var label = v === 'left' ? '居左' : (v === 'center' ? '居中' : '居右');
        html += '<button type="button" data-audio-item="align" data-align="' + v + '" class="audio-menu-item">' +
            '<span class="audio-menu-icon"><svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M4 5h16v2H4zm0 6h10v2H4zm0 6h16v2H4z"/></svg></span>' +
            '<span class="audio-menu-label">' + label + '</span>' + check(align === v) + '</button>';
    });
    html += '<div class="audio-menu-separator"></div>';
    html += '<button type="button" data-audio-item="replace" class="audio-menu-item">' +
        '<span class="audio-menu-icon"><svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M17.65 6.35C16.2 4.9 14.21 4 12 4a8 8 0 1 0 8 8h-2a6 6 0 1 1-1.76-4.24L13 11h8V3l-3.35 3.35z"/></svg></span>' +
        '<span class="audio-menu-label">替换音频</span></button>';
    html += '<div class="audio-menu-separator"></div>';
    html += '<button type="button" data-audio-item="toggle-hidden" class="audio-menu-item' + (hidden ? ' is-muted' : '') + '">' +
        '<span class="audio-menu-icon"><svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M1 12s3.6-7 11-7 11 7 11 7-3.6 7-11 7S1 12 1 12zm11-2a2 2 0 1 0 0 4 2 2 0 0 0 0-4z"/></svg></span>' +
        '<span class="audio-menu-label">' + (hidden ? '已隐藏前台' : '前台可见') + '</span>' + check(hidden) + '</button>';
    html += '<div class="audio-menu-separator"></div>';
    html += '<button type="button" data-audio-item="delete" class="audio-menu-item audio-menu-danger">' +
        '<span class="audio-menu-icon"><svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M9 3h6l1 2h4v2H4V5h4l1-2zm-3 6h12l-1 12H7L6 9zm4 2v8h1.5v-8H10zm3 0v8h1.5v-8H13z"/></svg></span>' +
        '<span class="audio-menu-label">删除音频</span></button>';
    return html;
}

function wp_toggle_audio_menu(audio) {
    if (!audio) return;
    if (wp_active_audio === audio && wp_audio_menu && wp_audio_menu.style.display !== 'none') {
        wp_close_audio_menu();
        return;
    }
    wp_active_audio = audio;
    wp_audio_ensure_block(audio);
    audio.classList.add('wp-audio-selected');
    if (!audio._wpAudioBound) {
        ['play', 'pause', 'ended'].forEach(function (ev) {
            audio.addEventListener(ev, function () {
                if (wp_active_audio === audio && wp_audio_menu && wp_audio_menu.style.display !== 'none') {
                    wp_audio_menu.innerHTML = wp_audio_build_menu_html(audio);
                }
            });
        });
        audio._wpAudioBound = true;
    }
    wp_ensure_audio_menu();
    wp_audio_menu.innerHTML = wp_audio_build_menu_html(audio);
    wp_position_audio_menu();
    wp_hide_bubble();
    if (typeof wp_deselect_editor_image === 'function') wp_deselect_editor_image();
}

function wp_close_audio_menu() {
    if (wp_active_audio) wp_active_audio.classList.remove('wp-audio-selected');
    wp_active_audio = null;
    if (wp_audio_menu) wp_audio_menu.style.display = 'none';
}

function wp_position_audio_menu() {
    if (!wp_active_audio || !wp_audio_menu) return;
    var block = wp_audio_get_block(wp_active_audio);
    if (!block) { wp_close_audio_menu(); return; }
    var rich = document.getElementById('rich-editor');
    if (!rich || !rich.contains(wp_active_audio) || wp_current_mode !== 'rich') {
        wp_close_audio_menu(); return;
    }
    var rect = block.getBoundingClientRect();
    wp_audio_menu.style.display = 'block';
    var mw = wp_audio_menu.offsetWidth;
    var mh = wp_audio_menu.offsetHeight;
    var left = rect.right - mw;
    left = Math.max(8, Math.min(left, window.innerWidth - mw - 8));
    var top = rect.top + 28;
    if (top + mh > window.innerHeight - 8) top = Math.max(8, rect.bottom - mh);
    if (top < 8) top = rect.bottom + 8;
    wp_audio_menu.style.left = left + 'px';
    wp_audio_menu.style.top = top + 'px';
}

function wp_audio_menu_action(act, item) {
    var audio = wp_active_audio;
    if (!audio) return;
    var needReload = true;
    if (act === 'play') {
        if (audio.paused) { var p = audio.play(); if (p && p.catch) p.catch(function () {}); } else { audio.pause(); }
    } else if (act === 'autoplay') {
        audio.autoplay = !audio.autoplay;
    } else if (act === 'loop') {
        audio.loop = !audio.loop;
    } else if (act === 'align') {
        var v = item.getAttribute('data-align') || 'left';
        var block = wp_audio_ensure_block(audio);
        if (block) {
            block.setAttribute('data-align', v);
            block.style.textAlign = v;
        }
    } else if (act === 'replace') {
        wp_audio_replace(audio);
        needReload = false;
    } else if (act === 'toggle-hidden') {
        audio.hidden = !audio.hidden;
    } else if (act === 'delete') {
        var block = wp_audio_get_block(audio);
        if (block) block.remove(); else audio.remove();
        wp_close_audio_menu();
        wp_remember_editor_selection();
        return;
    }
    if (needReload && wp_audio_menu) wp_audio_menu.innerHTML = wp_audio_build_menu_html(audio);
    wp_position_audio_menu();
    wp_remember_editor_selection();
}

function wp_audio_replace(audio) {
    if (!audio) return;
    // 复用 insert-modal，默认填入当前音频地址，同时标记为替换模式
    wp_insert_type = 'audio';
    wp_open_insert();
    var urlInput = document.getElementById('insert-url');
    if (urlInput && audio.src) urlInput.value = audio.src;
    wp_insert_replace_audio = audio;
}

// 确认插入 / 替换时使用的音频选项需要同步到目标 audio 上
var wp_insert_replace_audio = null;

// 绑定三点按钮点击、菜单定位与外部点击关闭
document.addEventListener('DOMContentLoaded', function () {
    var rich = document.getElementById('rich-editor');
    if (!rich) return;

    // 在现有 wp_insert_type/wp_open_insert 中，audio 替换模式也要走设置表单
    if (typeof wp_insert_type !== 'undefined') {
        // wp_open_insert 已在上方定义，audio 分支会弹出配置
    }

    // 给 wp-audio-block 自动注入三点按钮
    function injectDots(block) {
        if (!block || block.getAttribute('data-audio-dots') === '1') return;
        var dots = document.createElement('button');
        dots.type = 'button';
        dots.className = 'wp-audio-dots';
        dots.setAttribute('aria-label', '音频设置');
        dots.innerHTML = WP_AUDIO_DOTS_ICON;
        dots.addEventListener('click', function (e) {
            e.stopPropagation();
            var audio = block.querySelector('audio');
            if (audio) wp_toggle_audio_menu(audio);
        });
        block.appendChild(dots);
        block.setAttribute('data-audio-dots', '1');
    }

    // 清掉历史正文中残留的三点按钮，再重新注入可用的按钮
    rich.querySelectorAll('.wp-audio-dots').forEach(function (btn) { btn.remove(); });
    rich.querySelectorAll('.wp-audio-block').forEach(function (block) { block.removeAttribute('data-audio-dots'); });

    // 初次渲染 & 每次 DOM 变化时给 block 补上三点按钮
    var mo = new MutationObserver(function (records) {
        rich.querySelectorAll('.wp-audio-block').forEach(injectDots);
    });
    mo.observe(rich, { childList: true, subtree: true });
    rich.querySelectorAll('.wp-audio-block').forEach(injectDots);

    // 直接点击旧 audio（没有 block）时，自动补齐 block 再打开菜单
    rich.addEventListener('click', function (e) {
        var audio = e.target.closest ? e.target.closest('audio') : null;
        if (!audio || !rich.contains(audio)) return;
        var block = wp_audio_ensure_block(audio);
        if (block) injectDots(block);
        wp_toggle_audio_menu(audio);
    });

    document.addEventListener('click', function (e) {
        if (!wp_active_audio) return;
        if (e.target.closest && (e.target.closest('#wp-audio-menu') || e.target.closest('.wp-audio-dots'))) return;
        var audio = e.target.closest ? e.target.closest('audio') : null;
        if (audio && rich.contains(audio)) return;
        wp_close_audio_menu();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') wp_close_audio_menu();
    });
    window.addEventListener('scroll', function () { if (wp_active_audio) wp_position_audio_menu(); }, true);
    window.addEventListener('resize', function () { if (wp_active_audio) wp_position_audio_menu(); });
});

// ===== 首页模块构建器 =====
var wp_modules = [];
var wp_editing_index = -1;
var wp_editing_snapshot = null;
var wp_dragged_id = null;
var wp_module_drop_target = null;

var WP_MODULE_TYPE_LABELS = {
    topbar: '顶栏', cover: '封面图 / 轮播图', heatmap: '热力图', latest: '最新文章',
    category: '分类文章', 'featured-category': '精选分类', 'featured-tag': '精选标签', pinned: '置顶精选',
    waterfall: '瀑布流', comments: '显示评论',
    tags: '标签滚动', timeline: '时间线', promise: '约定', elapsed: '已过', 'github-profile': 'GitHub 主页',
    seasons: '四季', 'letter-comments': '许愿贴（评论）', 'comment-scroll': '竖排书法评论', about: '关于', veil: '蒙版 / 纱罩', html: 'HTML 自定义', background: '背景',
    posts: '文章列表（双栏）', 'author-card': '管理员卡片', categories: '分类列表', 'tags-cloud': '标签云',
    calendar: '日历', 'sticky-posts': '置顶文章', 'friend-links': '友情链接', footer: '底栏'
};

function wp_init_module_builder() {
    if (typeof WP_HOME_MODULES === 'undefined') { return; }
    wp_modules = JSON.parse(JSON.stringify(WP_HOME_MODULES || []));
    wp_render_module_list();
    // 字段实时同步（事件委托，兼容动态生成的表单）
    document.addEventListener('input', wp_module_field_sync);
    document.addEventListener('change', wp_module_field_sync);
}

function wp_module_field_sync(e) {
    var f = e.target.closest('[data-module-field]');
    if (!f || wp_editing_index < 0) { return; }
    var key = f.getAttribute('data-key');
    if (!key) { return; }
    var t = e.target;
    var val;
    if (t.type === 'checkbox') { val = t.checked ? 1 : 0; }
    else if (t.multiple) { val = Array.prototype.map.call(t.selectedOptions, function (o) { return o.value; }); }
    else if (t.type === 'number') { val = parseInt(t.value, 10) || 0; }
    else { val = t.value; }
    wp_modules[wp_editing_index].settings[key] = val;
    wp_sync_modules_input();
    if (key === 'style' && wp_modules[wp_editing_index].type === 'heatmap') {
        wp_heatmap_toggle_settings(val);
    }
    if (key === 'auto_seasons' && wp_modules[wp_editing_index].type === 'seasons') {
        wp_seasons_toggle_mode();
    }
    if (key === 'link_source' && wp_modules[wp_editing_index].type === 'about') {
        wp_about_toggle_links();
    }
}

function wp_heatmap_toggle_settings(style) {
    var body = document.getElementById('module-settings-body');
    if (!body) { return; }
    body.querySelectorAll('[data-heatmap-only]').forEach(function (field) {
        field.style.display = field.getAttribute('data-heatmap-only') === style ? '' : 'none';
    });
}

function wp_sync_modules_input() {
    var el = document.getElementById('home-modules-input');
    if (el) { el.value = JSON.stringify(wp_modules); }
}

function wp_module_summary(mod) {
    var s = mod.settings || {};
    function findMenuName(id) {
        id = String(id); if (!id) { return '默认主导航'; }
        for (var i = 0; i < (WP_MODULE_MENUS || []).length; i++) {
            if (String(WP_MODULE_MENUS[i].id) === id) { return WP_MODULE_MENUS[i].name; }
        }
        return '默认主导航';
    }
    function findCatName(id) {
        id = String(id);
        for (var i = 0; i < (WP_MODULE_CATEGORIES || []).length; i++) {
            if (String(WP_MODULE_CATEGORIES[i].id) === id) { return WP_MODULE_CATEGORIES[i].name; }
        }
        return '未选择分类';
    }
    function findTagName(id) {
        id = String(id);
        for (var i = 0; i < (WP_MODULE_TAGS || []).length; i++) {
            if (String(WP_MODULE_TAGS[i].id) === id) { return WP_MODULE_TAGS[i].name; }
        }
        return '未选择标签';
    }
    switch (mod.type) {
        case 'topbar': return findMenuName(s.menu_id);
        case 'cover': return (s.images ? s.images.length : 0) + ' 张图片';
        case 'heatmap': return (s.style === 'contribution' ? '贡献图' : '波形图') + ' · ' + (s.days || 365) + ' 天';
        case 'latest': return '显示 ' + (s.count || 5) + ' 篇';
        case 'category': return String(s.category_id) === '0' ? '未选择分类' : findCatName(s.category_id);
        case 'featured-category': return (String(s.category_id) === '0' ? '未选择分类' : findCatName(s.category_id)) + ' · 每行 ' + (s.columns || 3) + ' 个';
        case 'featured-tag': return (String(s.tag_id) === '0' || !s.tag_id ? '未选择标签' : findTagName(s.tag_id)) + ' · 每行 ' + (s.columns || 3) + ' 个';
        case 'pinned': return '已选 ' + ((s.post_ids || []).length) + ' 篇 · 每行 ' + (s.columns || 3) + ' 个';
        case 'waterfall': return (s.count || 9) + ' 篇';
        case 'comments': return s.show_all ? '全部评论' : (s.count || 8) + ' 条';
        case 'promise': return (s.start_date || '未设开始') + ' 至 ' + (s.end_date || '未设结束');
        case 'elapsed': return '自 ' + (s.start_date || '未设开始') + ' 至今';
        case 'github-profile': return ((s.websites || []).length) + ' 个网站 · ' + ((s.repositories || []).length) + ' 个仓库';
        case 'seasons': return (s.auto_seasons == null || s.auto_seasons ? '按季节自动归类' : '自定义分类') + ' · 每行 ' + (s.columns || 3) + ' 个';
        case 'letter-comments': return '已选 ' + ((s.comment_ids || []).length) + ' 条评论';
        case 'comment-scroll':
            if (s.custom_text && String(s.custom_text).trim()) {
                var customCount = String(s.custom_text).split(/\r?\n/).filter(function (x) { return x.trim(); }).length;
                return '自定义 ' + customCount + ' 条 · ' + (s.direction === 'rtl' ? '从右到左' : '从左到右');
            }
            return ((s.comment_ids || []).length ? '已选 ' + s.comment_ids.length + ' 条' : '全部评论') + ' · ' + (s.direction === 'rtl' ? '从右到左' : '从左到右');
        case 'about': return (s.title || '清越') + ' · ' + (s.link_source === 'custom' ? '自定义友链' : '系统友链');
        case 'veil': return (s.opacity == null ? 22 : s.opacity) + '% 纱罩 · ' + String(s.text || '').replace(/\n/g, ' ').slice(0, 12);
        case 'html': return s.content ? '已填写内容' : '空内容';
        case 'background': return (s.bg ? '已设置背景' : '默认背景') + ' · 每页 ' + (s.per_page || 10) + ' 篇';
        case 'posts': return '每页 ' + (s.per_page || 10) + ' 篇';
        case 'author-card': return s.nickname || '读取管理员资料';
        case 'categories': return s.title || '栏目分类';
        case 'tags-cloud': return s.title || '标签云';
        case 'tags': return '全站标签';
        case 'footer': return s.menu_id ? '已选菜单' : '无菜单';
        default: return '';
    }
}

function wp_render_module_list() {
    var list = document.getElementById('module-list');
    if (!list) { return; }
    wp_bind_module_list_drag(list);
    list.innerHTML = '';
    wp_modules.forEach(function (mod) {
        var row = document.createElement('div');
        row.className = 'module-row' + (mod.hidden ? ' is-hidden' : '');
        row.draggable = true;
        row.setAttribute('data-id', mod.id);
        var label = WP_MODULE_TYPE_LABELS[mod.type] || mod.type;
        var summary = (mod.hidden ? '已隐藏' + (wp_module_summary(mod) ? ' · ' : '') : '') + wp_module_summary(mod);
        var safeId = String(mod.id).replace(/'/g, "\\'");
        var eyeIcon = mod.hidden
            ? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.7 5.1A10.8 10.8 0 0 1 12 5c7 0 10 7 10 7a17 17 0 0 1-2.1 3.1M6.6 6.6C3.2 8.8 2 12 2 12s3 7 10 7c1.8 0 3.4-.4 4.8-1.1M3 3l18 18M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>'
            : '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>';
        row.innerHTML =
            '<span class="module-drag" title="拖拽排序">⠿</span>' +
            '<span class="module-name" onclick="wp_open_module_settings(\'' + safeId + '\')">' +
              wp_esc_html(label) + (summary ? ' <small>' + wp_esc_html(summary) + '</small>' : '') +
            '</span>' +
            '<span class="module-actions">' +
              '<button type="button" class="module-visibility-btn" onclick="wp_toggle_module_visibility(\'' + safeId + '\')" title="' + (mod.hidden ? '显示模块' : '隐藏模块') + '" aria-label="' + (mod.hidden ? '显示模块' : '隐藏模块') + '" aria-pressed="' + (mod.hidden ? 'true' : 'false') + '">' + eyeIcon + '</button>' +
              '<button type="button" class="btn btn-sm btn-secondary" onclick="wp_open_module_settings(\'' + safeId + '\')">设置</button>' +
              '<button type="button" class="btn btn-sm btn-danger" onclick="wp_remove_module(\'' + safeId + '\')">删除</button>' +
            '</span>';
        row.addEventListener('dragstart', function (e) {
            wp_dragged_id = mod.id;
            row.classList.add('dragging');
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', String(mod.id));
        });
        row.addEventListener('dragend', function () {
            row.classList.remove('dragging');
            wp_dragged_id = null;
            wp_clear_module_drop_indicator();
        });
        list.appendChild(row);
    });
    wp_sync_modules_input();
}

function wp_bind_module_list_drag(list) {
    if (list.dataset.dragBound === '1') { return; }
    list.dataset.dragBound = '1';

    list.addEventListener('dragover', function (e) {
        if (!wp_dragged_id) { return; }
        e.preventDefault();
        e.dataTransfer.dropEffect = 'move';
        wp_update_module_drop_target(list, e.clientY);
    });
    list.addEventListener('drop', function (e) {
        if (!wp_dragged_id) { return; }
        e.preventDefault();
        var target = wp_module_drop_target;
        if (!target) { wp_update_module_drop_target(list, e.clientY); target = wp_module_drop_target; }
        if (target) { wp_reorder_modules(wp_dragged_id, target.id, target.position); }
        wp_dragged_id = null;
        wp_clear_module_drop_indicator();
    });
    list.addEventListener('dragleave', function (e) {
        if (!e.relatedTarget || !list.contains(e.relatedTarget)) {
            wp_clear_module_drop_indicator();
        }
    });
}

function wp_update_module_drop_target(list, clientY) {
    var rows = Array.prototype.slice.call(list.querySelectorAll('.module-row:not(.dragging)'));
    if (!rows.length) {
        wp_clear_module_drop_indicator();
        return;
    }
    var target = null;
    rows.some(function (row) {
        var rect = row.getBoundingClientRect();
        if (clientY < rect.top) {
            target = { row: row, position: 'before' };
            return true;
        }
        if (clientY <= rect.bottom) {
            target = { row: row, position: clientY < rect.top + rect.height / 2 ? 'before' : 'after' };
            return true;
        }
        return false;
    });
    if (!target) {
        target = { row: rows[rows.length - 1], position: 'after' };
    }
    wp_set_module_drop_target(target.row, target.position);
}

function wp_set_module_drop_target(row, position) {
    var id = row.getAttribute('data-id');
    if (wp_module_drop_target && wp_module_drop_target.id === id && wp_module_drop_target.position === position) {
        return;
    }
    wp_clear_module_drop_indicator();
    row.classList.add('drop-' + position);
    wp_module_drop_target = { id: id, position: position };
}

function wp_clear_module_drop_indicator() {
    document.querySelectorAll('#module-list .module-row.drop-before, #module-list .module-row.drop-after').forEach(function (row) {
        row.classList.remove('drop-before', 'drop-after');
    });
    wp_module_drop_target = null;
}

function wp_toggle_module_visibility(id) {
    for (var i = 0; i < wp_modules.length; i++) {
        if (wp_modules[i].id === id) {
            wp_modules[i].hidden = wp_modules[i].hidden ? 0 : 1;
            break;
        }
    }
    wp_render_module_list();
}

function wp_reorder_modules(draggedId, targetId, position) {
    var from = -1;
    wp_modules.forEach(function (m, i) { if (m.id === draggedId) { from = i; } });
    if (from < 0 || draggedId === targetId) { return; }
    var item = wp_modules.splice(from, 1)[0];
    var targetIndex = -1;
    wp_modules.forEach(function (m, i) { if (m.id === targetId) { targetIndex = i; } });
    if (targetIndex < 0) { wp_modules.splice(from, 0, item); return; }
    wp_modules.splice(targetIndex + (position === 'after' ? 1 : 0), 0, item);
    wp_render_module_list();
}

function wp_remove_module(id) {
    if (!wp_confirm('删除该模块？前台将不再显示此模块。')) { return; }
    wp_modules = wp_modules.filter(function (m) { return m.id !== id; });
    wp_render_module_list();
}

function wp_module_default_settings(type) {
    switch (type) {
        case 'topbar': return { menu_id: '', bg: '' };
        case 'cover': return { bg: '', images: [], height: 400, fit: 'cover', align: 'left', title: '', subtitle: '', title_size: 75, subtitle_size: 40, text_color: '#ffffff', veil: 26 };
        case 'heatmap': return { title: '写作热力图', style: 'wave', days: 365, height: 110, bar_width: 2, color: '#0f9d76', cell_size: 12, cell_gap: 3 };
        case 'latest': return { count: 5, columns: 1 };
        case 'category': return { title: '', category_id: 0, count: 5, columns: 1 };
        case 'featured-category': return { title: '', category_id: 0, count: 6, columns: 3, show_avatar: 1, show_excerpt: 1 };
        case 'featured-tag': return { title: '', tag_id: 0, count: 6, columns: 3, show_avatar: 1, show_excerpt: 1 };
        case 'pinned': return { title: '', post_ids: [], columns: 3, show_avatar: 1, show_excerpt: 1 };
        case 'waterfall': return { count: 9 };
        case 'comments': return { count: 8, show_all: 0 };
        case 'html': return { content: '' };
        case 'background': return { bg: '', avatar: '', nickname: '', signature: '', height: 320, per_page: 10 };
        case 'posts': return { per_page: 10, show_cover: 1 };
        case 'author-card': return { avatar: '', nickname: '', signature: '' };
        case 'categories': return { title: '栏目分类' };
        case 'tags-cloud': return { title: '标签云' };
        case 'tags': return {};
        case 'timeline': return { title: '时间线', direction: 'vertical-down', items: [] };
        case 'promise': return { title: '共赴十年之约', start_date: '2020-05-31', end_date: '2030-05-31', color: '#334537' };
        case 'elapsed': return { title: '我们已经走过', start_date: '2020-05-31', color: '#334537' };
        case 'github-profile':
            var ghRepos = [];
            for (var ghIndex = 0; ghIndex < 6; ghIndex++) {
                ghRepos.push({ name: '', url: '', description: '', language: '', stars: 0, forks: 0 });
            }
            return { title: '开源与作品', avatar: '', name: '', username: '', bio: '', profile_url: '', websites: [], repositories: ghRepos };
        case 'seasons':
            return {
                title: '四季', auto_seasons: 1, columns: 3, radius: 18,
                spring_label: '春', spring_image: '', spring_category: 0,
                summer_label: '夏', summer_image: '', summer_category: 0,
                autumn_label: '秋', autumn_image: '', autumn_category: 0,
                winter_label: '冬', winter_image: '', winter_category: 0
            };
        case 'letter-comments': return { title: '许愿贴', comment_ids: [] };
        case 'comment-scroll': return { title: '笔底烟云', comment_ids: [], custom_text: '', direction: 'ltr', speed: 65, font_size: 18 };
        case 'about': return { title: '清越', image: '', bg: '#f2f6fc', article_id: 0, links_title: '莫愁前路无知己', link_source: 'system', links: [] };
        case 'veil': return { text: '清越\n见山见水\n亦见自己', color: '#c3dfd4', text_color: '#334537', opacity: 22, font_size: 26, align: 'center' };
        case 'footer': return { menu_id: '', bg: '', desc: '', copyright: '' };
        default: return {};
    }
}

function wp_open_module_picker() {
    var body = document.getElementById('module-picker-body');
    if (!body) { return; }
    var types = (typeof WP_MODULE_TYPES !== 'undefined' && WP_MODULE_TYPES)
        ? Object.keys(WP_MODULE_TYPES)
        : ['topbar', 'cover', 'latest', 'category', 'waterfall', 'comments', 'tags', 'timeline', 'footer'];
    body.innerHTML = types.map(function (t) {
        var label = WP_MODULE_TYPE_LABELS[t] || t;
        var count = wp_modules.filter(function (mod) { return mod.type === t; }).length;
        return '<button type="button" class="module-pick-item' + (count ? ' is-added' : '') + '"' +
            ' onclick="wp_add_module(\'' + t + '\')"' +
            ' title="' + (count ? '已添加 ' + count + ' 个，点击可再次添加' : '点击添加') + '"' +
            ' aria-label="' + wp_esc_html(label) + (count ? '，已添加' : '') + '">' + wp_esc_html(label) + '</button>';
    }).join('');
    document.getElementById('module-picker-modal').style.display = 'flex';
}
function wp_close_module_picker() { var m = document.getElementById('module-picker-modal'); if (m) { m.style.display = 'none'; } }

function wp_add_module(type) {
    var id = type + '-' + Math.random().toString(36).slice(2, 8);
    wp_modules.push({ id: id, type: type, settings: wp_module_default_settings(type) });
    wp_close_module_picker();
    wp_render_module_list();
    wp_open_module_settings(id);
}

function wp_open_module_settings(id) {
    var idx = -1;
    wp_modules.forEach(function (m, i) { if (m.id === id) { idx = i; } });
    if (idx < 0) { return; }
    wp_editing_index = idx;
    wp_editing_snapshot = JSON.parse(JSON.stringify(wp_modules[idx]));
    var mod = wp_modules[idx];
    document.getElementById('module-settings-title').textContent = (WP_MODULE_TYPE_LABELS[mod.type] || mod.type) + ' · 设置';
    var body = document.getElementById('module-settings-body');
    body.innerHTML = wp_module_settings_html(mod);
    wp_init_color_fields(body);
    document.getElementById('module-settings-modal').style.display = 'flex';
    if (mod.type === 'cover') { wp_render_cover_image_list(); }
    if (mod.type === 'timeline') { wp_render_timeline_rows(); }
    if (mod.type === 'friend-links') { wp_render_friendlink_rows(); }
    if (mod.type === 'github-profile') { wp_render_github_rows(); }
    if (mod.type === 'seasons') { wp_seasons_toggle_mode(); }
    if (mod.type === 'about') { wp_about_render_links(); wp_about_toggle_links(); }
    if (mod.type === 'heatmap') { wp_heatmap_toggle_settings(mod.settings.style || 'wave'); }
}
function wp_close_module_settings() {
    var m = document.getElementById('module-settings-modal'); if (m) { m.style.display = 'none'; }
    wp_editing_index = -1; wp_editing_snapshot = null;
}
function wp_cancel_module_settings() {
    if (wp_editing_index >= 0 && wp_editing_snapshot) {
        wp_modules[wp_editing_index] = wp_editing_snapshot;
        wp_sync_modules_input();
    }
    wp_close_module_settings();
}
function wp_apply_module_settings() {
    wp_render_module_list(); // 刷新摘要
    wp_close_module_settings();
}

/* 背景模块：长方形 + 号图片选择器（点击弹出 上传 / 附件库 / 链接 面板） */
function wp_module_bg_field_html(key, label, val, hint) {
    return '<div class="form-group"><label>' + wp_esc_html(label) + '</label>' +
        '<div class="img-pick-wrap" id="img-pick-wrap-' + key + '">' +
          wp_module_bg_box_html(key, val) +
          '<div class="cover-action-menu img-pick-menu" id="img-pick-menu-' + key + '" style="display:none;"></div>' +
        '</div>' +
        (hint ? '<span class="hint" style="display:block;margin-top:6px;">' + wp_esc_html(hint) + '</span>' : '') +
        '</div>';
}
function wp_module_bg_box_html(key, val) {
    var inner = val
        ? '<img src="' + wp_esc_html(val) + '" alt="" class="img-pick-preview">'
        : '<span class="img-pick-plus">+</span>';
    return '<div class="img-pick-box" onclick="wp_module_bg_toggle(event,\'' + key + '\')" title="点击设置图片">' + inner + '</div>';
}
function wp_module_bg_toggle(e, key) {
    if (e) { e.stopPropagation(); }
    var menu = document.getElementById('img-pick-menu-' + key);
    if (!menu) { return; }
    if (!menu.innerHTML) { menu.innerHTML = wp_bg_menu_html(key); }
    var showing = menu.style.display !== 'none';
    wp_close_bg_menus(menu);
    menu.style.display = showing ? 'none' : 'flex';
}
function wp_close_bg_menus(except) {
    document.querySelectorAll('.img-pick-menu').forEach(function (m) {
        if (m !== except) { m.style.display = 'none'; m.classList.remove('is-link'); }
    });
}
function wp_bg_menu_html(key) {
    var has = !!(wp_modules[wp_editing_index] && wp_modules[wp_editing_index].settings[key]);
    return '<button type="button" onclick="wp_module_bg_upload(\'' + key + '\')">上传</button>' +
        '<button type="button" onclick="wp_module_bg_library(\'' + key + '\')">附件库</button>' +
        '<button type="button" onclick="wp_module_bg_link(event,\'' + key + '\')">链接</button>' +
        (has ? '<button type="button" class="cover-action-danger" onclick="wp_module_bg_remove(\'' + key + '\')">删除</button>' : '');
}
function wp_module_bg_set(key, url) {
    if (wp_editing_index < 0) { return; }
    wp_modules[wp_editing_index].settings[key] = url || '';
    wp_close_bg_menus();
    wp_module_bg_refresh_box(key);
    wp_sync_modules_input();
}
function wp_module_bg_refresh_box(key) {
    var wrap = document.getElementById('img-pick-wrap-' + key);
    if (!wrap || wp_editing_index < 0) { return; }
    var val = wp_modules[wp_editing_index].settings[key] || '';
    var box = wrap.querySelector('.img-pick-box');
    if (box) { box.outerHTML = wp_module_bg_box_html(key, val); }
    var menu = document.getElementById('img-pick-menu-' + key);
    if (menu) { menu.innerHTML = ''; }
}
function wp_module_bg_upload(key) {
    wp_close_bg_menus();
    if (typeof wp_upload_media_file !== 'function') { return; }
    wp_upload_media_file(function (url) { wp_module_bg_set(key, url); }, 'image/*');
}
function wp_module_bg_library(key) {
    wp_close_bg_menus();
    if (typeof wp_open_media_picker !== 'function') { return; }
    wp_open_media_picker(function (url) { wp_module_bg_set(key, url); });
}
function wp_module_bg_link(e, key) {
    e.stopPropagation();
    var menu = e.target.closest('.img-pick-menu');
    if (!menu) { return; }
    var current = (wp_modules[wp_editing_index] && wp_modules[wp_editing_index].settings[key]) || '';
    menu.classList.add('is-link');
    menu.innerHTML = '<input type="url" id="img-pick-link-' + key + '" placeholder="https://..." value="' + wp_esc_html(current) + '">' +
        '<div class="cover-link-actions"><button type="button" onclick="wp_module_bg_link_back(event,\'' + key + '\')">取消</button>' +
        '<button type="button" class="is-primary" onclick="wp_module_bg_apply_link(event,\'' + key + '\')">确定</button></div>';
    var input = menu.querySelector('input');
    if (input) {
        input.focus();
        input.addEventListener('keydown', function (ev) {
            if (ev.key === 'Enter') { ev.preventDefault(); wp_module_bg_apply_link(ev, key); }
        });
    }
}
function wp_module_bg_link_back(e, key) {
    e.stopPropagation();
    var menu = e.target.closest('.img-pick-menu');
    if (!menu) { return; }
    menu.classList.remove('is-link');
    menu.innerHTML = wp_bg_menu_html(key);
}
function wp_module_bg_apply_link(e, key) {
    e.stopPropagation();
    var input = document.getElementById('img-pick-link-' + key);
    var url = input ? input.value.trim() : '';
    if (!url) { wp_alert('请输入图片链接'); return; }
    wp_module_bg_set(key, url);
}
function wp_module_bg_remove(key) {
    wp_module_bg_set(key, '');
}
document.addEventListener('click', function (e) {
    if (!e.target.closest('.img-pick-wrap')) { wp_close_bg_menus(); }
});

function wp_module_settings_html(mod) {
    var s = mod.settings || {};
    var esc = wp_esc_html;
    function menuSelect(key, val, emptyLabel) {
        var opts = '<option value="">' + esc(emptyLabel || '默认主导航') + '</option>';
        (WP_MODULE_MENUS || []).forEach(function (m) {
            opts += '<option value="' + m.id + '"' + (String(val) === String(m.id) ? ' selected' : '') + '>' + esc(m.name) + '</option>';
        });
        return '<div class="form-group"><label>菜单</label><select data-module-field data-key="' + key + '">' + opts + '</select></div>';
    }
    function colorField(label, key, val, defaultVal, attrs) {
        return '<div class="form-group"' + (attrs ? ' ' + attrs : '') + '><label>' + label + '</label><input type="color" data-module-field data-key="' + key + '" data-color-default="' + esc(defaultVal || '') + '" value="' + esc(val || '') + '"></div>';
    }
    function numField(label, key, val, min, max, attrs) {
        return '<div class="form-group"' + (attrs ? ' ' + attrs : '') + '><label>' + label + '</label><input type="number" data-module-field data-key="' + key + '" value="' + esc(String(val)) + '"' +
            (min != null ? ' min="' + min + '"' : '') + (max != null ? ' max="' + max + '"' : '') + '></div>';
    }
    function txtField(label, key, val, ph) {
        return '<div class="form-group"><label>' + label + '</label><input type="text" data-module-field data-key="' + key + '" value="' + esc(String(val || '')) + '"' +
            (ph ? ' placeholder="' + esc(ph) + '"' : '') + '></div>';
    }
    function areaField(label, key, val, ph) {
        return '<div class="form-group"><label>' + label + '</label><textarea data-module-field data-key="' + key + '" rows="3"' +
            (ph ? ' placeholder="' + esc(ph) + '"' : '') + '>' + esc(String(val || '')) + '</textarea></div>';
    }
    function colSelect(key, val) {
        var h = '<div class="form-group"><label>每行篇数</label><select data-module-field data-key="' + key + '">';
        for (var i = 1; i <= 6; i++) { h += '<option value="' + i + '"' + (String(val) === String(i) ? ' selected' : '') + '>' + i + ' 篇</option>'; }
        return h + '</select></div>';
    }
    var h = '';
    switch (mod.type) {
        case 'background':
            h += wp_module_bg_field_html('bg', '背景图', s.bg, '留空则不显示背景图，只保留头像区域。');
            h += wp_module_bg_field_html('avatar', '头像', s.avatar, '留空则显示昵称首字。');
            h += txtField('昵称', 'nickname', s.nickname, '留空使用站点名称');
            h += txtField('签名', 'signature', s.signature, '留空使用站点描述');
            h += '<div class="form-row">' + numField('背景高度（px）', 'height', s.height == null ? 320 : s.height, 160, 800) +
                numField('每页文章数', 'per_page', s.per_page == null ? 10 : s.per_page, 1, 50) + '</div>';
            break;
        case 'topbar':
            h += menuSelect('menu_id', s.menu_id, '默认主导航');
            h += colorField('背景色（留空跟随颜色设置）', 'bg', s.bg, '');
            break;
        case 'cover':
            h += colorField('背景色（留空透明）', 'bg', s.bg, '');
            h += '<div class="form-group"><label>封面图片（可添加多张）</label>' +
                '<div class="carousel-img-list" id="cover-img-list"></div>' +
                '<div class="module-cover-add"><button type="button" class="btn btn-sm btn-secondary" onclick="wp_module_cover_add(event)">+ 添加图片</button>' +
                '<div class="cover-action-menu" id="module-cover-add-menu" style="display:none;"></div></div>' +
                '<span class="hint" style="display:block;margin-top:6px;">支持本地上传、附件库或图片链接，可添加多张。</span></div>';
            h += '<div class="form-row">' + numField('高度（px）', 'height', s.height, 100, 1000) +
                '<div class="form-group"><label>图片填充</label><select data-module-field data-key="fit">' +
                '<option value="cover"' + (s.fit === 'cover' ? ' selected' : '') + '>铺满（可能裁剪）</option>' +
                '<option value="contain"' + (s.fit === 'contain' ? ' selected' : '') + '>按图片大小（不裁剪）</option></select></div>' +
                '<div class="form-group"><label>文字位置</label><select data-module-field data-key="align">' +
                '<option value="left"' + (s.align === 'left' ? ' selected' : '') + '>居左</option>' +
                '<option value="center"' + (s.align === 'center' ? ' selected' : '') + '>居中</option>' +
                '<option value="right"' + (s.align === 'right' ? ' selected' : '') + '>居右</option></select></div></div>';
            h += '<div class="form-row">' + txtField('主标题（大字）', 'title', s.title, '例如：社会你麻哥') + txtField('副标题（小字）', 'subtitle', s.subtitle, '例如：未来无所不能') + '</div>';
            h += '<div class="form-row">' + numField('主标题字号', 'title_size', s.title_size, 12, 100) + numField('副标题字号', 'subtitle_size', s.subtitle_size, 12, 80) + colorField('文字颜色', 'text_color', s.text_color, '#ffffff') + '</div>';
            h += numField('蒙版透明度（%）', 'veil', s.veil == null ? 26 : s.veil, 0, 100);
            h += '<p class="hint">蒙版为页面背景色覆盖在封面上的比例，数值越大封面越淡；0 为完全不覆盖。</p>';
            break;
        case 'heatmap':
            var hmStyle = s.style === 'contribution' ? 'contribution' : 'wave';
            h += txtField('模块标题', 'title', s.title, '例如：写作热力图');
            h += '<div class="form-group"><label>样式选择</label><select data-module-field data-key="style">' +
                '<option value="wave"' + (hmStyle === 'wave' ? ' selected' : '') + '>波形图</option>' +
                '<option value="contribution"' + (hmStyle === 'contribution' ? ' selected' : '') + '>贡献图（GitHub 式小方格）</option></select></div>';
            h += '<div class="form-row heatmap-settings-fields">' +
                numField('统计天数', 'days', s.days, 30, 730) +
                numField('波形高度（px）', 'height', s.height, 40, 240, 'data-heatmap-only="wave"') +
                numField('波形柱宽度（px）', 'bar_width', s.bar_width || 2, 1, 20, 'data-heatmap-only="wave"') +
                numField('格子大小（px）', 'cell_size', s.cell_size || 12, 8, 24, 'data-heatmap-only="contribution"') +
                numField('格子间距（px）', 'cell_gap', s.cell_gap == null ? 3 : s.cell_gap, 1, 8, 'data-heatmap-only="contribution"') +
                colorField('主色', 'color', s.color, '#0f9d76') + '</div>';
            h += '<div class="form-group"><label class="switch-field"><span class="switch-field-label">使用演示数据（仅预览效果，不写入数据库）</span><span class="switch"><input type="checkbox" data-module-field data-key="demo"' + (s.demo ? ' checked' : '') + '><span class="switch-track"></span></span></label></div>';
            h += '<p class="hint">波形图以柱高表示写作量；贡献图以小方格颜色深浅表示写作量。数据均取自已发布文章的正文字数。</p>';
            break;
        case 'latest':
            h += numField('显示数量', 'count', s.count, 1, 50);
            h += colSelect('columns', s.columns);
            break;
        case 'category':
            h += txtField('模块标题（留空用分类名）', 'title', s.title, '例如：技术文章');
            h += '<div class="form-group"><label>选择分类</label><select data-module-field data-key="category_id"><option value="0">请选择分类</option>';
            (WP_MODULE_CATEGORIES || []).forEach(function (c) {
                h += '<option value="' + c.id + '"' + (String(s.category_id) === String(c.id) ? ' selected' : '') + '>' + esc(c.name) + '</option>';
            });
            h += '</select></div>';
            h += '<div class="form-row">' + numField('显示数量', 'count', s.count, 1, 50) + colSelect('columns', s.columns) + '</div>';
            break;
        case 'featured-category':
            h += txtField('模块标题（留空用分类名）', 'title', s.title, '例如：我的好朋友们');
            h += '<div class="form-group"><label>选择分类</label><select data-module-field data-key="category_id"><option value="0">请选择分类</option>';
            (WP_MODULE_CATEGORIES || []).forEach(function (c) {
                h += '<option value="' + c.id + '"' + (String(s.category_id) === String(c.id) ? ' selected' : '') + '>' + esc(c.name) + '</option>';
            });
            h += '</select></div>';
            h += '<div class="form-row">' + numField('显示数量', 'count', s.count, 1, 30) + colSelect('columns', s.columns) + '</div>';
            h += '<div class="form-group"><label class="switch-field"><span class="switch-field-label">显示文章作者头像</span>' +
                '<span class="switch"><input type="checkbox" data-module-field data-key="show_avatar" value="1"' + (s.show_avatar ? ' checked' : '') + '><span class="switch-track"></span></span></label></div>';
            h += '<div class="form-group"><label class="switch-field"><span class="switch-field-label">显示简短摘要</span>' +
                '<span class="switch"><input type="checkbox" data-module-field data-key="show_excerpt" value="1"' + (s.show_excerpt ? ' checked' : '') + '><span class="switch-track"></span></span></label></div>';
            h += '<p class="hint">每个条目包含作者头像、文章标题和一小段内容；默认每行 3 个。</p>';
            break;
        case 'featured-tag':
            h += txtField('模块标题（留空用标签名）', 'title', s.title, '例如：热门标签');
            h += '<div class="form-group"><label>选择标签</label><select data-module-field data-key="tag_id"><option value="0">请选择标签</option>';
            (WP_MODULE_TAGS || []).forEach(function (t) {
                h += '<option value="' + t.id + '"' + (String(s.tag_id) === String(t.id) ? ' selected' : '') + '>' + esc(t.name) + '</option>';
            });
            h += '</select></div>';
            h += '<div class="form-row">' + numField('显示数量', 'count', s.count, 1, 30) + colSelect('columns', s.columns) + '</div>';
            h += '<div class="form-group"><label class="switch-field"><span class="switch-field-label">显示文章作者头像</span>' +
                '<span class="switch"><input type="checkbox" data-module-field data-key="show_avatar" value="1"' + (s.show_avatar ? ' checked' : '') + '><span class="switch-track"></span></span></label></div>';
            h += '<div class="form-group"><label class="switch-field"><span class="switch-field-label">显示简短摘要</span>' +
                '<span class="switch"><input type="checkbox" data-module-field data-key="show_excerpt" value="1"' + (s.show_excerpt ? ' checked' : '') + '><span class="switch-track"></span></span></label></div>';
            h += '<p class="hint">展示形式与精选分类一致，数据来源为所选标签下的文章。</p>';
            break;
        case 'pinned':
            h += txtField('模块标题', 'title', s.title, '例如：置顶精选');
            h += '<div class="form-group"><label>选择文章（可多选）</label>' +
                '<select multiple size="8" data-module-field data-key="post_ids" style="min-height:160px;">';
            (WP_MODULE_POSTS || []).forEach(function (p) {
                var picked = (s.post_ids || []).map(String).indexOf(String(p.id)) >= 0;
                h += '<option value="' + p.id + '"' + (picked ? ' selected' : '') + '>' + esc(p.title) + '</option>';
            });
            h += '</select><span class="hint" style="display:block;margin-top:6px;">按住 Ctrl / Command 可多选；展示顺序按列表顺序。</span></div>';
            h += colSelect('columns', s.columns);
            h += '<div class="form-group"><label class="switch-field"><span class="switch-field-label">显示文章作者头像</span>' +
                '<span class="switch"><input type="checkbox" data-module-field data-key="show_avatar" value="1"' + (s.show_avatar ? ' checked' : '') + '><span class="switch-track"></span></span></label></div>';
            h += '<div class="form-group"><label class="switch-field"><span class="switch-field-label">显示简短摘要</span>' +
                '<span class="switch"><input type="checkbox" data-module-field data-key="show_excerpt" value="1"' + (s.show_excerpt ? ' checked' : '') + '><span class="switch-track"></span></span></label></div>';
            h += '<p class="hint">手动挑选需要置顶的文章，展示样式与精选分类一致。</p>';
            break;
        case 'waterfall':
            h += numField('显示数量', 'count', s.count, 1, 60);
            h += '<p class="hint">仅展示有封面的文章，封面比例 4:3，鼠标悬停时封面放大（参考 WordPress 的 Hestia 主题：https://themeisle.com/themes/hestia/）。</p>';
            break;
        case 'comments':
            h += numField('显示数量', 'count', s.count, 1, 100);
            h += '<div class="form-group"><label class="switch-field"><span class="switch-field-label">显示全部评论</span>' +
                '<span class="switch"><input type="checkbox" data-module-field data-key="show_all" value="1"' + (s.show_all ? ' checked' : '') + '><span class="switch-track"></span></span></label></div>';
            h += '<p class="hint">评论将在模块内纵向滚动展示。</p>';
            break;
        case 'posts':
            h += numField('每页文章数', 'per_page', s.per_page == null ? 10 : s.per_page, 1, 50);
            h += '<div class="form-group"><label class="switch-field"><span class="switch-field-label">显示文章封面</span>' +
                '<span class="switch"><input type="checkbox" data-module-field data-key="show_cover" value="1"' + (s.show_cover == null || s.show_cover ? ' checked' : '') + '><span class="switch-track"></span></span></label></div>';
            break;
        case 'author-card':
            h += wp_module_bg_field_html('avatar', '管理员头像', s.avatar, '留空则读取管理员资料中的头像。');
            h += txtField('昵称', 'nickname', s.nickname, '留空读取管理员昵称');
            h += txtField('签名', 'signature', s.signature, '留空读取管理员简介，再无简介则使用站点描述');
            break;
        case 'categories':
            h += txtField('模块标题', 'title', s.title, '栏目分类');
            h += '<p class="hint">自动显示全部分类及对应文章数。</p>';
            break;
        case 'tags-cloud':
            h += txtField('模块标题', 'title', s.title, '标签云');
            h += '<p class="hint">自动显示全站标签，点击可进入对应标签的文章列表。</p>';
            break;
        case 'calendar':
            h += txtField('模块标题', 'title', s.title, '日历');
            h += '<div class="form-group"><label class="switch-field"><span class="switch-field-label">标记有文章的日期</span>' +
                '<span class="switch"><input type="checkbox" data-module-field data-key="show_post_dots" value="1"' + (s.show_post_dots == null || s.show_post_dots ? ' checked' : '') + '><span class="switch-track"></span></span></label></div>';
            h += '<p class="hint">显示当月日历，今天高亮；有文章的日期下方显示小圆点。</p>';
            break;
        case 'sticky-posts':
            h += txtField('模块标题', 'title', s.title, '置顶文章');
            h += '<div class="form-group"><label>选择文章（可多选）</label>' +
                '<select multiple size="8" data-module-field data-key="post_ids" style="min-height:160px;">';
            (WP_MODULE_POSTS || []).forEach(function (p) {
                var picked = (s.post_ids || []).map(String).indexOf(String(p.id)) >= 0;
                h += '<option value="' + p.id + '"' + (picked ? ' selected' : '') + '>' + esc(p.title) + '</option>';
            });
            h += '</select><span class="hint" style="display:block;margin-top:6px;">按住 Ctrl / Command 可多选；展示顺序按列表顺序。</span></div>';
            h += numField('显示数量', 'count', s.count == null ? 5 : s.count, 1, 20);
            break;
        case 'friend-links':
            h += txtField('模块标题', 'title', s.title, '友情链接');
            h += '<div class="form-group"><label>链接来源</label><select data-module-field data-key="source">' +
                '<option value="system"' + ((s.source || 'system') === 'system' ? ' selected' : '') + '>后台友链表（默认）</option>' +
                '<option value="custom"' + (s.source === 'custom' ? ' selected' : '') + '>模块内自定义链接</option></select></div>';
            h += numField('显示数量', 'count', s.count == null ? 8 : s.count, 1, 30);
            h += '<div class="form-group"><label>自定义链接（来源选「自定义」时生效）</label><div id="fl-module-rows"></div>' +
                '<button type="button" class="btn btn-sm btn-secondary" style="margin-top:8px;" onclick="wp_friendlink_add()">+ 添加链接</button></div>';
            h += '<p class="hint">默认读取后台「友情链接」中已通过审核的链接；选择「自定义」后可在此模块内单独维护链接。</p>';
            break;
        case 'tags':
            h += '<p class="hint">自动展示全站标签，左右滚动；点击标签跳转到该标签下的文章列表。</p>';
            break;
        case 'timeline':
            h += txtField('模块标题（可选）', 'title', s.title, '例如：发展历程');
            h += '<div class="form-group"><label>排列方向</label><select data-module-field data-key="direction">' +
                '<option value="vertical-down"' + (s.direction === 'vertical-down' ? ' selected' : '') + '>从上往下（默认）</option>' +
                '<option value="vertical-up"' + (s.direction === 'vertical-up' ? ' selected' : '') + '>从下往上</option>' +
                '<option value="horizontal-left"' + (s.direction === 'horizontal-left' ? ' selected' : '') + '>从左到右</option>' +
                '<option value="horizontal-right"' + (s.direction === 'horizontal-right' ? ' selected' : '') + '>从右到左</option></select></div>';
            h += '<div class="form-group"><label>时间线条目</label><div id="tl-module-rows"></div>' +
                '<button type="button" class="btn btn-sm btn-secondary" style="margin-top:8px;" onclick="wp_module_timeline_add()">+ 添加条目</button></div>';
            break;
        case 'promise':
        case 'elapsed':
            h += txtField(mod.type === 'elapsed' ? '已过标题' : '约定标题', 'title', s.title, mod.type === 'elapsed' ? '例如：我们已经走过' : '例如：共赴十年之约');
            if (mod.type === 'elapsed') {
                h += '<div class="form-group"><label>开始日期</label><input type="date" data-module-field data-key="start_date" value="' + esc(s.start_date || '') + '"></div>';
            } else {
                h += '<div class="form-row"><div class="form-group"><label>开始日期</label><input type="date" data-module-field data-key="start_date" value="' + esc(s.start_date || '') + '"></div>' +
                    '<div class="form-group"><label>结束日期</label><input type="date" data-module-field data-key="end_date" value="' + esc(s.end_date || '') + '"></div></div>';
            }
            h += colorField('模块色调', 'color', s.color || '#334537', '#334537');
            h += '<p class="hint">' + (mod.type === 'elapsed'
                ? '前台自动计算从开始日期到今天已经过的天数，并与约定模块使用相同的轨道和半圆样式。'
                : '前台会根据当前日期自动显示约定进度；未到开始日期为 0%，超过结束日期为 100%。色调同时控制文字、轨道和半圆。') + '</p>';
            break;
        case 'github-profile':
            h += txtField('模块标题', 'title', s.title, '开源与作品');
            h += wp_module_bg_field_html('avatar', '头像', s.avatar, '留空则使用清越主题 Logo。');
            h += txtField('显示名称', 'name', s.name, '留空使用站点名称');
            h += txtField('用户名', 'username', s.username, '例如：likeweixue');
            h += areaField('个人简介', 'bio', s.bio, '留空使用站点描述');
            h += txtField('GitHub 主页链接', 'profile_url', s.profile_url, 'https://github.com/username');
            h += '<div class="form-group"><label>个人网站（可添加多个）</label><div id="gh-website-rows"></div>' +
                '<button type="button" class="btn btn-sm btn-secondary" onclick="wp_github_add_website()">+ 添加网站</button></div>';
            h += '<div class="form-group"><label>仓库</label><div id="gh-repository-rows"></div>' +
                '<button type="button" class="btn btn-sm btn-secondary" onclick="wp_github_add_repository()">+ 添加仓库</button>' +
                '<p class="hint">默认 6 个，建议保持偶数（6 个或 8 个）；超过 8 个会显得拥挤。仓库名称与链接填写后才会在前台显示。</p></div>';
            break;
        case 'seasons':
            h += txtField('模块标题', 'title', s.title, '四季');
            h += '<div class="form-group"><label class="switch-field"><span class="switch-field-label">四季归类（按文章发布月份自动归入春夏秋冬）</span>' +
                '<span class="switch"><input type="checkbox" data-module-field data-key="auto_seasons" value="1"' + (s.auto_seasons == null || s.auto_seasons ? ' checked' : '') + '><span class="switch-track"></span></span></label></div>';
            h += '<p class="hint">春季为 3–5 月，夏季为 6–8 月，秋季为 9–11 月，冬季为 12 月至次年 2 月。关闭开关后，可为每一季指定文章分类。</p>';
            h += '<div class="form-row"><div class="form-group"><label>每排数量</label><select data-module-field data-key="columns">' +
                [1, 2, 3].map(function (n) { return '<option value="' + n + '"' + (String(s.columns || 3) === String(n) ? ' selected' : '') + '>' + n + ' 个</option>'; }).join('') + '</select></div>' +
                numField('大图 R 角（px）', 'radius', s.radius == null ? 18 : s.radius, 0, 40) + '</div>';
            var seasonDefs = [
                { key: 'spring', label: '春' }, { key: 'summer', label: '夏' },
                { key: 'autumn', label: '秋' }, { key: 'winter', label: '冬' }
            ];
            seasonDefs.forEach(function (season) {
                h += '<div class="module-subsection"><h4>' + season.label + '季</h4>';
                h += txtField('卡片名称', season.key + '_label', s[season.key + '_label'] || season.label, season.label);
                h += wp_module_bg_field_html(season.key + '_image', season.label + '季大图', s[season.key + '_image'], '留空时优先使用该季最新文章的封面。');
                h += '<div class="form-group" data-season-category><label>指定文章分类</label><select data-module-field data-key="' + season.key + '_category"><option value="0">请选择分类</option>';
                (WP_MODULE_CATEGORIES || []).forEach(function (c) {
                    h += '<option value="' + c.id + '"' + (String(s[season.key + '_category']) === String(c.id) ? ' selected' : '') + '>' + esc(c.name) + '</option>';
                });
                h += '</select></div></div>';
            });
            break;
        case 'letter-comments':
            h += txtField('模块标题', 'title', s.title, '许愿贴');
            h += '<div class="form-group"><label>选择前台展示的评论（可多选）</label><select multiple size="12" data-module-field data-key="comment_ids" style="min-height:240px;">';
            (WP_MODULE_COMMENTS || []).forEach(function (c) {
                var picked = (s.comment_ids || []).map(String).indexOf(String(c.id)) >= 0;
                var label = '#' + c.id + ' · ' + c.author_name + ' · ' + c.post_title + '：' + c.content;
                h += '<option value="' + c.id + '"' + (picked ? ' selected' : '') + '>' + esc(label) + '</option>';
            });
            h += '</select><span class="hint" style="display:block;margin-top:6px;">按住 Ctrl / Command 可多选。仅列出已审核评论；评论后续被取消审核或文章被取消发布时，前台会自动隐藏。</span></div>';
            break;
        case 'comment-scroll':
            h += txtField('模块标题', 'title', s.title, '笔底烟云');
            h += '<div class="form-group"><label>选择评论（留空显示全部已审核评论）</label><select multiple size="10" data-module-field data-key="comment_ids" style="min-height:220px;">';
            (WP_MODULE_COMMENTS || []).forEach(function (c) {
                var picked = (s.comment_ids || []).map(String).indexOf(String(c.id)) >= 0;
                var label = '#' + c.id + ' · ' + c.author_name + ' · ' + c.post_title + '：' + c.content;
                h += '<option value="' + c.id + '"' + (picked ? ' selected' : '') + '>' + esc(label) + '</option>';
            });
            h += '</select><span class="hint" style="display:block;margin-top:6px;">按住 Ctrl / Command 可多选；不选择时自动读取全部已审核评论。</span></div>';
            h += areaField('自定义内容（一行一条，填写后优先显示）', 'custom_text', s.custom_text, '例如：\n莫辞更坐弹一曲\n忽有故人心上过');
            h += '<p class="hint">每行生成一条竖排文字；只要填写了自定义内容，就不再读取上方选择的评论。</p>';
            h += '<div class="form-row"><div class="form-group"><label>滚动方向</label><select data-module-field data-key="direction">' +
                '<option value="ltr"' + (s.direction !== 'rtl' ? ' selected' : '') + '>从左到右</option>' +
                '<option value="rtl"' + (s.direction === 'rtl' ? ' selected' : '') + '>从右到左</option></select></div>' +
                numField('滚动一圈耗时（秒）', 'speed', s.speed == null ? 65 : s.speed, 10, 300) + '</div>';
            h += numField('字号（px）', 'font_size', s.font_size == null ? 18 : s.font_size, 12, 40);
            h += '<p class="hint">评论以竖排书法呈现，前后错落、前实后虚；鼠标悬停会暂停滚动。</p>';
            break;
        case 'about':
            h += txtField('标题', 'title', s.title, '默认：清越');
            h += wp_module_bg_field_html('image', '标题图片（可选）', s.image, '设置图片后替代标题文字，支持上传、附件库和链接。');
            h += colorField('模块背景色', 'bg', s.bg || '#f2f6fc', '#f2f6fc');
            h += '<div class="form-group"><label>左侧自选文章</label><select data-module-field data-key="article_id"><option value="0">不选择，显示站点描述</option>';
            (WP_MODULE_POSTS || []).forEach(function (p) {
                h += '<option value="' + p.id + '"' + (String(s.article_id) === String(p.id) ? ' selected' : '') + '>' + esc(p.title) + '</option>';
            });
            h += '</select><span class="hint" style="display:block;margin-top:6px;">前台显示所选文章的标题与摘要；文章取消发布后自动回退为站点描述。</span></div>';
            h += txtField('友链区域标题', 'links_title', s.links_title, '莫愁前路无知己');
            h += '<div class="form-group"><label>友情链接来源</label><select data-module-field data-key="link_source">' +
                '<option value="system"' + (s.link_source !== 'custom' ? ' selected' : '') + '>调用系统友情链接（仅已审核）</option>' +
                '<option value="custom"' + (s.link_source === 'custom' ? ' selected' : '') + '>在此模块单独设置</option></select></div>';
            h += '<div class="form-group" data-about-custom-links><label>自定义友情链接</label><div id="about-link-rows"></div>' +
                '<button type="button" class="btn btn-sm btn-secondary" onclick="wp_about_add_link()">+ 添加友情链接</button></div>';
            h += '<p class="hint">右侧按两列展示链接名称和描述；底部“随机阅读一篇文章”会从已发布文章中随机打开一篇。</p>';
            break;
        case 'veil':
            h += areaField('纱罩文字（每行一列，竖排显示）', 'text', s.text, '清越\n见山见水\n亦见自己');
            h += '<div class="form-row">' + numField('纱罩浓度（%）', 'opacity', s.opacity == null ? 22 : s.opacity, 0, 100) +
                numField('文字大小（px）', 'font_size', s.font_size == null ? 26 : s.font_size, 12, 72) + '</div>';
            h += '<div class="form-row">' + colorField('纱罩颜色', 'color', s.color || '#c3dfd4', '#c3dfd4') +
                colorField('文字颜色', 'text_color', s.text_color || '#334537', '#334537') + '</div>';
            h += '<div class="form-group"><label>文字位置</label><select data-module-field data-key="align">' +
                '<option value="left"' + (s.align === 'left' ? ' selected' : '') + '>居左</option>' +
                '<option value="center"' + (s.align !== 'left' && s.align !== 'right' ? ' selected' : '') + '>居中</option>' +
                '<option value="right"' + (s.align === 'right' ? ' selected' : '') + '>居右</option></select></div>';
            h += '<p class="hint">纱罩全站生效，位于背景之上、内容之下；浓度 0 时只显示竖排文字。模块被隐藏后全站不再显示。</p>';
            break;
        case 'html':
            h += areaField('HTML 内容', 'content', s.content, '在此粘贴自定义 HTML，将原样输出到前台');
            h += '<p class="hint">内容由管理员填写，会原样输出（包含其中的样式与脚本），请确保来源可信。</p>';
            break;
        case 'footer':
            h += menuSelect('menu_id', s.menu_id, '不显示菜单');
            h += colorField('背景色（留空跟随颜色设置）', 'bg', s.bg, '');
            h += txtField('底栏描述', 'desc', s.desc, '底栏描述');
            h += areaField('版权文字（支持 HTML）', 'copyright', s.copyright, '© 2026 站点名 · 由 Wordpowered 强力驱动');
            break;
    }
    return h;
}

// ===== 时间线模块：条目编辑 =====
function wp_timeline_item_set(index, key, value) {
    if (wp_editing_index < 0) { return; }
    var items = wp_modules[wp_editing_index].settings.items || [];
    if (!items[index]) { return; }
    items[index][key] = value;
    wp_sync_modules_input();
}
function wp_render_timeline_rows() {
    var list = document.getElementById('tl-module-rows');
    if (!list || wp_editing_index < 0) { return; }
    var mod = wp_modules[wp_editing_index];
    if (!Array.isArray(mod.settings.items)) { mod.settings.items = []; }
    list.innerHTML = '';
    mod.settings.items.forEach(function (item, i) {
        var row = document.createElement('div');
        row.className = 'tl-row';
        row.innerHTML = '<input type="text" class="tl-date" placeholder="时间，如 2026-01-01" value="' + wp_esc_html(item.date || '') + '">' +
            '<input type="text" class="tl-title" placeholder="标题" value="' + wp_esc_html(item.title || '') + '">' +
            '<textarea class="tl-content" rows="2" placeholder="描述内容（可选）">' + wp_esc_html(item.content || '') + '</textarea>' +
            '<button type="button" class="btn btn-sm btn-secondary">删除</button>';
        var dateEl = row.querySelector('.tl-date');
        var titleEl = row.querySelector('.tl-title');
        var contentEl = row.querySelector('.tl-content');
        dateEl.addEventListener('input', function () { wp_timeline_item_set(i, 'date', dateEl.value); });
        titleEl.addEventListener('input', function () { wp_timeline_item_set(i, 'title', titleEl.value); });
        contentEl.addEventListener('input', function () { wp_timeline_item_set(i, 'content', contentEl.value); });
        row.querySelector('button').addEventListener('click', function () {
            mod.settings.items.splice(i, 1);
            wp_render_timeline_rows();
            wp_sync_modules_input();
        });
        list.appendChild(row);
    });
}
function wp_module_timeline_add() {
    if (wp_editing_index < 0) { return; }
    var mod = wp_modules[wp_editing_index];
    if (!Array.isArray(mod.settings.items)) { mod.settings.items = []; }
    mod.settings.items.push({ date: '', title: '', content: '' });
    wp_render_timeline_rows();
    wp_sync_modules_input();
}

// ===== 友情链接模块：自定义链接编辑 =====
function wp_friendlink_item_set(index, key, value) {
    if (wp_editing_index < 0) { return; }
    var items = wp_modules[wp_editing_index].settings.links || [];
    if (!items[index]) { return; }
    items[index][key] = value;
    wp_sync_modules_input();
}
function wp_render_friendlink_rows() {
    var list = document.getElementById('fl-module-rows');
    if (!list || wp_editing_index < 0) { return; }
    var mod = wp_modules[wp_editing_index];
    if (!Array.isArray(mod.settings.links)) { mod.settings.links = []; }
    list.innerHTML = '';
    mod.settings.links.forEach(function (item, i) {
        var row = document.createElement('div');
        row.className = 'tl-row';
        row.innerHTML = '<input type="text" class="fl-name" placeholder="网站名称" value="' + wp_esc_html(item.name || '') + '">' +
            '<input type="text" class="fl-url" placeholder="https://example.com" value="' + wp_esc_html(item.url || '') + '">' +
            '<input type="text" class="fl-avatar" placeholder="头像地址（可选）" value="' + wp_esc_html(item.avatar || '') + '">' +
            '<button type="button" class="btn btn-sm btn-secondary">删除</button>';
        row.querySelector('.fl-name').addEventListener('input', function () { wp_friendlink_item_set(i, 'name', this.value); });
        row.querySelector('.fl-url').addEventListener('input', function () { wp_friendlink_item_set(i, 'url', this.value); });
        row.querySelector('.fl-avatar').addEventListener('input', function () { wp_friendlink_item_set(i, 'avatar', this.value); });
        row.querySelector('button').addEventListener('click', function () {
            mod.settings.links.splice(i, 1);
            wp_render_friendlink_rows();
            wp_sync_modules_input();
        });
        list.appendChild(row);
    });
}
function wp_friendlink_add() {
    if (wp_editing_index < 0) { return; }
    var mod = wp_modules[wp_editing_index];
    if (!Array.isArray(mod.settings.links)) { mod.settings.links = []; }
    mod.settings.links.push({ name: '', url: '', avatar: '' });
    wp_render_friendlink_rows();
    wp_sync_modules_input();
}

// ===== GitHub 主页模块：网站与仓库编辑 =====
function wp_github_collection(key) {
    if (wp_editing_index < 0) { return []; }
    var settings = wp_modules[wp_editing_index].settings;
    if (!Array.isArray(settings[key])) { settings[key] = []; }
    return settings[key];
}
function wp_github_bind_row(row, collection, index) {
    row.querySelectorAll('[data-gh-key]').forEach(function (input) {
        input.addEventListener('input', function () {
            var key = input.getAttribute('data-gh-key');
            collection[index][key] = input.type === 'number' ? (parseInt(input.value, 10) || 0) : input.value;
            wp_sync_modules_input();
        });
    });
}
function wp_render_github_websites() {
    var list = document.getElementById('gh-website-rows');
    if (!list) { return; }
    var websites = wp_github_collection('websites');
    list.innerHTML = '';
    websites.forEach(function (site, i) {
        var row = document.createElement('div');
        row.className = 'gh-inline-row';
        row.innerHTML = '<input type="text" data-gh-key="title" placeholder="网站名称" value="' + wp_esc_html(site.title || '') + '">' +
            '<input type="url" data-gh-key="url" placeholder="https://..." value="' + wp_esc_html(site.url || '') + '">' +
            '<button type="button" class="btn btn-sm btn-secondary">删除</button>';
        wp_github_bind_row(row, websites, i);
        row.querySelector('button').addEventListener('click', function () {
            websites.splice(i, 1);
            wp_render_github_websites();
            wp_sync_modules_input();
        });
        list.appendChild(row);
    });
}
function wp_render_github_repositories() {
    var list = document.getElementById('gh-repository-rows');
    if (!list) { return; }
    var repos = wp_github_collection('repositories');
    list.innerHTML = '';
    repos.forEach(function (repo, i) {
        var row = document.createElement('div');
        row.className = 'gh-repository-row';
        row.innerHTML = '<div class="gh-repository-head"><strong>仓库 ' + (i + 1) + '</strong><button type="button" class="btn btn-sm btn-secondary">删除</button></div>' +
            '<div class="gh-repository-grid">' +
                '<input type="text" data-gh-key="name" placeholder="仓库名称" value="' + wp_esc_html(repo.name || '') + '">' +
                '<input type="url" data-gh-key="url" placeholder="仓库链接 https://..." value="' + wp_esc_html(repo.url || '') + '">' +
                '<input type="text" data-gh-key="language" placeholder="语言，如 PHP" value="' + wp_esc_html(repo.language || '') + '">' +
                '<input type="number" min="0" data-gh-key="stars" title="Star 数" placeholder="Star 数" value="' + (parseInt(repo.stars, 10) || 0) + '">' +
                '<input type="number" min="0" data-gh-key="forks" title="Fork 数" placeholder="Fork 数" value="' + (parseInt(repo.forks, 10) || 0) + '">' +
            '</div>' +
            '<textarea data-gh-key="description" rows="2" placeholder="仓库简介">' + wp_esc_html(repo.description || '') + '</textarea>';
        wp_github_bind_row(row, repos, i);
        row.querySelector('.gh-repository-head button').addEventListener('click', function () {
            repos.splice(i, 1);
            wp_render_github_repositories();
            wp_sync_modules_input();
        });
        list.appendChild(row);
    });
}
function wp_render_github_rows() {
    wp_render_github_websites();
    wp_render_github_repositories();
}
function wp_github_add_website() {
    wp_github_collection('websites').push({ title: '', url: '' });
    wp_render_github_websites();
    wp_sync_modules_input();
}
function wp_github_add_repository() {
    wp_github_collection('repositories').push({ name: '', url: '', description: '', language: '', stars: 0, forks: 0 });
    wp_render_github_repositories();
    wp_sync_modules_input();
}
// ===== 关于模块：自定义友情链接 =====
function wp_about_link_collection() {
    if (wp_editing_index < 0) { return []; }
    var settings = wp_modules[wp_editing_index].settings;
    if (!Array.isArray(settings.links)) { settings.links = []; }
    return settings.links;
}
function wp_about_render_links() {
    var list = document.getElementById('about-link-rows');
    if (!list) { return; }
    var links = wp_about_link_collection();
    list.innerHTML = '';
    links.forEach(function (link, i) {
        var row = document.createElement('div');
        row.className = 'gh-repository-row';
        row.innerHTML = '<div class="gh-repository-head"><strong>友情链接 ' + (i + 1) + '</strong><button type="button" class="btn btn-sm btn-secondary">删除</button></div>' +
            '<div class="gh-repository-grid"><input type="text" data-gh-key="name" placeholder="链接名称" value="' + wp_esc_html(link.name || '') + '">' +
            '<input type="url" data-gh-key="url" placeholder="https://..." value="' + wp_esc_html(link.url || '') + '"></div>' +
            '<input type="text" data-gh-key="description" placeholder="一句简短描述（可选）" value="' + wp_esc_html(link.description || '') + '">';
        wp_github_bind_row(row, links, i);
        row.querySelector('.gh-repository-head button').addEventListener('click', function () {
            links.splice(i, 1);
            wp_about_render_links();
            wp_sync_modules_input();
        });
        list.appendChild(row);
    });
}
function wp_about_add_link() {
    wp_about_link_collection().push({ name: '', url: '', description: '' });
    wp_about_render_links();
    wp_sync_modules_input();
}
function wp_about_toggle_links() {
    var body = document.getElementById('module-settings-body');
    if (!body) { return; }
    var source = body.querySelector('[data-key="link_source"]');
    var custom = source && source.value === 'custom';
    body.querySelectorAll('[data-about-custom-links]').forEach(function (field) {
        field.style.display = custom ? '' : 'none';
    });
}
function wp_seasons_toggle_mode() {
    var body = document.getElementById('module-settings-body');
    if (!body) { return; }
    var toggle = body.querySelector('[data-key="auto_seasons"]');
    var automatic = !toggle || toggle.checked;
    body.querySelectorAll('[data-season-category]').forEach(function (field) {
        field.style.display = automatic ? 'none' : '';
    });
}

function wp_cover_action_menu_html(index) {
    var i = Number(index);
    return '<button type="button" onclick="wp_module_cover_upload(' + i + ')">上传</button>' +
        '<button type="button" onclick="wp_module_cover_pick_library(' + i + ')">附件库</button>' +
        '<button type="button" onclick="wp_module_cover_link(event,' + i + ')">链接</button>' +
        (i >= 0 ? '<button type="button" class="cover-action-danger" onclick="wp_module_cover_remove(' + i + ')">删除</button>' : '');
}
function wp_close_cover_menus(except) {
    document.querySelectorAll('.cover-action-menu').forEach(function (menu) {
        if (menu !== except) menu.style.display = 'none';
    });
}
function wp_cover_media_type(media) {
    if (media && media.media_type === 'video') return 'video';
    var url = media && media.url ? media.url : '';
    return /\.(mp4|webm|ogg|ogv|mov|m4v)(?:[?#].*)?$/i.test(url) ? 'video' : 'image';
}
function wp_render_cover_image_list() {
    var list = document.getElementById('cover-img-list');
    if (!list || wp_editing_index < 0) { return; }
    var images = wp_modules[wp_editing_index].settings.images || [];
    list.innerHTML = '';
    images.forEach(function (img, i) {
        var item = document.createElement('div');
        var url = wp_esc_html(img.url || '');
        var preview = wp_cover_media_type(img) === 'video'
            ? '<video src="' + url + '" autoplay muted loop playsinline preload="metadata"></video>'
            : '<img src="' + url + '" alt="">';
        item.className = 'carousel-img-item';
        item.innerHTML = preview +
            '<button type="button" class="carousel-img-more" onclick="wp_module_cover_toggle(event,' + i + ')" aria-label="媒体操作">•••</button>' +
            '<div class="cover-action-menu" id="module-cover-menu-' + i + '" style="display:none;">' + wp_cover_action_menu_html(i) + '</div>';
        list.appendChild(item);
    });
}
function wp_module_cover_toggle(e, i) {
    e.stopPropagation();
    var menu = document.getElementById('module-cover-menu-' + i);
    if (!menu) return;
    var showing = menu.style.display !== 'none';
    wp_close_cover_menus(menu);
    menu.style.display = showing ? 'none' : 'flex';
}
function wp_module_cover_add(e) {
    if (e) e.stopPropagation();
    var menu = document.getElementById('module-cover-add-menu');
    if (!menu) return;
    if (!menu.innerHTML) menu.innerHTML = wp_cover_action_menu_html(-1);
    var showing = menu.style.display !== 'none';
    wp_close_cover_menus(menu);
    menu.style.display = showing ? 'none' : 'flex';
}
function wp_module_cover_set(url, index) {
    if (wp_editing_index < 0 || !url) return;
    var settings = wp_modules[wp_editing_index].settings;
    if (!Array.isArray(settings.images)) settings.images = [];
    var mediaType = wp_cover_media_type({ url: url });
    if (index >= 0 && settings.images[index]) {
        settings.images[index].url = url;
        settings.images[index].media_type = mediaType;
    } else {
        settings.images.push({ url: url, media_type: mediaType, title: '', subtitle: '' });
    }
    wp_close_cover_menus();
    wp_render_cover_image_list();
    wp_sync_modules_input();
}
function wp_module_cover_upload(index) {
    wp_close_cover_menus();
    wp_upload_media_file(function (url) { wp_module_cover_set(url, index); }, 'image/*,video/*,.gif');
}
function wp_module_cover_pick_library(index) {
    wp_close_cover_menus();
    wp_open_media_picker(function (url) { wp_module_cover_set(url, index); });
}
function wp_module_cover_link(e, index) {
    e.stopPropagation();
    var menu = e.target.closest('.cover-action-menu');
    if (!menu) return;
    menu.classList.add('is-link');
    menu.innerHTML = '<input type="url" id="module-cover-link-' + index + '" placeholder="https://...">' +
        '<div class="cover-link-actions"><button type="button" onclick="wp_render_cover_link_back(event,' + index + ')">取消</button>' +
        '<button type="button" class="is-primary" onclick="wp_module_cover_apply_link(event,' + index + ')">确定</button></div>';
    var input = menu.querySelector('input');
    input.focus();
    input.addEventListener('keydown', function (ev) {
        if (ev.key === 'Enter') { ev.preventDefault(); wp_module_cover_apply_link(ev, index); }
    });
}
function wp_render_cover_link_back(e, index) {
    e.stopPropagation();
    var menu = e.target.closest('.cover-action-menu');
    menu.classList.remove('is-link');
    menu.innerHTML = wp_cover_action_menu_html(index);
}
function wp_module_cover_apply_link(e, index) {
    e.stopPropagation();
    var input = document.getElementById('module-cover-link-' + index);
    var url = input ? input.value.trim() : '';
    if (!url) { wp_alert('请输入图片、GIF 或视频链接'); return; }
    wp_module_cover_set(url, index);
}
function wp_module_cover_remove(i) {
    if (wp_editing_index < 0) { return; }
    wp_modules[wp_editing_index].settings.images.splice(i, 1);
    wp_close_cover_menus();
    wp_render_cover_image_list();
    wp_sync_modules_input();
}
document.addEventListener('click', function (e) {
    if (!e.target.closest('.carousel-img-item, .module-cover-add')) wp_close_cover_menus();
});

// ===== 勋章管理 =====
var wp_medals = [];

function wp_medal_init() {
    if (typeof WP_MEDALS === 'undefined') { return; }
    wp_medals = JSON.parse(JSON.stringify(WP_MEDALS || []));
    wp_medal_render();
}
function wp_sync_medals_input() {
    var input = document.getElementById('medals-json');
    if (input) { input.value = JSON.stringify(wp_medals); }
}
function wp_medal_render() {
    var list = document.getElementById('medal-rows');
    if (!list) { return; }
    list.innerHTML = '';
    if (!wp_medals.length) {
        list.innerHTML = '<p class="hint" style="padding:0 20px 12px;">还没有自定义勋章，点击「添加勋章」创建。</p>';
        wp_sync_medals_input();
        return;
    }
    wp_medals.forEach(function (medal, i) {
        var row = document.createElement('div');
        row.className = 'medal-row';
        var preview = medal.icon
            ? '<img src="' + wp_esc_html(medal.icon) + '" alt="">'
            : '<span class="medal-empty">?</span>';
        row.innerHTML = '<span class="medal-preview">' + preview + '</span>' +
            '<span class="medal-fields">' +
                '<input type="text" class="medal-name" maxlength="30" placeholder="勋章名称，如：元老" value="' + wp_esc_html(medal.name || '') + '">' +
                '<input type="text" class="medal-icon" placeholder="图标地址，可粘贴图床链接" value="' + wp_esc_html(medal.icon || '') + '">' +
            '</span>' +
            '<span class="medal-actions">' +
                '<button type="button" class="btn btn-sm btn-secondary" data-act="upload">上传</button>' +
                '<button type="button" class="btn btn-sm btn-secondary" data-act="library">附件库</button>' +
                '<button type="button" class="btn btn-sm btn-danger" data-act="remove">删除</button>' +
            '</span>';
        row.querySelector('.medal-name').addEventListener('input', function () {
            wp_medals[i].name = this.value;
            wp_sync_medals_input();
        });
        row.querySelector('.medal-icon').addEventListener('input', function () {
            wp_medals[i].icon = this.value.trim();
            wp_sync_medals_input();
        });
        row.querySelector('[data-act="upload"]').addEventListener('click', function () {
            wp_upload_media_file(function (url) {
                wp_medals[i].icon = url;
                wp_medal_render();
            }, 'image/*');
        });
        row.querySelector('[data-act="library"]').addEventListener('click', function () {
            wp_open_media_picker(function (url) {
                wp_medals[i].icon = url;
                wp_medal_render();
            });
        });
        row.querySelector('[data-act="remove"]').addEventListener('click', function () {
            if (!wp_confirm('删除这个勋章？已授予用户的该勋章将不再显示。')) { return; }
            wp_medals.splice(i, 1);
            wp_medal_render();
        });
        list.appendChild(row);
    });
    wp_sync_medals_input();
}
function wp_medal_add() {
    wp_medals.push({ id: 'medal-' + Math.random().toString(36).slice(2, 8), name: '', icon: '', color: '#0f9d76' });
    wp_medal_render();
}

/* ==================================================================
 * 文章列表页：快捷操作（状态 / 分类 / 封面）与「发布设置」弹窗
 * ================================================================== */
function wp_posts_csrf_token() {
    var t = document.querySelector('input[name="_token"]');
    return t ? t.value : '';
}
function wp_posts_post(action, data) {
    var fd = new FormData();
    fd.append('action', action);
    fd.append('_token', wp_posts_csrf_token());
    Object.keys(data || {}).forEach(function (k) {
        var v = data[k];
        if (Array.isArray(v)) {
            v.forEach(function (x) { fd.append(k + '[]', x); });
        } else if (v !== null && v !== undefined) {
            fd.append(k, v);
        }
    });
    return fetch(window.location.href, {
        method: 'POST',
        body: fd,
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (r) { return r.json(); });
}

// 同步某一行的状态徽标 / 状态点 / 眼睛按钮 / 取消发布按钮 / 前台查看箭头
function wp_posts_set_status(row, status) {
    if (!row) return;
    var badge = row.querySelector('.col-status .badge');
    if (badge) {
        if (status === 'published') { badge.className = 'badge badge-green'; badge.textContent = '已发布'; }
        else { badge.className = 'badge badge-gray'; badge.textContent = '草稿'; }
    }
    var dot = row.querySelector('.status-dot');
    if (dot) {
        dot.className = 'status-dot ' + (status === 'published' ? 'dot-green' : 'dot-red');
        dot.setAttribute('title', status === 'published' ? '已发布' : '草稿（未发布 / 隐藏）');
    }
    var eye = row.querySelector('.eye-btn');
    if (eye) {
        if (status === 'published') { eye.classList.add('is-public'); eye.setAttribute('title', '公开（点击设为私密）'); }
        else { eye.classList.remove('is-public'); eye.setAttribute('title', '私密（点击设为公开）'); }
    }
    var unpublish = row.querySelector('[data-action="unpublish"]');
    if (unpublish) unpublish.style.display = status === 'published' ? '' : 'none';
    var arrow = row.querySelector('.title-arrow');
    if (arrow) arrow.style.display = status === 'published' ? '' : 'none';
}
function wp_posts_row(id) {
    return document.querySelector('tr[data-post-id="' + id + '"]');
}
function wp_posts_toggle_visibility(id) {
    wp_posts_post('toggle_visibility', { id: id }).then(function (res) {
        if (res.ok) {
            wp_posts_set_status(wp_posts_row(id), res.status);
            if (window.WP_POSTS_META && window.WP_POSTS_META[id]) window.WP_POSTS_META[id].status = res.status;
        } else { wp_alert(res.error || '操作失败'); }
    }).catch(function () { wp_alert('操作失败'); });
}
function wp_posts_unpublish(id) {
    wp_confirm_dialog('确定取消发布这篇文章吗？', function () {
        wp_posts_post('unpublish', { id: id }).then(function (res) {
            if (res.ok) {
                wp_posts_set_status(wp_posts_row(id), 'draft');
                if (window.WP_POSTS_META && window.WP_POSTS_META[id]) window.WP_POSTS_META[id].status = 'draft';
            } else { wp_alert(res.error || '操作失败'); }
        }).catch(function () { wp_alert('操作失败'); });
    });
}
function wp_posts_delete(id) {
    wp_confirm_dialog('确定将这篇文章移入回收站吗？可在回收站中恢复。', function () {
        var run = function (otp) {
            var payload = { id: id };
            if (otp) { payload._otp = otp; }
            wp_posts_post('delete', payload).then(function (res) {
                if (res.ok) {
                    // 已通过本次二次验证，同一页面后续删除不再重复弹窗
                    if (payload._otp) { window.WP_OTP_REQUIRED = false; }
                    var row = wp_posts_row(id);
                    if (row) row.remove();
                } else { wp_alert(res.error || '删除失败'); }
            }).catch(function () { wp_alert('删除失败'); });
        };
        if (window.WP_OTP_REQUIRED) {
            wp_otp_prompt(function (code) { run(code); });
            return;
        }
        run('');
    });
}

/* ---------- 分类快捷切换面板 ---------- */
function wp_posts_open_cat_panel(cell, evt) {
    if (evt) { evt.preventDefault(); evt.stopPropagation(); }
    wp_posts_close_cat_panel();
    var postId = cell.getAttribute('data-post-id');
    var current = cell.getAttribute('data-current');
    var cats = window.WP_CATEGORIES || [];
    var panel = document.createElement('div');
    panel.className = 'cat-quick-panel';
    panel.id = 'wp-cat-quick-panel';
    var items = ['<div class="cat-quick-item' + (current === '0' || current === '' ? ' active' : '') + '" data-id="0">未分类</div>'];
    cats.forEach(function (c) {
        items.push('<div class="cat-quick-item' + (String(c.id) === String(current) ? ' active' : '') + '" data-id="' + c.id + '">' + wp_esc_html(c.name) + '</div>');
    });
    panel.innerHTML = items.join('');
    document.body.appendChild(panel);
    var rect = cell.getBoundingClientRect();
    panel.style.position = 'fixed';
    panel.style.left = rect.left + 'px';
    panel.style.top = (rect.bottom + 4) + 'px';
    panel.style.minWidth = Math.max(rect.width, 120) + 'px';
    requestAnimationFrame(function () {
        var ph = panel.offsetHeight;
        if (rect.bottom + 4 + ph > window.innerHeight - 8) {
            panel.style.top = Math.max(8, rect.top - ph - 4) + 'px';
        }
    });
    panel.addEventListener('click', function (e) {
        var item = e.target.closest('.cat-quick-item');
        if (!item) return;
        var cid = item.getAttribute('data-id');
        wp_posts_post('set_category', { id: postId, category_id: cid }).then(function (res) {
            if (res.ok) {
                cell.textContent = res.name;
                cell.setAttribute('data-current', cid);
                if (window.WP_POSTS_META && window.WP_POSTS_META[postId]) {
                    window.WP_POSTS_META[postId].category_id = parseInt(cid, 10) || 0;
                }
                wp_posts_close_cat_panel();
            } else { wp_alert(res.error || '切换失败'); }
        }).catch(function () { wp_alert('切换失败'); });
    });
}
function wp_posts_close_cat_panel() {
    var p = document.getElementById('wp-cat-quick-panel');
    if (p) p.remove();
}
document.addEventListener('click', function (e) {
    if (e.target.closest && (e.target.closest('.col-cat[data-post-id]') || e.target.closest('#wp-cat-quick-panel'))) return;
    wp_posts_close_cat_panel();
});

/* ---------- 列表封面三点菜单 / 切换封面 ---------- */
function wp_posts_close_dropdowns() {
    document.querySelectorAll('.dropdown-menu.open').forEach(function (m) {
        m.classList.remove('open');
        m.style.position = ''; m.style.left = ''; m.style.top = '';
    });
}

// 封面三点菜单：点击按钮弹出「上传 / 附件库 / 链接 / 删除」
function wp_posts_cover_menu(e, btn) {
    if (e) { e.preventDefault(); e.stopPropagation(); }
    var box = btn.closest('.col-cover-box');
    if (!box) return;
    var menu = box.querySelector('.col-cover-menu');
    if (!menu) return;
    var willShow = menu.style.display !== 'block';
    wp_posts_close_cover_menus();
    wp_posts_close_dropdowns();
    if (!willShow) return;

    // 只有外部图床封面才显示「转存」
    var transBtn = menu.querySelector('.cover-transload');
    if (transBtn) {
        var coverImg = box.querySelector('img');
        transBtn.style.display = wp_is_external_image(coverImg ? coverImg.getAttribute('src') : '') ? '' : 'none';
    }

    menu.classList.add('show');
    menu.style.display = 'block';
    menu.style.position = 'fixed';
    menu.style.right = 'auto';
    var rect = btn.getBoundingClientRect();
    var mw = menu.offsetWidth;
    var mh = menu.offsetHeight;
    var left = Math.max(8, Math.min(rect.left, window.innerWidth - mw - 8));
    var top = rect.bottom + 4;
    if (top + mh > window.innerHeight - 8) top = Math.max(8, rect.top - mh - 4);
    menu.style.left = left + 'px';
    menu.style.top = top + 'px';
}
function wp_posts_close_cover_menus() {
    document.querySelectorAll('.col-cover-menu').forEach(function (m) {
        m.classList.remove('show');
        m.style.display = 'none';
        m.style.position = ''; m.style.left = ''; m.style.top = '';
    });
}
document.addEventListener('click', function (e) {
    if (e.target.closest && e.target.closest('.col-cover-box')) return;
    wp_posts_close_cover_menus();
});

// 封面预览避让：居中的大图预览容易盖住封面右上角的「更多」按钮，
// 把预览摆到按钮右侧，并收窄宽度保证完整显示
function wp_sync_cover_preview_offset(box) {
    var preview = box.nextElementSibling;
    if (!preview || !preview.classList.contains('theme-cover-preview')) return;
    var dots = box.querySelector('.col-cover-dots');
    if (!dots) return;
    var left = Math.ceil(dots.getBoundingClientRect().right) + 12;
    left = Math.min(left, Math.max(24, window.innerWidth - 24 - 320));
    preview.style.setProperty('--cover-preview-left', left + 'px');
}
document.addEventListener('mouseover', function (e) {
    if (!e.target.closest) return;
    var box = e.target.closest('.col-cover-box');
    if (box && !box.classList.contains('is-empty')) wp_sync_cover_preview_offset(box);
});
window.addEventListener('load', function () {
    document.querySelectorAll('.col-cover-box:not(.is-empty)').forEach(function (box) {
        wp_sync_cover_preview_offset(box);
    });
});
window.addEventListener('resize', function () {
    document.querySelectorAll('.col-cover-box:not(.is-empty)').forEach(function (box) {
        wp_sync_cover_preview_offset(box);
    });
});

// 根据封面状态同步列表缩略图（有图/无图）
function wp_posts_sync_cover_box(box, coverUrl) {
    if (!box) return;
    var img = box.querySelector('img');
    if (coverUrl) {
        if (!img) {
            img = document.createElement('img');
            img.setAttribute('alt', '');
            img.setAttribute('loading', 'lazy');
            box.insertBefore(img, box.firstChild);
        }
        img.src = coverUrl;
        box.classList.remove('is-empty');
    } else {
        if (img) img.remove();
        box.classList.add('is-empty');
    }
}
function wp_posts_cover_action(type, id) {
    wp_posts_close_cover_menus();
    if (type === 'upload') {
        wp_upload_media_file(function (url) { wp_posts_set_cover(id, url); }, 'image/*');
    } else if (type === 'library') {
        wp_open_media_picker(function (url) { wp_posts_set_cover(id, url); });
    } else if (type === 'transload') {
        var row = wp_posts_row(id);
        var coverImg = row ? row.querySelector('.col-cover-box img') : null;
        wp_transload_image(coverImg ? coverImg.getAttribute('src') : '', function (url) {
            wp_posts_set_cover(id, url);
        });
    } else if (type === 'link') {
        var url = window.prompt('请输入封面图链接 (https://...)');
        if (url) { url = String(url).trim(); if (url) wp_posts_set_cover(id, url); }
    } else if (type === 'delete') {
        wp_confirm_dialog('确定删除该封面图？', function () { wp_posts_set_cover(id, ''); });
    }
}
function wp_category_cover_action(type, id) {
    wp_posts_close_cover_menus();
    if (type === 'upload') {
        wp_upload_media_file(function (url) { wp_category_set_cover(id, url); }, 'image/*');
    } else if (type === 'library') {
        wp_open_media_picker(function (url) { wp_category_set_cover(id, url); });
    } else if (type === 'transload') {
        var row = document.querySelector('tr[data-category-id="' + id + '"]');
        var coverImg = row ? row.querySelector('.col-cover-box img') : null;
        wp_transload_image(coverImg ? coverImg.getAttribute('src') : '', function (url) {
            wp_category_set_cover(id, url);
        });
    } else if (type === 'link') {
        var url = window.prompt('请输入封面图链接 (https://...)');
        if (url) { url = String(url).trim(); if (url) wp_category_set_cover(id, url); }
    } else if (type === 'delete') {
        wp_confirm_dialog('确定删除该分类封面图？', function () { wp_category_set_cover(id, ''); });
    }
}
function wp_category_set_cover(id, url) {
    wp_posts_post('set_cover', { id: id, cover: url }).then(function (res) {
        if (!res.ok) { wp_alert(res.error || '操作失败'); return; }
        var row = document.querySelector('tr[data-category-id="' + id + '"]');
        if (row) wp_posts_sync_cover_box(row.querySelector('.col-cover-box'), res.cover_url || '');
    }).catch(function () { wp_alert('操作失败'); });
}

function wp_posts_set_cover(id, url) {
    wp_posts_post('set_cover', { id: id, cover: url }).then(function (res) {
        if (!res.ok) { wp_alert(res.error || '操作失败'); return; }
        var row = wp_posts_row(id);
        if (row) {
            wp_posts_sync_cover_box(row.querySelector('.col-cover-box'), res.cover_url || '');
        }
        if (window.WP_POSTS_META && window.WP_POSTS_META[id]) {
            window.WP_POSTS_META[id].cover = res.cover || '';
            window.WP_POSTS_META[id].cover_url = res.cover_url || '';
        }
        // 若设定弹窗正打开同一篇，同步预览
        var modal = document.getElementById('publish-modal');
        if (modal && modal.style.display !== 'none' && window._wp_settings_post_id == id) {
            wp_posts_sync_modal_cover(res.cover_url || '');
        }
    }).catch(function () { wp_alert('操作失败'); });
}

/* ---------- 设定弹窗 ---------- */
function wp_posts_set_select_value(sel, value) {
    if (!sel) return;
    sel.value = String(value);
    sel.dispatchEvent(new Event('change', { bubbles: true }));
}
function wp_posts_sync_modal_cover(coverUrl) {
    var preview = document.getElementById('publish-cover-preview');
    var wrap = document.getElementById('media-wrap-cover');
    var zone = document.getElementById('upload-zone-cover');
    if (coverUrl) {
        if (preview) { preview.src = coverUrl; preview.style.display = ''; }
        if (wrap) wrap.style.display = 'block';
        if (zone) zone.classList.add('has-cover');
    } else {
        if (preview) { preview.removeAttribute('src'); preview.style.display = 'none'; }
        if (wrap) wrap.style.display = 'none';
        if (zone) zone.classList.remove('has-cover');
    }
    wp_close_all_upload_panels();
}
function wp_posts_open_settings(id) {
    var meta = window.WP_POSTS_META && window.WP_POSTS_META[id];
    if (!meta) { wp_alert('文章数据缺失，请刷新页面后重试'); return; }
    window._wp_settings_post_id = id;

    wp_posts_set_select_value(document.getElementById('publish-category'), meta.category_id || 0);
    wp_posts_set_select_value(document.getElementById('publish-comment-status'), meta.comment_status || 'open');

    var ex = document.getElementById('publish-excerpt');
    if (ex) ex.value = meta.excerpt || '';

    var pa = document.getElementById('publish-published-at');
    if (pa) {
        pa.value = meta.published_at || '';
        if (typeof window.wp_sync_datetime === 'function') window.wp_sync_datetime(pa);
    }

    // 标签：清空后回填
    var box = document.getElementById('publish-tags');
    if (box) {
        Array.prototype.forEach.call(box.querySelectorAll('.tag-chip'), function (c) { c.remove(); });
    }
    window.WP_SELECTED_TAG_IDS = (meta.tags || []).map(function (t) { return t.id; });
    (meta.tags || []).forEach(function (t) {
        if (typeof window.wp_tag_add === 'function') window.wp_tag_add(t.id, t.name);
    });

    // 封面
    var hidden = document.getElementById('post-cover');
    if (hidden) hidden.value = meta.cover || '';
    var urlInput = document.getElementById('cover-url-input');
    if (urlInput) urlInput.value = (meta.cover && /^https?:\/\//i.test(meta.cover)) ? meta.cover : '';
    var fileInput = document.getElementById('cover-file-input');
    if (fileInput) fileInput.value = '';
    wp_posts_sync_modal_cover(meta.cover_url || '');

    var m = document.getElementById('publish-modal');
    if (m) m.style.display = 'flex';
}
function wp_posts_save_settings() {
    var id = window._wp_settings_post_id;
    if (!id) return;
    var categorySel = document.getElementById('publish-category');
    var csSel = document.getElementById('publish-comment-status');
    var ex = document.getElementById('publish-excerpt');
    var pa = document.getElementById('publish-published-at');
    var coverHidden = document.getElementById('post-cover');
    var fileInput = document.getElementById('cover-file-input');
    var tagIds = (typeof window.wp_tags_selected_ids === 'function') ? window.wp_tags_selected_ids() : [];

    var payload = {
        id: id,
        category_id: categorySel ? categorySel.value : 0,
        excerpt: ex ? ex.value : '',
        comment_status: csSel ? csSel.value : 'open',
        published_at: pa ? pa.value : '',
        tag_ids: tagIds,
    };

    var doSave = function (cover) {
        payload.cover = cover || '';
        wp_posts_post('save_settings', payload).then(function (res) {
            if (!res.ok) { wp_alert(res.error || '保存失败'); return; }
            wp_close_publish();
            var row = wp_posts_row(id);
            if (row) {
                var catCell = row.querySelector('.col-cat[data-post-id]');
                if (catCell) {
                    catCell.textContent = res.category_name || '—';
                    catCell.setAttribute('data-current', String(res.category_id || 0));
                }
                wp_posts_set_status(row, res.status);
                wp_posts_sync_cover_box(row.querySelector('.col-cover-box'), res.cover_url || '');
            }
            if (window.WP_POSTS_META && window.WP_POSTS_META[id]) {
                var m = window.WP_POSTS_META[id];
                m.category_id = parseInt(payload.category_id, 10) || 0;
                m.excerpt = payload.excerpt;
                m.comment_status = payload.comment_status;
                m.published_at = payload.published_at;
                m.cover = res.cover || '';
                m.cover_url = res.cover_url || '';
                m.tags = res.tags || m.tags;
                m.status = res.status || m.status;
            }
        }).catch(function () { wp_alert('保存失败'); });
    };

    // 若在弹窗里选了本地文件，先上传再保存
    if (fileInput && fileInput.files && fileInput.files[0]) {
        var file = fileInput.files[0];
        var token = wp_posts_csrf_token();
        var fd = new FormData();
        fd.append('file', file);
        fd.append('action', 'upload_ajax');
        if (token) fd.append('_token', token);
        fetch('?page=media&picker=1&embed=1', {
            method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) { return r.json(); }).then(function (res) {
            if (res.ok && res.url) { doSave(res.url); }
            else { wp_alert(res.error || '封面上传失败'); }
        }).catch(function () { wp_alert('封面上传失败'); });
    } else {
        doSave(coverHidden ? coverHidden.value : '');
    }
}

/* 统一日期时间选择器：原 datetime-local 保留提交值，自定义界面只负责编辑 */
(function () {
    'use strict';
    var overlay = null;
    var activeInput = null;
    var selected = null;
    var viewDate = new Date();
    var lastFocus = null;
    var icons = {
        calendar: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M16 3v4M8 3v4M3 10h18"></path></svg>',
        clock: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 7v5l3 2"></path></svg>',
        left: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"></path></svg>',
        right: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"></path></svg>'
    };

    function pad(value) { return String(value).padStart(2, '0'); }
    function sameDay(a, b) {
        return a && b && a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();
    }
    function dayKey(date) { return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate()); }
    function parseValue(value) {
        var match = /^(\d{4})-(\d{2})-(\d{2})(?:T|\s)(\d{2}):(\d{2})/.exec(value || '');
        if (!match) return null;
        var date = new Date(+match[1], +match[2] - 1, +match[3], +match[4], +match[5], 0, 0);
        if (date.getFullYear() !== +match[1] || date.getMonth() !== +match[2] - 1 || date.getDate() !== +match[3] || date.getHours() !== +match[4] || date.getMinutes() !== +match[5]) return null;
        return date;
    }
    function formatValue(date) {
        return dayKey(date) + 'T' + pad(date.getHours()) + ':' + pad(date.getMinutes());
    }
    function syncInput(input) {
        if (!input || !input._wpDatetimeTrigger) return;
        var text = input.value ? input.value.replace('T', ' ').slice(0, 16) : '选择日期时间';
        var value = input._wpDatetimeTrigger.querySelector('.wp-datetime-value');
        value.textContent = text;
        input._wpDatetimeTrigger.classList.toggle('is-empty', !input.value);
        input._wpDatetimeTrigger.setAttribute('aria-label', input.value ? '修改日期时间，当前 ' + text : '选择日期时间');
    }
    function enhance(input) {
        if (!input || input.dataset.wpDatetimeReady === '1' || input.type !== 'datetime-local') return;
        input.dataset.wpDatetimeReady = '1';
        input.classList.add('wp-datetime-source');
        input.setAttribute('aria-hidden', 'true');
        input.tabIndex = -1;
        var trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'wp-datetime-trigger';
        trigger.setAttribute('aria-haspopup', 'dialog');
        trigger.innerHTML = '<span class="wp-datetime-value"></span><span class="wp-datetime-icons">' + icons.calendar + icons.clock + '</span>';
        input.insertAdjacentElement('afterend', trigger);
        input._wpDatetimeTrigger = trigger;
        trigger.addEventListener('click', function () { open(input); });
        input.addEventListener('input', function () { syncInput(input); });
        input.addEventListener('change', function () { syncInput(input); });
        syncInput(input);
    }
    function enhanceAll(root) {
        if (root && root.nodeType === 1 && root.matches('input[type="datetime-local"]')) enhance(root);
        if (!root || !root.querySelectorAll) return;
        Array.prototype.forEach.call(root.querySelectorAll('input[type="datetime-local"]'), enhance);
    }
    window.wp_sync_datetime = function (input) { enhance(input); syncInput(input); };

    function ensurePicker() {
        if (overlay) return;
        overlay = document.createElement('div');
        overlay.className = 'wp-datetime-overlay';
        overlay.innerHTML = '<div class="wp-datetime-dialog" role="dialog" aria-modal="true" aria-labelledby="wp-datetime-title">'
            + '<div class="wp-datetime-header"><span class="wp-datetime-title" id="wp-datetime-title">' + icons.calendar + '选择日期时间</span><button type="button" class="wp-datetime-close" data-action="close" aria-label="关闭">×</button></div>'
            + '<div class="wp-datetime-body"><div class="wp-datetime-calendar"><div class="wp-datetime-month"><button type="button" class="wp-datetime-month-nav" data-action="prev" aria-label="上个月">' + icons.left + '</button><span class="wp-datetime-month-label"></span><button type="button" class="wp-datetime-month-nav" data-action="next" aria-label="下个月">' + icons.right + '</button></div><div class="wp-datetime-weekdays"><span>一</span><span>二</span><span>三</span><span>四</span><span>五</span><span>六</span><span>日</span></div><div class="wp-datetime-days"></div></div>'
            + '<div class="wp-datetime-time-card"><div class="wp-datetime-time-title">' + icons.clock + '时间</div><div class="wp-datetime-time-row"><div class="wp-datetime-time-field"><label for="wp-dt-hour">时</label><input id="wp-dt-hour" type="number" min="0" max="23" step="1" inputmode="numeric"></div><span class="wp-datetime-colon">:</span><div class="wp-datetime-time-field"><label for="wp-dt-minute">分</label><input id="wp-dt-minute" type="number" min="0" max="59" step="1" inputmode="numeric"></div></div><p class="wp-datetime-time-hint">小时 00–23，分钟 00–59</p></div></div>'
            + '<div class="wp-datetime-footer"><span class="wp-datetime-format">格式：YYYY-MM-DD HH:mm（24 小时制）</span><div class="wp-datetime-actions"><button type="button" class="btn btn-sm btn-secondary" data-action="now">此刻</button><button type="button" class="btn btn-sm btn-secondary" data-action="clear">清空</button><button type="button" class="btn btn-sm btn-primary" data-action="confirm">确定</button></div></div></div>';
        document.body.appendChild(overlay);
        overlay.addEventListener('click', function (event) {
            if (event.target === overlay) { close(); return; }
            var button = event.target.closest('button');
            if (!button) return;
            var action = button.dataset.action;
            if (action === 'close') close();
            else if (action === 'prev' || action === 'next') {
                captureTime();
                viewDate = new Date(viewDate.getFullYear(), viewDate.getMonth() + (action === 'next' ? 1 : -1), 1);
                render();
            } else if (action === 'now') {
                selected = new Date();
                selected.setSeconds(0, 0);
                viewDate = new Date(selected.getFullYear(), selected.getMonth(), 1);
                render();
            } else if (action === 'clear') commit('');
            else if (action === 'confirm') { captureTime(); commit(formatValue(selected)); }
            else if (button.dataset.day) {
                captureTime();
                var next = parseValue(button.dataset.day + 'T00:00');
                next.setHours(selected.getHours(), selected.getMinutes(), 0, 0);
                selected = next;
                render();
            }
        });
        overlay.addEventListener('change', function (event) {
            if (event.target.id === 'wp-dt-hour' || event.target.id === 'wp-dt-minute') {
                var max = event.target.id === 'wp-dt-hour' ? 23 : 59;
                var value = parseInt(event.target.value, 10);
                if (isNaN(value)) value = 0;
                event.target.value = pad(Math.max(0, Math.min(max, value)));
                captureTime();
            }
        });
        overlay.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' && (event.target.id === 'wp-dt-hour' || event.target.id === 'wp-dt-minute')) {
                event.preventDefault();
                captureTime();
                commit(formatValue(selected));
            }
        });
    }
    function captureTime() {
        if (!selected || !overlay) return;
        var hour = parseInt(overlay.querySelector('#wp-dt-hour').value, 10);
        var minute = parseInt(overlay.querySelector('#wp-dt-minute').value, 10);
        if (isNaN(hour)) hour = 0;
        if (isNaN(minute)) minute = 0;
        selected.setHours(Math.max(0, Math.min(23, hour)), Math.max(0, Math.min(59, minute)), 0, 0);
    }
    function render() {
        if (!overlay || !selected) return;
        overlay.querySelector('.wp-datetime-month-label').textContent = viewDate.getFullYear() + '年' + (viewDate.getMonth() + 1) + '月';
        overlay.querySelector('#wp-dt-hour').value = pad(selected.getHours());
        overlay.querySelector('#wp-dt-minute').value = pad(selected.getMinutes());
        var first = new Date(viewDate.getFullYear(), viewDate.getMonth(), 1);
        var offset = (first.getDay() + 6) % 7;
        var start = new Date(first);
        start.setDate(first.getDate() - offset);
        var today = new Date();
        var html = '';
        for (var i = 0; i < 42; i++) {
            var date = new Date(start);
            date.setDate(start.getDate() + i);
            var classes = ['wp-datetime-day'];
            if (date.getMonth() !== viewDate.getMonth()) classes.push('is-outside');
            if (sameDay(date, today)) classes.push('is-today');
            if (sameDay(date, selected)) classes.push('is-selected');
            html += '<button type="button" class="' + classes.join(' ') + '" data-day="' + dayKey(date) + '" aria-label="' + dayKey(date) + '">' + date.getDate() + '</button>';
        }
        overlay.querySelector('.wp-datetime-days').innerHTML = html;
    }
    function open(input) {
        ensurePicker();
        activeInput = input;
        selected = parseValue(input.value) || new Date();
        selected.setSeconds(0, 0);
        viewDate = new Date(selected.getFullYear(), selected.getMonth(), 1);
        lastFocus = document.activeElement;
        render();
        overlay.classList.add('is-open');
        document.body.classList.add('wp-datetime-open');
        var current = overlay.querySelector('.wp-datetime-day.is-selected');
        if (current) current.focus();
    }
    function close() {
        if (!overlay) return;
        overlay.classList.remove('is-open');
        document.body.classList.remove('wp-datetime-open');
        activeInput = null;
        if (lastFocus && lastFocus.isConnected) lastFocus.focus();
    }
    function commit(value) {
        if (!activeInput) return;
        var input = activeInput;
        input.value = value;
        syncInput(input);
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
        close();
    }
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && overlay && overlay.classList.contains('is-open')) {
            event.preventDefault();
            close();
        }
    });
    document.addEventListener('reset', function (event) {
        setTimeout(function () { enhanceAll(event.target); }, 0);
    });
    document.addEventListener('DOMContentLoaded', function () { enhanceAll(document); });
    if (document.readyState !== 'loading') enhanceAll(document);
    var observer = new MutationObserver(function (records) {
        records.forEach(function (record) {
            if (record.type === 'attributes') enhance(record.target);
            Array.prototype.forEach.call(record.addedNodes, function (node) {
                if (node.nodeType === 1) enhanceAll(node);
            });
        });
    });
    observer.observe(document.documentElement, { childList: true, subtree: true, attributes: true, attributeFilter: ['type'] });
})();

// ===== 复制到剪贴板 =====
function wp_copy_text(text) {
    text = String(text || '');
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(function () {
            wp_alert('已复制到剪贴板');
        }).catch(function () {
            wp_copy_text_fallback(text);
        });
        return;
    }
    wp_copy_text_fallback(text);
}

function wp_copy_text_fallback(text) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed';
    ta.style.left = '-9999px';
    document.body.appendChild(ta);
    ta.select();
    var ok = false;
    try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
    document.body.removeChild(ta);
    wp_alert(ok ? '已复制到剪贴板' : '复制失败，请手动选择文本复制');
}

// ===== 二次验证：敏感操作前的动态码输入面板 =====
function wp_otp_prompt(callback) {
    var overlay = document.getElementById('wp-otp-overlay');
    if (!overlay) {
        overlay = document.createElement('div');
        overlay.id = 'wp-otp-overlay';
        overlay.className = 'modal-overlay wp-confirm-overlay';
        overlay.style.display = 'none';
        overlay.innerHTML = '<div class="modal wp-confirm-box wp-otp-box">' +
            '<div class="modal-header"><span class="card-title">二次验证</span>' +
            '<button type="button" class="modal-close" data-x>×</button></div>' +
            '<div class="modal-body">' +
            '<p class="wp-otp-desc">该操作涉及删除等敏感改动，请输入验证器 App 中的 6 位动态码；验证器不在身边时可使用一个备用恢复码。</p>' +
            '<input type="text" class="wp-otp-input" maxlength="12" inputmode="numeric" autocomplete="one-time-code" placeholder="000000">' +
            '<div class="wp-otp-err"></div>' +
            '</div>' +
            '<div class="modal-footer">' +
            '<button type="button" class="btn btn-secondary" data-x>取消</button>' +
            '<button type="button" class="btn btn-primary" data-ok>继续</button>' +
            '</div></div>';
        document.body.appendChild(overlay);
        overlay.addEventListener('click', function (e) {
            if (e.target === overlay || e.target.closest('[data-x]')) { wp_otp_close(); return; }
            if (e.target.closest('[data-ok]')) { wp_otp_submit(); }
        });
        overlay.querySelector('.wp-otp-input').addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); wp_otp_submit(); }
        });
    }
    overlay._cb = callback;
    overlay.style.display = 'flex';
    overlay.querySelector('.wp-otp-input').value = '';
    overlay.querySelector('.wp-otp-err').textContent = '';
    setTimeout(function () { overlay.querySelector('.wp-otp-input').focus(); }, 30);
}

function wp_otp_submit() {
    var overlay = document.getElementById('wp-otp-overlay');
    if (!overlay) { return; }
    var code = (overlay.querySelector('.wp-otp-input').value || '').trim();
    if (code.length < 6) {
        overlay.querySelector('.wp-otp-err').textContent = '请输入 6 位动态码或备用恢复码。';
        return;
    }
    var cb = overlay._cb;
    overlay._cb = null;
    overlay.style.display = 'none';
    if (typeof cb === 'function') { cb(code); }
}

function wp_otp_close() {
    var overlay = document.getElementById('wp-otp-overlay');
    if (!overlay) { return; }
    overlay._cb = null;
    overlay.style.display = 'none';
}

// 带 data-otp 的表单 / 提交按钮：提交前先要求输入动态码
document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form || form.nodeName !== 'FORM') { return; }
    if (form.dataset.wpOtpDone === '1') {
        delete form.dataset.wpOtpDone;
        return;
    }
    if (!window.WP_OTP_REQUIRED) { return; }
    var submitter = e.submitter || null;
    var flagged = form.hasAttribute('data-otp') || (submitter && submitter.hasAttribute('data-otp'));
    if (!flagged) { return; }
    e.preventDefault();
    wp_otp_prompt(function (code) {
        var input = form.querySelector('input[name="_otp"]');
        if (!input) {
            input = document.createElement('input');
            input.type = 'hidden';
            input.name = '_otp';
            form.appendChild(input);
        }
        input.value = code;
        form.dataset.wpOtpDone = '1';
        if (form.requestSubmit) {
            form.requestSubmit(submitter || undefined);
        } else {
            form.submit();
        }
    });
});

// ===== 通行密钥（Passkey / WebAuthn）=====
function wp_b64url_to_buf(value) {
    var raw = atob(String(value).replace(/-/g, '+').replace(/_/g, '/'));
    var buf = new Uint8Array(raw.length);
    for (var i = 0; i < raw.length; i++) { buf[i] = raw.charCodeAt(i); }
    return buf.buffer;
}

function wp_buf_to_b64url(buf) {
    var bytes = new Uint8Array(buf);
    var str = '';
    for (var i = 0; i < bytes.length; i++) { str += String.fromCharCode(bytes[i]); }
    return btoa(str).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

function wp_passkey_add(btn) {
    var hint = document.getElementById('passkey-hint');
    var setHint = function (text, isError) {
        if (!hint) { return; }
        hint.style.display = text ? 'block' : 'none';
        hint.textContent = text || '';
        hint.style.color = isError ? '#dc2626' : '';
    };
    if (!window.PublicKeyCredential || !navigator.credentials) {
        setHint('当前浏览器不支持通行密钥，请使用新版 Chrome / Safari / Edge。', true);
        return;
    }
    var tokenEl = document.querySelector('input[name="_token"]');
    var token = tokenEl ? tokenEl.value : '';
    var endpoint = window.location.pathname + window.location.search;
    var post = function (params) {
        var body = new URLSearchParams();
        body.append('_token', token);
        Object.keys(params).forEach(function (k) { body.append(k, params[k]); });
        return fetch(endpoint, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: body.toString(),
            credentials: 'same-origin'
        }).then(function (r) { return r.json(); });
    };

    if (btn) { btn.disabled = true; }
    setHint('正在等待设备验证…', false);

    post({ action: 'passkey_options' }).then(function (res) {
        if (!res || !res.ok) { throw new Error((res && res.error) || '获取验证参数失败'); }
        return navigator.credentials.create({
            publicKey: {
                challenge: wp_b64url_to_buf(res.challenge),
                rp: { id: res.rpId, name: res.user.displayName || res.rpId },
                user: {
                    id: wp_b64url_to_buf(res.user.id),
                    name: res.user.name,
                    displayName: res.user.displayName
                },
                pubKeyCredParams: [{ type: 'public-key', alg: -7 }],
                authenticatorSelection: {
                    residentKey: 'required',
                    requireResidentKey: true,
                    userVerification: 'preferred'
                },
                excludeCredentials: (res.excludeCredentials || []).map(function (c) {
                    return { type: 'public-key', id: wp_b64url_to_buf(c.id) };
                }),
                timeout: res.timeout || 60000,
                attestation: 'none'
            }
        });
    }).then(function (cred) {
        if (!cred) { throw new Error('未获取到凭证'); }
        return post({
            action: 'passkey_create',
            label: '通行密钥',
            attestation: wp_buf_to_b64url(cred.response.attestationObject),
            client_data: wp_buf_to_b64url(cred.response.clientDataJSON)
        });
    }).then(function (res) {
        if (!res || !res.ok) { throw new Error((res && res.error) || '绑定失败'); }
        setHint('绑定成功，正在刷新…', false);
        try { sessionStorage.setItem('wp_profile_tab', 'panel-security'); } catch (err) { /* 忽略 */ }
        window.location.reload();
    }).catch(function (err) {
        if (btn) { btn.disabled = false; }
        if (err && err.name === 'NotAllowedError') { setHint('已取消绑定。', true); return; }
        if (err && err.name === 'InvalidStateError') { setHint('该设备已绑定过通行密钥。', true); return; }
        setHint(err && err.message ? err.message : '绑定失败。', true);
    });
}

// 个人中心标签页记忆：刷新后回到上次的标签
document.addEventListener('DOMContentLoaded', function () {
    var saved = null;
    try { saved = sessionStorage.getItem('wp_profile_tab'); } catch (e) { saved = null; }
    if (!saved || !document.getElementById(saved)) { return; }
    var tab = document.querySelector('.profile-tabs .theme-tab[data-panel="' + saved + '"]');
    if (tab) { wp_switch_profile_tab(tab); }
});

// ===== 翻译面板：简易富文本 =====
function wp_tr_exec(cmd, value) {
    var editor = document.getElementById('tr-rich-editor');
    if (!editor) { return; }
    editor.focus();
    if (cmd === 'createLink') {
        var link = window.prompt('请输入链接地址', 'https://');
        if (!link) { return; }
        document.execCommand('createLink', false, link);
        return;
    }
    document.execCommand(cmd, false, value || null);
}

function wp_tr_sync() {
    var editor = document.getElementById('tr-rich-editor');
    var field = document.getElementById('tr-content-field');
    if (editor && field) { field.value = editor.innerHTML; }
    return true;
}

// 回收站：恢复
function wp_posts_restore(id) {
    wp_posts_post('restore', { id: id }).then(function (res) {
        if (res.ok) {
            var row = wp_posts_row(id);
            if (row) { row.remove(); } else { window.location.reload(); }
        } else { wp_alert(res.error || '恢复失败'); }
    }).catch(function () { wp_alert('恢复失败'); });
}

// 回收站：彻底删除（需二次验证）
function wp_posts_force_delete(id) {
    wp_confirm_dialog('彻底删除后无法恢复，确定继续吗？', function () {
        var run = function (otp) {
            var payload = { id: id };
            if (otp) { payload._otp = otp; }
            wp_posts_post('force_delete', payload).then(function (res) {
                if (res.ok) {
                    if (payload._otp) { window.WP_OTP_REQUIRED = false; }
                    var row = wp_posts_row(id);
                    if (row) { row.remove(); } else { window.location.reload(); }
                } else { wp_alert(res.error || '删除失败'); }
            }).catch(function () { wp_alert('删除失败'); });
        };
        if (window.WP_OTP_REQUIRED) {
            wp_otp_prompt(function (code) { run(code); });
            return;
        }
        run('');
    });
}

// ===== 商品套餐（多规格）=====
function wp_variant_row(data) {
    var row = document.createElement('div');
    row.className = 'variant-row';
    var fields = [
        ['variant-name', 'text', '套餐名，如 大份'],
        ['variant-price', 'number', '价格'],
        ['variant-original', 'number', '原价（可选）'],
        ['variant-stock', 'number', '库存（-1 不限）']
    ];
    fields.forEach(function (f) {
        var input = document.createElement('input');
        input.type = f[1];
        input.className = f[0];
        input.placeholder = f[2];
        if (f[1] === 'number') { input.step = '0.01'; input.min = '0'; }
        row.appendChild(input);
    });
    var del = document.createElement('button');
    del.type = 'button';
    del.className = 'variant-del';
    del.title = '删除套餐';
    del.textContent = '×';
    del.onclick = function () { row.remove(); wp_variant_sync(); };
    row.appendChild(del);

    if (data) {
        row.querySelector('.variant-name').value = data.name || '';
        row.querySelector('.variant-price').value = data.price !== undefined ? data.price : '';
        row.querySelector('.variant-original').value = data.original_price !== undefined ? data.original_price : '';
        row.querySelector('.variant-stock').value = data.stock !== undefined ? data.stock : -1;
    }
    row.addEventListener('input', wp_variant_sync);
    return row;
}

function wp_variant_add(data) {
    var wrap = document.getElementById('variant-rows');
    if (!wrap) { return; }
    var row = wp_variant_row(data);
    wrap.appendChild(row);
    if (!data) { row.querySelector('.variant-name').focus(); }
    wp_variant_sync();
}

function wp_variant_sync() {
    var wrap = document.getElementById('variant-rows');
    var hidden = document.getElementById('variants-json');
    if (!wrap || !hidden) { return; }
    var list = [];
    wrap.querySelectorAll('.variant-row').forEach(function (row) {
        var name = row.querySelector('.variant-name').value.trim();
        if (name === '') { return; }
        list.push({
            name: name,
            price: parseFloat(row.querySelector('.variant-price').value || '0') || 0,
            original_price: parseFloat(row.querySelector('.variant-original').value || '0') || 0,
            stock: row.querySelector('.variant-stock').value === '' ? -1 : parseInt(row.querySelector('.variant-stock').value, 10)
        });
    });
    hidden.value = JSON.stringify(list);
}

(function () {
    var hidden = document.getElementById('variants-json');
    if (!hidden) { return; }
    var list = [];
    try { list = JSON.parse(hidden.value || '[]'); } catch (e) { list = []; }
    if (Array.isArray(list)) { list.forEach(function (v) { wp_variant_add(v); }); }
})();

// ===== 版本更新 =====
function wp_open_update_panel() {
    // 上次检查超过 5 分钟时，带 refresh=1 重新请求 GitHub 后再打开面板
    var info = window.WP_UPDATE || {};
    var checked = parseInt(info.checkedAt || 0, 10);
    var now = Math.floor(Date.now() / 1000);
    if (location.search.indexOf('refresh=1') === -1 && (now - checked) > 300) {
        location.href = 'admin/index.php?page=overview&refresh=1&open_update=1';
        return;
    }
    var el = document.getElementById('update-modal');
    if (el) { el.style.display = 'flex'; }
}

// 有新版本时，每天首次进入后台自动提示一次
function wp_update_auto_prompt() {
    if (!window.WP_UPDATE || !window.WP_UPDATE.update) { return; }
    var version = window.WP_UPDATE.version || '';
    var key = 'wp_update_seen_' + version;
    var today = new Date().toISOString().slice(0, 10);
    try {
        if (localStorage.getItem(key) === today) { return; }
        localStorage.setItem(key, today);
    } catch (e) {
        return;
    }
    wp_open_update_panel();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', wp_update_auto_prompt);
} else {
    wp_update_auto_prompt();
}

// 区域权限：编辑器加载后为受限区域加「⋯」入口，并监听新增区域
document.addEventListener('DOMContentLoaded', function () {
    var rich = document.getElementById('rich-editor');
    if (!rich) { return; }
    wp_gate_decorate(rich);
    var gateTimer = null;
    var gateObserver = new MutationObserver(function () {
        clearTimeout(gateTimer);
        gateTimer = setTimeout(function () { wp_gate_decorate(rich); }, 200);
    });
    gateObserver.observe(rich, { childList: true, subtree: true });
});

// 售后详情：进度 / 聊天 面板切换
function wp_as_tab(name) {
    document.querySelectorAll('.wp-detail-tab, .as-pane-btn').forEach(function (btn) {
        var isActive = btn.getAttribute('data-as-pane') === name;
        btn.classList.toggle('active', isActive);
        btn.classList.toggle('is-active', isActive);
    });
    ['progress', 'chat'].forEach(function (key) {
        var pane = document.getElementById('as-pane-' + key);
        if (pane) { pane.style.display = key === name ? '' : 'none'; }
    });
}

// 商品列表：表头筛选下拉
function wp_th_toggle(key) {
    var target = document.getElementById('th-menu-' + key);
    document.querySelectorAll('.th-filter-menu').forEach(function (m) {
        if (m !== target) { m.classList.remove('open'); }
    });
    if (target) { target.classList.toggle('open'); }
}

function wp_th_search(input) {
    var menu = input.closest('.th-filter-menu');
    if (!menu) { return; }
    var kw = input.value.trim().toLowerCase();
    menu.querySelectorAll('a').forEach(function (a) {
        var text = (a.textContent || '').toLowerCase();
        a.style.display = (kw === '' || text.indexOf(kw) !== -1) ? '' : 'none';
    });
}

document.addEventListener('click', function (e) {
    if (!e.target.closest('.th-filter')) {
        document.querySelectorAll('.th-filter-menu.open').forEach(function (m) { m.classList.remove('open'); });
    }
});

// 商品图集：显示下一个上传方块
function wp_gallery_add() {
    var items = document.querySelectorAll('#product-gallery .product-gallery-item');
    for (var i = 0; i < items.length; i++) {
        if (items[i].style.display === 'none') {
            items[i].style.display = '';
            return;
        }
    }
}

// 商品评价面板
function wp_open_review_modal(btn) {
    var modal = document.getElementById('review-modal');
    if (!modal || !btn) { return; }
    var data = {};
    try { data = JSON.parse(btn.getAttribute('data-review') || '{}'); } catch (e) { data = {}; }
    var idInput = document.getElementById('review-order-id');
    if (idInput) { idInput.value = data.order_id || 0; }
    var hint = document.getElementById('review-order-hint');
    if (hint) { hint.textContent = data.title ? ('订单商品：' + data.title) : ''; }
    modal.querySelectorAll('input[name="rating"]').forEach(function (radio) {
        radio.checked = (radio.value === (data.rating || 'good'));
    });
    var rich = document.getElementById('rich-editor');
    var src = document.getElementById('source-editor');
    var typeEl = document.getElementById('post-content-type');
    var type = data.content_type || 'html';
    if (typeEl) { typeEl.value = type; }
    if (rich) { rich.innerHTML = (type === 'html') ? (data.content || '') : ''; }
    if (src) { src.value = (type === 'html') ? '' : (data.content || ''); }
    wp_current_mode = (type === 'html') ? 'rich' : type;
    document.querySelectorAll('#review-modal .editor-pane').forEach(function (pane) {
        pane.classList.toggle('active', pane.getAttribute('data-mode') === (type === 'html' ? 'rich' : 'source'));
    });
    if (typeof wp_refresh_preview === 'function' && type !== 'html') { wp_refresh_preview(); }
    modal.style.display = 'flex';
}

function wp_close_review_modal() {
    var modal = document.getElementById('review-modal');
    if (modal) { modal.style.display = 'none'; }
}

// 提交评价前把编辑器内容同步到隐藏域
function wp_review_sync() {
    var hidden = document.getElementById('post-content');
    var rich = document.getElementById('rich-editor');
    var src = document.getElementById('source-editor');
    if (!hidden) { return true; }
    if (wp_current_mode === 'rich') {
        hidden.value = typeof wp_get_clean_rich_html === 'function' ? wp_get_clean_rich_html() : (rich ? rich.innerHTML : '');
    } else {
        hidden.value = src ? src.value : '';
    }
    return true;
}

/* ==================================================================
 * 商店首页模块构建器（可添加多个模块 / 拖拽排序 / 显隐 / 设置 / 删除）
 * ================================================================== */
var wp_store_mods = [];
var wp_store_edit_index = -1;
var wp_store_drag_id = null;
var wp_store_drop_target = null;

function wp_store_modules_init() {
    if (typeof window.WP_STORE_MODULES === 'undefined' || window.WP_STORE_MODULES === null) { return; }
    wp_store_mods = JSON.parse(JSON.stringify(window.WP_STORE_MODULES || []));
    wp_store_render_module_rows();
}

function wp_store_sync_modules_input() {
    var el = document.getElementById('store-modules-input');
    if (el) { el.value = JSON.stringify(wp_store_mods); }
}

function wp_store_module_type_label(type) {
    var map = window.WP_STORE_MODULE_TYPES || {};
    return map[type] || type;
}

function wp_store_category_name(id) {
    id = String(id || 0);
    if (id === '0') { return '全部商品'; }
    var list = window.WP_STORE_CATEGORIES || [];
    for (var i = 0; i < list.length; i++) {
        if (String(list[i].id) === id) { return list[i].name; }
    }
    return '未选择分类';
}

function wp_store_module_defaults(type) {
    if (type === 'carousel') { return { interval: 5, images: [] }; }
    if (type === 'grid') { return { title: '精选商品', cols: 4, limit: 8, source: 'all', category_id: 0 }; }
    if (type === 'list') { return { title: '全部商品', limit: 12, source: 'all', category_id: 0 }; }
    if (type === 'categories') { return { title: '商品分类' }; }
    return {};
}

function wp_store_module_summary(mod) {
    var s = mod.settings || {};
    if (mod.type === 'carousel') {
        var count = (s.images || []).length;
        return count ? count + ' 张图片 · ' + (parseInt(s.interval, 10) || 5) + ' 秒自动播放' : '还没有添加图片';
    }
    if (mod.type === 'grid' || mod.type === 'list') {
        var isAll = String(s.source || 'all') !== 'category';
        var parts = [isAll ? '全部商品（分页）' : wp_store_category_name(s.category_id)];
        if (mod.type === 'grid') { parts.push('每行 ' + (parseInt(s.cols, 10) || 4) + ' 个'); }
        if (!isAll) { parts.push('最多 ' + (parseInt(s.limit, 10) || 8) + ' 个'); }
        return parts.join(' · ');
    }
    if (mod.type === 'categories') { return s.title || '商品分类'; }
    return '';
}

function wp_store_eye_icon(hidden) {
    if (hidden) {
        return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.7 5.1A10.8 10.8 0 0 1 12 5c7 0 10 7 10 7a17 17 0 0 1-2.1 3.1M6.6 6.6C3.2 8.8 2 12 2 12s3 7 10 7c1.8 0 3.4-.4 4.8-1.1M3 3l18 18M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>';
    }
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>';
}

function wp_store_render_module_rows() {
    var list = document.getElementById('store-module-list');
    if (!list) { return; }
    wp_store_bind_module_drag(list);
    list.innerHTML = '';
    if (!wp_store_mods.length) {
        list.innerHTML = '<p class="hint" style="margin:0;">还没有模块，点击「+ 添加模块」开始搭建商店首页。</p>';
        wp_store_sync_modules_input();
        return;
    }
    wp_store_mods.forEach(function (mod) {
        var row = document.createElement('div');
        row.className = 'module-row' + (mod.hidden ? ' is-hidden' : '');
        row.draggable = true;
        row.setAttribute('data-id', mod.id);
        var label = wp_store_module_type_label(mod.type);
        var summary = mod.hidden ? ('已隐藏' + (wp_store_module_summary(mod) ? ' · ' + wp_store_module_summary(mod) : '')) : wp_store_module_summary(mod);
        var safeId = String(mod.id).replace(/'/g, "\\'");
        row.innerHTML =
            '<span class="module-drag" title="拖拽排序">⠿</span>' +
            '<span class="module-name" onclick="wp_store_open_module_settings(\'' + safeId + '\')">' +
              wp_esc_html(label) + (summary ? ' <small>' + wp_esc_html(summary) + '</small>' : '') +
            '</span>' +
            '<span class="module-actions">' +
              '<button type="button" class="module-visibility-btn" onclick="wp_store_toggle_module(\'' + safeId + '\')" title="' + (mod.hidden ? '显示模块' : '隐藏模块') + '" aria-label="' + (mod.hidden ? '显示模块' : '隐藏模块') + '" aria-pressed="' + (mod.hidden ? 'true' : 'false') + '">' + wp_store_eye_icon(mod.hidden) + '</button>' +
              '<button type="button" class="btn btn-sm btn-secondary" onclick="wp_store_open_module_settings(\'' + safeId + '\')">设置</button>' +
              '<button type="button" class="btn btn-sm btn-danger" onclick="wp_store_remove_module(\'' + safeId + '\')">删除</button>' +
            '</span>';
        row.addEventListener('dragstart', function (e) {
            wp_store_drag_id = mod.id;
            row.classList.add('dragging');
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', String(mod.id));
        });
        row.addEventListener('dragend', function () {
            row.classList.remove('dragging');
            wp_store_drag_id = null;
            wp_store_clear_drop_indicator();
        });
        list.appendChild(row);
    });
    wp_store_sync_modules_input();
}

function wp_store_bind_module_drag(list) {
    if (list.dataset.dragBound === '1') { return; }
    list.dataset.dragBound = '1';
    list.addEventListener('dragover', function (e) {
        if (!wp_store_drag_id) { return; }
        e.preventDefault();
        e.dataTransfer.dropEffect = 'move';
        wp_store_update_drop_target(list, e.clientY);
    });
    list.addEventListener('drop', function (e) {
        if (!wp_store_drag_id) { return; }
        e.preventDefault();
        var target = wp_store_drop_target;
        if (!target) { wp_store_update_drop_target(list, e.clientY); target = wp_store_drop_target; }
        if (target) { wp_store_reorder_modules(wp_store_drag_id, target.id, target.position); }
        wp_store_drag_id = null;
        wp_store_clear_drop_indicator();
    });
    list.addEventListener('dragleave', function (e) {
        if (!e.relatedTarget || !list.contains(e.relatedTarget)) { wp_store_clear_drop_indicator(); }
    });
}

function wp_store_update_drop_target(list, clientY) {
    var rows = Array.prototype.slice.call(list.querySelectorAll('.module-row:not(.dragging)'));
    if (!rows.length) { wp_store_clear_drop_indicator(); return; }
    var target = null;
    rows.some(function (row) {
        var rect = row.getBoundingClientRect();
        if (clientY < rect.top) { target = { row: row, position: 'before' }; return true; }
        if (clientY <= rect.bottom) {
            target = { row: row, position: clientY < rect.top + rect.height / 2 ? 'before' : 'after' };
            return true;
        }
        return false;
    });
    if (!target) { target = { row: rows[rows.length - 1], position: 'after' }; }
    wp_store_set_drop_target(target.row, target.position);
}

function wp_store_set_drop_target(row, position) {
    var id = row.getAttribute('data-id');
    if (wp_store_drop_target && wp_store_drop_target.id === id && wp_store_drop_target.position === position) { return; }
    wp_store_clear_drop_indicator();
    row.classList.add('drop-' + position);
    wp_store_drop_target = { id: id, position: position };
}

function wp_store_clear_drop_indicator() {
    document.querySelectorAll('#store-module-list .module-row.drop-before, #store-module-list .module-row.drop-after').forEach(function (row) {
        row.classList.remove('drop-before', 'drop-after');
    });
    wp_store_drop_target = null;
}

function wp_store_reorder_modules(draggedId, targetId, position) {
    if (draggedId === targetId) { return; }
    var from = -1;
    wp_store_mods.forEach(function (m, i) { if (m.id === draggedId) { from = i; } });
    if (from < 0) { return; }
    var item = wp_store_mods.splice(from, 1)[0];
    var targetIndex = -1;
    wp_store_mods.forEach(function (m, i) { if (m.id === targetId) { targetIndex = i; } });
    if (targetIndex < 0) { wp_store_mods.splice(from, 0, item); return; }
    wp_store_mods.splice(targetIndex + (position === 'after' ? 1 : 0), 0, item);
    wp_store_render_module_rows();
}

function wp_store_toggle_module(id) {
    wp_store_mods.forEach(function (m) {
        if (m.id === id) { m.hidden = m.hidden ? 0 : 1; }
    });
    wp_store_render_module_rows();
}

function wp_store_remove_module(id) {
    if (!wp_confirm('删除该模块？前台将不再显示此模块。')) { return; }
    wp_store_mods = wp_store_mods.filter(function (m) { return m.id !== id; });
    wp_store_render_module_rows();
}

function wp_store_open_module_picker() {
    var body = document.getElementById('store-module-picker-body');
    if (!body) { return; }
    var types = Object.keys(window.WP_STORE_MODULE_TYPES || {});
    body.innerHTML = types.map(function (t) {
        var count = wp_store_mods.filter(function (m) { return m.type === t; }).length;
        return '<button type="button" class="module-pick-item' + (count ? ' is-added' : '') + '"' +
            ' onclick="wp_store_add_module(\'' + t + '\')"' +
            ' title="' + (count ? '已添加 ' + count + ' 个，点击可再次添加' : '点击添加') + '">' +
            wp_esc_html(wp_store_module_type_label(t)) + '</button>';
    }).join('');
    var modal = document.getElementById('store-module-picker-modal');
    if (modal) { modal.style.display = 'flex'; }
}

function wp_store_close_module_picker() {
    var modal = document.getElementById('store-module-picker-modal');
    if (modal) { modal.style.display = 'none'; }
}

function wp_store_add_module(type) {
    var id = type + '-' + Math.random().toString(36).slice(2, 8);
    wp_store_mods.push({ id: id, type: type, hidden: 0, settings: wp_store_module_defaults(type) });
    wp_store_close_module_picker();
    wp_store_render_module_rows();
    wp_store_open_module_settings(id);
}

function wp_store_settings_html(mod) {
    var s = mod.settings || {};
    if (mod.type === 'carousel') {
        return '<div class="form-group"><label>自动播放间隔（秒）</label>' +
            '<input type="number" min="2" max="30" data-store-key="interval" value="' + (parseInt(s.interval, 10) || 5) + '"></div>' +
            '<div class="form-group"><label>轮播图片</label><div id="store-carousel-image-rows"></div>' +
            '<div class="variant-actions" style="margin-top:8px;">' +
            '<button type="button" class="btn btn-sm btn-secondary" onclick="wp_store_carousel_add_image()">+ 添加一张</button>' +
            '<span class="hint" style="margin:0;">建议 16:5 比例；链接可填 store/p/xxx 或完整地址，留空则只展示不跳转。</span>' +
            '</div></div>';
    }
    if (mod.type === 'categories') {
        return '<div class="form-group"><label>模块标题</label>' +
            '<input type="text" data-store-key="title" value="' + wp_esc_html(s.title || '') + '" placeholder="商品分类"></div>' +
            '<div class="hint">展示全部分类与各分类商品数量。</div>';
    }
    var catOptions = '<option value="0">未选择分类</option>';
    (window.WP_STORE_CATEGORIES || []).forEach(function (cat) {
        catOptions += '<option value="' + cat.id + '"' + (String(s.category_id || 0) === String(cat.id) ? ' selected' : '') + '>' + wp_esc_html(cat.name) + '</option>';
    });
    var colsOptions = '';
    [2, 3, 4, 5].forEach(function (n) {
        colsOptions += '<option value="' + n + '"' + ((parseInt(s.cols, 10) || 4) === n ? ' selected' : '') + '>' + n + ' 个</option>';
    });
    var isCategory = String(s.source || 'all') === 'category';
    var html = '<div class="form-group"><label>模块标题</label>' +
        '<input type="text" data-store-key="title" value="' + wp_esc_html(s.title || '') + '" placeholder="精选商品"></div>' +
        '<div class="form-row">' +
        '<div class="form-group"><label>数据来源</label><select data-store-key="source">' +
        '<option value="all"' + (isCategory ? '' : ' selected') + '>全部商品（带分页）</option>' +
        '<option value="category"' + (isCategory ? ' selected' : '') + '>指定分类</option>' +
        '</select></div>' +
        '<div class="form-group" data-store-category><label>选择分类</label><select data-store-key="category_id">' + catOptions + '</select></div>' +
        '</div>' +
        '<div class="form-row">';
    if (mod.type === 'grid') {
        html += '<div class="form-group"><label>一行显示</label><select data-store-key="cols">' + colsOptions + '</select></div>';
    }
    html += '<div class="form-group" data-store-limit><label>最多显示数量</label>' +
        '<input type="number" min="1" max="60" data-store-key="limit" value="' + (parseInt(s.limit, 10) || 8) + '"></div>' +
        '</div>' +
        '<div class="hint">选择「全部商品（带分页）」时，该模块复用商店列表的分页数据；选择「指定分类」时按数量展示该分类商品。</div>';
    return html;
}

function wp_store_bind_settings_fields() {
    var body = document.getElementById('store-module-settings-body');
    if (!body || body.dataset.bound === '1') { return; }
    body.dataset.bound = '1';
    function handler(e) {
        if (wp_store_edit_index < 0) { return; }
        var mod = wp_store_mods[wp_store_edit_index];
        var target = e.target;
        var imgKey = target.getAttribute('data-img-key');
        if (imgKey) {
            var row = target.closest('[data-img-index]');
            if (!row) { return; }
            var idx = parseInt(row.getAttribute('data-img-index'), 10);
            if (mod.settings.images && mod.settings.images[idx]) {
                mod.settings.images[idx][imgKey] = target.value;
                wp_store_sync_modules_input();
            }
            return;
        }
        var key = target.getAttribute('data-store-key');
        if (!key) { return; }
        var val;
        if (target.type === 'checkbox') { val = target.checked ? 1 : 0; }
        else if (target.type === 'number') { val = parseInt(target.value, 10) || 0; }
        else { val = target.value; }
        if (!mod.settings) { mod.settings = {}; }
        mod.settings[key] = val;
        wp_store_sync_modules_input();
        if (key === 'source') { wp_store_toggle_source_fields(); }
    }
    body.addEventListener('input', handler);
    body.addEventListener('change', handler);
}

function wp_store_toggle_source_fields() {
    var body = document.getElementById('store-module-settings-body');
    if (!body || wp_store_edit_index < 0) { return; }
    var mod = wp_store_mods[wp_store_edit_index];
    var isAll = String((mod.settings || {}).source || 'all') !== 'category';
    body.querySelectorAll('[data-store-category]').forEach(function (el) { el.style.display = isAll ? 'none' : ''; });
    body.querySelectorAll('[data-store-limit]').forEach(function (el) { el.style.display = isAll ? 'none' : ''; });
}

function wp_store_render_carousel_images() {
    var wrap = document.getElementById('store-carousel-image-rows');
    if (!wrap || wp_store_edit_index < 0) { return; }
    var images = wp_store_mods[wp_store_edit_index].settings.images || [];
    if (!images.length) {
        wrap.innerHTML = '<p class="hint" style="margin:0 0 8px;">还没有图片，点击下面按钮添加。</p>';
        return;
    }
    wrap.innerHTML = images.map(function (img, i) {
        return '<div class="carousel-row" data-img-index="' + i + '" style="display:flex; gap:6px; margin-bottom:6px; flex-wrap:wrap;">' +
            '<input type="text" data-img-key="img" value="' + wp_esc_html(img.img || '') + '" placeholder="图片地址 https://..." style="flex:2; min-width:180px;">' +
            '<input type="text" data-img-key="title" value="' + wp_esc_html(img.title || '') + '" placeholder="标题（可选）" style="flex:1; min-width:110px;">' +
            '<input type="text" data-img-key="url" value="' + wp_esc_html(img.url || '') + '" placeholder="链接，如 store/p/xxx" style="flex:1; min-width:130px;">' +
            '<button type="button" class="btn btn-sm btn-secondary" onclick="wp_store_carousel_remove_image(' + i + ')">删除</button>' +
            '</div>';
    }).join('');
}

function wp_store_carousel_add_image() {
    if (wp_store_edit_index < 0) { return; }
    var settings = wp_store_mods[wp_store_edit_index].settings;
    settings.images = settings.images || [];
    settings.images.push({ img: '', title: '', url: '' });
    wp_store_sync_modules_input();
    wp_store_render_carousel_images();
}

function wp_store_carousel_remove_image(index) {
    if (wp_store_edit_index < 0) { return; }
    var settings = wp_store_mods[wp_store_edit_index].settings;
    if (!settings.images || !settings.images[index]) { return; }
    settings.images.splice(index, 1);
    wp_store_sync_modules_input();
    wp_store_render_carousel_images();
}

function wp_store_open_module_settings(id) {
    var idx = -1;
    wp_store_mods.forEach(function (m, i) { if (m.id === id) { idx = i; } });
    if (idx < 0) { return; }
    wp_store_edit_index = idx;
    var mod = wp_store_mods[idx];
    var titleEl = document.getElementById('store-module-settings-title');
    if (titleEl) { titleEl.textContent = wp_store_module_type_label(mod.type) + ' · 设置'; }
    var body = document.getElementById('store-module-settings-body');
    if (!body) { return; }
    body.innerHTML = wp_store_settings_html(mod);
    wp_store_bind_settings_fields();
    var modal = document.getElementById('store-module-settings-modal');
    if (modal) { modal.style.display = 'flex'; }
    if (mod.type === 'carousel') { wp_store_render_carousel_images(); }
    if (mod.type === 'grid' || mod.type === 'list') { wp_store_toggle_source_fields(); }
}

function wp_store_close_module_settings() {
    wp_store_edit_index = -1;
    var modal = document.getElementById('store-module-settings-modal');
    if (modal) { modal.style.display = 'none'; }
    wp_store_render_module_rows();
}

function wp_store_apply_module_settings() {
    wp_store_close_module_settings();
}

// 商品：定时上下架面板
function wp_toggle_publish_panel(event) {
    if (event) event.stopPropagation();
    var panel = document.getElementById('publish-schedule-panel');
    if (panel) panel.style.display = panel.style.display === 'none' ? '' : 'none';
}

// 佣金 / 提现等其它面板点击外部收起
document.addEventListener('click', function (e) {
    var panel = document.getElementById('publish-schedule-panel');
    if (panel && panel.style.display !== 'none' && !e.target.closest('.publish-schedule-btn') && !e.target.closest('#publish-schedule-panel')) {
        panel.style.display = 'none';
    }
});

// 商品详情编辑器（与文章编辑器同一套工具栏与模式切换）
// 展开 / 收起模式下拉
function wp_product_mode_toggle(event) {
    if (event) event.stopPropagation();
    var menu = document.getElementById('product-mode-menu');
    if (menu) menu.style.display = menu.style.display === 'none' ? 'block' : 'none';
}

function wp_product_choose_mode(mode) {
    var menu = document.getElementById('product-mode-menu');
    if (menu) menu.style.display = 'none';
    wp_product_switch_mode(mode);
}

// 复用文章编辑器的切换逻辑（同一套 rich-editor / source-editor 元素）
function wp_product_switch_mode(mode) {
    var labels = { rich: '编辑器', markdown: 'Markdown', bbcode: 'BBCode', yitext: '易文本' };
    if (!labels[mode]) { return; }
    wp_switch_editor(mode);
    var label = document.getElementById('product-mode-label');
    if (label) { label.textContent = labels[mode]; }
    document.querySelectorAll('#product-mode-menu .editor-tab').forEach(function (t) {
        t.classList.toggle('active', t.getAttribute('data-mode') === mode);
    });
}

document.addEventListener('click', function (e) {
    var menu = document.getElementById('product-mode-menu');
    if (menu && !e.target.closest('.editor-mode-switch')) { menu.style.display = 'none'; }
});

// 商品详情插入图片：走编辑器自带的地址面板（富文本下也直接弹面板）
function wp_pd_image() {
    wp_url_panel_type = 'image';
    var panel = document.getElementById('url-panel');
    var title = document.getElementById('url-panel-title');
    var label = document.getElementById('url-panel-label');
    var textGroup = document.getElementById('url-panel-text-group');
    var input = document.getElementById('url-panel-input');
    if (title) { title.textContent = '插入图片'; }
    if (label) { label.textContent = '图片地址'; }
    if (textGroup) { textGroup.style.display = 'none'; }
    if (input) { input.value = ''; input.focus(); }
    if (panel) { panel.style.display = 'flex'; }
}

// 提交前把正文同步到隐藏域
function wp_product_sync_content() {
    var hidden = document.getElementById('post-content');
    var rich = document.getElementById('rich-editor');
    var src = document.getElementById('source-editor');
    if (!hidden) { return true; }
    if (wp_current_mode === 'rich') {
        hidden.value = typeof wp_get_clean_rich_html === 'function'
            ? wp_get_clean_rich_html()
            : (rich ? rich.innerHTML : '');
    } else {
        hidden.value = src ? src.value : '';
    }
    return true;
}

// 商品详情初始化：按商品已保存的格式进入对应的编辑模式
document.addEventListener('DOMContentLoaded', function () {
    var wrap = document.querySelector('.wp-product-editor-wrap');
    if (!wrap) { return; }
    var typeEl = document.getElementById('post-content-type');
    var type = typeEl ? typeEl.value : 'html';
    if (type !== 'html' && ['markdown', 'bbcode', 'yitext'].indexOf(type) !== -1) {
        wp_current_mode = type;
        wp_refresh_preview();
    }
});
