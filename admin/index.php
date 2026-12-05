<?php
require_once __DIR__ . '/inc.php';
require_admin();

$stats = [
    'users'    => (int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn(),
    'posts'    => (int) $db->query('SELECT COUNT(*) FROM posts WHERE status = 1')->fetchColumn(),
    'hidden'   => (int) $db->query('SELECT COUNT(*) FROM posts WHERE status = 0')->fetchColumn(),
    'comments' => (int) $db->query('SELECT COUNT(*) FROM comments')->fetchColumn(),
    'likes'    => (int) $db->query('SELECT COUNT(*) FROM post_likes')->fetchColumn(),
    'today'    => (int) $db->query("SELECT COUNT(*) FROM posts WHERE created_at >= '" . date('Y-m-d') . " 00:00:00'")->fetchColumn(),
    'feedback' => (int) $db->query('SELECT COUNT(*) FROM feedback WHERE status = 0')->fetchColumn(),
];
$banned = (int) $db->query('SELECT COUNT(*) FROM users WHERE status = 0')->fetchColumn();
$moderationToday = (int) $db->query("SELECT COUNT(*) FROM moderation_logs WHERE created_at >= '" . date('Y-m-d') . " 00:00:00'")->fetchColumn();
$moderationTotal = (int) $db->query('SELECT COUNT(*) FROM moderation_logs')->fetchColumn();

$latest = $db->query(
    'SELECT p.*, COALESCE(u.username, p.author_name) AS username,
            (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id) AS comment_count
     FROM posts p LEFT JOIN users u ON u.id = p.user_id
     ORDER BY p.created_at DESC LIMIT 6'
)->fetchAll();

$mysqlVersion = (string) $db->query('SELECT VERSION()')->fetchColumn();
$dbName = defined('DB_NAME') ? DB_NAME : '—';

$warnings = [];
if (setting('mail_mode', 'mail') === 'log') {
    $warnings[] = '邮件还停在测试模式，验证码会直接显示在登录页，上线前改成 mail 或 SMTP。';
} elseif (setting('mail_from_email', '') === '') {
    $warnings[] = '还没有填发件邮箱，新用户收不到验证码。';
}
if (!ai_enabled()) {
    $warnings[] = 'AI 审核未启用，目前只靠本地敏感词。';
}

admin_header('index', '仪表盘');
?>
<div class="admin-page-head">
    <div>
        <h1>仪表盘</h1>
        <p>站点概况，数字实时读取数据库。</p>
    </div>
    <a class="btn-line btn-sm" href="../index.php" target="_blank" rel="noopener">查看前台 ↗</a>
</div>

<?php if ($warnings): ?>
<div class="admin-alerts">
    <?php foreach ($warnings as $w): ?>
        <p class="admin-alert"><?= e($w) ?> <a href="config.php">去配置 →</a></p>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="admin-cards">
    <div class="admin-card"><span class="card-num"><?= $stats['users'] ?></span><span class="card-label">注册用户<?= $banned ? '（停用 ' . $banned . '）' : '' ?></span></div>
    <div class="admin-card"><span class="card-num"><?= $stats['posts'] ?></span><span class="card-label">展示中的帖子</span></div>
    <div class="admin-card"><span class="card-num"><?= $stats['comments'] ?></span><span class="card-label">回应</span></div>
    <div class="admin-card"><span class="card-num"><?= $stats['likes'] ?></span><span class="card-label">点赞</span></div>
    <div class="admin-card"><span class="card-num"><?= $stats['today'] ?></span><span class="card-label">今日新帖</span></div>
    <a class="admin-card admin-card-link" href="feedback.php?status=wait"><span class="card-num"><?= $stats['feedback'] ?></span><span class="card-label">待回复反馈 →</span></a>
    <div class="admin-card"><span class="card-num"><?= $stats['hidden'] ?></span><span class="card-label">已隐藏帖子</span></div>
</div>

<div class="admin-cols">
    <section class="admin-block">
        <div class="block-head">
            <h2>最新帖子</h2>
            <a href="posts.php" class="block-more">全部 →</a>
        </div>
        <div class="admin-table-wrap">
            <table class="admin-table dash-table">
                <thead><tr><th>作者</th><th>内容</th><th>赞</th><th>回应</th><th>状态</th><th>时间</th></tr></thead>
                <tbody>
                <?php if (!$latest): ?>
                    <tr><td colspan="6" class="empty">还没有帖子。</td></tr>
                <?php endif; ?>
                <?php foreach ($latest as $p): ?>
                    <tr>
                        <td class="nowrap"><?= e($p['username']) ?></td>
                        <td class="cell-text"><?= e(mb_substr($p['content'], 0, 40)) ?><?= mb_strlen($p['content']) > 40 ? '…' : '' ?></td>
                        <td><?= (int) $p['likes'] ?></td>
                        <td><?= (int) $p['comment_count'] ?></td>
                        <td><?= (int) $p['status'] === 1 ? '<span class="badge on">展示</span>' : '<span class="badge off">隐藏</span>' ?></td>
                        <td class="nowrap muted"><?= e(date('m-d H:i', strtotime($p['created_at']))) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <aside class="admin-side">
        <section class="admin-block">
            <div class="block-head"><h2>审核</h2><a href="moderation.php" class="block-more">记录 →</a></div>
            <ul class="info-list">
                <li><span>今日拦截</span><strong><?= $moderationToday ?> 条</strong></li>
                <li><span>累计拦截</span><strong><?= $moderationTotal ?> 条</strong></li>
                <li><span>AI 审核</span><strong><?= ai_enabled() ? '已启用' : '未启用' ?></strong></li>
                <li><span>邮件</span><strong><?= e(mail_mode()) ?></strong></li>
            </ul>
            <p class="admin-tip">拦截记录只保存被拒绝的内容，正常发帖不会写入。</p>
        </section>

        <section class="admin-block">
            <div class="block-head"><h2>系统</h2></div>
            <ul class="info-list">
                <li><span>PHP / MySQL</span><strong><?= e(PHP_VERSION) ?> · <?= e($mysqlVersion) ?></strong></li>
                <li><span>数据库</span><strong><?= e($dbName) ?></strong></li>
                <li><span>当前管理员</span><strong><?= e(current_admin()['username']) ?></strong></li>
                <li><span>服务器时间</span><strong><?= date('Y-m-d H:i') ?></strong></li>
            </ul>
            <p class="admin-tip">备份：导出数据库 <?= e($dbName) ?>，同时备份 uploads/avatars 目录。</p>
        </section>
    </aside>
</div>
<?php admin_footer(); ?>
