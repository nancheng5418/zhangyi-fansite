<?php
require_once __DIR__ . '/inc.php';
require_admin();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (csrf_ok($_POST['csrf'] ?? null)) {
        $id     = (int) ($_POST['id'] ?? 0);
        $action = (string) ($_POST['action'] ?? '');
        if ($id > 0 && in_array($action, ['ban', 'unban'], true)) {
            $db->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$action === 'ban' ? 0 : 1, $id]);
            admin_redirect('users.php?' . http_build_query($_GET), $action === 'ban' ? 'banned' : 'unbanned');
        }
    }
    admin_redirect('users.php');
}

$q     = trim((string) ($_GET['q'] ?? ''));
$state = (string) ($_GET['state'] ?? '');
$page  = admin_page_param();
$per   = 20;

$where = [];
$args  = [];
if ($q !== '') {
    $where[] = 'u.username LIKE ?';
    $args[]  = '%' . $q . '%';
}
if ($state === 'on') {
    $where[] = 'u.status = 1';
} elseif ($state === 'off') {
    $where[] = 'u.status = 0';
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$stmt = $db->prepare('SELECT COUNT(*) FROM users u' . $whereSql);
$stmt->execute($args);
$total = (int) $stmt->fetchColumn();

$pages  = max(1, (int) ceil($total / $per));
$page   = min($page, $pages);
$offset = ($page - 1) * $per;

$stmt = $db->prepare(
    'SELECT u.*,
            (SELECT COUNT(*) FROM posts p WHERE p.user_id = u.id) AS post_count,
            (SELECT COUNT(*) FROM comments c WHERE c.user_id = u.id) AS comment_count
     FROM users u' . $whereSql .
    ' ORDER BY u.created_at DESC LIMIT ' . $per . ' OFFSET ' . $offset
);
$stmt->execute($args);
$rows = $stmt->fetchAll();

$baseQuery = 'users.php' . (($q !== '' || $state !== '') ? '?' . http_build_query(array_filter(['q' => $q, 'state' => $state], static fn ($v) => $v !== '')) . '&' : '?');

admin_header('users', '用户管理');
?>
<div class="admin-page-head">
    <div>
        <h1>用户管理</h1>
        <p>共 <?= $total ?> 位注册用户。停用后无法登录、发帖、点赞和回应，历史内容保留。</p>
    </div>
</div>

<form class="admin-filter" method="get" action="users.php">
    <select name="state">
        <option value="">全部</option>
        <option value="on" <?= $state === 'on' ? 'selected' : '' ?>>正常</option>
        <option value="off" <?= $state === 'off' ? 'selected' : '' ?>>已停用</option>
    </select>
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="搜昵称">
    <button class="btn-solid btn-sm" type="submit">筛选</button>
    <a class="btn-line btn-sm" href="users.php">重置</a>
</form>

<div class="admin-table-wrap">
    <table class="admin-table users-table">
        <thead>
        <tr>
            <th style="width:52px">ID</th>
            <th style="width:44px">头像</th>
            <th style="width:128px">昵称</th>
            <th>邮箱</th>
            <th style="width:60px">帖子</th>
            <th style="width:60px">回应</th>
            <th style="width:76px">状态</th>
            <th style="width:100px">注册时间</th>
            <th style="width:100px">最后登录</th>
            <th style="width:80px">操作</th>
        </tr>
        </thead>
        <tbody>
        <?php if (!$rows): ?>
            <tr><td colspan="10" class="empty">没有符合条件的用户。</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $u): ?>
            <tr class="user-row">
                <td class="muted"><?= (int) $u['id'] ?></td>
                <td>
                    <?php $av = avatar_url($u['avatar'] ?? ''); ?>
                    <?php if ($av !== '' && is_file(dirname(__DIR__) . '/' . $av)): ?>
                        <img src="../<?= e($av) ?>" alt="" style="width:30px;height:30px;object-fit:cover;border:1px solid rgba(200,162,69,.3);display:block;">
                    <?php else: ?>
                        <span class="muted">—</span>
                    <?php endif; ?>
                </td>
                <td><a class="table-link" href="user.php?id=<?= (int) $u['id'] ?>"><?= e($u['username']) ?></a></td>
                <td class="muted"><?= $u['email'] ? e($u['email']) : '—' ?></td>
                <td><?= (int) $u['post_count'] ?></td>
                <td><?= (int) $u['comment_count'] ?></td>
                <td><?= (int) $u['status'] === 1 ? '<span class="badge on">正常</span>' : '<span class="badge off">停用</span>' ?></td>
                <td class="nowrap muted"><?= e(date('Y-m-d', strtotime($u['created_at']))) ?></td>
                <td class="nowrap muted"><?= $u['last_login'] ? e(date('m-d H:i', strtotime($u['last_login']))) : '—' ?></td>
                <td class="row-actions">
                    <?php if ((int) $u['status'] === 1): ?>
                        <form method="post" action="users.php?<?= e(http_build_query($_GET)) ?>">
                            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                            <input type="hidden" name="action" value="ban">
                            <button class="btn-mini" type="submit">停用</button>
                        </form>
                    <?php else: ?>
                        <form method="post" action="users.php?<?= e(http_build_query($_GET)) ?>">
                            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                            <input type="hidden" name="action" value="unban">
                            <button class="btn-mini" type="submit">恢复</button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?= admin_pager($page, $total, $per, $baseQuery) ?>
<?php admin_footer(); ?>
