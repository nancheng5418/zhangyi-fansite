<?php
/**
 * 用户详情：管理员查看单个用户的资料、活跃数据、最近帖子与回应。
 */
require_once __DIR__ . '/inc.php';
require_admin();

$id = (int) ($_GET['id'] ?? 0);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!csrf_ok($_POST['csrf'] ?? null)) {
        admin_redirect('users.php', '');
    }
    $action = (string) ($_POST['action'] ?? '');
    if ($id > 0 && $action === 'ban') {
        [$until, $banError] = admin_ban_until_from_request($_POST['until'] ?? null, $_POST['days'] ?? 0);
        if ($banError !== null) {
            admin_redirect('user.php?id=' . $id, 'banbad');
        }
        admin_apply_ban($db, $id, $until);
        admin_redirect('user.php?id=' . $id, 'banned');
    }
    if ($id > 0 && $action === 'unban') {
        admin_apply_unban($db, $id);
        admin_redirect('user.php?id=' . $id, 'unbanned');
    }
    admin_redirect('user.php?id=' . $id);
}

if ($id <= 0) {
    http_response_code(404);
    admin_header('users', '用户不存在');
    echo '<div class="admin-page-head"><div><h1>用户不存在</h1><p>这个用户可能已经被删除，或者链接不完整。</p></div></div>';
    echo '<a class="btn-line btn-sm" href="users.php">返回用户列表</a>';
    admin_footer();
    exit;
}

$stmt = $db->prepare('SELECT id, username, email, avatar, status, banned_until, created_at, last_login FROM users WHERE id = ?');
$stmt->execute([$id]);
$u = $stmt->fetch();
if (!$u) {
    http_response_code(404);
    admin_header('users', '用户不存在');
    echo '<div class="admin-page-head"><div><h1>用户不存在</h1><p>这个用户可能已经被删除，或者链接不完整。</p></div></div>';
    echo '<a class="btn-line btn-sm" href="users.php">返回用户列表</a>';
    admin_footer();
    exit;
}

$postCount = (int) $db->query('SELECT COUNT(*) FROM posts WHERE user_id = ' . (int) $id)->fetchColumn();
$commentCount = (int) $db->query('SELECT COUNT(*) FROM comments WHERE user_id = ' . (int) $id)->fetchColumn();
$likesGiven = (int) $db->query('SELECT COUNT(*) FROM post_likes WHERE user_id = ' . (int) $id)->fetchColumn();
$likesReceived = (int) $db->query('SELECT COALESCE(SUM(likes), 0) FROM posts WHERE user_id = ' . (int) $id)->fetchColumn();

$posts = $db->prepare('SELECT id, topic, content, likes, status, created_at FROM posts WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 10');
$posts->execute([$id]);
$recentPosts = $posts->fetchAll();

$comments = $db->prepare(
    'SELECT c.id, c.content, c.created_at, p.id AS post_id, p.content AS post_content
     FROM comments c LEFT JOIN posts p ON p.id = c.post_id
     WHERE c.user_id = ? ORDER BY c.created_at DESC, c.id DESC LIMIT 10'
);
$comments->execute([$id]);
$recentComments = $comments->fetchAll();

$av = avatar_url($u['avatar'] ?? '');
$avatarOk = $av !== '' && is_file(dirname(__DIR__) . '/' . $av);
$initial = mb_substr($u['username'], 0, 1, 'UTF-8');

admin_header('users', '用户详情');
?>
<div class="admin-page-head">
    <div>
        <h1>用户详情</h1>
        <p>查看该用户的资料与社区活动。停用后无法登录、发帖、点赞和回应，历史内容保留。</p>
    </div>
    <div class="row-actions">
        <a class="btn-line btn-sm" href="users.php">返回用户列表</a>
        <?php if (!user_is_banned($u)): ?>
            <form method="post" action="user.php?id=<?= (int) $u['id'] ?>" class="ban-form"
                  onsubmit="return confirm('确定封禁这个用户？');">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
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
                <button class="btn-mini danger" type="submit">封禁</button>
            </form>
        <?php else: ?>
            <span class="ban-until"><?= e(user_ban_text($u)) ?></span>
            <form method="post" action="user.php?id=<?= (int) $u['id'] ?>">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="unban">
                <button class="btn-mini" type="submit">立即解封</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<section class="admin-block user-hero">
    <div class="user-avatar">
        <?php if ($avatarOk): ?>
            <img src="../<?= e($av) ?>" alt="<?= e($u['username']) ?>">
        <?php else: ?>
            <span><?= e($initial) ?></span>
        <?php endif; ?>
    </div>
    <div class="user-main">
        <div class="user-name-line">
            <h2><?= e($u['username']) ?></h2>
            <?php if (!user_is_banned($u)): ?><span class="badge on">正常</span><?php else: ?><span class="badge off">封禁中</span><em class="ban-until"><?= e(user_ban_text($u)) ?></em><?php endif; ?>
        </div>
        <p class="user-email"><?= $u['email'] ? e($u['email']) : '未绑定邮箱' ?></p>
        <div class="user-facts">
            <span>ID <?= (int) $u['id'] ?></span>
            <span>注册于 <?= e(date('Y-m-d H:i', strtotime($u['created_at']))) ?></span>
            <span>最后登录 <?= $u['last_login'] ? e(date('Y-m-d H:i', strtotime($u['last_login']))) : '从未登录' ?></span>
        </div>
    </div>
    <div class="user-stat-grid">
        <div><strong><?= $postCount ?></strong><span>帖子</span></div>
        <div><strong><?= $commentCount ?></strong><span>回应</span></div>
        <div><strong><?= $likesReceived ?></strong><span>获赞</span></div>
        <div><strong><?= $likesGiven ?></strong><span>点赞</span></div>
    </div>
</section>

<div class="user-cols">
    <section class="admin-block">
        <div class="block-head"><h2>最近帖子</h2><a class="block-more" href="posts.php?q=<?= e(urlencode($u['username'])) ?>">在帖子管理中搜索 →</a></div>
        <?php if (!$recentPosts): ?>
            <p class="admin-tip" style="margin:0;">这个用户还没有发过帖子。</p>
        <?php else: ?>
            <div class="user-feed">
                <?php foreach ($recentPosts as $p): ?>
                    <article class="user-feed-item">
                        <div class="user-feed-head">
                            <span class="badge <?= (int) $p['status'] === 1 ? 'on' : 'off' ?>"><?= (int) $p['status'] === 1 ? '展示' : '隐藏' ?></span>
                            <span class="muted"><?= e($p['topic']) ?></span>
                            <span class="muted"><?= e(date('m-d H:i', strtotime($p['created_at']))) ?></span>
                            <span class="muted"><?= (int) $p['likes'] ?> 赞</span>
                        </div>
                        <p><?= e(mb_substr($p['content'], 0, 180)) ?><?= mb_strlen($p['content']) > 180 ? '…' : '' ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="admin-block">
        <div class="block-head"><h2>最近回应</h2><a class="block-more" href="comments.php?q=<?= e(urlencode($u['username'])) ?>">在回应管理中搜索 →</a></div>
        <?php if (!$recentComments): ?>
            <p class="admin-tip" style="margin:0;">这个用户还没有发过回应。</p>
        <?php else: ?>
            <div class="user-feed">
                <?php foreach ($recentComments as $c): ?>
                    <article class="user-feed-item">
                        <div class="user-feed-head">
                            <span class="muted"><?= e(date('m-d H:i', strtotime($c['created_at']))) ?></span>
                            <?php if ($c['post_id'] !== null): ?>
                                <span class="muted">帖子 #<?= (int) $c['post_id'] ?></span>
                            <?php endif; ?>
                        </div>
                        <p><?= e($c['content']) ?></p>
                        <?php if ($c['post_content'] !== null): ?>
                            <p class="user-quote">回应的是：<?= e(mb_substr($c['post_content'], 0, 80)) ?><?= mb_strlen($c['post_content']) > 80 ? '…' : '' ?></p>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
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
