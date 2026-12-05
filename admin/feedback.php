<?php
/**
 * 意见反馈：前台提交的内容在这里集中查看，站长可以直接用邮箱回信。
 * 状态：0 待回复 / 1 已回复 / 2 已关闭
 */
require_once __DIR__ . '/inc.php';
$admin = require_admin();

$STATUS = [
    0 => ['待回复', 'off'],
    1 => ['已回复', 'on'],
    2 => ['已关闭', ''],
];

$error = '';
$notice = '';

/* ---------------- 处理动作 ---------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok($_POST['csrf'] ?? null)) {
        $error = '页面已过期，请刷新后重试。';
    } else {
        $act = (string) ($_POST['act'] ?? '');
        $id  = (int) ($_POST['id'] ?? 0);

        if ($id <= 0) {
            $error = '反馈编号不正确。';
        } elseif ($act === 'reply') {
            $reply = trim((string) ($_POST['reply'] ?? ''));
            if (mb_strlen($reply, 'UTF-8') < 2) {
                $error = '回复内容太短了。';
            } elseif (mb_strlen($reply, 'UTF-8') > 2000) {
                $error = '回复最多 2000 字。';
            } else {
                $stmt = $db->prepare('SELECT * FROM feedback WHERE id = ?');
                $stmt->execute([$id]);
                $fb = $stmt->fetch();
                if (!$fb) {
                    $error = '这条反馈不存在，可能已被删除。';
                } else {
                    $upd = $db->prepare('UPDATE feedback SET reply = ?, status = 1, replied_at = ?, replied_by = ? WHERE id = ?');
                    $upd->execute([$reply, date('Y-m-d H:i:s'), (string) $admin['username'], $id]);

                    $site = defined('SITE_URL') && SITE_URL !== '' ? SITE_URL : ('https://' . ($_SERVER['HTTP_HOST'] ?? 'zy.xn--6kru7h.shop'));
                    $body = "你好" . ($fb['name'] !== '' ? '，' . $fb['name'] : '') . "：\n\n"
                        . "你通过「译家人」提交的反馈（编号 #" . $id . "）我们看到了，谢谢你说这些。\n\n"
                        . "你的反馈：\n" . $fb['content'] . "\n\n"
                        . "站长的回复：\n" . $reply . "\n\n"
                        . "——译家人站长\n" . $site . "\n";
                    $sent = send_mail_message((string) $fb['email'], '【译家人】关于你反馈的回复（#' . $id . '）', $body);
                    if (!empty($sent['ok'])) {
                        $mode = (string) ($sent['mode'] ?? '');
                        $notice = $mode === 'log'
                            ? '已记录回复。当前邮件是「测试日志」模式，回信只写进 storage 日志，没有真正发出；在「邮件 / AI」里配好 SMTP 后就会自动发信。'
                            : '回复已保存并发送到 ' . $fb['email'];
                        security_log('feedback_replied', 'id=' . $id);
                    } else {
                        $error = '回复已保存，但邮件没发出去：' . ($sent['error'] ?? '未知错误');
                    }
                }
            }
        } elseif ($act === 'close' || $act === 'reopen' || $act === 'delete') {
            if ($act === 'delete') {
                $db->prepare('DELETE FROM feedback WHERE id = ?')->execute([$id]);
                admin_redirect('feedback.php', 'fb_deleted');
            }
            $status = $act === 'close' ? 2 : 0;
            $db->prepare('UPDATE feedback SET status = ? WHERE id = ?')->execute([$status, $id]);
            admin_redirect('feedback.php?view=item&id=' . $id, $act === 'close' ? 'fb_closed' : 'fb_reopened');
        } else {
            $error = '未知操作。';
        }
    }
}

/* ---------------- 列表数据 ---------------- */
$filter = (string) ($_GET['status'] ?? 'all');
$where  = '';
$params = [];
if ($filter === 'wait') {
    $where = 'WHERE status = 0';
} elseif ($filter === 'done') {
    $where = 'WHERE status = 1';
} elseif ($filter === 'closed') {
    $where = 'WHERE status = 2';
}

$counts = ['all' => 0, 'wait' => 0, 'done' => 0, 'closed' => 0];
foreach ($db->query('SELECT status, COUNT(*) AS c FROM feedback GROUP BY status')->fetchAll() as $row) {
    $counts['all'] += (int) $row['c'];
    $map = [0 => 'wait', 1 => 'done', 2 => 'closed'];
    if (isset($map[(int) $row['status']])) {
        $counts[$map[(int) $row['status']]] += (int) $row['c'];
    }
}

$perPage = 20;
$page    = admin_page_param();
$total   = (int) $db->query('SELECT COUNT(*) FROM feedback ' . $where)->fetchColumn();
$offset  = max(0, ($page - 1) * $perPage);
$list    = $db->prepare('SELECT * FROM feedback ' . $where . ' ORDER BY status ASC, id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset);
$list->execute();
$rows = $list->fetchAll();

/* ---------------- 单条详情 ---------------- */
$viewId = (int) ($_GET['id'] ?? 0);
$item   = null;
if ($viewId > 0) {
    $stmt = $db->prepare('SELECT * FROM feedback WHERE id = ?');
    $stmt->execute([$viewId]);
    $item = $stmt->fetch() ?: null;
    if (!$item) {
        $error = $error !== '' ? $error : '这条反馈不存在，可能已被删除。';
    }
}

admin_header('feedback', $item ? '反馈 #' . $item['id'] : '意见反馈');
?>
<div class="admin-page-head">
    <div>
        <h1><?= $item ? '反馈 #' . (int) $item['id'] : '意见反馈' ?></h1>
        <p><?= $item ? '看完整内容，写回复，点发送就会用邮箱回给对方。' : '前台右下角「意见反馈」提交的内容都汇总在这里，按时间倒序，待回复的排最前。' ?></p>
    </div>
    <?php if ($item): ?>
        <a class="btn-line btn-sm" href="feedback.php">← 返回列表</a>
    <?php endif; ?>
</div>

<?php if ($notice !== ''): ?>
    <div class="admin-flash ok"><span><?= e($notice) ?></span></div>
<?php endif; ?>
<?php if ($error !== ''): ?>
    <div class="admin-flash bad"><span><?= e($error) ?></span></div>
<?php endif; ?>

<?php if ($item): ?>
    <?php $st = (int) $item['status']; ?>
    <div class="admin-block">
        <div class="block-head">
            <h2><?= e($item['name'] !== '' ? $item['name'] : '匿名影迷') ?> · <?= e($item['email']) ?></h2>
            <span class="badge <?= e($STATUS[$st][1] ?? 'off') ?>"><?= e($STATUS[$st][0] ?? '未知') ?></span>
        </div>
        <p class="admin-tip">
            提交时间：<?= e($item['created_at']) ?>
            · 来源页面：<?= e($item['page'] !== '' ? $item['page'] : '未知') ?>
            · IP：<?= e($item['ip']) ?>
            <?= (int) $item['user_id'] > 0 ? '· 已登录用户 #' . (int) $item['user_id'] : '· 未登录访客' ?>
        </p>
        <div class="code-area" style="white-space:pre-wrap;max-height:none;"><?= e($item['content']) ?></div>

        <?php if (!empty($item['reply'])): ?>
            <div class="admin-tip" style="margin-top:16px;">上次回复（<?= e((string) $item['replied_at']) ?> · <?= e($item['replied_by']) ?>）</div>
            <div class="code-area" style="white-space:pre-wrap;max-height:none;"><?= e($item['reply']) ?></div>
        <?php endif; ?>

        <form method="post" style="margin-top:18px;">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
            <input type="hidden" name="act" value="reply">
            <label class="admin-tip" for="replyBox">回复内容（会以邮件形式发到 <?= e($item['email']) ?>）</label>
            <textarea id="replyBox" name="reply" class="code-area" rows="7" style="width:100%;font-family:var(--sans);"
                      placeholder="谢谢你的反馈，这个我们已经在改了……"><?= e((string) ($item['reply'] ?? '')) ?></textarea>
            <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:12px;">
                <button class="btn-solid btn-sm" type="submit">发送回复邮件</button>
                <?php if ($st !== 2): ?>
                    <button class="btn-line btn-sm" type="submit" name="act" value="close">标记为已关闭</button>
                <?php else: ?>
                    <button class="btn-line btn-sm" type="submit" name="act" value="reopen">重新打开</button>
                <?php endif; ?>
                <button class="btn-line btn-sm" type="submit" name="act" value="delete"
                        onclick="return confirm('确定删除这条反馈？删除后无法恢复。');">删除</button>
            </div>
        </form>
    </div>

<?php else: ?>
    <div class="admin-filter">
        <a href="feedback.php" class="<?= $filter === 'all' ? 'on' : '' ?>">全部 <?= $counts['all'] ?></a>
        <a href="feedback.php?status=wait" class="<?= $filter === 'wait' ? 'on' : '' ?>">待回复 <?= $counts['wait'] ?></a>
        <a href="feedback.php?status=done" class="<?= $filter === 'done' ? 'on' : '' ?>">已回复 <?= $counts['done'] ?></a>
        <a href="feedback.php?status=closed" class="<?= $filter === 'closed' ? 'on' : '' ?>">已关闭 <?= $counts['closed'] ?></a>
    </div>

    <div class="admin-table-wrap">
        <table class="admin-table">
            <thead>
            <tr>
                <th style="width:56px;">#</th>
                <th style="width:110px;">称呼</th>
                <th style="width:180px;">邮箱</th>
                <th>内容</th>
                <th style="width:90px;">状态</th>
                <th style="width:140px;">时间</th>
                <th style="width:80px;">操作</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="7" class="muted">还没有收到反馈。</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $r): ?>
                <?php $st = (int) $r['status']; ?>
                <tr>
                    <td><?= (int) $r['id'] ?></td>
                    <td><?= e($r['name'] !== '' ? $r['name'] : '匿名') ?></td>
                    <td class="muted" style="word-break:break-all;"><?= e($r['email']) ?></td>
                    <td>
                        <a href="feedback.php?view=item&id=<?= (int) $r['id'] ?>">
                            <?= e(mb_substr((string) $r['content'], 0, 46, 'UTF-8')) ?><?= mb_strlen((string) $r['content'], 'UTF-8') > 46 ? '…' : '' ?>
                        </a>
                    </td>
                    <td><span class="badge <?= e($STATUS[$st][1] ?? 'off') ?>"><?= e($STATUS[$st][0] ?? '未知') ?></span></td>
                    <td class="muted"><?= e($r['created_at']) ?></td>
                    <td><a class="btn-mini" href="feedback.php?view=item&id=<?= (int) $r['id'] ?>"><?= $st === 0 ? '回复' : '查看' ?></a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= admin_pager($page, $total, $perPage, 'feedback.php?' . ($filter !== 'all' ? 'status=' . urlencode($filter) . '&' : '')) ?>
<?php endif; ?>

<?php admin_footer(); ?>