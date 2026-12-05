<?php
require_once __DIR__ . '/inc.php';
require_admin();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (csrf_ok($_POST['csrf'] ?? null)) {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id > 0) {
                $db->prepare('DELETE FROM moderation_logs WHERE id = ?')->execute([$id]);
            }
            admin_redirect('moderation.php?' . http_build_query($_GET), 'deleted_log');
        }
        if ($action === 'clear') {
            $db->exec('DELETE FROM moderation_logs');
            admin_redirect('moderation.php', 'logs_cleared');
        }
    }
    admin_redirect('moderation.php');
}

$q    = trim((string) ($_GET['q'] ?? ''));
$page = admin_page_param();
$per  = 30;

$where = [];
$args  = [];
if ($q !== '') {
    $where[] = '(username LIKE ? OR content LIKE ? OR reason LIKE ?)';
    $args[]  = '%' . $q . '%';
    $args[]  = '%' . $q . '%';
    $args[]  = '%' . $q . '%';
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$stmt = $db->prepare('SELECT COUNT(*) FROM moderation_logs' . $whereSql);
$stmt->execute($args);
$total = (int) $stmt->fetchColumn();

$pages  = max(1, (int) ceil($total / $per));
$page   = min($page, $pages);
$offset = ($page - 1) * $per;

$stmt = $db->prepare(
    'SELECT * FROM moderation_logs' . $whereSql .
    ' ORDER BY id DESC LIMIT ' . $per . ' OFFSET ' . $offset
);
$stmt->execute($args);
$rows = $stmt->fetchAll();

$baseQuery = 'moderation.php' . ($q !== '' ? '?' . http_build_query(['q' => $q]) . '&' : '?');

admin_header('moderation', '审核记录');
?>
<div class="admin-page-head">
    <div>
        <h1>审核记录</h1>
        <p>共 <?= $total ?> 条被拦下的发帖或回应。只记录拦截结果，正常内容不落库。AI 与本地规则都会标注来源。</p>
    </div>
    <?php if ($total > 0): ?>
        <form method="post" action="moderation.php" onsubmit="return confirm('清空全部审核记录？此操作不可恢复。')">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="clear">
            <button class="btn-mini danger" type="submit">清空记录</button>
        </form>
    <?php endif; ?>
</div>

<form class="admin-filter" method="get" action="moderation.php">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="搜昵称、内容或原因">
    <button class="btn-solid btn-sm" type="submit">筛选</button>
    <a class="btn-line btn-sm" href="moderation.php">重置</a>
</form>

<div class="admin-table-wrap">
    <table class="admin-table moderation-table">
        <thead>
        <tr>
            <th style="width:52px">ID</th>
            <th style="width:120px">用户</th>
            <th>内容</th>
            <th style="width:84px">来源</th>
            <th style="width:84px">类别</th>
            <th style="width:180px">原因</th>
            <th style="width:136px">时间</th>
            <th style="width:64px">操作</th>
        </tr>
        </thead>
        <tbody>
        <?php if (!$rows): ?>
            <tr><td colspan="8" class="empty">还没有拦截记录。正常内容不会出现在这里。</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td class="muted"><?= (int) $r['id'] ?></td>
                <td><a href="users.php?q=<?= e(urlencode($r['username'])) ?>"><?= e($r['username'] !== '' ? $r['username'] : '—') ?></a></td>
                <td><span class="cell-text" title="<?= e($r['content']) ?>"><?= e(mb_substr($r['content'], 0, 80, 'UTF-8')) ?></span></td>
                <td><span class="badge <?= $r['source'] === 'ai' ? 'on' : 'off' ?>"><?= $r['source'] === 'ai' ? 'AI 接口' : '本地规则' ?></span></td>
                <td><?= $r['category'] !== '' ? '<span class="badge off">' . e($r['category']) . '</span>' : '—' ?></td>
                <td class="muted"><?= e($r['reason']) ?></td>
                <td class="nowrap muted"><?= e($r['created_at']) ?></td>
                <td class="row-actions">
                    <form method="post" action="moderation.php?<?= e(http_build_query($_GET)) ?>">
                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                        <input type="hidden" name="action" value="delete">
                        <button class="btn-mini" type="submit">删除</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?= admin_pager($page, $total, $per, $baseQuery) ?>
<?php admin_footer(); ?>
