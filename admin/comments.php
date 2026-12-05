<?php
require_once __DIR__ . '/inc.php';
require_admin();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (csrf_ok($_POST['csrf'] ?? null)) {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $db->prepare('DELETE FROM comments WHERE id = ?')->execute([$id]);
        }
    }
    admin_redirect('comments.php?' . http_build_query($_GET), 'comment_deleted');
}

$q    = trim((string) ($_GET['q'] ?? ''));
$page = admin_page_param();
$per  = 20;

$where = [];
$args  = [];
if ($q !== '') {
    $where[] = '(c.content LIKE ? OR c.author_name LIKE ? OR u.username LIKE ?)';
    $args[]  = '%' . $q . '%';
    $args[]  = '%' . $q . '%';
    $args[]  = '%' . $q . '%';
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$stmt = $db->prepare('SELECT COUNT(*) FROM comments c LEFT JOIN users u ON u.id = c.user_id' . $whereSql);
$stmt->execute($args);
$total = (int) $stmt->fetchColumn();

$pages = max(1, (int) ceil($total / $per));
$page  = min($page, $pages);
$offset = ($page - 1) * $per;

$stmt = $db->prepare(
    'SELECT c.*, COALESCE(u.username, c.author_name) AS username, p.content AS post_content
     FROM comments c
     LEFT JOIN users u ON u.id = c.user_id
     LEFT JOIN posts p ON p.id = c.post_id'
    . $whereSql .
    ' ORDER BY c.created_at DESC, c.id DESC LIMIT ' . $per . ' OFFSET ' . $offset
);
$stmt->execute($args);
$rows = $stmt->fetchAll();

$baseQuery = 'comments.php' . ($q !== '' ? '?q=' . urlencode($q) . '&' : '?');

admin_header('comments', '回应管理');
?>
<div class="admin-page-head">
    <div>
        <h1>回应管理</h1>
        <p>共 <?= $total ?> 条回应。发现人身攻击、广告或引战内容，直接删除这一条即可。</p>
    </div>
</div>

<form class="admin-filter" method="get" action="comments.php">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="搜回应内容或作者昵称">
    <button class="btn-solid btn-sm" type="submit">筛选</button>
    <a class="btn-line btn-sm" href="comments.php">重置</a>
</form>

<div class="admin-table-wrap">
    <table class="admin-table comments-table">
        <thead>
        <tr>
            <th style="width:52px">ID</th>
            <th style="width:110px">作者</th>
            <th>回应内容</th>
            <th style="width:220px">所属帖子</th>
            <th style="width:104px">时间</th>
            <th style="width:80px">操作</th>
        </tr>
        </thead>
        <tbody>
        <?php if (!$rows): ?>
            <tr><td colspan="6" class="empty">还没有回应。</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $c): ?>
            <tr>
                <td class="muted"><?= (int) $c['id'] ?></td>
                <td><?= e($c['username']) ?></td>
                <td class="cell-text"><?= e($c['content']) ?></td>
                <td class="cell-text muted"><?= $c['post_content'] !== null ? e(mb_substr($c['post_content'], 0, 26)) : '（帖子已删除）' ?></td>
                <td class="nowrap muted"><?= e(date('m-d H:i', strtotime($c['created_at']))) ?></td>
                <td class="row-actions">
                    <form method="post" action="comments.php?<?= e(http_build_query($_GET)) ?>" onsubmit="return confirm('删除这条回应？');">
                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                        <button class="btn-mini danger" type="submit">删除</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?= admin_pager($page, $total, $per, $baseQuery) ?>
<?php admin_footer(); ?>
