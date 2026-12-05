<?php
require_once __DIR__ . '/inc.php';

if (current_admin()) {
    header('Location: index.php');
    exit;
}

$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_ok($_POST['csrf'] ?? null)) {
        $error = '页面已过期，请刷新后重试。';
    } else {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $ip = security_client_ip();

        $retryIp = security_rate_limit('admin_login:ip:' . $ip, 15, 900, 900);
        $retryUser = $username !== ''
            ? security_rate_limit('admin_login:user:' . strtolower($username) . ':' . $ip, 8, 900, 900)
            : null;

        if ($retryIp !== null || $retryUser !== null) {
            security_log('rate_limit', 'admin login');
            $retry = max((int) $retryIp, (int) $retryUser);
            $error = '尝试次数过多，请 ' . $retry . ' 秒后再试。';
        } elseif (($_SESSION['admin_fail_count'] ?? 0) >= 6 && time() - (int) ($_SESSION['admin_fail_at'] ?? 0) < 600) {
            $error = '尝试次数过多，请 10 分钟后再试。';
        } elseif ($username === '' || $password === '') {
            $error = '请输入管理员账号和密码。';
        } else {
            $stmt = $db->prepare('SELECT id, username, password_hash FROM admins WHERE username = ?');
            $stmt->execute([$username]);
            $row = $stmt->fetch();

            if (!$row || !password_verify($password, $row['password_hash'])) {
                $_SESSION['admin_fail_count'] = (int) ($_SESSION['admin_fail_count'] ?? 0) + 1;
                $_SESSION['admin_fail_at']    = time();
                usleep(400000);
                $error = '账号或密码不正确。';
            } else {
                $db->prepare('UPDATE admins SET last_login = ? WHERE id = ?')->execute([date('Y-m-d H:i:s'), (int) $row['id']]);
                session_regenerate_id(true);
                $_SESSION['admin_id']        = (int) $row['id'];
                $_SESSION['admin_last_seen'] = time();
                $_SESSION['admin_fail_count'] = 0;
                security_rate_reset('admin_login:ip:' . $ip);
                security_rate_reset('admin_login:user:' . strtolower($username) . ':' . $ip);
                header('Location: index.php?msg=login');
                exit;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>管理员登录 | 译家人</title>
<link rel="icon" type="image/svg+xml" href="../assets/img/favicon.svg">
<link rel="stylesheet" href="../assets/style.css">
<link rel="stylesheet" href="../assets/admin.css?v=20261206e">
</head>
<body class="admin-body">
<div class="admin-login">
    <div class="admin-login-mark">译</div>
    <h1>管理后台</h1>
    <p class="admin-login-sub">只给站长用。前台用户账号不能登录这里。</p>

    <?php if ($error): ?><div class="admin-flash bad"><span><?= e($error) ?></span></div><?php endif; ?>

    <form method="post" action="login.php" class="admin-login-form">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <label for="username">管理员账号</label>
        <input id="username" name="username" type="text" autocomplete="username" required>
        <label for="password">密码</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required>
        <button type="submit" class="btn-solid btn-block">登录后台</button>
    </form>

    <p class="admin-login-foot">
        还没有管理员？先访问站点根目录的 <a href="../install.php">install.php</a> 完成安装。
    </p>
</div>
</body>
</html>
