<?php
/**
 * 「我的」个人资料页
 */

declare(strict_types=1);

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Models\User;
use App\Models\StoreOrder;
use App\Models\StoreAddress;
use App\Models\StoreCoupon;
use App\Models\StoreAftersale;
use App\Models\StoreRecharge;
use App\Models\StoreRefund;
use App\Models\Wallet;

$pageTitle = '我的';

// 视图：默认个人信息；view=store 时显示商店相关（订单/优惠券/地址/售后）
$view = $_GET['view'] ?? '';
$isStoreView = ($view === 'store');

$user = User::find(Auth::id()) ?: Auth::user();

// 标签页：支持 ?tab=security 等参数直达（安全相关操作完成后回到安全页）
$wpTabMap = [
    'info'     => 'panel-info',
    'notify'   => 'panel-notify',
    'devices'  => 'panel-devices',
    'feed'     => 'panel-feed',
    'security' => 'panel-security',
];
$activeTab = $wpTabMap[(string)($_GET['tab'] ?? 'info')] ?? 'panel-info';

// 移动端「我的」顶部仪表盘摘要，仅统计当前用户内容
$mobileDashboardStats = null;
if (!$isStoreView) {
    $mobileDashboardStats = Database::fetch(
        'SELECT COUNT(*) AS posts, COALESCE(SUM(status = \'published\'), 0) AS published, COALESCE(SUM(status = \'draft\'), 0) AS drafts, COALESCE(SUM(views), 0) AS views FROM posts WHERE author_id = ?',
        [(int)$user['id']]
    ) ?: [];
    $mobileDashboardStats['comments'] = (int)(Database::fetch(
        'SELECT COUNT(*) AS c FROM comments WHERE post_id IN (SELECT id FROM posts WHERE author_id = ?)',
        [(int)$user['id']]
    )['c'] ?? 0);
}

// 顶栏按钮：商店视图用「新建地址 / 新建工单」，其余用「写文章」
if ($isStoreView) {
    $topbarAction = '<button type="button" class="btn btn-sm btn-primary" id="store-new-address-btn" style="display:none;" onclick="wp_open_modal(\'address-modal\')">新建地址</button>'
        . '<button type="button" class="btn btn-sm btn-primary" id="store-new-ticket-btn" style="display:none;" onclick="wp_open_modal(\'aftersale-modal\')">新建工单</button>';
} else {
    $topbarAction = '<a href="' . url('admin/index.php?page=post_edit&self=1') . '" class="btn btn-sm btn-primary">+ 写文章</a>';
}

// 通知设置默认值
$notifyOptions = [
    'comment_on_post' => '有人评论我的文章',
    'reply_to_comment' => '有人回复我的评论',
    'like_on_post' => '有人点赞我的文章',
    'like_on_comment' => '有人点赞我的评论',
    'system_notice' => '系统公告与版本更新',
];
$notifySettings = [];
foreach ($notifyOptions as $key => $label) {
    $notifySettings[$key] = '1';
}
$savedNotify = json_decode((string)($user['notify_settings'] ?? ''), true);
if (is_array($savedNotify)) {
    foreach ($notifyOptions as $key => $label) {
        $notifySettings[$key] = isset($savedNotify[$key]) && $savedNotify[$key] ? '1' : '0';
    }
}

// 安全设置默认值
$securityDefaults = ['idle_logout_enabled' => 0, 'idle_minutes' => 30, 'login_notify' => 1];
$securitySettings = $securityDefaults;
$savedSec = json_decode((string)($user['security_settings'] ?? ''), true);
if (is_array($savedSec)) {
    $securitySettings = array_merge($securityDefaults, $savedSec);
}

// 双重认证 / 通行密钥
$twoFactor = ['enabled' => false, 'sensitive' => true, 'recovery' => 0];
$passkeys = [];
$twoFactorSetup = null;
try {
    $twoFactor = \App\Core\TwoFactor::settings((int)$user['id']);
    $passkeys = \App\Models\Passkey::forUser((int)$user['id']);
    $setupPending = $_SESSION['wp_2fa_setup'] ?? null;
    if (
        is_array($setupPending)
        && (int)($setupPending['user_id'] ?? 0) === (int)$user['id']
        && time() - (int)($setupPending['ts'] ?? 0) < 1800
    ) {
        $setupSecret = (string)($setupPending['secret'] ?? '');
        $twoFactorSetup = [
            'secret' => $setupSecret,
            'uri'    => \App\Core\TwoFactor::otpauthUri(
                $setupSecret,
                (string)($user['username'] ?? ''),
                (string)setting('site_name', 'Wordpowered')
            ),
        ];
    }
} catch (\Throwable $e) {
    // 建表未执行时按未开启处理
}
$newRecoveryCodes = $_SESSION['wp_2fa_codes'] ?? null;
unset($_SESSION['wp_2fa_codes']);

// 登录设备列表
$sessions = [];
try {
    $sessions = Database::fetchAll(
        'SELECT * FROM user_sessions WHERE user_id = ? AND revoked = 0 ORDER BY last_seen_at DESC',
        [(int)$user['id']]
    );
} catch (\Throwable $e) {
    $sessions = [];
}

// 通知列表
$notifications = [];
$unreadCount = 0;
try {
    $notifications = Database::fetchAll(
        'SELECT * FROM user_notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 100',
        [(int)$user['id']]
    );
    $unreadRow = Database::fetch(
        'SELECT COUNT(*) AS c FROM user_notifications WHERE user_id = ? AND is_read = 0',
        [(int)$user['id']]
    );
    $unreadCount = (int)($unreadRow['c'] ?? 0);
} catch (\Throwable $e) {
    $notifications = [];
}

// 从 UA 解析设备名称
function wp_device_label(string $ua): string
{
    if ($ua === '') {
        return '未知设备';
    }
    $os = '未知系统';
    foreach (['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Mac OS X' => 'macOS', 'Windows' => 'Windows', 'Linux' => 'Linux'] as $needle => $label) {
        if (stripos($ua, $needle) !== false) {
            $os = $label;
            break;
        }
    }
    $browser = '未知浏览器';
    foreach (['Edg/' => 'Edge', 'OPR/' => 'Opera', 'Firefox/' => 'Firefox', 'Chrome/' => 'Chrome', 'Safari/' => 'Safari'] as $needle => $label) {
        if (stripos($ua, $needle) !== false) {
            $browser = $label;
            break;
        }
    }
    return $os . ' · ' . $browser;
}

// 修改资料
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        flash('error', 'CSRF 校验失败。');
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'update_profile') {
            $nickname = trim($_POST['nickname'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $bio = trim($_POST['bio'] ?? '');
            $avatar = wp_media_value('avatar', (string)($user['avatar'] ?? ''), 'avatars');
            if ($avatar !== '') {
                $avatar = url($avatar);
            }

            if ($nickname === '') {
                flash('error', '显示名称不能为空。');
            } else {
                $data = ['nickname' => $nickname, 'email' => $email, 'bio' => $bio, 'avatar' => $avatar];
                // 如果填写了新密码则更新
                $newPassword = $_POST['password'] ?? '';
                if ($newPassword !== '') {
                    if (strlen($newPassword) < 6) {
                        flash('error', '密码至少 6 位。');
                        redirect('admin/index.php?page=profile');
                    }
                    $data['password'] = password_hash($newPassword, PASSWORD_DEFAULT);
                }
                User::update((int)$user['id'], $data);
                // 刷新会话中的用户信息
                $fresh = User::find((int)$user['id']);
                $_SESSION['user'] = $fresh;
                flash('success', '资料已更新。');
            }
        } elseif ($action === 'save_notify') {
            $values = [];
            foreach ($notifyOptions as $key => $label) {
                $values[$key] = !empty($_POST['notify'][$key]) ? 1 : 0;
            }
            User::update((int)$user['id'], ['notify_settings' => json_encode($values, JSON_UNESCAPED_UNICODE)]);
            flash('success', '通知设置已保存。');
        } elseif ($action === 'revoke_session') {
            $sessionId = (int)($_POST['session_id'] ?? 0);
            $row = $sessionId > 0 ? Database::fetch('SELECT * FROM user_sessions WHERE id = ? AND user_id = ? LIMIT 1', [$sessionId, (int)$user['id']]) : null;
            if ($row) {
                Database::execute('UPDATE user_sessions SET revoked = 1 WHERE id = ?', [$sessionId]);
                if ($row['session_id'] === session_id()) {
                    Auth::logout();
                    flash('success', '已撤销当前设备的登录。');
                    redirect('admin/login.php');
                }
                flash('success', '该设备已退出登录。');
            } else {
                flash('error', '未找到该登录设备。');
            }
        } elseif ($action === 'mark_all_read') {
            Database::execute('UPDATE user_notifications SET is_read = 1 WHERE user_id = ?', [(int)$user['id']]);
            flash('success', '已全部标记为已读。');
        } elseif ($action === 'save_security') {
            $values = [
                'idle_logout_enabled' => !empty($_POST['idle_logout_enabled']) ? 1 : 0,
                'idle_minutes'        => max(5, min(1440, (int)($_POST['idle_minutes'] ?? 30))),
                'login_notify'        => !empty($_POST['login_notify']) ? 1 : 0,
            ];
            User::update((int)$user['id'], ['security_settings' => json_encode($values, JSON_UNESCAPED_UNICODE)]);
            $fresh = User::find((int)$user['id']);
            if ($fresh) {
                $_SESSION['user']['security_settings'] = $fresh['security_settings'] ?? null;
            }
            flash('success', '安全设置已保存。');
        } elseif ($action === '2fa_begin') {
            $setupInfo = \App\Core\TwoFactor::beginSetup(
                (int)$user['id'],
                (string)($user['username'] ?? ''),
                (string)setting('site_name', 'Wordpowered')
            );
            flash('success', '已生成密钥，请用验证器 App 添加后输入动态码完成绑定。');
            redirect('admin/index.php?page=profile&tab=security');
        } elseif ($action === '2fa_confirm') {
            $result2fa = \App\Core\TwoFactor::confirmSetup((int)$user['id'], (string)($_POST['code'] ?? ''));
            if (!empty($result2fa['ok'])) {
                $_SESSION['wp_2fa_codes'] = $result2fa['codes'] ?? [];
                flash('success', '双重认证已开启，请立即保存下面的恢复码。');
            } else {
                flash('error', (string)($result2fa['error'] ?? '验证失败。'));
            }
            redirect('admin/index.php?page=profile&tab=security');
        } elseif ($action === '2fa_disable') {
            if (!\App\Core\TwoFactor::verifyCode((int)$user['id'], (string)($_POST['code'] ?? ''))) {
                flash('error', '请输入验证器动态码或恢复码后再关闭双重认证。');
            } else {
                \App\Core\TwoFactor::disable((int)$user['id']);
                flash('success', '双重认证已关闭。');
            }
            redirect('admin/index.php?page=profile&tab=security');
        } elseif ($action === '2fa_recovery') {
            if (!\App\Core\TwoFactor::verifyCode((int)$user['id'], (string)($_POST['code'] ?? ''))) {
                flash('error', '请输入验证器动态码后再重新生成恢复码。');
            } else {
                $_SESSION['wp_2fa_codes'] = \App\Core\TwoFactor::regenerateRecoveryCodes((int)$user['id']);
                \App\Core\TwoFactor::markVerified();
                flash('success', '已生成新的恢复码，旧恢复码全部失效。');
            }
            redirect('admin/index.php?page=profile&tab=security');
        } elseif ($action === '2fa_sensitive') {
            \App\Core\TwoFactor::setSensitiveVerify((int)$user['id'], !empty($_POST['sensitive_verify']));
            // 立即生效：清空已验证窗口，下一次敏感操作需要重新输入动态码
            \App\Core\TwoFactor::resetVerifyWindow();
            flash('success', '敏感操作验证设置已保存。');
        } elseif ($action === 'passkey_options') {
            header('Content-Type: application/json; charset=utf-8');
            $challenge = \App\Core\WebAuthn::challenge();
            $_SESSION['wp_passkey_reg'] = ['challenge' => $challenge, 'ts' => time()];
            $exclude = [];
            foreach (\App\Models\Passkey::forUser((int)$user['id']) as $pk) {
                $exclude[] = ['type' => 'public-key', 'id' => (string)$pk['credential_id']];
            }
            echo json_encode([
                'ok'        => true,
                'challenge' => $challenge,
                'rpId'      => \App\Core\WebAuthn::rpId(),
                'timeout'   => 60000,
                'user'      => [
                    'id'          => \App\Core\WebAuthn::b64urlEncode(pack('N', (int)$user['id'])),
                    'name'        => (string)($user['username'] ?? ''),
                    'displayName' => (string)($user['nickname'] ?? $user['username'] ?? ''),
                ],
                'excludeCredentials' => $exclude,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        } elseif ($action === 'passkey_create') {
            header('Content-Type: application/json; charset=utf-8');
            $pendingReg = $_SESSION['wp_passkey_reg'] ?? null;
            unset($_SESSION['wp_passkey_reg']);
            if (!is_array($pendingReg) || time() - (int)($pendingReg['ts'] ?? 0) > 180) {
                echo json_encode(['ok' => false, 'error' => '绑定已超时，请重试。']);
                exit;
            }
            $parsed = \App\Core\WebAuthn::parseRegistration(
                (string)($_POST['attestation'] ?? ''),
                (string)($_POST['client_data'] ?? ''),
                (string)$pendingReg['challenge']
            );
            if (empty($parsed['ok'])) {
                echo json_encode(['ok' => false, 'error' => (string)($parsed['error'] ?? '绑定失败。')]);
                exit;
            }
            if (\App\Models\Passkey::find((string)$parsed['credential_id']) !== null) {
                echo json_encode(['ok' => false, 'error' => '该通行密钥已绑定。']);
                exit;
            }
            $label = trim((string)($_POST['label'] ?? ''));
            \App\Models\Passkey::create(
                (int)$user['id'],
                (string)$parsed['credential_id'],
                (string)$parsed['public_key'],
                (int)$parsed['sign_count'],
                $label !== '' ? mb_substr($label, 0, 60) : '通行密钥'
            );
            echo json_encode(['ok' => true]);
            exit;
        } elseif ($action === 'passkey_delete') {
            \App\Models\Passkey::delete((int)($_POST['id'] ?? 0), (int)$user['id']);
            flash('success', '通行密钥已解绑。');
            redirect('admin/index.php?page=profile&tab=security');
        } elseif ($action === 'add_address') {
            $name = trim((string)($_POST['name'] ?? ''));
            if ($name === '') {
                flash('error', '请填写收货人。');
            } else {
                StoreAddress::create((int)$user['id'], [
                    'name'       => $name,
                    'phone'      => trim((string)($_POST['phone'] ?? '')),
                    'email'      => trim((string)($_POST['email'] ?? '')),
                    'region'     => trim((string)($_POST['region'] ?? '')),
                    'detail'     => trim((string)($_POST['detail'] ?? '')),
                    'is_default' => !empty($_POST['is_default']),
                ]);
                flash('success', '收货地址已添加。');
            }
        } elseif ($action === 'delete_address') {
            StoreAddress::delete((int)($_POST['id'] ?? 0), (int)$user['id']);
            flash('success', '收货地址已删除。');
        } elseif ($action === 'cancel_auto_renew') {
            $orderId = (int)($_POST['id'] ?? 0);
            $target = $orderId > 0 ? StoreOrder::find($orderId) : null;
            if ($target !== null && (int)$target['user_id'] === (int)$user['id']) {
                StoreOrder::setAutoRenew($orderId, (int)$user['id'], false);
                flash('success', '已关闭该订阅的自动续费。');
            } else {
                flash('error', '未找到可处理的订阅订单。');
            }
            redirect('admin/index.php?page=profile&view=store&panel=panel-orders');
        } elseif ($action === 'delete_order') {
            // 买家只能删除自己的订单（移入回收站，后台仍可追溯）
            $orderId = (int)($_POST['id'] ?? 0);
            if ($orderId > 0 && StoreOrder::trashOwn($orderId, (int)$user['id']) > 0) {
                flash('success', '订单已删除，可在「回收站」恢复。');
            } else {
                flash('error', '未找到可删除的订单。');
            }
            redirect('admin/index.php?page=profile&view=store&panel=panel-orders');
        } elseif ($action === 'add_aftersale_message') {
            $ticketId = (int)($_POST['id'] ?? 0);
            $content = trim((string)($_POST['content'] ?? ''));
            $ticket = $ticketId > 0 ? StoreAftersale::find($ticketId) : null;
            if ($content === '') {
                flash('error', '请填写留言内容。');
            } elseif (!$ticket || (int)$ticket['user_id'] !== (int)$user['id']) {
                flash('error', '未找到该售后工单。');
            } else {
                StoreAftersale::addLog($ticketId, [
                    'author_id' => (int)$user['id'],
                    'role'      => 'user',
                    'type'      => 'message',
                    'content'   => mb_substr($content, 0, 1000),
                ]);
                flash('success', '留言已发送。');
            }
            redirect('admin/index.php?page=profile&open_aftersale=' . $ticketId);
        } elseif ($action === 'wallet_recharge') {
            $amount = round((float)($_POST['amount'] ?? 0), 2);
            $method = isset(StoreRecharge::METHOD_LABELS[$_POST['method'] ?? '']) ? (string)$_POST['method'] : '';
            $payerOrderNo = trim((string)($_POST['payer_order_no'] ?? ''));
            $minRecharge = max(0.01, (float)setting('store_wallet_min_recharge', '1'));
            if ($method === '') {
                flash('error', '请选择支付方式。');
            } elseif ($amount < $minRecharge) {
                flash('error', '充值金额不能低于 ¥' . number_format($minRecharge, 2) . '。');
            } elseif (mb_strlen($payerOrderNo) < 4) {
                flash('error', '请填写支付订单号（可只填后 6 位）。');
            } else {
                StoreRecharge::create([
                    'user_id'        => (int)$user['id'],
                    'amount'         => $amount,
                    'method'         => $method,
                    'payer_order_no' => $payerOrderNo,
                ]);
                flash('success', '充值申请已提交，管理员确认到账后会自动加到你的虚拟货币余额。');
            }
            redirect('admin/index.php?page=profile&view=store&panel=panel-wallet');
        } elseif ($action === 'wallet_refund') {
            $amount = round((float)($_POST['amount'] ?? 0), 2);
            $method = isset(StoreRefund::METHOD_LABELS[$_POST['method'] ?? '']) ? (string)$_POST['method'] : '';
            $account = trim((string)($_POST['account'] ?? ''));
            $reason = trim((string)($_POST['reason'] ?? ''));
            $balance = Wallet::balance((int)$user['id']);
            $pendingAmount = 0.0;
            foreach (StoreRefund::byUser((int)$user['id'], 50) as $existing) {
                if ((string)$existing['status'] === 'pending') {
                    $pendingAmount += (float)$existing['amount'];
                }
            }
            if (!Wallet::refundEnabled()) {
                flash('error', '本站暂未开启退款功能。');
            } elseif ($amount < 0.01) {
                flash('error', '请填写正确的退款金额。');
            } elseif ($amount > round($balance - $pendingAmount, 2)) {
                flash('error', '退款金额不能超过可退余额（当前可退 ¥' . number_format(max(0, $balance - $pendingAmount), 2) . '）。');
            } elseif ($method === '') {
                flash('error', '请选择收款方式。');
            } elseif (mb_strlen($account) < 4) {
                flash('error', '请填写收款账号（支付宝 / 微信 / 银行卡号）。');
            } else {
                StoreRefund::create([
                    'user_id' => (int)$user['id'],
                    'amount'  => $amount,
                    'method'  => $method,
                    'account' => $account,
                    'reason'  => $reason,
                ]);
                flash('success', '退款申请已提交，站长审核通过后会按原支付渠道退回。');
            }
            redirect('admin/index.php?page=profile&view=store&panel=panel-wallet');
        } elseif ($action === 'add_aftersale') {
            $orderId = (int)($_POST['order_id'] ?? 0);
            $content = trim((string)($_POST['content'] ?? ''));
            $order = $orderId > 0 ? StoreOrder::find($orderId) : null;
            if ($content === '') {
                flash('error', '请描述遇到的问题。');
            } elseif (!$order || (int)$order['user_id'] !== (int)$user['id']) {
                flash('error', '请选择要申请售后的订单。');
            } else {
                StoreAftersale::create([
                    'order_id'      => $orderId,
                    'order_no'      => $order['order_no'],
                    'user_id'       => (int)$user['id'],
                    'product_title' => $order['product_title'],
                    'content'       => mb_substr($content, 0, 1000),
                ]);
                flash('success', '售后工单已提交，请等待处理。');
            }
        }
    }
    redirect('admin/index.php?page=profile');
}

// 买家中心数据
$myOrders = [];
$myAddresses = [];
$myTickets = [];
$openAftersale = null;
$openAftersaleLogs = [];
$availableCoupons = [];
$walletBalance = 0.0;
$myRecharges = [];
$myRefunds = [];
$walletLogs = [];
$asUnreadTotal = 0;
$unseenOrderIds = [];
$renewNotices = [];
try {
    // 订阅自动续费：进入个人中心时结算到期的订阅
    $renewNotices = StoreOrder::renewSubscriptions((int)$user['id']);
    foreach ($renewNotices as $renewNotice) {
        flash(strpos($renewNotice, '失败') !== false ? 'error' : 'success', $renewNotice);
    }
    $myOrders = StoreOrder::paginate(1, 50, 'all', ['user_id' => (int)$user['id']])['items'];
    // 先记录未查看的发货订单，再清除提醒（列表里仍会给这些行加闪烁点）
    $unseenOrderIds = StoreOrder::unseenOrderIds((int)$user['id']);
    StoreOrder::markSeenForUser((int)$user['id']);
    // 订单对应的评价（用于「评论 / 修改评价」按钮）
    $myReviewMap = \App\Models\StoreReview::mapForUser((int)$user['id']);
    $myAddresses = StoreAddress::byUser((int)$user['id']);
    $myTickets = StoreAftersale::byUser((int)$user['id']);
    $walletBalance = Wallet::balance((int)$user['id']);
    $myRecharges = StoreRecharge::byUser((int)$user['id'], 30);
    $myRefunds = StoreRefund::byUser((int)$user['id'], 30);
    $walletLogs = Wallet::logs((int)$user['id'], 30);
    $openAftersaleId = (int)($_GET['open_aftersale'] ?? 0);
    if ($openAftersaleId > 0) {
        $ticket = StoreAftersale::find($openAftersaleId);
        if ($ticket && (int)$ticket['user_id'] === (int)$user['id']) {
            $openAftersale = $ticket;
            $openAftersaleLogs = StoreAftersale::logs($openAftersaleId);
            StoreAftersale::markRead($openAftersaleId, 'user');
        }
        $asUnreadTotal = StoreAftersale::unreadTotalForUser((int)$user['id']);
    }
    foreach (StoreCoupon::all() as $cp) {
        if (StoreCoupon::isActive($cp)) {
            $availableCoupons[] = $cp;
        }
    }
} catch (\Throwable $e) {
    // 商店数据表可能尚未初始化
}

// 虚拟货币充值配置
$walletEnabled = setting('store_wallet_enabled', '1') === '1';
$walletMinRecharge = max(0.01, (float)setting('store_wallet_min_recharge', '1'));
$walletNote = (string)setting('store_wallet_note', '');
$walletAlipayQr = (string)setting('store_alipay_qr', '');
$walletWechatQr = (string)setting('store_wechat_qr', '');
$walletCurrency = Wallet::currency();
$walletAgreement = Wallet::agreement();
$walletRefundEnabled = Wallet::refundEnabled();
$walletRefundFee = Wallet::refundFee();
$walletDiscountPercent = \App\Models\Promotion::walletDiscountPercent();
$walletPendingRefund = 0.0;
foreach ($myRefunds as $rfRow) {
    if ((string)$rfRow['status'] === 'pending') {
        $walletPendingRefund += (float)$rfRow['amount'];
    }
}
$walletRefundable = max(0, round($walletBalance - $walletPendingRefund, 2));
$storePanel = (string)($_GET['panel'] ?? 'panel-orders');
if (!in_array($storePanel, ['panel-orders', 'panel-coupons', 'panel-addresses', 'panel-aftersales', 'panel-wallet'], true)
    || ($storePanel === 'panel-wallet' && !$walletEnabled)) {
    $storePanel = 'panel-orders';
}

ob_start();
?>
<?php if (is_array($mobileDashboardStats)): ?>
<section class="mobile-profile-dashboard" aria-label="我的仪表盘">
    <div class="mobile-dashboard-heading">
        <div>
            <h2>我的仪表盘</h2>
            <p><?php echo e($user['nickname'] ?: $user['username']); ?>，欢迎回来</p>
        </div>
        <a href="<?php echo url('admin/index.php?page=dashboard&self=1'); ?>">全部</a>
    </div>
    <div class="mobile-dashboard-stats">
        <a href="<?php echo url('admin/index.php?page=posts&self=1'); ?>"><strong><?php echo (int)($mobileDashboardStats['posts'] ?? 0); ?></strong><span>文章</span></a>
        <a href="<?php echo url('admin/index.php?page=posts&status=published&self=1'); ?>"><strong><?php echo (int)($mobileDashboardStats['published'] ?? 0); ?></strong><span>已发布</span></a>
        <a href="<?php echo url('admin/index.php?page=posts&status=draft&self=1'); ?>"><strong><?php echo (int)($mobileDashboardStats['drafts'] ?? 0); ?></strong><span>草稿</span></a>
        <a href="<?php echo url('admin/index.php?page=comments&self=1'); ?>"><strong><?php echo (int)($mobileDashboardStats['comments'] ?? 0); ?></strong><span>评论</span></a>
        <a href="<?php echo url('admin/index.php?page=dashboard&self=1'); ?>"><strong><?php echo number_format((int)($mobileDashboardStats['views'] ?? 0)); ?></strong><span>浏览量</span></a>
    </div>
</section>
<?php endif; ?>
<div class="card">
    <div class="theme-tabs profile-tabs">
        <?php if ($isStoreView): ?>
            <button type="button" class="theme-tab<?php echo $storePanel === 'panel-orders' ? ' active' : ''; ?>" data-panel="panel-orders" onclick="wp_switch_profile_tab(this)">订单</button>
            <button type="button" class="theme-tab<?php echo $storePanel === 'panel-coupons' ? ' active' : ''; ?>" data-panel="panel-coupons" onclick="wp_switch_profile_tab(this)">优惠券</button>
            <button type="button" class="theme-tab<?php echo $storePanel === 'panel-addresses' ? ' active' : ''; ?>" data-panel="panel-addresses" onclick="wp_switch_profile_tab(this)">地址</button>
            <button type="button" class="theme-tab<?php echo $storePanel === 'panel-aftersales' ? ' active' : ''; ?><?php echo $asUnreadTotal > 0 ? ' has-dot' : ''; ?>" data-panel="panel-aftersales" onclick="wp_switch_profile_tab(this)">售后<?php if ($asUnreadTotal > 0): ?><span class="btn-dot" title="<?php echo (int)$asUnreadTotal; ?> 条新消息"></span><?php endif; ?></button>
            <?php if ($walletEnabled): ?>
            <button type="button" class="theme-tab<?php echo $storePanel === 'panel-wallet' ? ' active' : ''; ?>" data-panel="panel-wallet" onclick="wp_switch_profile_tab(this)">虚拟货币</button>
            <?php endif; ?>
        <?php else: ?>
            <button type="button" class="theme-tab<?php echo $activeTab === 'panel-info' ? ' active' : ''; ?>" data-panel="panel-info" onclick="wp_switch_profile_tab(this)">个人信息</button>
            <button type="button" class="theme-tab<?php echo $activeTab === 'panel-notify' ? ' active' : ''; ?>" data-panel="panel-notify" onclick="wp_switch_profile_tab(this)">通知设置</button>
            <button type="button" class="theme-tab<?php echo $activeTab === 'panel-devices' ? ' active' : ''; ?>" data-panel="panel-devices" onclick="wp_switch_profile_tab(this)">登录设备</button>
            <button type="button" class="theme-tab<?php echo $activeTab === 'panel-feed' ? ' active' : ''; ?>" data-panel="panel-feed" onclick="wp_switch_profile_tab(this)">通知<?php if ($unreadCount > 0): ?><span class="tab-badge"><?php echo $unreadCount; ?></span><?php endif; ?></button>
            <button type="button" class="theme-tab<?php echo $activeTab === 'panel-security' ? ' active' : ''; ?>" data-panel="panel-security" onclick="wp_switch_profile_tab(this)">安全</button>
        <?php endif; ?>
    </div>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        var t = document.querySelector('.profile-tabs .theme-tab.active');
        if (t && window.wp_switch_profile_tab) { wp_switch_profile_tab(t); }
    });
    </script>

    <!-- 个人信息 -->
    <div class="profile-panel" id="panel-info">
        <div class="profile-head profile-head-inline">
            <?php if (!empty($user['avatar'])): ?>
                <img src="<?php echo e(url((string)$user['avatar'])); ?>" class="profile-avatar" alt="<?php echo e($user['nickname']); ?>">
            <?php else: ?>
                <span class="profile-avatar profile-avatar-text"><?php echo e(mb_substr($user['nickname'] ?? 'U', 0, 1)); ?></span>
            <?php endif; ?>
            <div class="profile-info">
                <div class="profile-name"><?php echo e($user['nickname'] ?: $user['username']); ?></div>
                <div class="profile-username">@<?php echo e($user['username']); ?></div>
                <?php if (!empty($user['bio'])): ?>
                    <div class="profile-bio"><?php echo e($user['bio']); ?></div>
                <?php endif; ?>
            </div>
            <button type="button" class="btn btn-sm btn-primary" onclick="wp_open_edit_profile()">编辑资料</button>
        </div>
        <table class="data-table">
            <tbody>
                <tr><td style="width:120px; font-weight:600;">显示名称</td><td><?php echo e($user['nickname'] ?: '—'); ?></td></tr>
                <tr><td style="font-weight:600;">用户名</td><td><?php echo e($user['username']); ?></td></tr>
                <tr><td style="font-weight:600;">电子邮箱</td><td><?php echo e($user['email'] ?: '无'); ?></td></tr>
                <tr><td style="font-weight:600;">角色</td><td><span class="badge badge-green"><?php echo e($user['role']); ?></span></td></tr>
                <tr><td style="font-weight:600;">简介</td><td><?php echo e($user['bio'] ?: '无'); ?></td></tr>
                <tr><td style="font-weight:600;">注册时间</td><td><?php echo e($user['created_at']); ?></td></tr>
            </tbody>
        </table>
    </div>

    <!-- 通知设置 -->
    <div class="profile-panel" id="panel-notify" style="display:none;">
        <form method="post" action="">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="save_notify">
            <p class="hint" style="margin-bottom:12px;">选择你希望收到通知的场景，关闭后系统不再提醒。</p>
            <div class="notify-list">
                <?php foreach ($notifyOptions as $key => $label): ?>
                    <label class="notify-row">
                        <span class="notify-label"><?php echo e($label); ?></span>
                        <span class="switch">
                            <input type="checkbox" name="notify[<?php echo e($key); ?>]" value="1" <?php echo $notifySettings[$key] === '1' ? 'checked' : ''; ?>>
                            <span class="switch-track"></span>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
            <div style="margin-top:16px;">
                <button type="submit" class="btn btn-primary">保存通知设置</button>
            </div>
        </form>
    </div>

    <!-- 登录设备 -->
    <div class="profile-panel" id="panel-devices" style="display:none;">
        <?php if ($sessions): ?>
            <div class="device-list">
                <?php foreach ($sessions as $s): ?>
                    <?php $isCurrent = $s['session_id'] === session_id(); ?>
                    <div class="device-row">
                        <div class="device-info">
                            <div class="device-name">
                                <?php echo e(wp_device_label((string)$s['user_agent'])); ?>
                                <?php if ($isCurrent): ?><span class="badge badge-green">当前设备</span><?php endif; ?>
                            </div>
                            <div class="device-meta">
                                IP <?php echo e($s['ip'] ?: '未知'); ?> · 最近活跃 <?php echo e($s['last_seen_at']); ?>
                                <?php if (!empty($s['created_at'])): ?>· 登录于 <?php echo e($s['created_at']); ?><?php endif; ?>
                            </div>
                        </div>
                        <?php if (!$isCurrent): ?>
                            <form method="post" action="" onsubmit="return wp_confirm('撤销后该设备需要重新登录，确定？')">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="revoke_session">
                                <input type="hidden" name="session_id" value="<?php echo (int)$s['id']; ?>">
                                <button type="submit" class="btn btn-sm btn-secondary">撤销登录</button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty"><p>暂无登录设备记录。</p></div>
        <?php endif; ?>
    </div>

    <!-- 通知列表 -->
    <div class="profile-panel" id="panel-feed" style="display:none;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
            <span class="hint">最近的网站通知（如异地登录提醒）</span>
            <?php if ($unreadCount > 0): ?>
            <form method="post" action="" style="margin:0;">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="mark_all_read">
                <button type="submit" class="btn btn-sm btn-secondary">全部标记已读</button>
            </form>
            <?php endif; ?>
        </div>
        <?php if ($notifications): ?>
            <div class="notify-feed">
                <?php foreach ($notifications as $n): ?>
                    <div class="notify-feed-item <?php echo empty($n['is_read']) ? 'unread' : ''; ?>">
                        <div class="notify-feed-title">
                            <?php if (empty($n['is_read'])): ?><span class="status-dot dot-blue"></span><?php endif; ?>
                            <?php echo e($n['title']); ?>
                            <span class="notify-feed-time"><?php echo e($n['created_at']); ?></span>
                        </div>
                        <?php if (!empty($n['content'])): ?><div class="notify-feed-content"><?php echo e($n['content']); ?></div><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty"><p>暂无通知。</p></div>
        <?php endif; ?>
    </div>

    <!-- 安全 -->
    <div class="profile-panel" id="panel-security" style="display:none;">
        <div class="sec-card" id="security">
            <div class="sec-card-head">
                <div>
                    <div class="sec-card-title">双重认证（验证器 App）</div>
                    <div class="sec-card-desc">开启后登录后台需要额外输入验证器 App 生成的 6 位动态码。</div>
                </div>
                <span class="badge <?php echo $twoFactor['enabled'] ? 'badge-green' : 'badge-gray'; ?>"><?php echo $twoFactor['enabled'] ? '已开启' : '未开启'; ?></span>
            </div>
            <?php if ($twoFactorSetup !== null && empty($twoFactor['enabled'])): ?>
                <div class="sec-secret">
                    <span class="hint" style="margin:0;">密钥</span>
                    <code><?php echo e(chunk_split($twoFactorSetup['secret'], 4, ' ')); ?></code>
                    <button type="button" class="btn btn-sm btn-secondary" data-copy="<?php echo e($twoFactorSetup['secret']); ?>" onclick="wp_copy_text(this.getAttribute('data-copy'))">复制</button>
                </div>
                <div class="sec-qr">
                    <div class="sec-qr-box" id="wp-totp-qr" data-uri="<?php echo e($twoFactorSetup['uri']); ?>"></div>
                    <div class="hint" style="margin:0;">用验证器 App 扫描二维码即可添加，扫码失败再手动输入上面的密钥。</div>
                </div>
                <script src="<?php echo url('admin/assets/js/qrcode.js'); ?>"></script>
                <script>
                (function () {
                    var box = document.getElementById('wp-totp-qr');
                    if (!box || typeof qrcode !== 'function') { return; }
                    var qr = qrcode(0, 'M');
                    qr.addData(box.getAttribute('data-uri'));
                    qr.make();
                    box.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 0 });
                })();
                </script>
                <p class="hint" style="margin-top:8px;">在验证器 App 中扫码或手动输入密钥后，输入 App 显示的 6 位动态码完成绑定。</p>
                <form method="post" action="" class="sec-inline-form">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="2fa_confirm">
                    <input type="text" name="code" placeholder="6 位动态码" inputmode="numeric" autocomplete="one-time-code" required>
                    <button type="submit" class="btn btn-sm btn-primary">完成绑定</button>
                </form>
            <?php elseif ($twoFactor['enabled']): ?>
                <p class="sec-card-desc">恢复码剩余 <b><?php echo (int)$twoFactor['recovery']; ?></b> 个，每个只能使用一次。</p>
                <div class="sec-actions">
                    <button type="button" class="btn btn-sm btn-secondary" onclick="wp_toggle_panel('2fa-recovery-box')">重新生成恢复码</button>
                    <button type="button" class="btn btn-sm btn-secondary" onclick="wp_toggle_panel('2fa-disable-box')">关闭双重认证</button>
                </div>
                <form method="post" action="" class="sec-inline-form" id="2fa-recovery-box" style="display:none;">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="2fa_recovery">
                    <input type="text" name="code" placeholder="动态码" inputmode="numeric" autocomplete="one-time-code" required>
                    <button type="submit" class="btn btn-sm btn-primary" onclick="return wp_confirm('重新生成后旧恢复码将全部失效，确定继续？')">确认生成</button>
                </form>
                <form method="post" action="" class="sec-inline-form" id="2fa-disable-box" style="display:none;">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="2fa_disable">
                    <input type="text" name="code" placeholder="动态码或恢复码" autocomplete="one-time-code" required>
                    <button type="submit" class="btn btn-sm btn-danger" onclick="return wp_confirm('关闭后登录将不再需要动态码，确定关闭？')">确认关闭</button>
                </form>
            <?php else: ?>
                <p class="sec-card-desc">推荐使用 1Password、Google 身份验证器、Microsoft Authenticator 等 App。绑定后请妥善保存恢复码，避免设备丢失无法登录。</p>
                <div class="sec-actions">
                    <form method="post" action="" style="margin:0;">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="2fa_begin">
                        <button type="submit" class="btn btn-sm btn-primary">开始绑定</button>
                    </form>
                </div>
            <?php endif; ?>
        </div>

        <?php if (!empty($newRecoveryCodes) && is_array($newRecoveryCodes)): ?>
        <div class="sec-card">
            <div class="sec-card-head">
                <div class="sec-card-title">备用恢复码</div>
            </div>
            <p class="sec-card-desc">请立即抄写或保存到密码管理器。每个恢复码只能使用一次，离开页面后不再显示。</p>
            <div class="sec-codes">
                <?php foreach ($newRecoveryCodes as $recoveryCode): ?>
                    <code><?php echo e($recoveryCode); ?></code>
                <?php endforeach; ?>
            </div>
            <div class="sec-actions">
                <button type="button" class="btn btn-sm btn-secondary" data-copy="<?php echo e(implode(' ', $newRecoveryCodes)); ?>" onclick="wp_copy_text(this.getAttribute('data-copy'))">复制全部</button>
            </div>
        </div>
        <?php endif; ?>

        <div class="sec-card">
            <div class="sec-card-head">
                <div>
                    <div class="sec-card-title">敏感操作二次验证</div>
                    <div class="sec-card-desc">删除文章、页面、用户、草稿等操作前需要重新输入动态码，需先开启双重认证。</div>
                </div>
                <span class="badge <?php echo $twoFactor['enabled'] && $twoFactor['sensitive'] ? 'badge-green' : 'badge-gray'; ?>"><?php echo $twoFactor['enabled'] && $twoFactor['sensitive'] ? '已开启' : '未开启'; ?></span>
            </div>
            <form method="post" action="">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="2fa_sensitive">
                <label class="notify-row" style="border-bottom:none;">
                    <span class="notify-label">敏感操作需要动态码验证</span>
                    <span class="switch">
                        <input type="checkbox" name="sensitive_verify" value="1" <?php echo $twoFactor['sensitive'] ? 'checked' : ''; ?>>
                        <span class="switch-track"></span>
                    </span>
                </label>
                <div class="sec-actions" style="margin-top:4px;">
                    <button type="submit" class="btn btn-sm btn-primary">保存</button>
                </div>
            </form>
        </div>

        <div class="sec-card">
            <div class="sec-card-head">
                <div>
                    <div class="sec-card-title">通行密钥</div>
                    <div class="sec-card-desc">用指纹、面容或设备 PIN 直接登录后台，无需输入账号密码；密钥仅保存在本机。</div>
                </div>
                <span class="badge <?php echo $passkeys ? 'badge-green' : 'badge-gray'; ?>"><?php echo $passkeys ? count($passkeys) . ' 个' : '未绑定'; ?></span>
            </div>
            <?php if ($passkeys): ?>
            <div class="device-list" style="margin-top:12px;">
                <?php foreach ($passkeys as $pk): ?>
                <div class="device-row">
                    <div>
                        <div class="device-name"><?php echo e($pk['label'] !== '' ? $pk['label'] : '通行密钥'); ?></div>
                        <div class="hint" style="margin:2px 0 0;">创建于 <?php echo e((string)$pk['created_at']); ?><?php echo !empty($pk['last_used_at']) ? ' · 最近使用 ' . e((string)$pk['last_used_at']) : ''; ?></div>
                    </div>
                    <form method="post" action="" style="margin:0;">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="passkey_delete">
                        <input type="hidden" name="id" value="<?php echo (int)$pk['id']; ?>">
                        <button type="submit" class="btn btn-sm btn-danger" onclick="return wp_confirm('解绑该通行密钥？解绑后只能改用密码登录。')">解绑</button>
                    </form>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <div class="sec-actions">
                <button type="button" class="btn btn-sm btn-primary" onclick="wp_passkey_add(this)">添加通行密钥</button>
            </div>
            <p class="hint" id="passkey-hint" style="margin-top:8px; display:none;"></p>
        </div>

        <form method="post" action="">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="save_security">
            <p class="hint" style="margin-bottom:12px;">管理账号安全相关选项，修改后立即生效。</p>
            <div class="notify-list">
                <label class="notify-row">
                    <span class="notify-label">
                        无操作自动退出
                        <span class="hint" style="display:block; font-weight:normal; margin-top:2px;">
                            开启后，连续
                            <input type="number" name="idle_minutes" value="<?php echo (int)$securitySettings['idle_minutes']; ?>" min="5" max="1440" style="width:64px; height:28px; display:inline-block; padding:0 8px; border-radius:0; border:1px solid #d9d9d9; vertical-align:middle;">
                            分钟没有任何操作，将自动退出登录。
                        </span>
                    </span>
                    <span class="switch">
                        <input type="checkbox" name="idle_logout_enabled" value="1" <?php echo !empty($securitySettings['idle_logout_enabled']) ? 'checked' : ''; ?>>
                        <span class="switch-track"></span>
                    </span>
                </label>
                <label class="notify-row">
                    <span class="notify-label">
                        异地登录提醒
                        <span class="hint" style="display:block; font-weight:normal; margin-top:2px;">检测到新 IP 登录时，在「通知」中推送一条安全提醒。</span>
                    </span>
                    <span class="switch">
                        <input type="checkbox" name="login_notify" value="1" <?php echo !empty($securitySettings['login_notify']) ? 'checked' : ''; ?>>
                        <span class="switch-track"></span>
                    </span>
                </label>
            </div>
            <div style="margin-top:16px; display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
                <button type="submit" class="btn btn-primary">保存安全设置</button>
                <button type="button" class="btn btn-secondary" onclick="wp_open_edit_profile()">修改密码</button>
            </div>
        </form>
    </div>

    <!-- 我的订单 -->
    <div class="profile-panel" id="panel-orders" style="display:none;">
        <?php if ($myOrders): ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>订单号</th><th>商品</th><th>金额</th><th>状态</th><th>下单时间</th><th>操作</th></tr></thead>
                <tbody>
                <?php foreach ($myOrders as $o): ?>
                    <?php
                    $orderPayload = [
                        'order_no'   => $o['order_no'],
                        'title'      => $o['product_title'],
                        'quantity'   => (int)$o['quantity'],
                        'amount'     => number_format((float)$o['amount'], 2, '.', ''),
                        'status'     => StoreOrder::label($o['status']),
                        'created_at' => $o['created_at'],
                        'address'    => (string)($o['address_snapshot'] ?? ''),
                        'trade_no'   => (string)($o['trade_no'] ?? ''),
                        'note'       => (string)($o['buyer_note'] ?? ''),
                        'discount'   => number_format((float)$o['discount_amount'], 2, '.', ''),
                    ];
                    $deliveryPayload = [
                        'order_no'    => $o['order_no'],
                        'title'       => $o['product_title'],
                        'text'        => (string)($o['delivery_text'] ?? ''),
                        'file'        => (string)($o['delivery_file'] ?? ''),
                        'carrier'     => (string)($o['carrier'] ?? ''),
                        'tracking_no' => (string)($o['tracking_no'] ?? ''),
                        'logistics'   => trim((string)($o['carrier'] ?? '') . (string)($o['tracking_no'] ?? '')) !== '',
                        'shipped_at'  => (string)($o['shipped_at'] ?? ''),
                        'expires_at'  => (string)($o['expires_at'] ?? ''),
                        'auto_renew'  => (int)($o['auto_renew'] ?? 0),
                    ];
                    ?>
                    <tr>
                        <td><code><?php echo e($o['order_no']); ?></code></td>
                        <td><?php echo e($o['product_title']); ?> × <?php echo (int)$o['quantity']; ?>
                            <?php if (!empty($o['expires_at'])): ?><br><span class="hint">订阅至 <?php echo e(substr((string)$o['expires_at'], 0, 10)); ?><?php echo !empty($o['auto_renew']) ? ' · 自动续费' : ''; ?></span><?php endif; ?>
                        </td>
                        <td>¥<?php echo number_format((float)$o['amount'], 2); ?></td>
                        <td><span class="badge <?php echo $o['status'] === 'completed' ? 'badge-green' : ($o['status'] === 'cancelled' ? 'badge-gray' : 'badge-orange'); ?>"><?php echo e(StoreOrder::label($o['status'])); ?></span></td>
                        <td><?php echo e($o['created_at']); ?></td>
                        <td class="actions">
                            <button type="button" class="btn btn-sm btn-secondary" data-order="<?php echo e(json_encode($orderPayload, JSON_UNESCAPED_UNICODE)); ?>" onclick="wp_open_order_modal(this)">详情</button>
                            <?php if (in_array($o['status'], ['shipped', 'completed'], true)): ?>
                                <?php $isNewShip = in_array((int)$o['id'], $unseenOrderIds, true); ?>
                                <button type="button" class="btn btn-sm btn-primary<?php echo $isNewShip ? ' has-dot' : ''; ?>" data-delivery="<?php echo e(json_encode($deliveryPayload, JSON_UNESCAPED_UNICODE)); ?>" onclick="wp_open_delivery_modal(this)">发货内容<?php if ($isNewShip): ?><span class="btn-dot" title="有新发货信息" aria-hidden="true"></span><?php endif; ?></button>
                                <?php $myReview = $myReviewMap[(int)$o['id']] ?? null; ?>
                                <button type="button" class="btn btn-sm btn-secondary" data-review="<?php echo e(json_encode([
                                    'order_id' => (int)$o['id'],
                                    'title'    => (string)$o['product_title'],
                                    'rating'   => (string)($myReview['rating'] ?? 'good'),
                                    'content'  => (string)($myReview['content'] ?? ''),
                                    'content_type' => (string)($myReview['content_type'] ?? 'html'),
                                ], JSON_UNESCAPED_UNICODE)); ?>" onclick="wp_open_review_modal(this)"><?php echo $myReview ? '修改评价' : '评论'; ?></button>
                            <?php endif; ?>
                            <?php if (!empty($o['auto_renew'])): ?>
                                <form method="post" action="" style="display:inline;" onsubmit="return wp_confirm('关闭后到期将不再自动扣费，确定关闭自动续费？')">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="cancel_auto_renew">
                                    <input type="hidden" name="id" value="<?php echo (int)$o['id']; ?>">
                                    <button type="submit" class="btn btn-sm btn-secondary">关闭续费</button>
                                </form>
                            <?php endif; ?>
                            <form method="post" action="" style="display:inline;" onsubmit="return wp_confirm('删除后订单会移入回收站，确定删除？')">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="delete_order">
                                <input type="hidden" name="id" value="<?php echo (int)$o['id']; ?>">
                                <button type="submit" class="btn btn-sm btn-danger">删除</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
            <div class="empty"><p>还没有订单。</p></div>
        <?php endif; ?>
    </div>

    <!-- 优惠券 -->
    <div class="profile-panel" id="panel-coupons" style="display:none;">
        <?php if ($availableCoupons): ?>
        <div class="coupon-grid">
            <?php foreach ($availableCoupons as $cp): ?>
                <div class="coupon-card">
                    <div class="coupon-value">
                        <?php if ($cp['type'] === 'percent'): ?>
                            减 <?php echo e(rtrim(rtrim((string)$cp['value'], '0'), '.')); ?>%
                        <?php else: ?>
                            ¥<?php echo number_format((float)$cp['value'], 2); ?>
                        <?php endif; ?>
                    </div>
                    <div class="coupon-info">
                        <div class="coupon-code"><?php echo e($cp['code']); ?></div>
                        <div class="coupon-meta">满 ¥<?php echo number_format((float)$cp['min_amount'], 2); ?> 可用<?php echo $cp['expires_at'] ? ' · ' . e(substr((string)$cp['expires_at'], 0, 10)) . ' 到期' : ''; ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="hint" style="margin-top:10px;">下单时在「优惠券码」输入框中填写券码即可使用。</div>
        <?php else: ?>
            <div class="empty"><p>暂无可领取的优惠券。</p></div>
        <?php endif; ?>
    </div>

    <!-- 收货地址 -->
    <div class="profile-panel" id="panel-addresses" style="display:none;">
        <?php if ($myAddresses): ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>收货人</th><th>电话</th><th>邮箱</th><th>地区</th><th>详细地址</th><th>操作</th></tr></thead>
                <tbody>
                <?php foreach ($myAddresses as $a): ?>
                    <tr>
                        <td><?php echo e($a['name']); ?><?php if ((int)$a['is_default'] === 1): ?> <span class="badge badge-green">默认</span><?php endif; ?></td>
                        <td><?php echo e($a['phone']); ?></td>
                        <td><?php echo e($a['email'] ?? '') ?: '—'; ?></td>
                        <td><?php echo e($a['region']); ?></td>
                        <td><?php echo e($a['detail']); ?></td>
                        <td>
                            <form method="post" action="" style="display:inline;" onsubmit="return wp_confirm('删除该地址？')">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="delete_address">
                                <input type="hidden" name="id" value="<?php echo $a['id']; ?>">
                                <button type="submit" class="btn btn-sm btn-danger">删除</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
            <div class="empty"><p>还没有收货地址。</p></div>
        <?php endif; ?>
    </div>

    <!-- 新建地址 -->
    <div class="modal-overlay" id="address-modal" style="display:none;">
        <div class="modal" style="width:520px;">
            <div class="modal-header">
                <span class="card-title">新建地址</span>
                <button type="button" class="modal-close" onclick="wp_close_modal('address-modal')">×</button>
            </div>
            <form method="post" action="">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="add_address">
                <div class="modal-body">
                    <div class="form-row">
                        <div class="form-group"><label>收货人</label><input type="text" name="name" required></div>
                        <div class="form-group"><label>电话</label><input type="text" name="phone"></div>
                    </div>
                    <div class="form-row">
                        <div class="form-group"><label>邮箱账号</label><input type="email" name="email" placeholder="用于接收自动发货内容"></div>
                    </div>
                    <div class="form-group"><label>地区</label><input type="text" name="region" placeholder="省 / 市 / 区"></div>
                    <div class="form-group"><label>详细地址</label><input type="text" name="detail"></div>
                    <div class="form-group"><label class="switch-field"><span class="switch-field-label">设为默认地址</span><span class="switch"><input type="checkbox" name="is_default" value="1"><span class="switch-track"></span></span></label></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="wp_close_modal('address-modal')">取消</button>
                    <button type="submit" class="btn btn-primary">添加地址</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 售后 -->
    <div class="profile-panel" id="panel-aftersales" style="display:none;">
        <?php if ($myTickets): ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>订单号</th><th>商品</th><th>问题描述</th><th>状态</th><th>提交时间</th><th>操作</th></tr></thead>
                <tbody>
                <?php foreach ($myTickets as $t): ?>
                    <tr>
                        <td><a href="<?php echo url('admin/index.php?page=profile&open_aftersale=' . $t['id']); ?>"><code><?php echo e($t['order_no']); ?></code></a></td>
                        <td><?php echo e($t['product_title']); ?></td>
                        <td style="max-width:320px; white-space:pre-wrap;"><?php echo e($t['content']); ?></td>
                        <td><span class="badge <?php echo StoreAftersale::STATUS_BADGES[$t['status']] ?? 'badge-gray'; ?>"><?php echo e(StoreAftersale::label($t['status'])); ?></span></td>
                        <td><?php echo e($t['created_at']); ?></td>
                        <td class="actions"><a href="<?php echo url('admin/index.php?page=profile&open_aftersale=' . $t['id']); ?>" class="btn btn-sm btn-secondary">详情</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
            <div class="empty"><p>还没有售后工单。</p></div>
        <?php endif; ?>
    </div>

    <?php if ($walletEnabled): ?>
    <!-- 虚拟货币 -->
    <div class="profile-panel" id="panel-wallet" style="display:none;">
        <?php
        $walletMethods = [];
        if ($walletAlipayQr !== '') { $walletMethods['alipay'] = '支付宝收款码'; }
        if ($walletWechatQr !== '') { $walletMethods['wechat'] = '微信收款码'; }
        $walletDefaultMethod = (string)array_key_first($walletMethods);
        ?>
        <div class="wallet-summary">
            <div class="wallet-summary-main">
                <div class="wallet-summary-label">虚拟货币余额（<?php echo e($walletCurrency['name']); ?>）</div>
                <div class="wallet-summary-value"><?php echo e(Wallet::format($walletBalance)); ?></div>
                <div class="wallet-summary-tip">
                    <?php if ($walletCurrency['code'] !== 'CNY'): ?>按 1 元 = <?php echo e(rtrim(rtrim(number_format($walletCurrency['rate'], 4, '.', ''), '0'), '.')); ?> <?php echo e($walletCurrency['name']); ?> 展示；<?php endif; ?>
                    下单时选择「虚拟货币」可直接扣款并自动发货<?php if ($walletDiscountPercent > 0): ?>，当前虚拟货币支付立减 <?php echo e(rtrim(rtrim(number_format($walletDiscountPercent, 2, '.', ''), '0'), '.')); ?>%<?php endif; ?>。
                    <?php if ($walletPendingRefund > 0): ?><br>待处理退款 <?php echo e(Wallet::format($walletPendingRefund)); ?>，处理完成前不可重复申请。<?php endif; ?>
                </div>
            </div>
            <div class="wallet-summary-actions">
                <?php if ($walletRefundEnabled): ?>
                <button type="button" class="btn btn-secondary" onclick="wp_wallet_open_panel('wallet-refund-box')">退款</button>
                <?php endif; ?>
                <button type="button" class="btn btn-primary" onclick="wp_wallet_start_recharge()">充值</button>
            </div>
        </div>

        <div class="wp-agreement-overlay" id="wallet-recharge-box" style="display:none;" onclick="wp_wallet_overlay_click(event, 'wallet-recharge-box')">
            <div class="wp-agreement-card">
                <div class="wp-agreement-head">
                    <span class="card-title">充值虚拟货币</span>
                    <button type="button" class="modal-close" onclick="wp_wallet_close_panel('wallet-recharge-box')">×</button>
                </div>
                <div class="wp-agreement-body">
            <?php if ($walletNote !== ''): ?><p class="hint"><?php echo nl2br(e($walletNote)); ?></p><?php endif; ?>
            <?php if (!$walletMethods): ?>
                <div class="empty"><p>站长还没有配置收款码，暂时无法自助充值，请直接联系站长。</p></div>
            <?php else: ?>
            <form method="post" action="" class="wallet-form" onsubmit="return wp_wallet_recharge_submit(this)">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="wallet_recharge">
                <div class="form-row">
                    <div class="form-group">
                        <label>充值金额（元）</label>
                        <input type="number" name="amount" min="<?php echo e(number_format($walletMinRecharge, 2, '.', '')); ?>" step="0.01" placeholder="例如 100" required>
                        <div class="hint" style="margin-top:4px;">最低充值 ¥<?php echo number_format($walletMinRecharge, 2); ?>。<?php if ($walletCurrency['code'] !== 'CNY'): ?>余额按所设币种显示。<?php endif; ?></div>
                    </div>
                    <div class="form-group">
                        <label>支付方式</label>
                        <div class="wp-select"><select name="method" onchange="wp_wallet_pick_method(this.value)">
                            <?php foreach ($walletMethods as $methodKey => $methodLabel): ?>
                                <option value="<?php echo e($methodKey); ?>"><?php echo e($methodLabel); ?></option>
                            <?php endforeach; ?>
                        </select></div>
                    </div>
                </div>
                <div class="wallet-qr-list">
                    <?php if ($walletAlipayQr !== ''): ?>
                        <figure class="wallet-qr-item" data-method="alipay" style="<?php echo $walletDefaultMethod === 'alipay' ? '' : 'display:none;'; ?>">
                            <img src="<?php echo e(url($walletAlipayQr)); ?>" alt="支付宝收款码">
                            <figcaption>支付宝收款码</figcaption>
                        </figure>
                    <?php endif; ?>
                    <?php if ($walletWechatQr !== ''): ?>
                        <figure class="wallet-qr-item" data-method="wechat" style="<?php echo $walletDefaultMethod === 'wechat' ? '' : 'display:none;'; ?>">
                            <img src="<?php echo e(url($walletWechatQr)); ?>" alt="微信收款码">
                            <figcaption>微信收款码</figcaption>
                        </figure>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label>支付订单号</label>
                    <input type="text" name="payer_order_no" placeholder="填写付款凭证里的订单号，可只填后 6 位" required>
                </div>
                <button type="submit" class="btn btn-primary">提交充值申请</button>
                <p class="hint" style="margin-top:8px;">提交后需要站长核实到账，确认后金额自动加到余额。充值即表示同意《虚拟货币使用协议》，虚拟货币仅可用于消费本站内容。</p>
            </form>
            <?php endif; ?>
                </div>
            </div>
        </div>

        <?php if ($walletRefundEnabled): ?>
        <div class="wp-agreement-overlay" id="wallet-refund-box" style="display:none;" onclick="wp_wallet_overlay_click(event, 'wallet-refund-box')">
            <div class="wp-agreement-card">
                <div class="wp-agreement-head">
                    <span class="card-title">申请退款</span>
                    <button type="button" class="modal-close" onclick="wp_wallet_close_panel('wallet-refund-box')">×</button>
                </div>
                <div class="wp-agreement-body">
            <p class="hint">
                可退余额 <?php echo e(Wallet::format($walletRefundable)); ?>。
                <?php if ($walletRefundFee['enabled']): ?>按 <?php echo e(rtrim(rtrim(number_format($walletRefundFee['rate'], 2, '.', ''), '0'), '.')); ?>% 收取手续费，<?php endif; ?>
                审核通过后从余额扣减，并按你填写的账号原路退回。
            </p>
            <?php if ($walletRefundable <= 0): ?>
                <div class="empty"><p>当前没有可退款余额。</p></div>
            <?php else: ?>
            <form method="post" action="" class="wallet-form" id="wallet-refund-form" onsubmit="return wp_wallet_refund_submit()">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="wallet_refund">
                <div class="form-row">
                    <div class="form-group">
                        <label>退款金额（元）</label>
                        <input type="number" name="amount" id="wallet-refund-amount" min="0.01" max="<?php echo e(number_format($walletRefundable, 2, '.', '')); ?>" step="0.01" placeholder="例如 100" required oninput="wp_wallet_refund_calc()">
                        <div class="hint" style="margin-top:4px;">最多可退 <?php echo e(Wallet::format($walletRefundable)); ?>。</div>
                    </div>
                    <div class="form-group">
                        <label>收款方式</label>
                        <div class="wp-select"><select name="method">
                            <?php foreach (StoreRefund::METHOD_LABELS as $refundMethodKey => $refundMethodLabel): ?>
                                <option value="<?php echo e($refundMethodKey); ?>"><?php echo e($refundMethodLabel); ?></option>
                            <?php endforeach; ?>
                        </select></div>
                    </div>
                </div>
                <div class="form-group">
                    <label>收款账号</label>
                    <input type="text" name="account" placeholder="支付宝 / 微信号或银行卡号（含开户人姓名）" required>
                </div>
                <div class="form-group">
                    <label>退款说明（可选）</label>
                    <input type="text" name="reason" placeholder="例如：充值后未使用，申请退回">
                </div>
                <div class="wallet-refund-fee" id="wallet-refund-fee"
                     data-fee-enabled="<?php echo $walletRefundFee['enabled'] ? '1' : '0'; ?>"
                     data-fee-rate="<?php echo e((string)$walletRefundFee['rate']); ?>">
                    手续费 ¥0.00，实退 ¥0.00
                </div>
                <button type="submit" class="btn btn-primary">提交退款申请</button>
                <p class="hint" style="margin-top:8px;">提交后由站长审核并打款；审核通过时余额会被扣除，手续费由本站收取。</p>
            </form>
            <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <h3 class="wallet-section-title">充值记录</h3>
        <?php if ($myRecharges): ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>申请号</th><th>金额</th><th>支付方式</th><th>支付订单号</th><th>状态</th><th>提交时间</th></tr></thead>
                <tbody>
                <?php foreach ($myRecharges as $rc): ?>
                    <tr>
                        <td><code><?php echo e($rc['recharge_no']); ?></code></td>
                        <td>¥<?php echo number_format((float)$rc['amount'], 2); ?></td>
                        <td><?php echo e(StoreRecharge::methodLabel((string)$rc['method'])); ?></td>
                        <td><code style="font-size:11px;"><?php echo e($rc['payer_order_no'] ?: '—'); ?></code></td>
                        <td><span class="badge <?php echo StoreRecharge::STATUS_BADGES[$rc['status']] ?? 'badge-gray'; ?>"><?php echo e(StoreRecharge::label((string)$rc['status'])); ?></span></td>
                        <td><?php echo e($rc['created_at']); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
            <div class="empty"><p>还没有充值记录。</p></div>
        <?php endif; ?>

        <?php if ($myRefunds): ?>
        <h3 class="wallet-section-title">退款记录</h3>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>申请号</th><th>退款金额</th><th>手续费</th><th>实退</th><th>收款方式</th><th>状态</th><th>提交时间</th><th>备注</th></tr></thead>
                <tbody>
                <?php foreach ($myRefunds as $rf): ?>
                    <tr>
                        <td><code><?php echo e($rf['refund_no']); ?></code></td>
                        <td><?php echo e(Wallet::format((float)$rf['amount'])); ?></td>
                        <td><?php echo e(Wallet::format((float)$rf['fee'])); ?></td>
                        <td style="font-weight:600;"><?php echo e(Wallet::format((float)$rf['net_amount'])); ?></td>
                        <td><?php echo e(StoreRefund::methodLabel((string)$rf['method'])); ?></td>
                        <td><span class="badge <?php echo StoreRefund::STATUS_BADGES[$rf['status']] ?? 'badge-gray'; ?>"><?php echo e(StoreRefund::label((string)$rf['status'])); ?></span></td>
                        <td><?php echo e($rf['created_at']); ?></td>
                        <td><?php echo e($rf['admin_note'] ?: '—'); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <h3 class="wallet-section-title">余额变动</h3>
        <?php if ($walletLogs): ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>时间</th><th>类型</th><th>变动</th><th>变动后余额</th><th>备注</th></tr></thead>
                <tbody>
                <?php foreach ($walletLogs as $log): ?>
                    <tr>
                        <td><?php echo e($log['created_at']); ?></td>
                        <td><span class="badge <?php echo $log['type'] === 'recharge' ? 'badge-green' : ($log['type'] === 'consume' ? 'badge-orange' : 'badge-gray'); ?>"><?php echo e(Wallet::label((string)$log['type'])); ?></span></td>
                        <td style="font-weight:600; color:<?php echo (float)$log['amount'] >= 0 ? '#1a7f37' : '#c0392b'; ?>;">
                            <?php echo ((float)$log['amount'] >= 0 ? '+' : '−') . '¥' . number_format(abs((float)$log['amount']), 2); ?>
                        </td>
                        <td>¥<?php echo number_format((float)$log['balance_after'], 2); ?></td>
                        <td><?php echo e($log['remark'] ?: '—'); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
            <div class="empty"><p>还没有余额变动记录。</p></div>
        <?php endif; ?>

        <?php if ($walletAgreement['freq'] !== 'never'): ?>
        <div class="wp-agreement-overlay" id="wallet-agreement-modal" style="display:none;"
             data-freq="<?php echo e($walletAgreement['freq']); ?>"
             data-version="<?php echo e(substr(md5($walletAgreement['text']), 0, 12)); ?>">
            <div class="wp-agreement-card">
                <div class="wp-agreement-head">
                    <span class="card-title">虚拟货币使用协议</span>
                    <button type="button" class="modal-close" onclick="wp_wallet_agreement_close()">×</button>
                </div>
                <div class="wp-agreement-body"><?php echo $walletAgreement['html']; ?></div>
                <div class="wp-agreement-foot">
                    <button type="button" class="btn btn-secondary" onclick="wp_wallet_agreement_close()">取消</button>
                    <button type="button" class="btn btn-primary" onclick="wp_wallet_agreement_accept()">我已知晓</button>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- 新建工单 -->
    <div class="modal-overlay" id="aftersale-modal" style="display:none;">
        <div class="modal" style="width:520px;">
            <div class="modal-header">
                <span class="card-title">新建工单</span>
                <button type="button" class="modal-close" onclick="wp_close_modal('aftersale-modal')">×</button>
            </div>
            <form method="post" action="">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="add_aftersale">
                <div class="modal-body">
                    <div class="form-group">
                        <label>选择订单</label>
                        <div class="wp-select"><select name="order_id" required>
                            <option value="0">请选择订单</option>
                            <?php foreach ($myOrders as $o): ?>
                                <option value="<?php echo (int)$o['id']; ?>"><?php echo e($o['order_no'] . ' · ' . $o['product_title']); ?></option>
                            <?php endforeach; ?>
                        </select></div>
                    </div>
                    <div class="form-group">
                        <label>问题描述</label>
                        <textarea name="content" rows="4" placeholder="请描述遇到的问题，例如：发货内容无法查看、需要更换绑定信息等" required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="wp_close_modal('aftersale-modal')">取消</button>
                    <button type="submit" class="btn btn-primary">提交售后申请</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- 订单详情面板 -->
<div class="modal-overlay" id="order-detail-modal" style="display:none;">
    <div class="modal wp-modal-2" style="width:520px;">
        <div class="modal-header">
            <span class="card-title">订单详情</span>
            <button type="button" class="modal-close" onclick="wp_close_modal('order-detail-modal')">×</button>
        </div>
        <div class="modal-body" id="order-detail-body"></div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="wp_close_modal('order-detail-modal')">关闭</button>
        </div>
    </div>
</div>

<!-- 发货内容面板（大面板，支持长文本与物流详情） -->
<div class="wp-detail-overlay" id="delivery-modal" style="display:none;" onclick="if(event.target===this){wp_close_delivery_modal()}">
    <div class="wp-detail-panel">
        <div class="wp-detail-head">
            <div class="wp-detail-title">发货内容</div>
            <div class="wp-detail-head-actions">
                <button type="button" class="modal-close" onclick="wp_close_delivery_modal()" aria-label="关闭">×</button>
            </div>
        </div>
        <div class="wp-detail-body" style="grid-template-columns:1fr;">
            <div class="wp-detail-main" id="delivery-modal-body" style="padding:22px 26px; overflow-y:auto;"></div>
        </div>
    </div>
</div>

<!-- 商品评价面板（好评 / 差评 + 文章编辑器） -->
<div class="wp-detail-overlay" id="review-modal" style="display:none;" onclick="if(event.target===this){wp_close_review_modal()}">
    <div class="wp-detail-panel">
        <div class="wp-detail-head">
            <div class="wp-detail-title">商品评价</div>
            <div class="wp-detail-head-actions">
                <button type="button" class="modal-close" onclick="wp_close_review_modal()" aria-label="关闭">×</button>
            </div>
        </div>
        <div class="wp-detail-body" style="grid-template-columns:1fr;">
            <div class="wp-detail-main" style="padding:22px 26px; overflow-y:auto;">
                <form method="post" action="<?php echo url('store/review'); ?>" onsubmit="return wp_review_sync()">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="order_id" id="review-order-id" value="0">
                    <input type="hidden" name="content" id="post-content">
                    <input type="hidden" name="content_type" id="post-content-type" value="html">
                    <div class="hint" id="review-order-hint" style="margin-bottom:14px;"></div>
                    <div class="form-group">
                        <label>评价</label>
                        <div class="review-rating-picker">
                            <label class="review-rating-opt"><input type="radio" name="rating" value="good" checked> <span>好评</span></label>
                            <label class="review-rating-opt"><input type="radio" name="rating" value="bad"> <span>差评</span></label>
                        </div>
                    </div>
                    <div class="form-group">
                        <div class="wp-field-head">
                            <label style="margin:0;">评价内容</label>
                            <span class="hint" style="margin:0;">支持排版、图片</span>
                        </div>
                        <?php
                        $esContent = '';
                        $esMode = 'rich';
                        include WP_ADMIN . '/includes/editor_shell.php';
                        ?>
                    </div>
                    <div style="display:flex; gap:8px; margin-top:14px;">
                        <button type="submit" class="btn btn-primary">提交评价</button>
                        <button type="button" class="btn btn-secondary" onclick="wp_close_review_modal()">取消</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php include WP_ADMIN . '/includes/editor_modals.php'; ?>

<?php if ($openAftersale): ?>
<!-- 售后详情面板 -->
<div class="modal-overlay" id="aftersale-detail-modal">
    <div class="wp-detail-overlay" onclick="if(event.target===this){location.href='<?php echo url('admin/index.php?page=profile#panel-aftersales'); ?>'}">
        <div class="wp-detail-panel">
            <div class="wp-detail-head">
                <div class="wp-detail-title">
                    售后详情
                    <code><?php echo e($openAftersale['order_no']); ?></code>
                    <span class="badge <?php echo StoreAftersale::STATUS_BADGES[$openAftersale['status']] ?? 'badge-gray'; ?>"><?php echo e(StoreAftersale::label($openAftersale['status'])); ?></span>
                </div>
                <div class="wp-detail-head-actions">
                    <a href="<?php echo url('admin/index.php?page=profile#panel-aftersales'); ?>" class="modal-close" aria-label="关闭">×</a>
                </div>
            </div>
            <div class="wp-detail-body">
                <aside class="wp-detail-side">
                    <table class="data-table">
                        <tbody>
                            <tr><td style="width:84px; font-weight:600;">订单号</td><td><code><?php echo e($openAftersale['order_no']); ?></code></td></tr>
                            <tr><td style="font-weight:600;">商品</td><td><?php echo e($openAftersale['product_title']); ?></td></tr>
                            <tr><td style="font-weight:600;">提交时间</td><td><?php echo e($openAftersale['created_at']); ?></td></tr>
                            <tr><td style="font-weight:600;">问题描述</td><td style="white-space:pre-wrap;"><?php echo e($openAftersale['content']); ?></td></tr>
                        </tbody>
                    </table>
                </aside>

                <section class="wp-detail-main">
                    <?php
                    $asMessages = array_values(array_filter($openAftersaleLogs, fn($l) => ($l['type'] ?? 'message') !== 'progress'));
                    $asProgress = array_values(array_filter($openAftersaleLogs, fn($l) => ($l['type'] ?? '') === 'progress'));
                    ?>
                    <?php if ($asProgress): ?>
                        <h4 class="as-section-title">处理进度</h4>
                        <div class="as-timeline" style="margin-bottom:14px;">
                            <?php foreach ($asProgress as $log): ?>
                                <div class="as-timeline-item is-progress">
                                    <span class="as-dot"></span>
                                    <div class="as-log-head">
                                        <span class="as-log-author"><?php echo $log['role'] === 'admin' ? '店家' : '我'; ?></span>
                                        <span class="as-log-time"><?php echo e($log['created_at']); ?></span>
                                    </div>
                                    <div class="as-log-content"><?php echo nl2br(e($log['content'])); ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <h4 class="as-section-title">聊天记录</h4>
                    <div class="as-chat-list">
                        <?php if ($asMessages): ?>
                            <?php foreach ($asMessages as $log): ?>
                                <div class="as-chat-row <?php echo $log['role'] === 'admin' ? 'is-admin' : 'is-user'; ?>">
                                    <div class="as-chat-bubble">
                                        <div class="as-chat-meta">
                                            <?php echo $log['role'] === 'admin' ? '店家' : '我'; ?>
                                            <span><?php echo e($log['created_at']); ?></span>
                                        </div>
                                        <div class="as-chat-text"><?php echo nl2br(e($log['content'])); ?></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="hint">还没有聊天消息，发一条试试。</div>
                        <?php endif; ?>
                    </div>

                    <form method="post" action="" class="as-form as-chat-form" style="margin-top:auto; padding-top:16px;">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="add_aftersale_message">
                        <input type="hidden" name="id" value="<?php echo (int)$openAftersale['id']; ?>">
                        <div class="form-group">
                            <input type="text" name="content" placeholder="输入消息，与店家沟通" required>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm">发送</button>
                    </form>
                </section>
            </div>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var tab = document.querySelector('.profile-tabs .theme-tab[data-panel="panel-aftersales"]');
    if (tab && window.wp_switch_profile_tab) { wp_switch_profile_tab(tab); }
});
</script>
<?php endif; ?>

<div class="modal-overlay" id="edit-profile-modal" style="display:none;">
    <div class="modal" style="width:480px;">
        <div class="modal-header">
            <span class="card-title">编辑资料</span>
            <button type="button" class="modal-close" onclick="wp_close_edit_profile()">×</button>
        </div>
        <form method="post" action="" enctype="multipart/form-data">
            <div class="modal-body">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="update_profile">
                <div class="form-group">
                    <label>显示名称 *</label>
                    <input type="text" name="nickname" value="<?php echo e($user['nickname']); ?>" required>
                </div>
                <div class="form-group">
                    <label>电子邮箱</label>
                    <input type="email" name="email" value="<?php echo e($user['email']); ?>">
                </div>
                <div class="form-group">
                    <label>头像（留空用昵称首字）</label>
                    <?php $avatarValue = !empty($user['avatar']) ? url((string)$user['avatar']) : ''; ?>
                    <input type="hidden" name="avatar" id="avatar-input" value="<?php echo e($avatarValue); ?>">
                    <?php echo wp_media_field('avatar', $avatarValue, '选择头像'); ?>
                </div>
                <div class="form-group">
                    <label>简介</label>
                    <textarea name="bio" rows="3" placeholder="介绍一下自己..."><?php echo e($user['bio']); ?></textarea>
                </div>
                <div class="form-group">
                    <label>新密码（留空则不修改）</label>
                    <input type="password" name="password" placeholder="至少 6 位">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="wp_close_edit_profile()">取消</button>
                <button type="submit" class="btn btn-primary">保存</button>
            </div>
        </form>
    </div>
</div>
<?php
$content = ob_get_clean();
admin_render_content($content);