<?php
/**
 * 图床图片转存接口
 * POST: url, _token
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Csrf;
use App\Services\Transloader;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!Auth::check()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => '登录状态已失效，请重新登录。'], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => '请求方式不正确。'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!Csrf::verify($_POST['_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'CSRF 校验失败。'], JSON_UNESCAPED_UNICODE);
    exit;
}

$result = Transloader::fromUrl((string)($_POST['url'] ?? ''), Auth::id());
http_response_code($result['ok'] ? 200 : 400);
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
