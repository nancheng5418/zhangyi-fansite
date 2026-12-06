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

/* 访问统计 */
$hitsToday     = stats_day();
$hitsYesterday = stats_day(date('Y-m-d', strtotime('-1 day')));
$hitsDays      = stats_last_days(7);
$hits7         = array_sum(array_column($hitsDays, 'hits'));
$hitsTotal     = stats_total();
$hitsMax       = max(1, max(array_column($hitsDays, 'hits')));

/* 社区 AI 发帖状态 */
$aiCfg     = ai_post_settings();
$aiState   = json_decode((string) @file_get_contents(dirname(__DIR__) . '/storage/ai_post_state.json'), true) ?: [];
$aiToday   = 0;
try {
    $st = $db->prepare('SELECT COUNT(*) FROM posts WHERE author_name = ? AND created_at >= ?');
    $st->execute([$aiCfg['bot'], date('Y-m-d') . ' 00:00:00']);
    $aiToday = (int) $st->fetchColumn();
} catch (Throwable $e) {
    $aiToday = 0;
}
$aiLastPost = (int) ($aiState['last_post'] ?? 0);
$aiNext     = (int) ($aiState['next'] ?? 0);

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
    <div class="admin-card"><span class="card-num"><?= number_format($hitsToday) ?></span><span class="card-label">今日请求</span></div>
    <div class="admin-card"><span class="card-num"><?= number_format($hitsYesterday) ?></span><span class="card-label">昨日请求</span></div>
    <div class="admin-card"><span class="card-num"><?= number_format($hits7) ?></span><span class="card-label">近 7 天请求</span></div>
    <div class="admin-card"><span class="card-num"><?= number_format($hitsTotal) ?></span><span class="card-label">累计请求</span></div>
</div>

<section class="admin-block hits-chart">
    <div class="block-head">
        <h2>访问趋势</h2>
        <span class="muted">近 7 天 · 按页面请求计</span>
    </div>
    <div class="hits-bars">
        <?php foreach ($hitsDays as $d): ?>
            <div class="hits-bar">
                <span class="hits-val"><?= $d['hits'] > 0 ? number_format($d['hits']) : '' ?></span>
                <div class="hits-track"><div class="hits-fill" style="height:<?= max(2, (int) round($d['hits'] / $hitsMax * 100)) ?>%"></div></div>
                <span class="hits-day"><?= e($d['label']) ?></span>
            </div>
        <?php endforeach; ?>
    </div>
    <p class="admin-tip">只统计前台页面和接口请求，后台操作不计入；数据保存在 site_stats 表，按天累计。</p>
</section>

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
            <div class="block-head"><h2>社区 AI</h2><a href="config.php" class="block-more">设置 →</a></div>
            <ul class="info-list">
                <li><span>自动发帖</span><strong><?= $aiCfg['enabled'] ? '已开启' : '已关闭' ?></strong></li>
                <li><span>频率</span><strong>每 <?= (int) $aiCfg['interval'] ?> 分钟 · <?= (int) $aiCfg['pmin'] ?>%–<?= (int) $aiCfg['pmax'] ?>%</strong></li>
                <li><span>今日 AI 帖</span><strong><?= $aiToday ?> 条<?= $aiCfg['daily'] > 0 ? ' / 上限 ' . (int) $aiCfg['daily'] : '' ?></strong></li>
                <li><span>上次发帖</span><strong><?= $aiLastPost ? e(date('m-d H:i', $aiLastPost)) : '还没有' ?></strong></li>
                <li><span>下次检查</span><strong><?= $aiNext ? e(date('m-d H:i', $aiNext)) : '随下次访问' ?></strong></li>
            </ul>
            <p class="admin-tip">发帖身份：<?= e($aiCfg['bot']) ?>。有配 AI 接口就由模型写，失败自动用本地文案。</p>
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
