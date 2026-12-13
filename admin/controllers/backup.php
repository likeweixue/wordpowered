<?php
/**
 * 数据库备份：手动备份、定时备份、存储位置
 */

declare(strict_types=1);

use App\Core\Csrf;
use App\Core\Database;
use App\Models\Setting;
use App\Services\BackupService;

$pageTitle = '备份';

$topbarAction = '<button type="button" class="btn btn-sm btn-primary" onclick="wp_toggle_panel(\'backup-create\')">备份数据</button>';

$storageLabels = [
    'local'  => '本机',
    's3'     => '对象存储（S3 兼容）',
    'webdav' => 'WebDAV',
];
$freqLabels = ['daily' => '每天', 'weekly' => '每周', 'monthly' => '每月'];
$weekdayNames = [1 => '周一', 2 => '周二', 3 => '周三', 4 => '周四', 5 => '周五', 6 => '周六', 7 => '周日'];

// 处理表单
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        flash('error', 'CSRF 校验失败。');
        redirect('admin/index.php?page=backup');
    }

    $action = (string)($_POST['action'] ?? '');

    if ($action === 'backup') {
        try {
            $result = BackupService::run();
            flash('success', '备份成功：' . $result['name'] . '（' . format_bytes((int)$result['size']) . '）');
            foreach ($result['warnings'] as $warning) {
                flash('error', $warning);
            }
        } catch (Throwable $e) {
            flash('error', '备份失败：' . $e->getMessage());
        }
    } elseif ($action === 'download') {
        $file = basename((string)($_POST['file'] ?? ''));
        $filepath = BackupService::backupDir() . '/' . $file;
        if (is_file($filepath)) {
            header('Content-Type: application/sql');
            header('Content-Disposition: attachment; filename="' . $file . '"');
            header('Content-Length: ' . filesize($filepath));
            readfile($filepath);
            exit;
        }
    } elseif ($action === 'delete') {
        $file = basename((string)($_POST['file'] ?? ''));
        $filepath = BackupService::backupDir() . '/' . $file;
        if (is_file($filepath)) {
            @unlink($filepath);
            try {
                BackupService::deleteRemoteFile($file);
            } catch (Throwable $e) {
                flash('error', '本地已删除，但远端副本删除失败：' . $e->getMessage());
            }
            flash('success', '备份文件已删除。');
        }
    } elseif ($action === 'restore') {
        $file = basename((string)($_POST['file'] ?? ''));
        $filepath = BackupService::backupDir() . '/' . $file;
        if (!is_file($filepath)) {
            flash('error', '备份文件不存在。');
        } else {
            try {
                $safety = BackupService::createDump();
                BackupService::restore($filepath);
                flash('success', '已从 ' . $file . ' 恢复数据库；恢复前的数据已自动备份为 ' . $safety['name'] . '。');
            } catch (Throwable $e) {
                flash('error', '恢复失败：' . $e->getMessage());
            }
        }
    } elseif ($action === 'save_schedule') {
        $freq = (string)($_POST['freq'] ?? 'daily');
        if (!in_array($freq, ['daily', 'weekly', 'monthly'], true)) {
            $freq = 'daily';
        }
        $time = (string)($_POST['time'] ?? '03:00');
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            $time = '03:00';
        }
        $timezone = (string)($_POST['timezone'] ?? BackupService::DEFAULT_TIMEZONE);
        try {
            new DateTimeZone($timezone);
        } catch (Throwable $e) {
            $timezone = BackupService::DEFAULT_TIMEZONE;
        }
        $enabled = !empty($_POST['enabled']);
        $weekday = max(1, min(7, (int)($_POST['weekday'] ?? 1)));
        $monthday = max(1, min(28, (int)($_POST['monthday'] ?? 1)));
        $keep = max(1, min(100, (int)($_POST['keep'] ?? BackupService::DEFAULT_KEEP)));

        $token = (string)setting('backup_cron_token', '');
        if ($token === '') {
            $token = bin2hex(random_bytes(16));
        }

        $data = [
            'backup_schedule_enabled'  => $enabled ? '1' : '0',
            'backup_schedule_freq'     => $freq,
            'backup_schedule_time'     => $time,
            'backup_schedule_weekday'  => (string)$weekday,
            'backup_schedule_monthday' => (string)$monthday,
            'backup_schedule_keep'     => (string)$keep,
            'backup_schedule_timezone' => $timezone,
            'backup_cron_token'        => $token,
        ];
        // 保存后从下一个计划点开始执行，避免开启或调整后立刻补跑
        if ($enabled) {
            $data['backup_last_run'] = (string)time();
        }
        Setting::save($data);
        flash('success', '定时备份设置已保存。');
    } elseif ($action === 'save_storage') {
        $type = (string)($_POST['type'] ?? 'local');
        if (!in_array($type, ['local', 's3', 'webdav'], true)) {
            $type = 'local';
        }
        $current = BackupService::storage();

        $s3Secret = trim((string)($_POST['s3_secret'] ?? ''));
        if ($s3Secret === '') {
            $s3Secret = $current['s3_secret'];
        }
        $webdavPass = trim((string)($_POST['webdav_pass'] ?? ''));
        if ($webdavPass === '') {
            $webdavPass = $current['webdav_pass'];
        }

        $s3Endpoint = trim((string)($_POST['s3_endpoint'] ?? ''));
        $s3Bucket = trim((string)($_POST['s3_bucket'] ?? ''));
        $s3Key = trim((string)($_POST['s3_key'] ?? ''));
        $webdavUrl = trim((string)($_POST['webdav_url'] ?? ''));

        if ($type === 's3') {
            if ($s3Endpoint === '' || $s3Bucket === '' || $s3Key === '' || $s3Secret === '') {
                flash('error', '对象存储需要填写 Endpoint、Bucket、Access Key 和 Secret Key。');
                redirect('admin/index.php?page=backup');
            }
            if (!preg_match('#^https?://#i', $s3Endpoint)) {
                flash('error', '对象存储 Endpoint 需以 http:// 或 https:// 开头。');
                redirect('admin/index.php?page=backup');
            }
        }
        if ($type === 'webdav') {
            if ($webdavUrl === '' || !preg_match('#^https?://#i', $webdavUrl)) {
                flash('error', 'WebDAV 地址需以 http:// 或 https:// 开头。');
                redirect('admin/index.php?page=backup');
            }
        }

        Setting::save([
            'backup_storage'        => $type,
            'backup_s3_endpoint'    => $s3Endpoint,
            'backup_s3_bucket'      => $s3Bucket,
            'backup_s3_region'      => trim((string)($_POST['s3_region'] ?? 'us-east-1')) ?: 'us-east-1',
            'backup_s3_key'         => $s3Key,
            'backup_s3_secret'      => $s3Secret,
            'backup_s3_prefix'      => trim((string)($_POST['s3_prefix'] ?? '')),
            'backup_s3_path_style'  => !empty($_POST['s3_path_style']) ? '1' : '0',
            'backup_webdav_url'     => $webdavUrl,
            'backup_webdav_user'    => trim((string)($_POST['webdav_user'] ?? '')),
            'backup_webdav_pass'    => $webdavPass,
            'backup_webdav_dir'     => trim((string)($_POST['webdav_dir'] ?? '')),
        ]);
        flash('success', '存储设置已保存。');
    } elseif ($action === 'test_storage') {
        $result = BackupService::testStorage();
        if ($result['ok']) {
            flash('success', $result['message'] ?? '存储连接正常。');
        } else {
            flash('error', '存储测试失败：' . ($result['error'] ?? '未知错误'));
        }
    }

    redirect('admin/index.php?page=backup');
}

// 打开页面时补跑到期的定时备份（未配置计划任务时也能工作）
BackupService::runDueIfNeeded();

$schedule = BackupService::schedule();
$storage = BackupService::storage();
$backups = BackupService::backups();

// 直接读库，避免 setting() 的请求内缓存拿到执行前的旧值
$lastRunRow = Database::fetch('SELECT `value` FROM settings WHERE `key` = ? LIMIT 1', ['backup_last_run']);
$lastRunTs = (int)($lastRunRow['value'] ?? 0);
$schedule['last_run'] = $lastRunTs;

$tz = new DateTimeZone($schedule['timezone']);
$lastRunText = $lastRunTs > 0
    ? (new DateTimeImmutable('@' . $lastRunTs))->setTimezone($tz)->format('Y-m-d H:i')
    : '从未执行';
$nextRun = $schedule['enabled'] ? BackupService::nextRunAt($schedule) : null;
$nextRunText = $nextRun
    ? (new DateTimeImmutable('@' . $nextRun))->setTimezone($tz)->format('Y-m-d H:i')
    : '未开启';

$scheduleText = $freqLabels[$schedule['freq']] . ' ' . $schedule['time'];
if ($schedule['freq'] === 'weekly') {
    $scheduleText = '每周' . $weekdayNames[$schedule['weekday']] . ' ' . $schedule['time'];
} elseif ($schedule['freq'] === 'monthly') {
    $scheduleText = '每月 ' . $schedule['monthday'] . ' 日 ' . $schedule['time'];
} else {
    $scheduleText = '每天 ' . $schedule['time'];
}

$cronToken = (string)setting('backup_cron_token', '');
if ($schedule['enabled'] && $cronToken === '') {
    $cronToken = bin2hex(random_bytes(16));
    Setting::save(['backup_cron_token' => $cronToken]);
}
$cronUrl = $cronToken !== '' ? url('cron.php?token=' . rawurlencode($cronToken)) : '';

$timezones = [
    'Asia/Shanghai'     => '中国标准时间（Asia/Shanghai）',
    'Asia/Hong_Kong'    => '香港（Asia/Hong_Kong）',
    'Asia/Taipei'       => '台北（Asia/Taipei）',
    'Asia/Tokyo'        => '东京（Asia/Tokyo）',
    'Asia/Singapore'    => '新加坡（Asia/Singapore）',
    'Asia/Seoul'        => '首尔（Asia/Seoul）',
    'UTC'               => 'UTC',
    'Europe/London'     => '伦敦（Europe/London）',
    'Europe/Paris'      => '巴黎（Europe/Paris）',
    'Europe/Berlin'     => '柏林（Europe/Berlin）',
    'America/New_York'  => '纽约（America/New_York）',
    'America/Chicago'   => '芝加哥（America/Chicago）',
    'America/Denver'    => '丹佛（America/Denver）',
    'America/Los_Angeles' => '洛杉矶（America/Los_Angeles）',
    'Australia/Sydney'  => '悉尼（Australia/Sydney）',
];
if (!isset($timezones[$schedule['timezone']])) {
    $timezones[$schedule['timezone']] = $schedule['timezone'];
}

ob_start();
?>
<div class="card" id="backup-create" style="display:none;">
    <div class="card-header"><span class="card-title">创建备份</span></div>
    <p style="color:var(--cf-text-muted); margin-bottom:16px;">点击下方按钮将当前数据库完整导出为 SQL 文件；如已配置远端存储，会同时上传一份。</p>
    <form method="post" action="">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="backup">
        <button type="submit" class="btn btn-primary">立即备份数据库</button>
    </form>
</div>

<div class="card" id="backup-page">
    <div class="card-header">
        <div class="backup-head-left">
            <div class="backup-head-actions">
                <button type="button" class="backup-tab active" onclick="backupTogglePanel('backup-list', this)">备份</button>
                <button type="button" class="backup-tab" onclick="backupTogglePanel('backup-schedule', this)">
                    定时备份<?php echo $schedule['enabled'] ? '（已开启）' : ''; ?>
                </button>
                <button type="button" class="backup-tab" onclick="backupTogglePanel('backup-storage', this)">
                    存储设置
                </button>
            </div>
        </div>
    </div>

    <div class="backup-panel" id="backup-schedule" style="display:none;">
        <h3>定时备份</h3>
        <div class="backup-status">
            状态：<b><?php echo $schedule['enabled'] ? '已开启' : '已关闭'; ?></b>
            <span class="backup-status-sep">·</span>
            频率：<?php echo e($scheduleText); ?>
            <span class="backup-status-sep">·</span>
            时区：<?php echo e($schedule['timezone']); ?>
            <span class="backup-status-sep">·</span>
            保留：<?php echo (int)$schedule['keep']; ?> 份
            <br>
            上次执行：<?php echo e($lastRunText); ?>
            <span class="backup-status-sep">·</span>
            下次执行：<?php echo e($nextRunText); ?>
        </div>

        <form method="post" action="">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="save_schedule">

            <div class="form-group">
                <label class="switch-field">
                    <span class="switch-field-label">启用定时备份</span>
                    <span class="switch">
                        <input type="checkbox" name="enabled" value="1" <?php echo $schedule['enabled'] ? 'checked' : ''; ?>>
                        <span class="switch-track"></span>
                    </span>
                </label>
                <div class="hint">默认关闭；开启后按下方频率自动导出数据库，并按保留份数清理旧备份。</div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="backup-freq">备份频率</label>
                    <select name="freq" id="backup-freq">
                        <?php foreach ($freqLabels as $key => $label): ?>
                            <option value="<?php echo e($key); ?>" <?php echo $schedule['freq'] === $key ? 'selected' : ''; ?>><?php echo e($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" id="backup-weekday-wrap">
                    <label for="backup-weekday">星期几</label>
                    <select name="weekday" id="backup-weekday">
                        <?php foreach ($weekdayNames as $num => $name): ?>
                            <option value="<?php echo $num; ?>" <?php echo $schedule['weekday'] === $num ? 'selected' : ''; ?>><?php echo e('每' . $name); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" id="backup-monthday-wrap">
                    <label for="backup-monthday">每月几号</label>
                    <select name="monthday" id="backup-monthday">
                        <?php for ($d = 1; $d <= 28; $d++): ?>
                            <option value="<?php echo $d; ?>" <?php echo $schedule['monthday'] === $d ? 'selected' : ''; ?>>每月 <?php echo $d; ?> 日</option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="backup-time">执行时间</label>
                    <input type="time" id="backup-time" name="time" value="<?php echo e($schedule['time']); ?>">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="backup-timezone">时区</label>
                    <select name="timezone" id="backup-timezone">
                        <?php foreach ($timezones as $tzValue => $tzLabel): ?>
                            <option value="<?php echo e($tzValue); ?>" <?php echo $schedule['timezone'] === $tzValue ? 'selected' : ''; ?>><?php echo e($tzLabel); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="backup-keep">保留份数</label>
                    <input type="number" id="backup-keep" name="keep" min="1" max="100" value="<?php echo (int)$schedule['keep']; ?>">
                    <div class="hint">超出份数的旧备份会自动删除（远端副本同步删除）。</div>
                </div>
            </div>

            <button type="submit" class="btn btn-primary">保存定时设置</button>
        </form>

        <div class="backup-cron-block">
            <label>计划任务地址</label>
            <?php if ($cronUrl !== ''): ?>
                <div class="backup-cron-row">
                    <input type="text" readonly value="<?php echo e($cronUrl); ?>" id="backup-cron-url">
                    <button type="button" class="btn btn-sm btn-secondary" onclick="backupCopyCron(this)">复制</button>
                </div>
                <div class="hint">在服务器「计划任务 / crontab」中每分钟访问一次该地址即可按时执行；未配置计划任务时，打开本页也会补跑到期的备份。</div>
            <?php else: ?>
                <div class="hint">保存并开启定时备份后，会在这里生成计划任务地址。</div>
            <?php endif; ?>
        </div>
    </div>

    <div class="backup-panel" id="backup-storage" style="display:none;">
        <h3>存储设置</h3>
        <div class="backup-status">
            当前存储：<b><?php echo e($storageLabels[$storage['type']] ?? $storage['type']); ?></b>
            <span class="backup-status-sep">·</span>
            本机会始终保留一份，远端用于异地备份
        </div>

        <form method="post" action="">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="save_storage">

            <div class="form-group">
                <label for="backup-storage-type">存储位置</label>
                <select name="type" id="backup-storage-type">
                    <?php foreach ($storageLabels as $key => $label): ?>
                        <option value="<?php echo e($key); ?>" <?php echo $storage['type'] === $key ? 'selected' : ''; ?>><?php echo e($label); ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="hint">默认保存在本机 backups/ 目录；选择对象存储或 WebDAV 后，每次备份会额外上传一份。对象存储支持 AWS S3、Cloudflare R2、MinIO、腾讯云 COS 等 S3 兼容服务。</div>
            </div>

            <div class="backup-store-fields" id="backup-s3-fields">
                <div class="form-row">
                    <div class="form-group">
                        <label for="backup-s3-endpoint">Endpoint</label>
                        <input type="url" id="backup-s3-endpoint" name="s3_endpoint" value="<?php echo e($storage['s3_endpoint']); ?>" placeholder="https://s3.us-east-1.amazonaws.com">
                    </div>
                    <div class="form-group">
                        <label for="backup-s3-bucket">Bucket</label>
                        <input type="text" id="backup-s3-bucket" name="s3_bucket" value="<?php echo e($storage['s3_bucket']); ?>">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="backup-s3-region">Region</label>
                        <input type="text" id="backup-s3-region" name="s3_region" value="<?php echo e($storage['s3_region']); ?>" placeholder="us-east-1">
                    </div>
                    <div class="form-group">
                        <label for="backup-s3-prefix">路径前缀</label>
                        <input type="text" id="backup-s3-prefix" name="s3_prefix" value="<?php echo e($storage['s3_prefix']); ?>" placeholder="wordpowered/backups">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="backup-s3-key">Access Key</label>
                        <input type="text" id="backup-s3-key" name="s3_key" value="<?php echo e($storage['s3_key']); ?>" autocomplete="off">
                    </div>
                    <div class="form-group">
                        <label for="backup-s3-secret">Secret Key</label>
                        <input type="password" id="backup-s3-secret" name="s3_secret" value="" autocomplete="new-password" placeholder="<?php echo $storage['s3_secret'] !== '' ? '已保存，留空不修改' : ''; ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label class="checkbox">
                        <input type="checkbox" name="s3_path_style" value="1" <?php echo $storage['s3_path_style'] ? 'checked' : ''; ?>>
                        使用路径风格（MinIO、部分自建 S3 服务需要勾选）
                    </label>
                </div>
            </div>

            <div class="backup-store-fields" id="backup-webdav-fields">
                <div class="form-group">
                    <label for="backup-webdav-url">WebDAV 地址</label>
                    <input type="url" id="backup-webdav-url" name="webdav_url" value="<?php echo e($storage['webdav_url']); ?>" placeholder="https://dav.example.com/remote.php/dav/files/user">
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="backup-webdav-user">用户名</label>
                        <input type="text" id="backup-webdav-user" name="webdav_user" value="<?php echo e($storage['webdav_user']); ?>" autocomplete="off">
                    </div>
                    <div class="form-group">
                        <label for="backup-webdav-pass">密码</label>
                        <input type="password" id="backup-webdav-pass" name="webdav_pass" value="" autocomplete="new-password" placeholder="<?php echo $storage['webdav_pass'] !== '' ? '已保存，留空不修改' : ''; ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label for="backup-webdav-dir">远程目录</label>
                    <input type="text" id="backup-webdav-dir" name="webdav_dir" value="<?php echo e($storage['webdav_dir']); ?>" placeholder="wordpowered/backups">
                    <div class="hint">目录不存在时会自动创建（需服务端允许 MKCOL）。</div>
                </div>
            </div>

            <button type="submit" class="btn btn-primary">保存存储设置</button>
        </form>

        <form method="post" action="" class="backup-test-form">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="test_storage">
            <button type="submit" class="btn btn-sm btn-secondary">测试连接</button>
            <span class="hint">先保存配置再测试；会上传并删除一个临时测试文件。</span>
        </form>
    </div>

    <div class="backup-panel" id="backup-list">
    <?php if ($backups): ?>
    <div class="table-wrap">
        <table class="data-table">
            <thead><tr><th>文件名</th><th>大小</th><th>时间</th><th>操作</th></tr></thead>
            <tbody>
            <?php foreach ($backups as $b): ?>
                <tr>
                    <td><code><?php echo e($b['name']); ?></code></td>
                    <td><?php echo format_bytes((int)$b['size']); ?></td>
                    <td><?php echo date('Y-m-d H:i:s', $b['time']); ?></td>
                    <td class="actions">
                        <form method="post" action="" style="display:inline;">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="restore">
                            <input type="hidden" name="file" value="<?php echo e($b['name']); ?>">
                            <button type="submit" class="btn btn-sm btn-secondary" onclick="return wp_confirm('恢复会用该备份覆盖当前数据库，现有数据将被替换（系统会先自动备份当前数据）。确定恢复吗？')">恢复</button>
                        </form>
                        <form method="post" action="" style="display:inline;">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="download">
                            <input type="hidden" name="file" value="<?php echo e($b['name']); ?>">
                            <button type="submit" class="btn btn-sm btn-secondary">下载</button>
                        </form>
                        <form method="post" action="" style="display:inline;">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="file" value="<?php echo e($b['name']); ?>">
                            <button type="submit" class="btn btn-sm btn-danger" onclick="return wp_confirm('确定删除这个备份文件吗？')">删除</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
        <div class="empty"><p>还没有备份文件。</p></div>
    <?php endif; ?>
    </div>
</div>

<script>
function backupTogglePanel(id, btn) {
    var page = document.getElementById('backup-page');
    if (!page) { return; }
    var panel = document.getElementById(id);
    if (!panel) { return; }
    if (btn.classList.contains('active')) {
        return;
    }

    page.querySelectorAll('.backup-panel').forEach(function (item) {
        item.style.display = 'none';
    });
    page.querySelectorAll('.backup-tab').forEach(function (tab) {
        tab.classList.remove('active');
    });

    panel.style.display = '';
    btn.classList.add('active');
}

function backupCopyCron(btn) {
    var input = document.getElementById('backup-cron-url');
    if (!input) { return; }
    var done = function () {
        var old = btn.textContent;
        btn.textContent = '已复制';
        setTimeout(function () { btn.textContent = old; }, 1600);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(input.value).then(done, function () {
            input.select();
            document.execCommand('copy');
            done();
        });
    } else {
        input.select();
        document.execCommand('copy');
        done();
    }
}

(function () {
    var page = document.getElementById('backup-page');
    if (!page) { return; }

    var freq = document.getElementById('backup-freq');
    var weekdayWrap = document.getElementById('backup-weekday-wrap');
    var monthdayWrap = document.getElementById('backup-monthday-wrap');
    function syncFreq() {
        if (!freq) { return; }
        if (weekdayWrap) { weekdayWrap.style.display = freq.value === 'weekly' ? '' : 'none'; }
        if (monthdayWrap) { monthdayWrap.style.display = freq.value === 'monthly' ? '' : 'none'; }
    }
    if (freq) {
        freq.addEventListener('change', syncFreq);
        syncFreq();
    }

    var storageType = document.getElementById('backup-storage-type');
    var s3Fields = document.getElementById('backup-s3-fields');
    var webdavFields = document.getElementById('backup-webdav-fields');
    function syncStorage() {
        if (!storageType) { return; }
        if (s3Fields) { s3Fields.style.display = storageType.value === 's3' ? '' : 'none'; }
        if (webdavFields) { webdavFields.style.display = storageType.value === 'webdav' ? '' : 'none'; }
    }
    if (storageType) {
        storageType.addEventListener('change', syncStorage);
        syncStorage();
    }
})();
</script>
<?php
$content = ob_get_clean();
admin_render_content($content);
