<?php
/**
 * 文章审核：待审核 / 已审核 / 不通过
 * 列表 + 近乎全屏的审核面板（正文渲染、逐条批注、通过 / 不通过、审核时间线）
 */

declare(strict_types=1);

use App\Core\Auth;
use App\Core\Csrf;
use App\Models\Post;
use App\Models\PostReview;

$pageTitle = '审核';

$isAdmin = Auth::isAdmin();
$uid = Auth::id();
$canOverride = Auth::isSuperAdmin();
$reviewerFilter = $isAdmin ? null : $uid;

$status = (string)($_GET['status'] ?? 'pending');
if (!in_array($status, [PostReview::STATUS_PENDING, PostReview::STATUS_APPROVED, PostReview::STATUS_REJECTED], true)) {
    $status = PostReview::STATUS_PENDING;
}

// ===== 批注（AJAX）=====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_GET['ajax'] ?? '') === 'annotate') {
    header('Content-Type: application/json; charset=utf-8');
    $json = static function (array $data): void {
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    };
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        $json(['ok' => false, 'error' => 'CSRF 校验失败']);
    }
    $pid = (int)($_POST['post_id'] ?? 0);
    $post = Post::find($pid);
    if ($post === null) {
        $json(['ok' => false, 'error' => '文章不存在']);
    }
    if (!$isAdmin && !PostReview::canHandle($post, $uid, false)) {
        $json(['ok' => false, 'error' => '你不是这篇文章的审核人']);
    }
    $note = trim((string)($_POST['note'] ?? ''));
    if ($note === '') {
        $json(['ok' => false, 'error' => '请填写批注内容']);
    }
    $quote = (string)($_POST['quote'] ?? '');
    $id = PostReview::addAnnotation($pid, $uid, $quote, $note);
    $json(['ok' => true, 'id' => $id]);
}

// ===== 通过 / 不通过 / 删除批注 =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        flash('error', 'CSRF 校验失败。');
    } else {
        $action = (string)($_POST['action'] ?? '');
        $pid = (int)($_POST['post_id'] ?? 0);
        $back = 'admin/index.php?page=reviews&status=' . $status . '&id=' . $pid;
        if ($action === 'approve') {
            $res = PostReview::approve($pid, $uid, trim((string)($_POST['note'] ?? '')), $canOverride);
            if ($res['ok'] && ($res['stage'] ?? '') === 'next') {
                flash('success', '本环节已通过，已流转至 ' . (string)($res['next'] ?? '下一环节') . ' 审核。');
            } elseif ($res['ok']) {
                flash('success', '审核通过，文章已发布。');
                $back = 'admin/index.php?page=reviews&status=approved';
            } else {
                flash('error', (string)($res['error'] ?? '操作失败'));
            }
        } elseif ($action === 'reject') {
            $res = PostReview::reject($pid, $uid, (string)($_POST['note'] ?? ''), $canOverride);
            if ($res['ok']) {
                flash('success', '已标记为不通过，作者可查看原因并修改。');
                $back = 'admin/index.php?page=reviews&status=rejected';
            } else {
                flash('error', (string)($res['error'] ?? '操作失败'));
            }
        } elseif ($action === 'delete_annotation') {
            PostReview::deleteAnnotation((int)($_POST['annotation_id'] ?? 0), $pid);
            flash('success', '批注已删除。');
        }
        redirect($back);
    }
    redirect('admin/index.php?page=reviews&status=' . $status);
}

// ===== 数据 =====
$pageNum = max(1, (int)($_GET['p'] ?? 1));
$perPage = 20;
$list = PostReview::paginate($status, $reviewerFilter, $pageNum, $perPage);
$totalPages = (int)ceil($list['total'] / $perPage);
$counts = [
    'pending'  => PostReview::countByStatus(PostReview::STATUS_PENDING, $reviewerFilter),
    'approved' => PostReview::countByStatus(PostReview::STATUS_APPROVED, $reviewerFilter),
    'rejected' => PostReview::countByStatus(PostReview::STATUS_REJECTED, $reviewerFilter),
];

$detailPost = null;
$timeline = [];
$annotations = [];
$detailId = (int)($_GET['id'] ?? 0);
if ($detailId > 0) {
    $detailPost = Post::find($detailId);
    if ($detailPost !== null) {
        $allowed = $isAdmin
            || PostReview::canHandle($detailPost, $uid, false)
            || (int)$detailPost['author_id'] === $uid;
        if (!$allowed) {
            $detailPost = null;
            flash('error', '无权查看该文章的审核详情。');
        } else {
            $timeline = PostReview::timeline($detailId);
            $annotations = PostReview::annotations($detailId);
        }
    }
}

$canReview = false;
if ($detailPost !== null) {
    $canReview = ($detailPost['review_status'] ?? '') === PostReview::STATUS_PENDING
        && PostReview::canActNow($detailPost, $uid, $isAdmin);
}

$tabLabels = [
    'pending'  => '待审核',
    'approved' => '已审核',
    'rejected' => '不通过',
];

// 正文渲染（与前台一致）
$renderType = (string)($detailPost['content_type'] ?? 'html');
$renderBody = $detailPost !== null
    ? render_content((string)($detailPost['content'] ?? ''), $renderType)
    : '';
if ($detailPost !== null && ($detailPost['review_status'] ?? '') === PostReview::STATUS_PENDING && !empty($detailPost['draft_content'])) {
    // 已发布文章再次提审时，审核面板展示的是待审的更新内容
    $renderType = (string)($detailPost['draft_content_type'] ?: $renderType);
    $renderBody = render_content((string)$detailPost['draft_content'], $renderType);
}
$detailTitle = $detailPost === null ? ''
    : (($detailPost['review_status'] ?? '') === PostReview::STATUS_PENDING && !empty($detailPost['draft_content']) && !empty($detailPost['draft_title'])
        ? (string)$detailPost['draft_title']
        : (string)$detailPost['title']);

ob_start();
?>
<style>
    .rv-tabs {
        display: flex; gap: 4px; align-items: center;
        padding: 6px 8px; margin: -22px -22px 16px;
        background: var(--cf-sidebar-active);
        border-bottom: 1px solid var(--cf-border);
    }
    .rv-tab {
        padding: 7px 16px; font-size: 13px; color: var(--cf-text-muted); text-decoration: none;
        background: transparent; border: 1px solid transparent; border-radius: 2px; position: relative;
    }
    .rv-tab-dot {
        position: absolute; top: 4px; right: 4px; width: 7px; height: 7px;
        border-radius: 50%; background: #22c55e; animation: wp-dot-pulse 1.6s ease-out infinite;
    }
    .rv-tab:hover { color: var(--cf-text); text-decoration: none; }
    .rv-tab.is-active {
        background: var(--cf-surface); color: var(--cf-text);
        border-color: var(--cf-border); font-weight: 600;
    }
    .rv-tab-count { font-size: 11px; color: var(--cf-text-muted); margin-left: 4px; }
    .rv-tab.is-active .rv-tab-count { color: var(--cf-primary); }

    /* 审核面板：四周留一点缝隙的全屏大面板 */
    #rv-overlay {
        position: fixed; inset: 0; z-index: 2000; padding: 8px;
        background: rgba(0, 0, 0, .38);
        display: flex; align-items: center; justify-content: center;
    }
    #rv-panel {
        display: flex; flex-direction: column; width: 100%; height: 100%;
        background: var(--cf-surface); border: 1px solid var(--cf-border);
        box-shadow: 0 24px 60px rgba(0, 0, 0, .22);
    }
    .rv-panel-head {
        display: flex; align-items: center; justify-content: space-between; gap: 12px;
        padding: 12px 16px; border-bottom: 1px solid var(--cf-border); flex-shrink: 0;
    }
    .rv-panel-title { font-size: 15px; font-weight: 700; }
    .rv-hint { font-size: 12px; color: var(--cf-text-muted); line-height: 1.6; }
    .rv-panel-body { flex: 1; min-height: 0; display: grid; grid-template-columns: 250px 1fr 300px; }
    .rv-col { min-width: 0; overflow-y: auto; padding: 14px 16px; border-right: 1px solid var(--cf-border); }
    .rv-col:last-child { border-right: 0; display: flex; flex-direction: column; }
    .rv-col-title { font-size: 12px; font-weight: 700; letter-spacing: .3px; color: var(--cf-text-muted); margin-bottom: 10px; }
    .rv-meta-row { display: flex; justify-content: space-between; gap: 8px; font-size: 13px; padding: 5px 0; border-bottom: 1px dashed var(--cf-border); }
    .rv-meta-row span:first-child { color: var(--cf-text-muted); }
    .rv-content { font-size: 15px; line-height: 1.9; color: var(--cf-text); word-break: break-word; }
    .rv-content img { max-width: 100%; height: auto; }
    .rv-content h1, .rv-content h2, .rv-content h3 { line-height: 1.4; }
    .rv-content p { margin: 0 0 14px; }
    .rv-content blockquote { margin: 12px 0; padding-left: 12px; border-left: 3px solid var(--cf-border); color: var(--cf-text-muted); }
    .rv-content mark.rv-mark { background: #fff2b8; color: inherit; padding: 0 1px; }
    html.dark-mode .rv-content mark.rv-mark { background: #5a4a17; color: #ffe9a8; }
    .rv-doc-title { font-size: 22px; font-weight: 700; line-height: 1.5; margin-bottom: 14px; }

    /* 时间线 */
    .rv-timeline { position: relative; padding-left: 14px; }
    .rv-timeline::before { content: ''; position: absolute; left: 3px; top: 4px; bottom: 4px; width: 1px; background: var(--cf-border); }
    .rv-tl-item { position: relative; padding: 0 0 14px 4px; }
    .rv-tl-item::before {
        content: ''; position: absolute; left: -14px; top: 5px; width: 7px; height: 7px;
        border-radius: 50%; background: var(--cf-border);
    }
    .rv-tl-item.is-approve::before { background: #1a7f37; }
    .rv-tl-item.is-reject::before { background: #c62828; }
    .rv-tl-item.is-submit::before { background: var(--cf-primary); }
    .rv-tl-action { font-size: 13px; font-weight: 600; }
    .rv-tl-user { font-size: 12px; color: var(--cf-text-muted); }
    .rv-tl-note { font-size: 12px; color: var(--cf-text-muted); line-height: 1.6; margin-top: 3px; white-space: pre-wrap; }

    /* 批注 */
    .rv-note-item { border: 1px solid var(--cf-border); padding: 8px 10px; margin-bottom: 8px; }
    .rv-note-quote { font-size: 12px; color: var(--cf-primary); border-left: 2px solid var(--cf-primary); padding-left: 6px; margin-bottom: 5px; word-break: break-word; }
    .rv-note-body { font-size: 13px; line-height: 1.7; white-space: pre-wrap; }
    .rv-note-meta { font-size: 11px; color: var(--cf-text-muted); margin-top: 5px; display: flex; justify-content: space-between; gap: 8px; }
    .rv-note-meta button { background: none; border: 0; color: var(--cf-text-muted); cursor: pointer; font-size: 11px; padding: 0; }
    .rv-note-meta button:hover { color: #c62828; }

    /* 选中文字后弹出的浮动按钮 */
    #rv-bubble {
        position: fixed; z-index: 3000; display: none;
        padding: 5px 10px; font-size: 12px; cursor: pointer;
        background: var(--cf-primary); color: #fff; border: 0; border-radius: 2px;
        box-shadow: 0 6px 18px rgba(0, 0, 0, .22);
    }
    #rv-annotate-pop {
        position: fixed; z-index: 3001; display: none; width: 280px;
        background: var(--cf-surface); border: 1px solid var(--cf-border);
        box-shadow: 0 12px 32px rgba(0, 0, 0, .22); padding: 10px;
    }
    #rv-annotate-pop textarea { width: 100%; min-height: 74px; font-size: 13px; }
    #rv-annotate-quote { font-size: 12px; color: var(--cf-text-muted); margin-bottom: 6px; max-height: 52px; overflow: hidden; }
    .rv-annotate-foot { display: flex; justify-content: flex-end; gap: 6px; margin-top: 8px; }
    .rv-actions { display: flex; flex-direction: column; gap: 8px; margin-top: 12px; }
    .rv-actions textarea { width: 100%; min-height: 78px; font-size: 13px; }
    @media (max-width: 960px) {
        #rv-overlay { padding: 0; }
        .rv-panel-body { grid-template-columns: 1fr; overflow-y: auto; }
        .rv-col { border-right: 0; border-bottom: 1px solid var(--cf-border); overflow: visible; }
    }
</style>

<div class="card">
    <div class="rv-tabs">
        <?php foreach ($tabLabels as $tabKey => $tabLabel): ?>
            <a href="<?php echo url('admin/index.php?page=reviews&status=' . $tabKey); ?>" class="rv-tab <?php echo $status === $tabKey ? 'is-active' : ''; ?>">
                <?php echo e($tabLabel); ?><span class="rv-tab-count"><?php echo (int)$counts[$tabKey]; ?></span>
                <?php if ($tabKey === 'pending' && $counts['pending'] > 0): ?><span class="rv-tab-dot" aria-hidden="true"></span><?php endif; ?>
            </a>
        <?php endforeach; ?>
    </div>

    <?php if ($list['items']): ?>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
            <tr>
                <th>文章</th>
                <th>作者</th>
                <th>当前环节</th>
                <th>审核进度</th>
                <th>提交时间</th>
                <th>操作</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($list['items'] as $item): ?>
                <?php
                $chainIds = PostReview::chain($item);
                $chainNames = PostReview::names($chainIds);
                $step = (int)($item['review_step'] ?? 0);
                $currentName = $chainNames[$step] ?? '管理员';
                ?>
                <tr>
                    <td>
                        <a href="<?php echo url('admin/index.php?page=reviews&status=' . $status . '&id=' . (int)$item['id']); ?>"><?php echo e($item['title']); ?></a>
                        <?php if (($item['review_status'] ?? '') === PostReview::STATUS_REJECTED && !empty($item['review_note'])): ?>
                            <div class="rv-hint">原因：<?php echo e(mb_substr((string)$item['review_note'], 0, 60)); ?></div>
                        <?php endif; ?>
                    </td>
                    <td><?php echo e($item['author_name'] ?? '—'); ?></td>
                    <td>
                        <?php if (($item['review_status'] ?? '') === PostReview::STATUS_PENDING): ?>
                            <span class="badge badge-orange"><?php echo e($currentName); ?></span>
                        <?php elseif (($item['review_status'] ?? '') === PostReview::STATUS_APPROVED): ?>
                            <span class="badge badge-green">已完成</span>
                        <?php else: ?>
                            <span class="badge badge-red">不通过</span>
                        <?php endif; ?>
                    </td>
                    <td class="rv-hint">
                        <?php
                        $totalSteps = count($chainNames);
                        echo $totalSteps > 0
                            ? (min($step + 1, $totalSteps) . ' / ' . $totalSteps . ' · ' . implode(' → ', $chainNames))
                            : '—';
                        ?>
                    </td>
                    <td><?php echo e((string)($item['updated_at'] ?? '')); ?></td>
                    <td>
                        <a href="<?php echo url('admin/index.php?page=reviews&status=' . $status . '&id=' . (int)$item['id']); ?>" class="btn btn-sm btn-secondary">审核</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($totalPages > 1): ?>
        <div class="pagination" style="padding:12px 0;">
            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                <a href="<?php echo url('admin/index.php?page=reviews&status=' . $status . '&p=' . $i); ?>" class="<?php echo $i === $pageNum ? 'current' : ''; ?>"><?php echo $i; ?></a>
            <?php endfor; ?>
        </div>
    <?php endif; ?>
    <?php else: ?>
        <div class="empty">
            <p>
                <?php echo $status === PostReview::STATUS_PENDING
                    ? '当前没有待审核的文章。'
                    : ($status === PostReview::STATUS_APPROVED ? '还没有已审核通过的文章。' : '还没有被驳回的文章。'); ?>
            </p>
            <?php if ($status === PostReview::STATUS_PENDING): ?>
                <p class="rv-hint">开启文章权限后，用户投稿会自动进入这里等待审核。</p>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php if ($detailPost !== null): ?>
<div id="rv-overlay">
    <div id="rv-panel">
        <div class="rv-panel-head">
            <div>
                <div class="rv-panel-title">审核：<?php echo e($detailTitle); ?></div>
                <div class="rv-hint">
                    作者 <?php echo e($detailPost['author_name'] ?? '—'); ?> ·
                    <?php echo e(PostReview::label((string)($detailPost['review_status'] ?? ''))); ?>
                    <?php if (!empty($detailPost['review_note'])): ?>
                        · 上次不通过原因：<?php echo e((string)$detailPost['review_note']); ?>
                    <?php endif; ?>
                </div>
            </div>
            <div style="display:flex; gap:8px; align-items:center;">
                <a href="<?php echo url('article/' . rawurlencode((string)$detailPost['slug'])); ?>" target="_blank" rel="noopener" class="btn btn-sm btn-secondary">前台查看</a>
                <a href="<?php echo url('admin/index.php?page=reviews&status=' . $status); ?>" class="btn btn-sm btn-secondary">关闭</a>
            </div>
        </div>
        <div class="rv-panel-body">
            <div class="rv-col">
                <div class="rv-col-title">文章信息</div>
                <div class="rv-meta-row"><span>分类</span><span><?php echo e($detailPost['category_name'] ?? '未分类'); ?></span></div>
                <div class="rv-meta-row"><span>作者</span><span><?php echo e($detailPost['author_name'] ?? '—'); ?></span></div>
                <div class="rv-meta-row"><span>创建时间</span><span><?php echo e((string)$detailPost['created_at']); ?></span></div>
                <div class="rv-meta-row"><span>更新时间</span><span><?php echo e((string)$detailPost['updated_at']); ?></span></div>
                <div class="rv-meta-row"><span>文章状态</span><span><?php echo $detailPost['status'] === 'published' ? '已发布' : '草稿'; ?></span></div>
                <?php
                $detailChain = PostReview::chain($detailPost);
                if ($detailChain):
                    ?>
                    <div class="rv-col-title" style="margin-top:16px;">审核流程</div>
                    <?php foreach ($detailChain as $index => $reviewerId): ?>
                        <div class="rv-meta-row">
                            <span><?php echo $index + 1; ?>. <?php echo e(PostReview::nameOf($reviewerId)); ?></span>
                            <span>
                                <?php
                                $stepNow = (int)($detailPost['review_step'] ?? 0);
                                if (($detailPost['review_status'] ?? '') === PostReview::STATUS_APPROVED) {
                                    echo '已通过';
                                } elseif ($index < $stepNow) {
                                    echo '已通过';
                                } elseif ($index === $stepNow && ($detailPost['review_status'] ?? '') === PostReview::STATUS_PENDING) {
                                    echo '待审核';
                                } elseif (($detailPost['review_status'] ?? '') === PostReview::STATUS_REJECTED && $index === $stepNow) {
                                    echo '驳回';
                                } else {
                                    echo '未开始';
                                }
                                ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>

                <div class="rv-col-title" style="margin-top:16px;">审核时间线</div>
                <?php if ($timeline): ?>
                    <div class="rv-timeline">
                        <?php foreach ($timeline as $event): ?>
                            <?php
                            $eventClass = match ((string)$event['action']) {
                                'approve'  => 'is-approve',
                                'reject'   => 'is-reject',
                                'submit'   => 'is-submit',
                                default    => '',
                            };
                            ?>
                            <div class="rv-tl-item <?php echo $eventClass; ?>">
                                <div class="rv-tl-action"><?php echo e(PostReview::actionLabel((string)$event['action'])); ?></div>
                                <div class="rv-tl-user"><?php echo e($event['user_name'] ?? '系统'); ?> · <?php echo e((string)$event['created_at']); ?></div>
                                <?php if ((string)($event['note'] ?? '') !== ''): ?>
                                    <div class="rv-tl-note"><?php echo e((string)$event['note']); ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="rv-hint">暂无审核记录。</p>
                <?php endif; ?>
            </div>

            <div class="rv-col">
                <div class="rv-col-title">待审正文档（选中文字或点击图片可添加批注）</div>
                <div class="rv-doc-title"><?php echo e($detailTitle); ?></div>
                <div class="rv-content" id="rv-content"><?php echo $renderBody; ?></div>
            </div>

            <div class="rv-col">
                <div class="rv-col-title">批注（<?php echo count($annotations); ?>）</div>
                <?php if ($annotations): ?>
                    <?php foreach ($annotations as $annotation): ?>
                        <div class="rv-note-item">
                            <?php if ((string)$annotation['quote'] !== ''): ?>
                                <div class="rv-note-quote"><?php echo e((string)$annotation['quote']); ?></div>
                            <?php endif; ?>
                            <div class="rv-note-body"><?php echo e((string)$annotation['note']); ?></div>
                            <div class="rv-note-meta">
                                <span><?php echo e($annotation['user_name'] ?? '—'); ?> · <?php echo e((string)$annotation['created_at']); ?></span>
                                <?php if ($canReview): ?>
                                    <form method="post" action="" style="margin:0;" onsubmit="return true;">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="delete_annotation">
                                        <input type="hidden" name="post_id" value="<?php echo (int)$detailPost['id']; ?>">
                                        <input type="hidden" name="annotation_id" value="<?php echo (int)$annotation['id']; ?>">
                                        <button type="submit">删除</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="rv-hint">还没有批注。在正文中选中一段文字（或点击图片）即可添加。</p>
                <?php endif; ?>

                <?php if ($canReview): ?>
                    <div class="rv-col-title" style="margin-top:18px;">审核操作</div>
                    <form method="post" action="" class="rv-actions">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="approve">
                        <input type="hidden" name="post_id" value="<?php echo (int)$detailPost['id']; ?>">
                        <textarea name="note" rows="2" placeholder="通过备注（可选）"></textarea>
                        <button type="submit" class="btn btn-primary">通过</button>
                    </form>
                    <form method="post" action="" class="rv-actions" onsubmit="return wp_rv_check_reject(this)">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="reject">
                        <input type="hidden" name="post_id" value="<?php echo (int)$detailPost['id']; ?>">
                        <textarea name="note" rows="3" placeholder="不通过原因（必填，方便作者修改）" required></textarea>
                        <button type="submit" class="btn btn-secondary">不通过</button>
                    </form>
                <?php else: ?>
                    <div class="rv-col-title" style="margin-top:18px;">审核操作</div>
                    <p class="rv-hint">
                        <?php if (($detailPost['review_status'] ?? '') === PostReview::STATUS_PENDING): ?>
                            当前环节的审核人不是/尚未轮到你，暂时无法操作。
                        <?php else: ?>
                            这篇文章当前不在待审核状态。
                        <?php endif; ?>
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<button type="button" id="rv-bubble">添加批注</button>
<div id="rv-annotate-pop">
    <div id="rv-annotate-quote"></div>
    <textarea id="rv-annotate-note" placeholder="填写批注意见…"></textarea>
    <div class="rv-annotate-foot">
        <button type="button" class="btn btn-sm btn-secondary" onclick="wp_rv_close_pop()">取消</button>
        <button type="button" class="btn btn-sm btn-primary" onclick="wp_rv_save_annotation()">保存批注</button>
    </div>
</div>
<script>
window.WP_RV = {
    postId: <?php echo (int)$detailPost['id']; ?>,
    token: <?php echo json_encode(csrf_token(), JSON_UNESCAPED_SLASHES); ?>,
    endpoint: <?php echo json_encode(url('admin/index.php?page=reviews&ajax=annotate&status=' . $status), JSON_UNESCAPED_SLASHES); ?>,
    quotes: <?php echo json_encode(array_values(array_map(static fn($a) => (string)$a['quote'], $annotations)), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
};
(function () {
    if (!window.WP_RV) { return; }
    var content = document.getElementById('rv-content');
    var bubble = document.getElementById('rv-bubble');
    var pop = document.getElementById('rv-annotate-pop');
    var quoteBox = document.getElementById('rv-annotate-quote');
    var noteInput = document.getElementById('rv-annotate-note');
    var pendingQuote = '';
    if (!content || !bubble || !pop) { return; }

    // 把已有批注的原文高亮出来
    function highlight(quote) {
        var text = String(quote || '').trim();
        if (text === '' || text.indexOf('[图片]') === 0) { return; }
        var walker = document.createTreeWalker(content, NodeFilter.SHOW_TEXT, null);
        var node;
        while ((node = walker.nextNode())) {
            var idx = node.nodeValue.indexOf(text);
            if (idx === -1) { continue; }
            var range = document.createRange();
            range.setStart(node, idx);
            range.setEnd(node, idx + text.length);
            var mark = document.createElement('mark');
            mark.className = 'rv-mark';
            try {
                range.surroundContents(mark);
            } catch (e) {
                return;
            }
            return;
        }
    }
    (window.WP_RV.quotes || []).forEach(highlight);

    function hideBubble() { bubble.style.display = 'none'; }
    function closePop() { pop.style.display = 'none'; noteInput.value = ''; }
    window.wp_rv_close_pop = closePop;

    content.addEventListener('mouseup', function (event) {
        var target = event.target;
        var sel = window.getSelection();
        var text = sel ? String(sel.toString()).trim() : '';
        if (text === '' && target && target.tagName === 'IMG') {
            text = '[图片] ' + (target.getAttribute('src') || '');
        }
        if (text === '') { hideBubble(); return; }
        pendingQuote = text.length > 500 ? text.slice(0, 500) : text;
        var rect = null;
        if (sel && sel.rangeCount > 0 && String(sel.toString()).trim() !== '') {
            rect = sel.getRangeAt(0).getBoundingClientRect();
        }
        if (!rect || (!rect.width && !rect.height)) {
            rect = (target || content).getBoundingClientRect();
        }
        bubble.style.left = Math.max(8, rect.left) + 'px';
        bubble.style.top = Math.max(8, rect.top - 34) + 'px';
        bubble.style.display = 'block';
    });

    document.addEventListener('mousedown', function (event) {
        if (event.target === bubble) { return; }
        if (!content.contains(event.target)) { hideBubble(); }
    });

    bubble.addEventListener('click', function () {
        quoteBox.textContent = pendingQuote;
        noteInput.value = '';
        pop.style.display = 'block';
        pop.style.left = Math.min(window.innerWidth - 300, Math.max(8, parseFloat(bubble.style.left || '8'))) + 'px';
        pop.style.top = Math.min(window.innerHeight - 210, Math.max(8, parseFloat(bubble.style.top || '8'))) + 'px';
        hideBubble();
        noteInput.focus();
    });

    window.wp_rv_save_annotation = function () {
        var note = noteInput.value.trim();
        if (note === '') { noteInput.focus(); return; }
        var body = new FormData();
        body.append('_token', window.WP_RV.token);
        body.append('post_id', window.WP_RV.postId);
        body.append('quote', pendingQuote);
        body.append('note', note);
        fetch(window.WP_RV.endpoint, { method: 'POST', body: body, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res.ok) { alert(res.error || '保存失败'); return; }
                window.location.reload();
            })
            .catch(function () { alert('保存失败，请重试'); });
    };
})();

function wp_rv_check_reject(form) {
    var note = form.querySelector('textarea[name="note"]');
    if (note && note.value.trim() === '') {
        alert('请填写不通过的原因，方便作者修改。');
        note.focus();
        return false;
    }
    return true;
}
</script>
<?php endif; ?>
<?php
$content = ob_get_clean();
admin_render_content($content);
