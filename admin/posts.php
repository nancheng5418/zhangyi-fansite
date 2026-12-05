<?php
require_once __DIR__ . '/inc.php';
require_admin();

$topics = TOPICS;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!csrf_ok($_POST['csrf'] ?? null)) {
        admin_redirect('posts.php', '');
    }
    $id     = (int) ($_POST['id'] ?? 0);
    $action = (string) ($_POST['action'] ?? '');
    if ($id > 0) {
        if ($action === 'hide') {
            $db->prepare('UPDATE posts SET status = 0 WHERE id = ?')->execute([$id]);
            admin_redirect('posts.php?' . http_build_query($_GET), 'hidden');
        } elseif ($action === 'show') {
            $db->prepare('UPDATE posts SET status = 1 WHERE id = ?')->execute([$id]);
            admin_redirect('posts.php?' . http_build_query($_GET), 'shown');
        } elseif ($action === 'delete') {
            $db->beginTransaction();
            $db->prepare('DELETE FROM comments WHERE post_id = ?')->execute([$id]);
            $db->prepare('DELETE FROM post_likes WHERE post_id = ?')->execute([$id]);
            $db->prepare('DELETE FROM posts WHERE id = ?')->execute([$id]);
            $db->commit();
            admin_redirect('posts.php?' . http_build_query($_GET), 'deleted');
        } elseif ($action === 'delete_comment') {
            $commentId = (int) ($_POST['comment_id'] ?? 0);
            if ($commentId > 0) {
                $db->prepare('DELETE FROM comments WHERE id = ?')->execute([$commentId]);
            }
            admin_redirect('posts.php?' . http_build_query($_GET), 'comment_deleted');
        }
    }
    admin_redirect('posts.php');
}

$status = (string) ($_GET['status'] ?? '');
$q      = trim((string) ($_GET['q'] ?? ''));
$topic  = (string) ($_GET['topic'] ?? '');
$page   = admin_page_param();
$per    = 20;

$where = [];
$args  = [];

if ($status === 'on') {
    $where[] = 'p.status = 1';
} elseif ($status === 'off') {
    $where[] = 'p.status = 0';
}
if ($q !== '') {
    $where[] = '(p.content LIKE ? OR p.author_name LIKE ? OR u.username LIKE ?)';
    $args[]  = '%' . $q . '%';
    $args[]  = '%' . $q . '%';
    $args[]  = '%' . $q . '%';
}
if ($topic !== '' && in_array($topic, $topics, true)) {
    $where[] = 'p.topic = ?';
    $args[]  = $topic;
}

$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$stmt = $db->prepare('SELECT COUNT(*) FROM posts p LEFT JOIN users u ON u.id = p.user_id' . $whereSql);
$stmt->execute($args);
$total = (int) $stmt->fetchColumn();

$pages = max(1, (int) ceil($total / $per));
if ($page > $pages) {
    $page = $pages;
}
$offset = ($page - 1) * $per;

$stmt = $db->prepare(
    'SELECT p.*, COALESCE(u.username, p.author_name) AS username, COALESCE(u.status, 1) AS user_status,
            (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id) AS comment_count
     FROM posts p LEFT JOIN users u ON u.id = p.user_id'
    . $whereSql .
    ' ORDER BY p.created_at DESC LIMIT ' . $per . ' OFFSET ' . $offset
);
$stmt->execute($args);
$rows = $stmt->fetchAll();

$commentsByPost = [];
if ($rows) {
    $postIds = array_map(static fn ($r) => (int) $r['id'], $rows);
    $marks = implode(',', array_fill(0, count($postIds), '?'));
    $cStmt = $db->prepare(
        'SELECT c.*, COALESCE(u.username, c.author_name) AS username
         FROM comments c LEFT JOIN users u ON u.id = c.user_id
         WHERE c.post_id IN (' . $marks . ')
         ORDER BY c.created_at ASC, c.id ASC'
    );
    $cStmt->execute($postIds);
    foreach ($cStmt->fetchAll() as $c) {
        $commentsByPost[(int) $c['post_id']][] = $c;
    }
}

$baseQuery = 'posts.php?' . http_build_query(array_filter([
    'status' => $status,
    'q'      => $q,
    'topic'  => $topic,
], static fn ($v) => $v !== '')) . '&';

admin_header('posts', '帖子管理');
?>
<div class="admin-page-head">
    <div>
        <h1>帖子管理</h1>
        <p>共 <?= $total ?> 条符合条件。隐藏只是前台不展示，删除会连同回应和点赞一起清掉。</p>
    </div>
</div>

<form class="admin-filter" method="get" action="posts.php">
    <select name="status">
        <option value="">全部状态</option>
        <option value="on" <?= $status === 'on' ? 'selected' : '' ?>>展示中</option>
        <option value="off" <?= $status === 'off' ? 'selected' : '' ?>>已隐藏</option>
    </select>
    <select name="topic">
        <option value="">全部话题</option>
        <?php foreach ($topics as $t): ?>
            <option value="<?= e($t) ?>" <?= $topic === $t ? 'selected' : '' ?>><?= e($t) ?></option>
        <?php endforeach; ?>
    </select>
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="搜内容或作者昵称">
    <button class="btn-solid btn-sm" type="submit">筛选</button>
    <a class="btn-line btn-sm" href="posts.php">重置</a>
</form>

<div class="admin-table-wrap">
    <table class="admin-table posts-table">
        <thead>
        <tr>
            <th style="width:52px">ID</th>
            <th style="width:110px">作者</th>
            <th style="width:92px">话题</th>
            <th>内容</th>
            <th style="width:56px">赞</th>
            <th style="width:56px">回应</th>
            <th style="width:74px">状态</th>
            <th style="width:104px">时间</th>
            <th style="width:150px">操作</th>
        </tr>
        </thead>
        <tbody>
        <?php if (!$rows): ?>
            <tr><td colspan="9" class="empty">没有符合条件的帖子。</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $p): ?>
            <tr class="post-row">
                <td class="muted"><?= (int) $p['id'] ?></td>
                <td>
                    <?= e($p['username']) ?>
                    <?php if ((int) $p['user_status'] === 0): ?><span class="badge off">停用</span><?php endif; ?>
                </td>
                <td class="nowrap"><?= e($p['topic']) ?></td>
                <td class="cell-text"><?= e(mb_substr($p['content'], 0, 60)) ?><?= mb_strlen($p['content']) > 60 ? '…' : '' ?></td>
                <td><?= (int) $p['likes'] ?></td>
                <td><?= (int) $p['comment_count'] ?></td>
                <td><?= (int) $p['status'] === 1 ? '<span class="badge on">展示</span>' : '<span class="badge off">隐藏</span>' ?></td>
                <td class="nowrap muted"><?= e(date('m-d H:i', strtotime($p['created_at']))) ?></td>
                <td class="row-actions">
                    <?php if ((int) $p['status'] === 1): ?>
                        <form method="post" action="posts.php?<?= e(http_build_query($_GET)) ?>">
                            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                            <input type="hidden" name="action" value="hide">
                            <button class="btn-mini" type="submit">隐藏</button>
                        </form>
                    <?php else: ?>
                        <form method="post" action="posts.php?<?= e(http_build_query($_GET)) ?>">
                            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                            <input type="hidden" name="action" value="show">
                            <button class="btn-mini" type="submit">恢复</button>
                        </form>
                    <?php endif; ?>
                    <form method="post" action="posts.php?<?= e(http_build_query($_GET)) ?>" onsubmit="return confirm('确定删除这条帖子？回应和点赞会一起消失，无法恢复。');">
                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                        <input type="hidden" name="action" value="delete">
                        <button class="btn-mini danger" type="submit">删除</button>
                    </form>
                </td>
            </tr>
            <?php $postComments = $commentsByPost[(int) $p['id']] ?? []; ?>
            <tr class="post-comments-row">
                <td colspan="9">
                    <details class="post-comments">
                        <summary>
                            <span>回应 <?= count($postComments) ?></span>
                            <span class="summary-hint">展开 / 收起</span>
                        </summary>
                        <?php if (!$postComments): ?>
                            <div class="comment-empty">这条帖子还没有回应。</div>
                        <?php else: ?>
                            <div class="comment-mini-list">
                                <?php foreach ($postComments as $c): ?>
                                    <div class="comment-mini">
                                        <div class="comment-mini-head">
                                            <b><?= e($c['username']) ?></b>
                                            <span class="muted"><?= e(date('m-d H:i', strtotime($c['created_at']))) ?></span>
                                            <form method="post" action="posts.php?<?= e(http_build_query($_GET)) ?>" onsubmit="return confirm('删除这条回应？');">
                                                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                                <input type="hidden" name="action" value="delete_comment">
                                                <input type="hidden" name="comment_id" value="<?= (int) $c['id'] ?>">
                                                <button class="comment-del" type="submit">删除</button>
                                            </form>
                                        </div>
                                        <p><?= e($c['content']) ?></p>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </details>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?= admin_pager($page, $total, $per, $baseQuery) ?>
<?php admin_footer(); ?>
