<?php
/**
 * 计划任务入口：触发到期的定时备份
 * 使用方式：/cron.php?token=后台生成的令牌
 */

declare(strict_types=1);

use App\Services\BackupService;

@set_time_limit(0);
ob_start();
require __DIR__ . '/app/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

if (!is_installed()) {
    ob_end_clean();
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'Wordpowered 尚未安装']);
    exit;
}

$token = (string)setting('backup_cron_token', '');
$given = (string)($_GET['token'] ?? '');

if ($token === '' || $given === '' || !hash_equals($token, $given)) {
    ob_end_clean();
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'invalid token']);
    exit;
}

$result = BackupService::runDueIfNeeded();

ob_end_clean();
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
