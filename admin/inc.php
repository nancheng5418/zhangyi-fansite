<?php
/**
 * 后台公共文件：登录校验、布局、分页、提示
 */

require_once dirname(__DIR__) . '/inc/bootstrap.php';

function current_admin(): ?array
{
    global $db;
    static $cached = false;
    static $admin  = null;

    if ($cached) {
        return $admin;
    }
    $cached = true;
    if (empty($_SESSION['admin_id'])) {
        return null;
    }
    // 后台 12 小时不活跃自动退出，避免公共电脑/手机长期挂着。
    if (time() - (int) ($_SESSION['admin_last_seen'] ?? time()) > 43200) {
        unset($_SESSION['admin_id'], $_SESSION['admin_last_seen']);
        return null;
    }
    $_SESSION['admin_last_seen'] = time();
    $stmt = $db->prepare('SELECT id, username, created_at, last_login FROM admins WHERE id = ?');
    $stmt->execute([(int) $_SESSION['admin_id']]);
    $admin = $stmt->fetch() ?: null;
    if (!$admin) {
        unset($_SESSION['admin_id']);
    }
    return $admin;
}

function require_admin(): array
{
    $admin = current_admin();
    if (!$admin) {
        header('Location: login.php');
        exit;
    }
    return $admin;
}


/**
 * 从表单解析封禁到期时间：优先用 until（datetime-local），否则按 days 天数；都为 0 表示永久。
 * 返回 [until|null, error|null]
 */
function admin_ban_until_from_request(?string $untilRaw, $daysRaw): array
{
    $untilRaw = trim((string) $untilRaw);
    if ($untilRaw !== '') {
        $ts = strtotime(str_replace('T', ' ', $untilRaw));
        if ($ts === false) {
            return [null, '解封时间格式不正确，请重新选择。'];
        }
        if ($ts <= time()) {
            return [null, '解封时间必须晚于现在。'];
        }
        return [date('Y-m-d H:i:s', $ts), null];
    }
    $days = (int) $daysRaw;
    if ($days < 0) {
        return [null, '选择了自定义封禁，请填写具体的解封时间。'];
    }
    if ($days > 3650) {
        return [null, '封禁天数太大，请用自定义时间或选择永久。'];
    }
    if ($days <= 0) {
        return [null, null];
    }
    return [date('Y-m-d H:i:s', time() + $days * 86400), null];
}

/** 执行封禁；$until 为 null 表示永久 */
function admin_apply_ban(PDO $db, int $uid, ?string $until): void
{
    $db->prepare('UPDATE users SET status = 0, banned_until = ? WHERE id = ?')->execute([$until, $uid]);
}

/** 解除封禁 */
function admin_apply_unban(PDO $db, int $uid): void
{
    $db->prepare('UPDATE users SET status = 1, banned_until = NULL WHERE id = ?')->execute([$uid]);
}

function admin_redirect(string $file, string $msg = ''): void
{
    $file = rtrim($file, '?&');
    if ($msg !== '') {
        $file .= (strpos($file, '?') !== false ? '&' : '?') . 'msg=' . urlencode($msg);
    }
    header('Location: ' . $file);
    exit;
}

function admin_flash(): string
{
    $map = [
        'deleted'         => ['帖子已删除（含其回应与点赞）', 'ok'],
        'hidden'          => ['帖子已隐藏，前台不再展示', 'ok'],
        'shown'           => ['帖子已恢复展示', 'ok'],
        'comment_deleted' => ['回应已删除', 'ok'],
        'banned'          => ['用户已封禁', 'ok'],
        'banbad'          => ['解封时间填写有误，请重新选择', 'bad'],
        'unbanned'        => ['用户已恢复正常', 'ok'],
        'login'           => ['欢迎回来', 'ok'],
        'password'        => ['密码已更新，下次用新密码登录', 'ok'],
        'config'          => ['邮件 / AI 设置已保存', 'ok'],
        'filesaved'       => ['文件已保存，旧版本已自动备份', 'ok'],
        'filerestored'    => ['文件已从备份恢复，恢复前的版本也已备份', 'ok'],
        'filecreated'     => ['文件已创建，可以直接编辑', 'ok'],
        'filedeleted'     => ['文件已删除，删除前的版本已备份', 'ok'],
        'logs_cleared'    => ['审核记录已清空', 'ok'],
        'deleted_log'     => ['该条审核记录已删除', 'ok'],
        'fb_deleted'      => ['这条反馈已删除', 'ok'],
        'fb_closed'       => ['已标记为关闭', 'ok'],
        'fb_reopened'     => ['已重新打开，可以继续回复', 'ok'],
    ];
    $m = (string) ($_GET['msg'] ?? '');
    if (!isset($map[$m])) {
        return '';
    }
    return '<div class="admin-flash ' . $map[$m][1] . '"><span>' . e($map[$m][0]) . '</span></div>';
}

function admin_header(string $active, string $title): void
{
    $admin = current_admin();
    $items = [
        'index'      => ['仪表盘', 'index.php'],
        'posts'      => ['帖子', 'posts.php'],
        'comments'   => ['回应', 'comments.php'],
        'users'      => ['用户', 'users.php'],
        'moderation' => ['审核', 'moderation.php'],
        'feedback'   => ['反馈', 'feedback.php'],
        'config'     => ['邮件 / AI', 'config.php'],
        'files'      => ['文件', 'files.php'],
        'settings'   => ['账号', 'settings.php'],
    ];
    ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> | 译家人后台</title>
<link rel="icon" type="image/svg+xml" href="../assets/img/favicon.svg">
<link rel="stylesheet" href="../assets/style.css?v=20261206b">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<link rel="stylesheet" href="../assets/admin.css?v=20261207a">
</head>
<body class="admin-body">
<header class="admin-top">
    <div class="admin-brand">
        <span class="admin-logo">译</span>
        <span class="admin-title">译家人 · 管理后台</span>
    </div>
    <nav class="admin-nav">
        <?php foreach ($items as $key => $it): ?>
            <a href="<?= e($it[1]) ?>" class="<?= $active === $key ? 'active' : '' ?>"><?= e($it[0]) ?></a>
        <?php endforeach; ?>
    </nav>
    <div class="admin-me">
        <span class="admin-who"><?= e($admin['username'] ?? '') ?></span>
        <form method="post" action="logout.php">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <button type="submit" class="admin-logout">退出</button>
        </form>
    </div>
</header>
<main class="admin-main">
<?= admin_flash() ?>
<?php
}

function admin_footer(): void
{
    ?>
</main>
<footer class="admin-foot">
    <span>译家人管理后台 · <?= date('Y') ?> · 操作会直接修改线上数据</span>
</footer>
</body>
</html>
<?php
}

function admin_page_param(): int
{
    $p = (int) ($_GET['page'] ?? 1);
    return $p > 0 ? $p : 1;
}

function admin_pager(int $page, int $total, int $perPage, string $baseQuery): string
{
    $pages = (int) ceil($total / $perPage);
    if ($pages <= 1) {
        return '';
    }
    $out = '<div class="admin-pager">';
    $prev = max(1, $page - 1);
    $next = min($pages, $page + 1);
    $out .= '<a class="pager-link' . ($page <= 1 ? ' off' : '') . '" href="' . e($baseQuery . 'page=' . $prev) . '">上一页</a>';
    $out .= '<span class="pager-info">第 ' . $page . ' / ' . $pages . ' 页 · 共 ' . $total . ' 条</span>';
    $out .= '<a class="pager-link' . ($page >= $pages ? ' off' : '') . '" href="' . e($baseQuery . 'page=' . $next) . '">下一页</a>';
    $out .= '</div>';
    return $out;
}
