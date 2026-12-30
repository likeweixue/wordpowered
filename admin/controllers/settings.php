<?php
/**
 * 系统设置（标签页：站点 / 文章 / 邮箱 / 用户 / 附件 / 评论 / 代码注入 / 个性化）
 */

declare(strict_types=1);

use App\Models\Setting;
use App\Models\Page;
use App\Core\Csrf;
use App\Core\Upload;
use App\Core\Database;

$pageTitle = '系统设置';

// 媒体选择器（隐藏字段 id 约定为 {$name}-input）
function settings_media_field(string $name, string $value, string $text = '选择图片'): string
{
    $previewId = 'media-preview-' . $name;
    $has = $value !== '';
    // 本地相对路径需要转成绝对地址，否则后台页会解析成 /admin/uploads/...
    $previewSrc = $value;
    if ($has && !preg_match('#^(https?:)?//#i', $value) && strpos($value, 'data:') !== 0) {
        $previewSrc = url($value);
    }
    ob_start();
    ?>
    <div class="media-field" data-name="<?php echo e($name); ?>">
        <div class="upload-zone" id="media-zone-<?php echo e($name); ?>" onclick="wp_toggle_upload_panel('<?php echo e($name); ?>')" style="<?php echo $has ? 'display:none;' : ''; ?>">
            <span class="upload-zone-plus">+</span>
            <span class="upload-zone-text"><?php echo e($text); ?></span>
        </div>
        <div class="upload-panel" id="upload-panel-<?php echo e($name); ?>" style="display:none;">
            <label for="media-file-<?php echo e($name); ?>" class="upload-option" style="cursor:pointer;">上传</label>
            <button type="button" class="upload-option" onclick="wp_open_attachment_library('<?php echo e($name); ?>')">附件库</button>
            <button type="button" class="upload-option" onclick="wp_show_link_input('<?php echo e($name); ?>')">链接</button>
        </div>
        <input type="file" name="<?php echo e($name); ?>_file" id="media-file-<?php echo e($name); ?>" accept="image/*" style="display:none;"
               onchange="wp_media_file_change('<?php echo e($name); ?>', '<?php echo e($name); ?>-input', '<?php echo $previewId; ?>')">
        <div class="hint" id="media-name-<?php echo e($name); ?>" style="margin-left:0;"></div>
        <div class="media-preview-wrap" id="media-wrap-<?php echo e($name); ?>" style="<?php echo $has ? '' : 'display:none;'; ?>">
            <img id="<?php echo $previewId; ?>" src="<?php echo e($previewSrc); ?>" style="max-height:56px; border-radius:0; border:1px solid #e5e5e5; display:block;">
            <button type="button" class="media-dots-btn" onclick="wp_toggle_media_menu(event, '<?php echo e($name); ?>')" title="更多操作" aria-label="更多操作">
                <svg viewBox="0 0 24 24" width="16" height="16"><path fill="currentColor" d="M5 10a2 2 0 1 1 0 4 2 2 0 0 1 0-4zm7 0a2 2 0 1 1 0 4 2 2 0 0 1 0-4zm7 0a2 2 0 1 1 0 4 2 2 0 0 1 0-4z"></path></svg>
            </button>
            <div class="media-dots-menu" id="media-menu-<?php echo e($name); ?>" style="display:none;">
                <button type="button" onclick="wp_media_upload('<?php echo e($name); ?>')">上传</button>
                <button type="button" onclick="wp_open_attachment_library('<?php echo e($name); ?>')">从附件库选择</button>
                <button type="button" class="media-transload" style="display:none;" onclick="wp_media_transload('<?php echo e($name); ?>')">转存</button>
                <button type="button" onclick="wp_media_link('<?php echo e($name); ?>')">图床链接</button>
                <button type="button" class="danger" onclick="wp_media_delete('<?php echo e($name); ?>')">删除</button>
            </div>
        </div>
        <div class="upload-link-row" id="upload-link-row-<?php echo e($name); ?>" style="display:none;">
            <input type="text" placeholder="粘贴图片链接 (https://...)"><button type="button" class="btn btn-sm btn-primary" onclick="wp_apply_media_url('<?php echo e($name); ?>', '<?php echo e($name); ?>-input', '<?php echo $previewId; ?>')">确定</button>
        </div>
    </div>
    <?php
    return (string)ob_get_clean();
}

// 保存时处理上传文件，返回最终地址
function settings_media_value(string $name, string $current): string
{
    if (!empty($_FILES[$name . '_file']['name']) && ($_FILES[$name . '_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
        $up = Upload::file($_FILES[$name . '_file'], 'brand');
        if ($up['success']) {
            return $up['path'];
        }
        flash('error', $up['error']);
    }
    return trim($_POST[$name] ?? $current);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        flash('error', 'CSRF 校验失败。');
    } else {
        $tab = $_POST['tab'] ?? 'site';
        if ($tab === 'article') {
            Setting::save([
                'posts_per_page' => trim($_POST['posts_per_page'] ?? '10'),
                'post_url_style' => $_POST['post_url_style'] ?? 'slug',
                'publish_redirect' => $_POST['publish_redirect'] ?? 'article',
                'show_cover' => isset($_POST['show_cover']) ? '1' : '0',
            ]);
        } elseif ($tab === 'mail') {
            Setting::save([
                'mail_host' => trim($_POST['mail_host'] ?? ''),
                'mail_port' => trim($_POST['mail_port'] ?? '587'),
                'mail_username' => trim($_POST['mail_username'] ?? ''),
                'mail_password' => trim($_POST['mail_password'] ?? ''),
                'mail_from' => trim($_POST['mail_from'] ?? ''),
                'mail_encryption' => $_POST['mail_encryption'] ?? 'tls',
                'mail_enabled' => isset($_POST['mail_enabled']) ? '1' : '0',
            ]);
        } elseif ($tab === 'users') {
            Setting::save([
                'allow_registration' => isset($_POST['allow_registration']) ? '1' : '0',
                'default_role' => $_POST['default_role'] ?? 'subscriber',
                'registration_audit' => isset($_POST['registration_audit']) ? '1' : '0',
                'allow_user_post' => isset($_POST['allow_user_post']) ? '1' : '0',
                'show_front_avatar' => isset($_POST['show_front_avatar']) ? '1' : '0',
                'reserved_usernames' => trim($_POST['reserved_usernames'] ?? ''),
                'register_agreement_page' => trim($_POST['register_agreement_page'] ?? ''),
            ]);
        } elseif ($tab === 'uploads') {
            Setting::save([
                'upload_storage' => $_POST['upload_storage'] ?? 'local',
                'upload_max_size' => trim($_POST['upload_max_size'] ?? '50'),
                'upload_extensions' => trim($_POST['upload_extensions'] ?? ''),
                'oss_endpoint' => trim($_POST['oss_endpoint'] ?? ''),
                'oss_bucket' => trim($_POST['oss_bucket'] ?? ''),
                'oss_access_key' => trim($_POST['oss_access_key'] ?? ''),
                'oss_secret_key' => trim($_POST['oss_secret_key'] ?? ''),
                'oss_domain' => trim($_POST['oss_domain'] ?? ''),
            ]);
        } elseif ($tab === 'comments') {
            Setting::save([
                'comment_enabled' => isset($_POST['comment_enabled']) ? '1' : '0',
                // 「需要审核」勾选时关闭自动通过
                'comment_auto_approve' => isset($_POST['comment_audit']) ? '0' : '1',
                'comment_login_required' => isset($_POST['comment_login_required']) ? '1' : '0',
            ]);
        } elseif ($tab === 'messages') {
            Setting::save([
                'messages_enabled' => isset($_POST['messages_enabled']) ? '1' : '0',
                'messages_default_visibility' => $_POST['messages_default_visibility'] ?? 'pending',
                'messages_allow_user_choose' => isset($_POST['messages_allow_user_choose']) ? '1' : '0',
                'messages_login_required' => isset($_POST['messages_login_required']) ? '1' : '0',
            ]);
        } elseif ($tab === 'code') {
            Setting::save([
                'code_head_global' => (string)($_POST['code_head_global'] ?? ''),
                'code_head_content' => (string)($_POST['code_head_content'] ?? ''),
                'code_footer' => (string)($_POST['code_footer'] ?? ''),
            ]);
        } elseif ($tab === 'notice') {
            if (($_POST['notice_action'] ?? '') === 'broadcast') {
                $noticeTitle = mb_substr(trim((string)($_POST['notice_title'] ?? '')), 0, 200) ?: '系统通知';
                $noticeContent = trim((string)($_POST['notice_content'] ?? ''));
                if ($noticeContent === '') {
                    flash('error', '请填写通知内容。');
                    redirect('admin/index.php?page=settings&tab=notice');
                }
                $users = Database::fetchAll('SELECT id FROM users');
                $stmt = Database::getInstance()->prepare(
                    'INSERT INTO user_notifications (user_id, type, title, content, is_read, created_at) VALUES (?, ?, ?, ?, 0, NOW())'
                );
                foreach ($users as $noticeUser) {
                    $stmt->execute([(int)$noticeUser['id'], 'system', $noticeTitle, $noticeContent]);
                }
                flash('success', '站内通知已发送给 ' . count($users) . ' 位注册用户。');
                redirect('admin/index.php?page=settings&tab=notice');
            }
            $bannerBg = (string)($_POST['notice_banner_bg'] ?? '#1c1c1e');
            Setting::save([
                'notice_banner_enabled' => isset($_POST['notice_banner_enabled']) ? '1' : '0',
                'notice_banner_content' => trim((string)($_POST['notice_banner_content'] ?? '')),
                'notice_banner_bg' => normalize_hex_color($bannerBg, '#1c1c1e'),
                'notice_banner_link' => trim((string)($_POST['notice_banner_link'] ?? '')),
            ]);
        } elseif ($tab === 'personal') {
            $data = [];
            foreach (['admin_login_bg', 'admin_login_logo', 'admin_logo'] as $name) {
                $data[$name] = settings_media_value($name, (string)setting($name, ''));
            }
            Setting::save($data);
        } elseif ($tab === 'advanced') {
            Setting::save([
                'store_enabled' => isset($_POST['store_enabled']) ? '1' : '0',
            ]);
        } elseif ($tab === 'permissions') {
            $validRoles = array_keys(\App\Models\Role::labels());
            $reviewTargets = array_values(array_intersect(
                array_map('strval', (array)($_POST['review_target_roles'] ?? [])),
                $validRoles
            ));
            $chainSteps = json_decode((string)($_POST['review_chain_json'] ?? '[]'), true);
            $reviewChain = [];
            if (is_array($chainSteps)) {
                foreach ($chainSteps as $step) {
                    $uid = (int)($step['user'] ?? 0);
                    if ($uid <= 0) {
                        continue;
                    }
                    $stepUser = Database::fetch('SELECT id, role FROM users WHERE id = ? LIMIT 1', [$uid]);
                    if ($stepUser === null) {
                        continue;
                    }
                    $reviewChain[] = [
                        'role' => (string)$stepUser['role'],
                        'user' => (int)$stepUser['id'],
                    ];
                }
            }
            $uploadRoles = array_values(array_intersect(
                array_map('strval', (array)($_POST['upload_roles'] ?? [])),
                $validRoles
            ));
            Setting::save([
                'post_review_enabled' => isset($_POST['post_review_enabled']) ? '1' : '0',
                'post_review_targets' => json_encode($reviewTargets, JSON_UNESCAPED_UNICODE),
                'post_review_chain'   => json_encode($reviewChain, JSON_UNESCAPED_UNICODE),
                'post_review_roles'   => '',
                'upload_roles'        => json_encode($uploadRoles),
            ]);
        } else {
            Setting::save([
                'site_name' => trim($_POST['site_name'] ?? ''),
                'site_description' => trim($_POST['site_description'] ?? ''),
                'site_url' => trim($_POST['site_url'] ?? ''),
                'site_logo' => settings_media_value('site_logo', (string)setting('site_logo', '')),
                'site_logo_show_name' => isset($_POST['site_logo_show_name']) ? '1' : '0',
                'footer_text' => trim($_POST['footer_text'] ?? ''),
            ]);
        }
        flash('success', '设置已保存。');
    }
    redirect('admin/index.php?page=settings&tab=' . ($_POST['tab'] ?? 'site'));
}

$tab = $_GET['tab'] ?? 'site';
$tabs = [
    'site' => '站点设置',
    'article' => '文章设置',
    'mail' => '邮箱设置',
    'users' => '用户设置',
    'uploads' => '附件设置',
    'comments' => '评论设置',
    'messages' => '留言板',
    'code' => '代码注入',
    'personal' => '个性化',
    'notice' => '通知',
    'advanced' => '高级功能',
    'permissions' => '权限',
];

ob_start();
?>
<div class="card" id="settings-page">
    <div class="theme-tabs">
        <?php foreach ($tabs as $key => $label): ?>
            <a href="<?php echo url('admin/index.php?page=settings&tab=' . $key); ?>" class="theme-tab <?php echo $tab === $key ? 'active' : ''; ?>"><?php echo e($label); ?></a>
        <?php endforeach; ?>
    </div>

    <?php if ($tab === 'mail'): ?>
    <!-- 邮箱设置 -->
    <form method="post" action="">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="tab" value="mail">
        <div class="form-group">
            <label class="switch-field">
                <span class="switch-field-label">启用邮件发送（SMTP）</span>
                <span class="switch">
                    <input type="checkbox" name="mail_enabled" value="1" <?php echo setting('mail_enabled', '0') === '1' ? 'checked' : ''; ?>>
                    <span class="switch-track"></span>
                </span>
            </label>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label>SMTP 服务器</label>
                <input type="text" name="mail_host" value="<?php echo e(setting('mail_host', '')); ?>" placeholder="例如：smtp.qq.com">
            </div>
            <div class="form-group">
                <label>端口</label>
                <input type="number" name="mail_port" value="<?php echo e(setting('mail_port', '587')); ?>" placeholder="587">
            </div>
            <div class="form-group">
                <label>加密方式</label>
                <select name="mail_encryption">
                    <?php $enc = setting('mail_encryption', 'tls'); ?>
                    <option value="tls" <?php echo $enc === 'tls' ? 'selected' : ''; ?>>TLS</option>
                    <option value="ssl" <?php echo $enc === 'ssl' ? 'selected' : ''; ?>>SSL</option>
                    <option value="none" <?php echo $enc === 'none' ? 'selected' : ''; ?>>无</option>
                </select>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label>发件邮箱账号</label>
                <input type="text" name="mail_username" value="<?php echo e(setting('mail_username', '')); ?>" placeholder="例如：your@qq.com">
            </div>
            <div class="form-group">
                <label>授权码 / 密码</label>
                <input type="password" name="mail_password" value="<?php echo e(setting('mail_password', '')); ?>" placeholder="SMTP 授权码">
            </div>
        </div>
        <div class="form-group">
            <label>发件人地址（可选，默认同账号）</label>
            <input type="text" name="mail_from" value="<?php echo e(setting('mail_from', '')); ?>" placeholder="发件人邮箱">
        </div>
        <p class="hint">QQ 邮箱等需在邮箱设置中开启 SMTP 并获取授权码。</p>
        <button type="submit" class="btn btn-primary">保存邮箱设置</button>
    </form>
    <?php elseif ($tab === 'article'): ?>
    <!-- 文章设置 -->
    <form method="post" action="">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="tab" value="article">
        <div class="form-row">
            <div class="form-group">
                <label>每页文章数</label>
                <input type="number" name="posts_per_page" value="<?php echo e(setting('posts_per_page', '10')); ?>" min="1">
            </div>
            <div class="form-group">
                <label>文章链接后缀</label>
                <select name="post_url_style">
                    <?php $style = setting('post_url_style', 'slug'); ?>
                    <option value="slug" <?php echo $style === 'slug' ? 'selected' : ''; ?>>标题拼音（默认）</option>
                    <option value="id" <?php echo $style === 'id' ? 'selected' : ''; ?>>顺序数字（1、2、3…）</option>
                    <option value="timestamp" <?php echo $style === 'timestamp' ? 'selected' : ''; ?>>发布时间戳</option>
                    <option value="datetime" <?php echo $style === 'datetime' ? 'selected' : ''; ?>>日期时间（如 20261208021823）</option>
                </select>
                <div class="hint" style="margin-top:4px;">决定文章 URL 的后缀形式，例如 /article/123、/article/1700000000 或 /article/20261208021823</div>
            </div>
        </div>
        <div class="form-group">
            <label>发布文章后跳转</label>
            <?php $redirectTarget = setting('publish_redirect', 'article'); ?>
            <select name="publish_redirect">
                <option value="article" <?php echo $redirectTarget === 'article' ? 'selected' : ''; ?>>前台文章页面</option>
                <option value="posts" <?php echo $redirectTarget === 'posts' ? 'selected' : ''; ?>>后台文章列表</option>
                <option value="editor" <?php echo $redirectTarget === 'editor' ? 'selected' : ''; ?>>留在编辑器</option>
            </select>
            <div class="hint" style="margin-top:4px;">决定点击「发布」保存成功后跳转到哪里。</div>
        </div>
        <div class="form-group">
            <label>首页显示</label>
            <label class="switch-field" style="margin-top:8px;">
                <span class="switch-field-label">在文章列表显示封面图</span>
                <span class="switch">
                    <input type="checkbox" name="show_cover" value="1" <?php echo setting('show_cover', '1') === '1' ? 'checked' : ''; ?>>
                    <span class="switch-track"></span>
                </span>
            </label>
        </div>
        <button type="submit" class="btn btn-primary">保存文章设置</button>
    </form>
    <?php elseif ($tab === 'users'): ?>
    <!-- 用户设置 -->
    <form method="post" action="">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="tab" value="users">
        <div class="form-group">
            <label>注册设置</label>
            <label class="switch-field" style="margin-top:8px;">
                <span class="switch-field-label">允许访客注册账号</span>
                <span class="switch">
                    <input type="checkbox" name="allow_registration" value="1" <?php echo setting('allow_registration', '0') === '1' ? 'checked' : ''; ?>>
                    <span class="switch-track"></span>
                </span>
            </label>
        </div>
        <div class="form-group">
            <label>注册审核</label>
            <label class="switch-field" style="margin-top:8px;">
                <span class="switch-field-label">新注册用户需管理员审核后才能登录</span>
                <span class="switch">
                    <input type="checkbox" name="registration_audit" value="1" <?php echo setting('registration_audit', '0') === '1' ? 'checked' : ''; ?>>
                    <span class="switch-track"></span>
                </span>
            </label>
        </div>
        <div class="form-group">
            <label>投稿权限</label>
            <label class="switch-field" style="margin-top:8px;">
                <span class="switch-field-label">允许注册用户投稿文章</span>
                <span class="switch">
                    <input type="checkbox" name="allow_user_post" value="1" <?php echo setting('allow_user_post', '1') === '1' ? 'checked' : ''; ?>>
                    <span class="switch-track"></span>
                </span>
            </label>
        </div>
        <div class="form-group">
            <label>前台头像</label>
            <label class="switch-field" style="margin-top:8px;">
                <span class="switch-field-label">在前台顶部显示当前登录用户的头像</span>
                <span class="switch">
                    <input type="checkbox" name="show_front_avatar" value="1" <?php echo setting('show_front_avatar', '1') === '1' ? 'checked' : ''; ?>>
                    <span class="switch-track"></span>
                </span>
            </label>
            <p class="hint">开启后，已登录用户在页面右上角看到自己的头像，点击进入个人中心；未登录时显示默认头像，点击前往登录。</p>
        </div>
        <div class="form-group">
            <label>新用户默认用户组</label>
            <select name="default_role">
                <?php $role = setting('default_role', 'subscriber'); ?>
                <option value="subscriber" <?php echo $role === 'subscriber' ? 'selected' : ''; ?>>订阅者（仅阅读与评论）</option>
                <option value="author" <?php echo $role === 'author' ? 'selected' : ''; ?>>作者（撰写并管理自己的文章）</option>
                <option value="editor" <?php echo $role === 'editor' ? 'selected' : ''; ?>>编辑（管理全部内容）</option>
            </select>
            <div class="hint" style="margin-top:4px;">用户组权限顺序：管理员 &gt; 编辑 &gt; 作者 &gt; 订阅者。</div>
        </div>
        <div class="form-group">
            <label>用户名预留</label>
            <textarea name="reserved_usernames" rows="4" placeholder="每行一个，例如：&#10;admin&#10;user&#10;root"><?php echo e(setting('reserved_usernames', "admin\nuser\nroot")); ?></textarea>
            <div class="hint" style="margin-top:4px;">注册时这些用户名将被禁止使用（不区分大小写）。</div>
        </div>
        <div class="form-group">
            <label>注册协议页面</label>
            <?php $agreementPages = Page::all('published'); $agreementId = setting('register_agreement_page', ''); ?>
            <select name="register_agreement_page">
                <option value="">不设置（注册时不显示协议）</option>
                <?php foreach ($agreementPages as $pg): ?>
                    <option value="<?php echo $pg['id']; ?>" <?php echo (string)$agreementId === (string)$pg['id'] ? 'selected' : ''; ?>><?php echo e($pg['title']); ?></option>
                <?php endforeach; ?>
            </select>
            <div class="hint" style="margin-top:4px;">选择一个已发布的独立页面（如「协议」），用户注册时将在表单中展示该页面内容。</div>
        </div>
        <button type="submit" class="btn btn-primary">保存用户设置</button>
    </form>
    <?php elseif ($tab === 'uploads'): ?>
    <!-- 附件设置 -->
    <form method="post" action="">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="tab" value="uploads">
        <div class="form-group">
            <label>存储方式</label>
            <select name="upload_storage">
                <?php $storage = setting('upload_storage', 'local'); ?>
                <option value="local" <?php echo $storage === 'local' ? 'selected' : ''; ?>>本地目录（public/uploads）</option>
                <option value="oss" <?php echo $storage === 'oss' ? 'selected' : ''; ?>>OSS 对象存储</option>
                <option value="imagehost" <?php echo $storage === 'imagehost' ? 'selected' : ''; ?>>图床（外链）</option>
            </select>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label>附件大小限制（MB）</label>
                <input type="number" name="upload_max_size" value="<?php echo e(setting('upload_max_size', '50')); ?>" min="1">
            </div>
            <div class="form-group">
                <label>附件存放目录</label>
                <input type="text" value="<?php echo e(WP_UPLOADS); ?>" disabled>
            </div>
        </div>
        <div class="form-group">
            <label>允许的扩展名（英文逗号分隔）</label>
            <input type="text" name="upload_extensions" value="<?php echo e(setting('upload_extensions', 'jpg,jpeg,png,gif,webp,svg,pdf,doc,docx,xls,xlsx,zip,mp3,mp4')); ?>">
            <div class="hint" style="margin-top:4px;">留空使用默认列表；危险扩展名（php、phtml 等）始终禁止。</div>
        </div>
        <h3 style="margin:18px 0 12px; font-size:15px;">OSS / 图床配置</h3>
        <div class="form-row">
            <div class="form-group">
                <label>Endpoint</label>
                <input type="text" name="oss_endpoint" value="<?php echo e(setting('oss_endpoint', '')); ?>" placeholder="oss-cn-hangzhou.aliyuncs.com">
            </div>
            <div class="form-group">
                <label>Bucket</label>
                <input type="text" name="oss_bucket" value="<?php echo e(setting('oss_bucket', '')); ?>" placeholder="my-bucket">
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label>AccessKey ID</label>
                <input type="text" name="oss_access_key" value="<?php echo e(setting('oss_access_key', '')); ?>">
            </div>
            <div class="form-group">
                <label>AccessKey Secret</label>
                <input type="password" name="oss_secret_key" value="<?php echo e(setting('oss_secret_key', '')); ?>">
            </div>
        </div>
        <div class="form-group">
            <label>访问域名（CDN / 自定义域名）</label>
            <input type="text" name="oss_domain" value="<?php echo e(setting('oss_domain', '')); ?>" placeholder="https://img.example.com">
        </div>
        <p class="hint">当前版本会保存 OSS 配置，附件仍保存在本地目录；接入直传后自动切换。</p>
        <button type="submit" class="btn btn-primary">保存附件设置</button>
    </form>
    <?php elseif ($tab === 'comments'): ?>
    <!-- 评论设置 -->
    <form method="post" action="">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="tab" value="comments">
        <div class="form-group">
            <label>评论开关</label>
            <label class="switch-field" style="margin-top:8px;">
                <span class="switch-field-label">全站默认开启评论</span>
                <span class="switch">
                    <input type="checkbox" name="comment_enabled" value="1" <?php echo setting('comment_enabled', '1') === '1' ? 'checked' : ''; ?>>
                    <span class="switch-track"></span>
                </span>
            </label>
        </div>
        <div class="form-group">
            <label>审核</label>
            <label class="switch-field" style="margin-top:8px;">
                <span class="switch-field-label">新评论需要审核后才显示</span>
                <span class="switch">
                    <input type="checkbox" name="comment_audit" value="1" <?php echo setting('comment_auto_approve', '1') === '1' ? '' : 'checked'; ?>>
                    <span class="switch-track"></span>
                </span>
            </label>
        </div>
        <div class="form-group">
            <label>评论权限</label>
            <label class="switch-field" style="margin-top:8px;">
                <span class="switch-field-label">仅登录用户可评论</span>
                <span class="switch">
                    <input type="checkbox" name="comment_login_required" value="1" <?php echo setting('comment_login_required', '0') === '1' ? 'checked' : ''; ?>>
                    <span class="switch-track"></span>
                </span>
            </label>
        </div>
        <button type="submit" class="btn btn-primary">保存评论设置</button>
    </form>
    <?php elseif ($tab === 'messages'): ?>
    <!-- 留言板设置 -->
    <form method="post" action="">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="tab" value="messages">
        <div class="form-group">
            <label>留言板开关</label>
            <label class="switch-field" style="margin-top:8px;">
                <span class="switch-field-label">开启前台留言板（/messages）</span>
                <span class="switch">
                    <input type="checkbox" name="messages_enabled" value="1" <?php echo setting('messages_enabled', '1') === '1' ? 'checked' : ''; ?>>
                    <span class="switch-track"></span>
                </span>
            </label>
        </div>
        <div class="form-group">
            <label>默认可见性</label>
            <?php $mv = setting('messages_default_visibility', 'pending'); ?>
            <select name="messages_default_visibility">
                <option value="pending" <?php echo $mv === 'pending' ? 'selected' : ''; ?>>需管理员审核后公开显示（默认）</option>
                <option value="public" <?php echo $mv === 'public' ? 'selected' : ''; ?>>留言后立即公开显示</option>
                <option value="private" <?php echo $mv === 'private' ? 'selected' : ''; ?>>默认仅管理员可见，不公开</option>
            </select>
            <div class="hint" style="margin-top:4px;">决定访客留言后的默认状态；管理员可在「留言板」中随时调整单条留言的可见性。</div>
        </div>
        <div class="form-group">
            <label>用户自选</label>
            <label class="switch-field" style="margin-top:8px;">
                <span class="switch-field-label">允许用户留言时选择是否公开</span>
                <span class="switch">
                    <input type="checkbox" name="messages_allow_user_choose" value="1" <?php echo setting('messages_allow_user_choose', '0') === '1' ? 'checked' : ''; ?>>
                    <span class="switch-track"></span>
                </span>
            </label>
            <div class="hint" style="margin-top:4px;">开启后，留言表单会出现「公开显示」勾选；不勾选则该留言仅管理员可见。</div>
        </div>
        <div class="form-group">
            <label>留言权限</label>
            <label class="switch-field" style="margin-top:8px;">
                <span class="switch-field-label">仅登录用户可留言</span>
                <span class="switch">
                    <input type="checkbox" name="messages_login_required" value="1" <?php echo setting('messages_login_required', '0') === '1' ? 'checked' : ''; ?>>
                    <span class="switch-track"></span>
                </span>
            </label>
        </div>
        <button type="submit" class="btn btn-primary">保存留言板设置</button>
    </form>
    <?php elseif ($tab === 'code'): ?>
    <!-- 代码注入 -->
    <form method="post" action="">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="tab" value="code">
        <div class="form-group">
            <label>全局 head 标签</label>
            <textarea name="code_head_global" rows="6" placeholder="<meta>、<link>、<style>、统计脚本等"><?php echo e(setting('code_head_global', '')); ?></textarea>
            <div class="hint" style="margin-top:4px;">输出到全站每个页面的 &lt;head&gt; 内。</div>
        </div>
        <div class="form-group">
            <label>内容页 head 标签</label>
            <textarea name="code_head_content" rows="6" placeholder="仅文章 / 页面详情页生效"><?php echo e(setting('code_head_content', '')); ?></textarea>
        </div>
        <div class="form-group">
            <label>页脚代码</label>
            <textarea name="code_footer" rows="6" placeholder="统计代码、客服组件等"><?php echo e(setting('code_footer', '')); ?></textarea>
            <div class="hint" style="margin-top:4px;">输出在 &lt;/body&gt; 之前。</div>
        </div>
        <p class="hint">支持 HTML / CSS / JavaScript，请仅粘贴可信代码。</p>
        <button type="submit" class="btn btn-primary">保存代码注入</button>
    </form>
    <?php elseif ($tab === 'personal'): ?>
    <!-- 个性化 -->
    <form method="post" action="" enctype="multipart/form-data">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="tab" value="personal">
        <div class="form-group">
            <label>后台登录背景图</label>
            <input type="hidden" name="admin_login_bg" id="admin_login_bg-input" value="<?php echo e(setting('admin_login_bg', '')); ?>">
            <?php echo settings_media_field('admin_login_bg', (string)setting('admin_login_bg', ''), '选择背景图'); ?>
            <div class="hint" style="margin-top:4px;">留空使用纯色背景。</div>
        </div>
        <div class="form-group">
            <label>后台登录 Logo</label>
            <input type="hidden" name="admin_login_logo" id="admin_login_logo-input" value="<?php echo e(setting('admin_login_logo', '')); ?>">
            <?php echo settings_media_field('admin_login_logo', (string)setting('admin_login_logo', ''), '选择登录页 Logo'); ?>
            <div class="hint" style="margin-top:4px;">留空显示 Wordpowered 文字标识。</div>
        </div>
        <div class="form-group">
            <label>后台侧栏 Logo</label>
            <input type="hidden" name="admin_logo" id="admin_logo-input" value="<?php echo e(setting('admin_logo', '')); ?>">
            <?php echo settings_media_field('admin_logo', (string)setting('admin_logo', ''), '选择后台 Logo'); ?>
            <div class="hint" style="margin-top:4px;">显示在后台左上角品牌处，留空使用默认标识。</div>
        </div>
        <button type="submit" class="btn btn-primary">保存个性化设置</button>
    </form>
    <?php elseif ($tab === 'notice'): ?>
    <!-- 通知：前台横幅与全站站内通知 -->
    <form method="post" action="">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="tab" value="notice">
        <h3 style="margin:0 0 14px;">前台通知横幅</h3>
        <div class="form-group">
            <label class="switch-field">
                <span class="switch-field-label">在前台顶部显示通知横幅</span>
                <span class="switch">
                    <input type="checkbox" name="notice_banner_enabled" value="1" <?php echo setting('notice_banner_enabled', '0') === '1' ? 'checked' : ''; ?>>
                    <span class="switch-track"></span>
                </span>
            </label>
        </div>
        <div class="form-group">
            <label>横幅背景色</label>
            <input type="color" name="notice_banner_bg" data-color-default="#1c1c1e" value="<?php echo e(setting('notice_banner_bg', '#1c1c1e')); ?>">
        </div>
        <div class="form-group">
            <label>横幅内容</label>
            <input type="text" name="notice_banner_content" value="<?php echo e(setting('notice_banner_content', '')); ?>" placeholder="例如：本站将于今晚进行例行维护">
        </div>
        <div class="form-group">
            <label>通知跳转链接（可选）</label>
            <input type="text" name="notice_banner_link" value="<?php echo e(setting('notice_banner_link', '')); ?>" placeholder="https://... 或 /article/...">
            <div class="hint">填写后，点击横幅即可跳转。</div>
        </div>
        <button type="submit" class="btn btn-primary">保存横幅设置</button>
    </form>

    <hr style="border:none; border-top:1px solid var(--cf-border); margin:26px 0;">

    <form method="post" action="" onsubmit="return wp_confirm('确定将这条通知发送给全部注册用户吗？')">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="tab" value="notice">
        <input type="hidden" name="notice_action" value="broadcast">
        <h3 style="margin:0 0 14px;">发送站内通知</h3>
        <p class="hint" style="margin-bottom:14px;">通知将发送到所有注册用户个人中心的「通知」面板。</p>
        <div class="form-group">
            <label>通知标题</label>
            <input type="text" name="notice_title" value="系统通知" maxlength="200" required>
        </div>
        <div class="form-group">
            <label>通知内容</label>
            <textarea name="notice_content" rows="5" placeholder="输入要发送给全部注册用户的内容" required></textarea>
        </div>
        <button type="submit" class="btn btn-primary">发送给全部注册用户</button>
    </form>
    <?php elseif ($tab === 'advanced'): ?>
    <!-- 高级功能：按需开启的扩展模块 -->
    <form method="post" action="">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="tab" value="advanced">
        <h3 style="margin:0 0 14px;">商城模式</h3>
        <div class="form-group">
            <label class="switch-field">
                <span class="switch-field-label">启用商城模式</span>
                <span class="switch">
                    <input type="checkbox" name="store_enabled" value="1" <?php echo setting('store_enabled', '0') === '1' ? 'checked' : ''; ?>>
                    <span class="switch-track"></span>
                </span>
            </label>
            <div class="hint" style="margin-top:4px;">开启后，侧边栏才会出现「商店」菜单（全局、商品、订单、商店用户、促销、售后服务）。只用来发文章的话保持关闭即可。</div>
        </div>
        <button type="submit" class="btn btn-primary">保存高级功能设置</button>
    </form>
    <?php elseif ($tab === 'permissions'): ?>
    <!-- 权限：文章审核与附件上传 -->
    <?php
    $permRoles = \App\Models\Role::all();
    $permRoleLabels = \App\Models\Role::labels();
    $permRoleUsers = [];
    $permUserOptions = [];
    foreach ($permRoles as $permRoleRow) {
        $permSlugKey = (string)$permRoleRow['slug'];
        $permRoleUsers[$permSlugKey] = \App\Models\Role::users($permSlugKey);
        foreach ($permRoleUsers[$permSlugKey] as $permUserRow) {
            $permUserOptions[] = [
                'id'   => (int)$permUserRow['id'],
                'name' => ($permUserRow['nickname'] ?? '') !== '' ? (string)$permUserRow['nickname'] : (string)$permUserRow['username'],
                'role' => (string)$permRoleRow['name'],
            ];
        }
    }
    $reviewConf = \App\Models\PostReview::config();
    $permTargets = $reviewConf['targets'];
    $permChain = $reviewConf['chain'];
    $permChainOrder = array_map(static fn($step) => (string)($step['role'] ?? ''), $permChain);
    $permChainUsers = [];
    foreach ($permChain as $step) {
        $permChainUsers[(string)($step['role'] ?? '')] = (int)($step['user'] ?? 0);
    }
    $permUploadRoles = json_decode((string)setting('upload_roles', ''), true);
    if (!is_array($permUploadRoles) || !$permUploadRoles) {
        $permUploadRoles = ['admin', 'editor', 'author'];
    }
    ?>
    <style>
        .perm-block { border: 1px solid var(--cf-border); padding: 12px 14px; margin-bottom: 12px; }
        .perm-block-title { font-size: 14px; font-weight: 700; margin-bottom: 4px; }
        .perm-chips { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; }
        .perm-chip {
            display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px;
            font-size: 13px; color: var(--cf-text); background: var(--cf-surface);
            border: 1px solid var(--cf-border); cursor: pointer; user-select: none;
        }
        .perm-chip input { display: none; }
        .perm-chip:hover { border-color: var(--cf-primary); }
        .perm-chip.is-on { border-color: var(--cf-primary); color: var(--cf-primary); font-weight: 600; }
        .perm-chip .perm-order {
            display: inline-flex; align-items: center; justify-content: center;
            min-width: 18px; height: 18px; font-size: 11px; color: #fff;
            background: var(--cf-primary); border-radius: 50%;
        }
        .perm-chain-user {
            display: flex; align-items: center; gap: 10px; flex-wrap: wrap;
            padding: 8px 0; border-bottom: 1px dashed var(--cf-border);
        }
        .perm-chain-user select { min-width: 200px; }
        .perm-chain-index { font-size: 12px; color: var(--cf-primary); font-weight: 600; min-width: 56px; }
        .perm-steps { margin-top: 10px; }
        .perm-step {
            display: flex; align-items: center; gap: 10px; flex-wrap: wrap;
            padding: 8px 0; border-bottom: 1px dashed var(--cf-border);
        }
        .perm-step-index { font-size: 12px; color: var(--cf-primary); font-weight: 600; min-width: 56px; }
        .perm-step .wp-select { min-width: 240px; }
        .perm-step-actions { display: inline-flex; gap: 4px; margin-left: auto; }
        .perm-step-actions button {
            min-width: 28px; height: 28px; padding: 0 8px; cursor: pointer;
            border: 1px solid var(--cf-border); background: transparent; color: var(--cf-text);
        }
        .perm-step-actions button:hover { border-color: var(--cf-primary); color: var(--cf-primary); }
        .perm-reviewers {
            display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
            gap: 6px 12px; margin-top: 8px;
        }
        .perm-user { display: flex; align-items: center; gap: 6px; font-size: 13px; color: var(--cf-text); }
        .perm-user input { margin: 0; }
    </style>
    <form method="post" action="">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="tab" value="permissions">
        <h3 style="margin:0 0 12px;">文章权限</h3>
        <div class="form-group">
            <label class="switch-field">
                <span class="switch-field-label">开启文章审核</span>
                <span class="switch">
                    <input type="checkbox" name="post_review_enabled" value="1" <?php echo setting('post_review_enabled', '0') === '1' ? 'checked' : ''; ?>>
                    <span class="switch-track"></span>
                </span>
            </label>
            <div class="hint" style="margin-top:6px;">开启后，被选中的角色发布文章需要依次通过所选审核角色才能上线；管理员发布不受限制。审核入口在后台「审核」页。</div>
        </div>

        <div class="perm-block">
            <div class="perm-block-title">需要审核的角色</div>
            <div class="hint">点击选择：这些角色的用户发布文章时需要审核（可多选）。</div>
            <div class="perm-chips">
                <?php foreach ($permRoles as $permRoleRow): ?>
                    <?php $permSlug = (string)$permRoleRow['slug']; ?>
                    <label class="perm-chip<?php echo in_array($permSlug, $permTargets, true) ? ' is-on' : ''; ?>">
                        <input type="checkbox" name="review_target_roles[]" value="<?php echo e($permSlug); ?>"
                            <?php echo in_array($permSlug, $permTargets, true) ? 'checked' : ''; ?>
                            onchange="this.closest('.perm-chip').classList.toggle('is-on', this.checked)">
                        <span><?php echo e((string)$permRoleRow['name']); ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="perm-block">
            <div class="perm-block-title">审核步骤（按顺序逐级审核）</div>
            <div class="hint">需要几步审核就添加几步：例如第 1 步 A 审核、第 2 步 B 审核，A 通过后才会流转到 B。</div>
            <input type="hidden" name="review_chain_json" id="review-chain-json">
            <div id="review-steps" class="perm-steps"></div>
            <div style="margin-top:10px; display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                <button type="button" class="btn btn-sm btn-secondary" onclick="wp_rv_add_step()">+ 添加一步审核</button>
                <span class="hint">没有添加任何步骤时，默认由管理员审核。</span>
            </div>
        </div>

        <h3 style="margin:22px 0 12px;">附件权限</h3>
        <div class="form-group">
            <label>允许上传附件的角色</label>
            <div class="perm-reviewers">
                <?php foreach ($permRoleLabels as $permUpSlug => $permUpName): ?>
                    <label class="perm-user">
                        <input type="checkbox" name="upload_roles[]" value="<?php echo e($permUpSlug); ?>"
                            <?php echo in_array($permUpSlug, $permUploadRoles, true) ? 'checked' : ''; ?>
                            <?php echo $permUpSlug === 'admin' ? 'disabled checked' : ''; ?>>
                        <span><?php echo e($permUpName); ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <div class="hint" style="margin-top:8px;">管理员始终可以上传；未勾选的角色在编辑器与附件库中上传附件/封面时会被拒绝。</div>
        </div>
        <button type="submit" class="btn btn-primary">保存权限设置</button>
    </form>
    <script>
    (function () {
        var box = document.getElementById('review-steps');
        var hidden = document.getElementById('review-chain-json');
        if (!box || !hidden) { return; }
        var users = <?php echo json_encode($permUserOptions, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        var steps = <?php echo json_encode(array_values(array_map(static fn($step) => (int)($step['user'] ?? 0), $permChain))); ?>;

        function sync() {
            hidden.value = JSON.stringify(steps.map(function (uid) { return { user: uid }; }));
        }

        function makeSelect(index) {
            var sel = document.createElement('select');
            sel.className = 'perm-step-user';
            var empty = document.createElement('option');
            empty.value = '0';
            empty.textContent = '选择审核人…';
            sel.appendChild(empty);
            users.forEach(function (u) {
                var opt = document.createElement('option');
                opt.value = String(u.id);
                opt.textContent = u.name + '（' + u.role + '）';
                if (parseInt(steps[index], 10) === u.id) { opt.selected = true; }
                sel.appendChild(opt);
            });
            sel.addEventListener('change', function () {
                steps[index] = parseInt(sel.value, 10) || 0;
                sync();
            });
            return sel;
        }

        function render() {
            box.innerHTML = '';
            steps.forEach(function (uid, index) {
                var row = document.createElement('div');
                row.className = 'perm-step';
                var idx = document.createElement('span');
                idx.className = 'perm-step-index';
                idx.textContent = '第 ' + (index + 1) + ' 步';
                row.appendChild(idx);
                row.appendChild(makeSelect(index));
                var actions = document.createElement('span');
                actions.className = 'perm-step-actions';
                actions.innerHTML = '<button type="button" title="上移">↑</button><button type="button" title="下移">↓</button><button type="button" title="删除">×</button>';
                var btns = actions.querySelectorAll('button');
                btns[0].addEventListener('click', function () {
                    if (index === 0) { return; }
                    var tmp = steps[index - 1];
                    steps[index - 1] = steps[index];
                    steps[index] = tmp;
                    render();
                });
                btns[1].addEventListener('click', function () {
                    if (index >= steps.length - 1) { return; }
                    var tmp = steps[index + 1];
                    steps[index + 1] = steps[index];
                    steps[index] = tmp;
                    render();
                });
                btns[2].addEventListener('click', function () {
                    steps.splice(index, 1);
                    render();
                });
                row.appendChild(actions);
                box.appendChild(row);
            });
            if (typeof wp_init_custom_selects === 'function') {
                wp_init_custom_selects(box);
            }
            sync();
        }

        window.wp_rv_add_step = function () {
            steps.push(0);
            render();
        };

        render();
    })();
    </script>
    <?php else: ?>
    <!-- 站点设置 -->
    <form method="post" action="" enctype="multipart/form-data">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="tab" value="site">
        <div class="form-group">
            <label>站点名称</label>
            <input type="text" name="site_name" value="<?php echo e(setting('site_name', 'Wordpowered')); ?>">
        </div>
        <div class="form-group">
            <label>站点地址</label>
            <input type="text" name="site_url" value="<?php echo e(setting('site_url', '')); ?>" placeholder="留空自动探测">
        </div>
        <div class="form-group">
            <label>站点副标题 / 描述</label>
            <input type="text" name="site_description" value="<?php echo e(setting('site_description', '')); ?>">
        </div>
        <div class="form-group">
            <label>站点 Logo</label>
            <input type="hidden" name="site_logo" id="site_logo-input" value="<?php echo e(setting('site_logo', '')); ?>">
            <?php echo settings_media_field('site_logo', (string)setting('site_logo', ''), '选择站点 Logo'); ?>
            <div class="hint" style="margin-top:4px;">支持从图床、附件库或本地上传；留空使用文字 Logo。</div>
            <label class="switch-field" style="margin-top:10px;">
                <span class="switch-field-label">显示站点名称</span>
                <span class="switch">
                    <input type="checkbox" name="site_logo_show_name" value="1" <?php echo setting('site_logo_show_name', '1') === '1' ? 'checked' : ''; ?>>
                    <span class="switch-track"></span>
                </span>
            </label>
            <div class="hint" style="margin-top:4px;">关闭后前台 Logo 旁不再显示站点名称。</div>
        </div>
        <div class="form-group">
            <label>页脚文字</label>
            <input type="text" name="footer_text" value="<?php echo e(setting('footer_text', '')); ?>">
        </div>
        <button type="submit" class="btn btn-primary">保存站点设置</button>
    </form>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
admin_render_content($content);
