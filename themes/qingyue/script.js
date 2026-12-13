/* Wordpowered 默认主题脚本 */

// 搜索模态框展开/收起
function toggleSearchPanel() {
    var modal = document.getElementById('search-modal');
    if (modal) {
        var showing = modal.style.display === 'flex';
        modal.style.display = showing ? 'none' : 'flex';
        if (!showing) {
            var input = modal.querySelector('input');
            if (input) setTimeout(function () { input.focus(); }, 50);
        }
    }
}
// 点击遮罩关闭搜索
document.addEventListener('click', function (e) {
    if (e.target && e.target.id === 'search-modal') {
        e.target.style.display = 'none';
    }
});
// Esc 关闭搜索
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        var modal = document.getElementById('search-modal');
        if (modal) modal.style.display = 'none';
    }
});

// 暗色/明亮切换
function toggleDarkMode() {
    var isDark = document.body.classList.toggle('dark-mode');
    try {
        localStorage.setItem('wp-dark-mode', isDark ? '1' : '0');
    } catch (e) {}
}
// 恢复暗色偏好
(function () {
    try {
        if (localStorage.getItem('wp-dark-mode') === '1') {
            document.body.classList.add('dark-mode');
        }
    } catch (e) {}
})();

(function () {
    var carousel = document.getElementById('carousel');
    if (!carousel) return;
    var slides = carousel.querySelectorAll('.slide');
    var dots = carousel.querySelectorAll('.dot');
    var current = 0;
    var timer = null;
    var hovered = false;

    function syncVideos(index) {
        slides.forEach(function (slide, i) {
            var video = slide.querySelector('video');
            if (!video) return;
            video.muted = true;
            if (i === index) {
                var playing = video.play();
                if (playing && typeof playing.catch === 'function') playing.catch(function () {});
            } else {
                video.pause();
            }
        });
    }

    function show(index) {
        if (index < 0) index = slides.length - 1;
        if (index >= slides.length) index = 0;
        current = index;
        slides.forEach(function (s, i) { s.classList.toggle('active', i === index); });
        dots.forEach(function (d, i) { d.classList.toggle('active', i === index); });
        syncVideos(index);
    }

    function next() { show(current + 1); }
    function prev() { show(current - 1); }

    function stop() {
        if (timer !== null) clearInterval(timer);
        timer = null;
    }
    function start() {
        if (slides.length > 1 && !hovered && timer === null) timer = setInterval(next, 5000);
    }
    function restart() { stop(); start(); }

    carousel.addEventListener('mouseenter', function () { hovered = true; stop(); });
    carousel.addEventListener('mouseleave', function () { hovered = false; start(); });

    window.carouselMove = function (dir) { dir > 0 ? next() : prev(); restart(); };
    window.carouselGo = function (i) { show(i); restart(); };

    show(0);
    start();
})();

// 评论表情：在光标位置插入，保留原有评论内容
(function () {
    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-comment-emoji]');
        if (!button) return;
        var form = button.closest('.comment-form');
        var textarea = form ? form.querySelector('textarea[name="content"]') : null;
        if (!textarea) return;
        var emoji = button.getAttribute('data-comment-emoji') || '';
        var start = typeof textarea.selectionStart === 'number' ? textarea.selectionStart : textarea.value.length;
        var end = typeof textarea.selectionEnd === 'number' ? textarea.selectionEnd : start;
        textarea.setRangeText(emoji, start, end, 'end');
        textarea.dispatchEvent(new Event('input', { bubbles: true }));
        textarea.focus();
    });
})();

// 顶栏：向下滚动隐藏、向上滚动显示，始终保持主题设置的透明背景
(function () {
    var header = document.querySelector('.site-header');
    if (!header) return;
    var lastY = window.scrollY || 0;
    var ticking = false;
    function update() {
        var y = window.scrollY || 0;
        var diff = y - lastY;
        if (y <= 8) {
            header.classList.remove('is-hidden');
        } else {
            if (diff > 3) {
                header.classList.add('is-hidden');
            } else if (diff < -3) {
                header.classList.remove('is-hidden');
            }
        }
        lastY = y;
        ticking = false;
    }
    window.addEventListener('scroll', function () {
        if (!ticking) {
            ticking = true;
            window.requestAnimationFrame(update);
        }
    }, { passive: true });
})();

// 前台代码块：右上角复制
(function () {
    document.querySelectorAll('.single-content pre').forEach(function (pre) {
        if (pre.querySelector('.code-copy-btn')) return;
        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'code-copy-btn';
        button.textContent = '复制';
        button.setAttribute('aria-label', '复制代码');
        button.addEventListener('click', function () {
            var code = pre.querySelector('code');
            var text = (code || pre).textContent || '';
            function done() {
                button.textContent = '已复制';
                setTimeout(function () { button.textContent = '复制'; }, 1500);
            }
            function fallback() {
                var textarea = document.createElement('textarea');
                textarea.value = text;
                textarea.style.position = 'fixed';
                textarea.style.opacity = '0';
                document.body.appendChild(textarea);
                textarea.select();
                try { document.execCommand('copy'); done(); } catch (e) { button.textContent = '复制失败'; }
                textarea.remove();
            }
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(done).catch(fallback);
            } else {
                fallback();
            }
        });
        pre.appendChild(button);
    });
})();

// 文章目录：左右位置切换（默认右侧，记忆到本地）
(function () {
    var toc = document.querySelector('.toc-sidebar');
    var grid = toc ? toc.closest('.post-grid') : null;
    if (!grid) return;
    var saved = '';
    try { saved = localStorage.getItem('wp_toc_side') || ''; } catch (e) {}
    if (saved === 'left') { grid.classList.add('toc-left'); }

    window.wp_toggle_toc_side = function () {
        var left = grid.classList.toggle('toc-left');
        try { localStorage.setItem('wp_toc_side', left ? 'left' : 'right'); } catch (e) {}
    };
})();
