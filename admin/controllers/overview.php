<?php
/**
 * 系统概述
 */

declare(strict_types=1);

$pageTitle = '概述';

ob_start();
?>
<div class="card">
    <div class="card-header">
        <span class="card-title">关于系统</span>
        <button type="button" class="btn btn-sm btn-secondary" onclick="wp_toggle_license()" id="license-toggle-btn">许可证</button>
    </div>
    <div id="overview-table">
    <table class="data-table">
        <tbody>
            <tr><td style="width:140px;">系统名称</td><td>Wordpowered</td></tr>
            <tr><td>版本</td><td><?php echo e(defined('WP_VERSION') ? WP_VERSION : config('app.version', '1.0.0')); ?></td></tr>
            <tr><td>PHP 版本</td><td><?php echo PHP_VERSION; ?></td></tr>
            <tr><td>MySQL 版本</td><td><?php echo \App\Core\Database::getInstance()->getAttribute(PDO::ATTR_SERVER_VERSION); ?></td></tr>
            <tr><td>运行环境</td><td><?php echo PHP_OS; ?></td></tr>
            <tr><td>站点地址</td><td><?php echo e(setting('site_url', '') ?: url()); ?></td></tr>
            <tr><td>当前主题</td><td><?php echo e(setting('theme', 'default')); ?></td></tr>
            <tr><td>时区</td><td><?php echo date_default_timezone_get(); ?></td></tr>
            <tr><td>开源地址</td><td><a href="https://github.com/likeweixue/wordpowered" target="_blank">https://github.com/likeweixue/wordpowered</a></td></tr>
            <tr><td>项目官网</td><td><a href="https://wordpowered.likeweixue.com" target="_blank">https://wordpowered.likeweixue.com</a></td></tr>
            <tr>
                <td>贡献者</td>
                <td>
                    <span class="badge badge-gray" style="margin-right:6px;">WorkBuddy</span>
                    <span class="badge badge-gray" style="margin-right:6px;">DeepSeek</span>
                    <span class="badge badge-gray" style="margin-right:6px;">Trae</span>
                    <span class="badge badge-gray">麻昌生</span>
                </td>
            </tr>
            <tr>
                <td>关于</td>
                <td>我希望每个普通的人都可以简单的创建自己的网站</td>
            </tr>
        </tbody>
    </table>
    </div>
    <div id="license-panel" style="display:none;">
        <div class="hint" style="margin-bottom:8px;">本项目基于 MIT 许可证开源。</div>
        <pre class="license-text">MIT License

Copyright (c) 2026 machnagsheng

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.</pre>
    </div>
</div>
<?php
$content = ob_get_clean();
admin_render_content($content);
