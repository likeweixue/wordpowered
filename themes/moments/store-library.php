<?php
/**
 * 商店 - 我的库（已购买且未退款的商品）
 */
$storeStatusLabels = [
    'paid'      => '待发货',
    'shipped'   => '已发货',
    'completed' => '已完成',
];
?>
<main class="container">
    <div class="store-page">
        <div class="store-toolbar">
            <div class="store-toolbar-title">
                <h1 class="store-page-title">我的库</h1>
                <span class="store-search-tag">共 <?php echo count($libItems ?? []); ?> 件</span>
            </div>
            <a class="btn btn-sm btn-secondary" href="<?php echo url('store'); ?>">去商店逛逛</a>
        </div>

        <?php if (!empty($libItems)): ?>
            <div class="store-grid store-grid-3 store-grid-list store-library">
                <?php foreach ($libItems as $item): ?>
                    <?php
                    $libCover = (string)($item['product_cover_now'] ?: ($item['product_cover'] ?? ''));
                    $libSlug = (string)($item['product_slug'] ?? '');
                    $libStatus = $storeStatusLabels[(string)$item['status']] ?? (string)$item['status'];
                    ?>
                    <article class="store-card">
                        <a class="store-card-cover" <?php echo $libSlug !== '' ? 'href="' . e(url('store/p/' . rawurlencode($libSlug))) . '"' : ''; ?>>
                            <?php if ($libCover !== ''): ?>
                                <img src="<?php echo e(url($libCover)); ?>" alt="<?php echo e((string)$item['product_title']); ?>" loading="lazy">
                            <?php else: ?>
                                <span class="store-card-placeholder"><?php echo e(mb_substr((string)$item['product_title'], 0, 1)); ?></span>
                            <?php endif; ?>
                        </a>
                        <div class="store-card-body">
                            <h2 class="store-card-title">
                                <?php if ($libSlug !== ''): ?><a href="<?php echo url('store/p/' . rawurlencode($libSlug)); ?>"><?php echo e((string)$item['product_title']); ?></a><?php else: ?><?php echo e((string)$item['product_title']); ?><?php endif; ?>
                            </h2>
                            <p class="store-card-desc">
                                订单 <?php echo e((string)$item['order_no']); ?> · <?php echo e($libStatus); ?>
                                <?php if (!empty($item['expires_at'])): ?>
                                    · 有效期至 <?php echo e(substr((string)$item['expires_at'], 0, 10)); ?>
                                <?php endif; ?>
                            </p>
                            <div class="store-card-foot">
                                <span class="store-price">¥<?php echo number_format((float)$item['amount'], 2); ?></span>
                                <a class="store-lib-link" href="<?php echo url('admin/index.php?page=profile&view=store&panel=panel-orders'); ?>">查看发货内容</a>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <p>这里会显示你已购买的内容，还没有就去商店逛逛吧。</p>
                <p><a class="btn-buy" href="<?php echo url('store'); ?>">进入商店</a></p>
            </div>
        <?php endif; ?>
    </div>
</main>
