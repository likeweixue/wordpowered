<?php
/**
 * 商店 - 全局（概览 / 支付设置 / 编号设置）
 */

declare(strict_types=1);

use App\Models\Product;
use App\Models\Setting;
use App\Models\StoreOrder;
use App\Core\Csrf;
use App\Core\Serial;

$pageTitle = '商店';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        flash('error', 'CSRF 校验失败。');
    } else {
        $tab = $_POST['tab'] ?? 'overview';
        if ($tab === 'payment') {
            Setting::save([
                'store_alipay_qr'            => wp_media_value('store_alipay_qr', (string)setting('store_alipay_qr', ''), 'store'),
                'store_wechat_qr'            => wp_media_value('store_wechat_qr', (string)setting('store_wechat_qr', ''), 'store'),
                'store_pay_note'             => trim((string)($_POST['store_pay_note'] ?? '')),
                'store_pay_enabled'          => !empty($_POST['store_pay_enabled']) ? '1' : '0',
                // 虚拟货币
                'store_wallet_enabled'       => !empty($_POST['store_wallet_enabled']) ? '1' : '0',
                'store_wallet_rate'          => (string)max(0.01, (float)($_POST['store_wallet_rate'] ?? 1)),
                'store_wallet_min_recharge'  => (string)max(0.01, (float)($_POST['store_wallet_min_recharge'] ?? 1)),
                'store_wallet_note'          => trim((string)($_POST['store_wallet_note'] ?? '')),
                // 微信支付（待接入，仅保存参数）
                'store_wechatpay_enabled'    => !empty($_POST['store_wechatpay_enabled']) ? '1' : '0',
                'store_wechatpay_appid'      => trim((string)($_POST['store_wechatpay_appid'] ?? '')),
                'store_wechatpay_mchid'      => trim((string)($_POST['store_wechatpay_mchid'] ?? '')),
                'store_wechatpay_apikey'     => trim((string)($_POST['store_wechatpay_apikey'] ?? '')),
                'store_wechatpay_notify'     => trim((string)($_POST['store_wechatpay_notify'] ?? '')),
                // 支付宝（待接入，仅保存参数）
                'store_alipaypay_enabled'    => !empty($_POST['store_alipaypay_enabled']) ? '1' : '0',
                'store_alipaypay_appid'      => trim((string)($_POST['store_alipaypay_appid'] ?? '')),
                'store_alipaypay_private_key' => trim((string)($_POST['store_alipaypay_private_key'] ?? '')),
                'store_alipaypay_public_key' => trim((string)($_POST['store_alipaypay_public_key'] ?? '')),
                'store_alipaypay_notify'     => trim((string)($_POST['store_alipaypay_notify'] ?? '')),
            ]);
        } elseif ($tab === 'numbering') {
            $modes = array_keys(Serial::MODES);
            $pm = in_array($_POST['store_product_no_mode'] ?? '', $modes, true) ? $_POST['store_product_no_mode'] : 'increment';
            $om = in_array($_POST['store_order_no_mode'] ?? '', $modes, true) ? $_POST['store_order_no_mode'] : 'timestamp';
            Setting::save([
                'store_product_no_mode'   => $pm,
                'store_product_no_prefix' => trim((string)($_POST['store_product_no_prefix'] ?? '')),
                'store_order_no_mode'     => $om,
                'store_order_no_prefix'   => trim((string)($_POST['store_order_no_prefix'] ?? '')),
            ]);
        } elseif ($tab === 'modules') {
            // 商店模块：布局模式 / 卡片列数 / 轮播图
            $cols = (int)($_POST['store_grid_cols'] ?? 4);
            if ($cols < 2 || $cols > 5) {
                $cols = 4;
            }
            $carouselItems = [];
            $imgs = (array)($_POST['carousel_img'] ?? []);
            $urls = (array)($_POST['carousel_url'] ?? []);
            $titles = (array)($_POST['carousel_title'] ?? []);
            foreach ($imgs as $idx => $img) {
                $img = trim((string)$img);
                if ($img === '') {
                    continue;
                }
                $carouselItems[] = [
                    'img'   => $img,
                    'url'   => trim((string)($urls[$idx] ?? '')),
                    'title' => trim((string)($titles[$idx] ?? '')),
                ];
            }
            Setting::save([
                'store_layout_mode'       => ($_POST['store_layout_mode'] ?? 'grid') === 'list' ? 'list' : 'grid',
                'store_grid_cols'         => (string)$cols,
                'store_carousel_enabled'  => !empty($_POST['store_carousel_enabled']) ? '1' : '0',
                'store_carousel_interval' => (string)max(2, min(30, (int)($_POST['store_carousel_interval'] ?? 5))),
                'store_carousel_items'    => json_encode($carouselItems, JSON_UNESCAPED_UNICODE),
            ]);
            flash('success', '商店模块设置已保存。');
        } elseif ($tab === 'menu') {
            // 商店菜单：前台商店页顶部导航使用 location=store 的菜单
            $menuAction = (string)($_POST['menu_action'] ?? '');
            $storeMenuModel = \App\Models\Menu::findByLocation('store');
            if ($storeMenuModel === null) {
                $newMenuId = \App\Models\Menu::create(['name' => '商店菜单', 'slug' => 'store', 'location' => 'store']);
                \App\Models\MenuItem::create(['menu_id' => $newMenuId, 'title' => '商店', 'url' => 'store', 'type' => 'store', 'sort_order' => 0]);
                \App\Models\MenuItem::create(['menu_id' => $newMenuId, 'title' => '购物车', 'url' => 'store/cart', 'type' => 'custom', 'sort_order' => 1]);
                $storeMenuModel = \App\Models\Menu::find($newMenuId);
            }
            $storeMenuId = (int)$storeMenuModel['id'];
            if ($menuAction === 'add') {
                $itemTitle = trim((string)($_POST['title'] ?? ''));
                $itemUrl = trim((string)($_POST['url'] ?? ''));
                if ($itemTitle === '' || $itemUrl === '') {
                    flash('error', '菜单名称和链接不能为空。');
                } else {
                    $maxSort = (int)(\App\Core\Database::fetch(
                        'SELECT COALESCE(MAX(sort_order), 0) AS m FROM menu_items WHERE menu_id = ?',
                        [$storeMenuId]
                    )['m'] ?? 0);
                    \App\Models\MenuItem::create([
                        'menu_id'    => $storeMenuId,
                        'title'      => $itemTitle,
                        'url'        => $itemUrl,
                        'type'       => 'custom',
                        'sort_order' => $maxSort + 1,
                    ]);
                    flash('success', '菜单项已添加。');
                }
            } elseif ($menuAction === 'update') {
                $itemId = (int)($_POST['item_id'] ?? 0);
                $itemTitle = trim((string)($_POST['title'] ?? ''));
                $itemUrl = trim((string)($_POST['url'] ?? ''));
                if ($itemId > 0 && $itemTitle !== '' && $itemUrl !== '') {
                    \App\Models\MenuItem::update($itemId, ['title' => $itemTitle, 'url' => $itemUrl]);
                    flash('success', '菜单项已更新。');
                } else {
                    flash('error', '菜单名称和链接不能为空。');
                }
            } elseif ($menuAction === 'delete') {
                \App\Models\MenuItem::delete((int)($_POST['item_id'] ?? 0));
                flash('success', '菜单项已删除。');
            } elseif ($menuAction === 'toggle') {
                $itemId = (int)($_POST['item_id'] ?? 0);
                $hiddenItems = json_decode((string)setting('menu_hidden_items', '{}'), true);
                if (!is_array($hiddenItems)) {
                    $hiddenItems = [];
                }
                if (empty($hiddenItems[$itemId])) {
                    $hiddenItems[$itemId] = 1;
                } else {
                    unset($hiddenItems[$itemId]);
                }
                Setting::save(['menu_hidden_items' => json_encode($hiddenItems)]);
                flash('success', '显示状态已更新。');
            } elseif ($menuAction === 'move') {
                $itemId = (int)($_POST['item_id'] ?? 0);
                $direction = (string)($_POST['direction'] ?? 'up');
                $rows = \App\Models\MenuItem::tree($storeMenuId);
                $index = null;
                foreach ($rows as $i => $row) {
                    if ((int)$row['id'] === $itemId) {
                        $index = $i;
                        break;
                    }
                }
                $swap = $index === null ? null : ($direction === 'up' ? $index - 1 : $index + 1);
                if ($index !== null && $swap !== null && isset($rows[$swap])) {
                    \App\Models\MenuItem::update((int)$rows[$index]['id'], ['sort_order' => $swap]);
                    \App\Models\MenuItem::update((int)$rows[$swap]['id'], ['sort_order' => $index]);
                    flash('success', '排序已更新。');
                }
            }
        }
        if ($tab !== 'menu') {
            flash('success', '设置已保存。');
        }
    }
    redirect('admin/index.php?page=store&tab=' . ($_POST['tab'] ?? 'overview'));
}

$tab = $_GET['tab'] ?? 'overview';
$tabs = [
    'overview'  => '概览',
    'payment'   => '支付设置',
    'numbering' => '编号设置',
    'menu'      => '商店菜单',
    'modules'   => '模块',
];

$stats = StoreOrder::stats();
$productTotal = Product::count('all');
$productPublished = Product::count('published');
$recentOrders = StoreOrder::paginate(1, 8, 'all')['items'];

ob_start();
?>
<div class="card">
    <div class="theme-tabs">
        <?php foreach ($tabs as $key => $label): ?>
            <a href="<?php echo url('admin/index.php?page=store&tab=' . $key); ?>" class="theme-tab <?php echo $tab === $key ? 'active' : ''; ?>"><?php echo e($label); ?></a>
        <?php endforeach; ?>
    </div>

    <?php if ($tab === 'overview'): ?>
        <div class="stat-grid">
            <div class="stat-card">
                <div class="stat-info">
                    <div class="stat-value"><?php echo $productTotal; ?></div>
                    <div class="stat-label">商品总数</div>
                    <div class="stat-sub">已上架 <?php echo $productPublished; ?> 个</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-info">
                    <div class="stat-value"><?php echo $stats['orderCount']; ?></div>
                    <div class="stat-label">订单总数</div>
                    <div class="stat-sub">待处理 <?php echo $stats['pendingCount']; ?> 个</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-info">
                    <div class="stat-value">¥<?php echo number_format($stats['monthSales'], 2); ?></div>
                    <div class="stat-label">本月销售额</div>
                    <div class="stat-sub">累计 ¥<?php echo number_format($stats['totalSales'], 2); ?></div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-info">
                    <div class="stat-value"><?php echo $stats['buyerCount']; ?></div>
                    <div class="stat-label">买家数</div>
                    <div class="stat-sub">已完成 <?php echo $stats['completedCount']; ?> 单</div>
                </div>
            </div>
        </div>

        <h3 style="margin:22px 0 12px; font-size:15px;">最近订单</h3>
        <?php if ($recentOrders): ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>订单号</th><th>商品</th><th>买家</th><th>金额</th><th>状态</th><th>时间</th><th>操作</th></tr></thead>
                <tbody>
                <?php foreach ($recentOrders as $o): ?>
                    <tr>
                        <td><code><?php echo e($o['order_no']); ?></code></td>
                        <td><?php echo e($o['product_title']); ?></td>
                        <td><?php echo e($o['buyer_name'] ?? $o['buyer_username'] ?? '游客'); ?></td>
                        <td>¥<?php echo number_format((float)$o['amount'], 2); ?></td>
                        <td><span class="badge <?php echo $o['status'] === 'completed' ? 'badge-green' : ($o['status'] === 'cancelled' ? 'badge-gray' : 'badge-orange'); ?>"><?php echo e(StoreOrder::label($o['status'])); ?></span></td>
                        <td><?php echo e($o['created_at']); ?></td>
                        <td><a href="<?php echo url('admin/index.php?page=store_orders&focus=' . (int)$o['id']); ?>" class="btn btn-sm btn-secondary">查看</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
            <div class="empty"><p>还没有订单。</p></div>
        <?php endif; ?>

    <?php elseif ($tab === 'payment'): ?>
        <form method="post" action="" enctype="multipart/form-data">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="tab" value="payment">

            <h3 class="pay-section-title">收款码（人工确认发货）</h3>
            <div class="form-group">
                <label class="switch-field">
                    <span class="switch-field-label">启用商店支付</span>
                    <span class="switch">
                        <input type="checkbox" name="store_pay_enabled" value="1" <?php echo setting('store_pay_enabled', '1') === '1' ? 'checked' : ''; ?>>
                        <span class="switch-track"></span>
                    </span>
                </label>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>支付宝收款码</label>
                    <?php echo wp_media_field('store_alipay_qr', (string)setting('store_alipay_qr', ''), '上传支付宝收款码'); ?>
                    <input type="hidden" name="store_alipay_qr" id="store_alipay_qr-input" value="<?php echo e((string)setting('store_alipay_qr', '')); ?>">
                </div>
                <div class="form-group">
                    <label>微信收款码</label>
                    <?php echo wp_media_field('store_wechat_qr', (string)setting('store_wechat_qr', ''), '上传微信收款码'); ?>
                    <input type="hidden" name="store_wechat_qr" id="store_wechat_qr-input" value="<?php echo e((string)setting('store_wechat_qr', '')); ?>">
                </div>
            </div>
            <div class="form-group">
                <label>支付说明</label>
                <textarea name="store_pay_note" rows="3" placeholder="例如：付款后请填写交易单号，管理员核实后发货。"><?php echo e((string)setting('store_pay_note', '')); ?></textarea>
            </div>

            <h3 class="pay-section-title">虚拟货币（自动发货）</h3>
            <div class="form-group">
                <label class="switch-field">
                    <span class="switch-field-label">启用虚拟货币支付</span>
                    <span class="switch">
                        <input type="checkbox" name="store_wallet_enabled" value="1" <?php echo setting('store_wallet_enabled', '1') === '1' ? 'checked' : ''; ?>>
                        <span class="switch-track"></span>
                    </span>
                </label>
                <div class="hint" style="margin-top:4px;">开启后：个人中心显示「虚拟货币」充值入口，用户下单时可选择虚拟货币余额支付，扣款成功立即自动发货。</div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>充值汇率（1 虚拟货币 = ? 元）</label>
                    <input type="number" name="store_wallet_rate" min="0.01" step="0.01" value="<?php echo e((string)setting('store_wallet_rate', '1')); ?>">
                </div>
                <div class="form-group">
                    <label>最低充值金额（元）</label>
                    <input type="number" name="store_wallet_min_recharge" min="0.01" step="0.01" value="<?php echo e((string)setting('store_wallet_min_recharge', '1')); ?>">
                </div>
            </div>
            <div class="form-group">
                <label>充值说明</label>
                <textarea name="store_wallet_note" rows="2" placeholder="例如：充值后请填写支付订单号后 6 位，管理员核实后自动到账。"><?php echo e((string)setting('store_wallet_note', '')); ?></textarea>
                <div class="hint" style="margin-top:4px;">用户充值扫码复用上面的支付宝 / 微信收款码。管理员在「虚拟货币」菜单确认到账后，金额自动加到用户余额。</div>
            </div>
            <div class="hint">计价币种与汇率、虚拟货币使用协议、退款开关与手续费，请在「商店 → 虚拟货币 → 设置」中配置。</div>

            <h3 class="pay-section-title">微信支付 <span class="badge badge-orange">待接入</span></h3>
            <div class="form-group">
                <label class="switch-field">
                    <span class="switch-field-label">启用微信支付</span>
                    <span class="switch">
                        <input type="checkbox" name="store_wechatpay_enabled" value="1" <?php echo setting('store_wechatpay_enabled', '0') === '1' ? 'checked' : ''; ?>>
                        <span class="switch-track"></span>
                    </span>
                </label>
                <div class="hint" style="margin-top:4px;">参数由站长在微信支付商户平台自行创建后填写。当前版本仅保存配置，未实现真实下单与回调。</div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>AppID</label>
                    <input type="text" name="store_wechatpay_appid" value="<?php echo e((string)setting('store_wechatpay_appid', '')); ?>" placeholder="微信开放平台应用 AppID">
                </div>
                <div class="form-group">
                    <label>商户号（MchID）</label>
                    <input type="text" name="store_wechatpay_mchid" value="<?php echo e((string)setting('store_wechatpay_mchid', '')); ?>" placeholder="微信支付商户号">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>API 密钥</label>
                    <input type="text" name="store_wechatpay_apikey" value="<?php echo e((string)setting('store_wechatpay_apikey', '')); ?>" placeholder="APIv2 / APIv3 密钥">
                </div>
                <div class="form-group">
                    <label>回调地址</label>
                    <input type="url" name="store_wechatpay_notify" value="<?php echo e((string)setting('store_wechatpay_notify', '')); ?>" placeholder="<?php echo e(url('store/pay/wechat/notify')); ?>">
                </div>
            </div>

            <h3 class="pay-section-title">支付宝 <span class="badge badge-orange">待接入</span></h3>
            <div class="form-group">
                <label class="switch-field">
                    <span class="switch-field-label">启用支付宝</span>
                    <span class="switch">
                        <input type="checkbox" name="store_alipaypay_enabled" value="1" <?php echo setting('store_alipaypay_enabled', '0') === '1' ? 'checked' : ''; ?>>
                        <span class="switch-track"></span>
                    </span>
                </label>
                <div class="hint" style="margin-top:4px;">参数由站长在支付宝开放平台创建应用后填写。当前版本仅保存配置，未实现真实下单与回调。</div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>AppID</label>
                    <input type="text" name="store_alipaypay_appid" value="<?php echo e((string)setting('store_alipaypay_appid', '')); ?>" placeholder="支付宝应用 AppID">
                </div>
                <div class="form-group">
                    <label>回调地址</label>
                    <input type="url" name="store_alipaypay_notify" value="<?php echo e((string)setting('store_alipaypay_notify', '')); ?>" placeholder="<?php echo e(url('store/pay/alipay/notify')); ?>">
                </div>
            </div>
            <div class="form-group">
                <label>应用私钥</label>
                <textarea name="store_alipaypay_private_key" rows="3" placeholder="应用私钥（PKCS8）"><?php echo e((string)setting('store_alipaypay_private_key', '')); ?></textarea>
            </div>
            <div class="form-group">
                <label>支付宝公钥</label>
                <textarea name="store_alipaypay_public_key" rows="3" placeholder="支付宝公钥，用于验签"><?php echo e((string)setting('store_alipaypay_public_key', '')); ?></textarea>
            </div>

            <button type="submit" class="btn btn-primary">保存支付设置</button>
        </form>

    <?php elseif ($tab === 'modules'):
        $modLayout = setting('store_layout_mode', 'grid');
        $modCols = (int)setting('store_grid_cols', '4');
        $modCarouselEnabled = setting('store_carousel_enabled', '0') === '1';
        $modInterval = max(2, (int)setting('store_carousel_interval', '5'));
        $modSlides = json_decode((string)setting('store_carousel_items', '[]'), true);
        $modSlides = is_array($modSlides) ? $modSlides : [];
    ?>
        <form method="post" action="">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="tab" value="modules">
            <h4 style="margin-bottom:10px; font-size:14px;">卡片布局</h4>
            <div class="form-row">
                <div class="form-group">
                    <label>默认展示方式</label>
                    <select name="store_layout_mode">
                        <option value="grid" <?php echo $modLayout === 'grid' ? 'selected' : ''; ?>>卡片布局（网格）</option>
                        <option value="list" <?php echo $modLayout === 'list' ? 'selected' : ''; ?>>列表布局（左封面右介绍）</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>卡片布局一行显示</label>
                    <select name="store_grid_cols">
                        <?php foreach ([2, 3, 4, 5] as $colNum): ?>
                            <option value="<?php echo $colNum; ?>" <?php echo $modCols === $colNum ? 'selected' : ''; ?>><?php echo $colNum; ?> 个</option>
                        <?php endforeach; ?>
                    </select>
                    <div class="hint">前台还能用右上角的切换按钮临时切换展示方式。</div>
                </div>
            </div>

            <hr style="border:none; border-top:1px solid #eee; margin:18px 0;">
            <label class="checkbox-wrap" style="margin-bottom:10px;">
                <input type="checkbox" name="store_carousel_enabled" <?php echo $modCarouselEnabled ? 'checked' : ''; ?>> 开启首页轮播图模块
            </label>
            <div class="form-group" style="max-width:260px;">
                <label>自动播放间隔（秒）</label>
                <input type="number" name="store_carousel_interval" min="2" max="30" value="<?php echo (int)$modInterval; ?>">
            </div>

            <div class="form-group">
                <label>轮播图内容</label>
                <div class="carousel-rows" id="carousel-rows">
                    <?php
                    $carouselRows = $modSlides ?: [['img' => '', 'url' => '', 'title' => '']];
                    foreach ($carouselRows as $slideRow):
                    ?>
                    <div class="carousel-row" style="display:flex; gap:8px; margin-bottom:8px; flex-wrap:wrap;">
                        <input type="text" name="carousel_img[]" value="<?php echo e((string)($slideRow['img'] ?? '')); ?>" placeholder="图片地址 https://..." style="flex:2; min-width:220px;">
                        <input type="text" name="carousel_title[]" value="<?php echo e((string)($slideRow['title'] ?? '')); ?>" placeholder="标题（可选）" style="flex:1; min-width:140px;">
                        <input type="text" name="carousel_url[]" value="<?php echo e((string)($slideRow['url'] ?? '')); ?>" placeholder="点击跳转链接，如 store/p/xxx" style="flex:1; min-width:160px;">
                        <button type="button" class="btn btn-sm btn-secondary" onclick="this.parentNode.remove()">删除</button>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div class="variant-actions">
                    <button type="button" class="btn btn-sm btn-secondary" onclick="wp_carousel_add()">+ 添加一张</button>
                    <span class="hint" style="margin:0;">建议 16:5 比例；不填链接则只展示不跳转。</span>
                </div>
            </div>

            <button type="submit" class="btn btn-primary">保存模块设置</button>
        </form>
    <?php elseif ($tab === 'menu'): ?>
        <?php
        // 商店菜单：不存在时自动创建并放入「商店 / 购物车」两项
        $storeMenuModel = \App\Models\Menu::findByLocation('store');
        if ($storeMenuModel === null) {
            $sid = \App\Models\Menu::create(['name' => '商店菜单', 'slug' => 'store', 'location' => 'store']);
            \App\Models\MenuItem::create(['menu_id' => $sid, 'title' => '商店', 'url' => 'store', 'type' => 'store', 'sort_order' => 0]);
            \App\Models\MenuItem::create(['menu_id' => $sid, 'title' => '购物车', 'url' => 'store/cart', 'type' => 'custom', 'sort_order' => 1]);
            $storeMenuModel = \App\Models\Menu::find($sid);
        }
        $storeItems = \App\Models\MenuItem::withVisibility(\App\Models\MenuItem::tree((int)$storeMenuModel['id']));
        ?>
        <p class="hint" style="margin-bottom:14px;">这里的菜单项会显示在前台商店页顶部（与搜索框同一行）。默认包含「商店」「购物车」两项，可自由增删与排序。</p>
        <?php if ($storeItems): ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th style="width:44px;">#</th><th>菜单名称与链接</th><th style="width:150px;">显示</th><th style="width:220px;">操作</th></tr></thead>
                <tbody>
                <?php foreach ($storeItems as $index => $menuItem): ?>
                    <tr>
                        <td><?php echo $index + 1; ?></td>
                        <td>
                            <form method="post" action="" id="store-menu-update-<?php echo (int)$menuItem['id']; ?>" style="display:flex; gap:6px; flex-wrap:wrap;">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="tab" value="menu">
                                <input type="hidden" name="menu_action" value="update">
                                <input type="hidden" name="item_id" value="<?php echo (int)$menuItem['id']; ?>">
                                <input type="text" name="title" value="<?php echo e((string)$menuItem['title']); ?>" style="width:150px;">
                                <input type="text" name="url" value="<?php echo e((string)$menuItem['url']); ?>" style="width:200px;">
                            </form>
                        </td>
                        <td>
                            <form method="post" action="" style="margin:0;">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="tab" value="menu">
                                <input type="hidden" name="menu_action" value="toggle">
                                <input type="hidden" name="item_id" value="<?php echo (int)$menuItem['id']; ?>">
                                <button type="submit" class="btn btn-sm <?php echo !empty($menuItem['is_visible']) ? 'btn-primary' : 'btn-secondary'; ?>">
                                    <?php echo !empty($menuItem['is_visible']) ? '显示中' : '已隐藏'; ?>
                                </button>
                            </form>
                        </td>
                        <td>
                            <div style="display:flex; gap:4px; align-items:center;">
                                <button type="submit" form="store-menu-update-<?php echo (int)$menuItem['id']; ?>" class="btn btn-sm btn-secondary">保存</button>
                                <form method="post" action="" style="margin:0;">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="tab" value="menu">
                                    <input type="hidden" name="menu_action" value="move">
                                    <input type="hidden" name="item_id" value="<?php echo (int)$menuItem['id']; ?>">
                                    <input type="hidden" name="direction" value="up">
                                    <button type="submit" class="btn btn-sm btn-secondary" title="上移">↑</button>
                                </form>
                                <form method="post" action="" style="margin:0;">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="tab" value="menu">
                                    <input type="hidden" name="menu_action" value="move">
                                    <input type="hidden" name="item_id" value="<?php echo (int)$menuItem['id']; ?>">
                                    <input type="hidden" name="direction" value="down">
                                    <button type="submit" class="btn btn-sm btn-secondary" title="下移">↓</button>
                                </form>
                                <form method="post" action="" style="margin:0;" onsubmit="return wp_confirm('确定删除该菜单项吗？')">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="tab" value="menu">
                                    <input type="hidden" name="menu_action" value="delete">
                                    <input type="hidden" name="item_id" value="<?php echo (int)$menuItem['id']; ?>">
                                    <button type="submit" class="btn btn-sm btn-secondary">删除</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
            <div class="empty"><p>商店菜单还没有菜单项。</p></div>
        <?php endif; ?>

        <h3 style="margin:22px 0 12px; font-size:15px;">添加菜单项</h3>
        <form method="post" action="" class="form-row">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="tab" value="menu">
            <input type="hidden" name="menu_action" value="add">
            <div class="form-group">
                <label>菜单名称</label>
                <input type="text" name="title" placeholder="例如：全部商品" required>
            </div>
            <div class="form-group">
                <label>链接</label>
                <input type="text" name="url" placeholder="例如 store 或 https://..." required>
                <div class="hint" style="margin-top:4px;">站内相对路径可直接写 store、article/xxx。</div>
            </div>
            <div class="form-group" style="align-self:flex-end;">
                <button type="submit" class="btn btn-primary">添加</button>
            </div>
        </form>
    <?php else: ?>
        <form method="post" action="">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="tab" value="numbering">
            <div class="form-row">
                <div class="form-group">
                    <label>商品号生成方式</label>
                    <select name="store_product_no_mode">
                        <?php $pm = setting('store_product_no_mode', 'increment'); foreach (Serial::MODES as $k => $label): ?>
                            <option value="<?php echo e($k); ?>" <?php echo $pm === $k ? 'selected' : ''; ?>><?php echo e($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>商品号前缀（可选）</label>
                    <input type="text" name="store_product_no_prefix" value="<?php echo e((string)setting('store_product_no_prefix', '')); ?>" placeholder="例如 P-">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>订单号生成方式</label>
                    <select name="store_order_no_mode">
                        <?php $om = setting('store_order_no_mode', 'timestamp'); foreach (Serial::MODES as $k => $label): ?>
                            <option value="<?php echo e($k); ?>" <?php echo $om === $k ? 'selected' : ''; ?>><?php echo e($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>订单号前缀（可选）</label>
                    <input type="text" name="store_order_no_prefix" value="<?php echo e((string)setting('store_order_no_prefix', '')); ?>" placeholder="例如 WP">
                </div>
            </div>
            <div class="hint" style="margin-bottom:14px;">修改后仅影响之后新建的商品与订单，已有编号保持不变。</div>
            <button type="submit" class="btn btn-primary">保存编号设置</button>
        </form>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
admin_render_content($content);
