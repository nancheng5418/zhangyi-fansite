<?php
require_once __DIR__ . '/inc.php';
require_admin();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (csrf_ok($_POST['csrf'] ?? null)) {
        $id     = (int) ($_POST['id'] ?? 0);
        $action = (string) ($_POST['action'] ?? '');
        if ($id > 0 && $action === 'ban') {
            [$until, $banError] = admin_ban_until_from_request($_POST['until'] ?? null, $_POST['days'] ?? 0);
            if ($banError !== null) {
                admin_redirect('users.php?' . http_build_query($_GET), 'banbad');
            }
            admin_apply_ban($db, $id, $until);
            admin_redirect('users.php?' . http_build_query($_GET), 'banned');
        }
        if ($id > 0 && $action === 'unban') {
            admin_apply_unban($db, $id);
            admin_redirect('users.php?' . http_build_query($_GET), 'unbanned');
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
        <p>共 <?= $total ?> 位注册用户。封禁可设时长，到期自动解封；封禁期间无法登录、发帖、点赞和回应，历史内容保留。</p>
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
                <td>
                    <?php if (!user_is_banned($u)): ?>
                        <span class="badge on">正常</span>
                    <?php else: ?>
                        <span class="badge off">封禁</span>
                        <em class="ban-until"><?= e(user_ban_text($u)) ?></em>
                    <?php endif; ?>
                </td>
                <td class="nowrap muted"><?= e(date('Y-m-d', strtotime($u['created_at']))) ?></td>
                <td class="nowrap muted"><?= $u['last_login'] ? e(date('m-d H:i', strtotime($u['last_login']))) : '—' ?></td>
                <td class="row-actions">
                    <?php if (!user_is_banned($u)): ?>
                        <form method="post" action="users.php?<?= e(http_build_query($_GET)) ?>" class="ban-form">
                            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                            <input type="hidden" name="action" value="ban">
                            <select class="ban-select" name="days" aria-label="封禁时长">
                                <option value="1">1 天</option>
                                <option value="3">3 天</option>
                                <option value="7" selected>7 天</option>
                                <option value="30">30 天</option>
                                <option value="90">90 天</option>
                                <option value="0">永久</option>
                                <option value="-1">自定义…</option>
                            </select>
                            <input class="ban-time" type="datetime-local" name="until" aria-label="自定义解封时间" hidden>
                            <button class="btn-mini danger" type="submit" onclick="return confirm('确定封禁这个用户？');">封禁</button>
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
<script>
(function () {
    document.querySelectorAll('.ban-form').forEach(function (form) {
        var sel = form.querySelector('.ban-select');
        var time = form.querySelector('.ban-time');
        if (!sel || !time) { return; }
        function sync() {
            var custom = sel.value === '-1';
            time.hidden = !custom;
            time.required = custom;
            if (custom && !time.value) {
                var d = new Date(Date.now() + 7 * 86400000);
                var pad = function (n) { return String(n).padStart(2, '0'); };
                time.value = d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes());
            }
        }
        sel.addEventListener('change', sync);
        sync();
    });
})();
</script>
<?php admin_footer(); ?>
