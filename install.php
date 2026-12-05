<?php
/**
 * 安装向导：填写 MySQL 信息 → 建表 → 写入示例数据 → 创建管理员 → 生成 config.php
 * 安装完成后请删除本文件。
 */

declare(strict_types=1);

date_default_timezone_set('Asia/Shanghai');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/inc/data.php';
require_once __DIR__ . '/inc/schema.php';

function h($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

$configFile = __DIR__ . '/config.php';
$installed  = is_file($configFile);
$done       = false;
$errors     = [];
$configText = '';
$mysqlVersion = '';

if (empty($_SESSION['install_csrf'])) {
    $_SESSION['install_csrf'] = bin2hex(random_bytes(24));
}

$old = [
    'host' => '127.0.0.1', 'port' => '3306', 'dbname' => '', 'dbuser' => '',
    'admin_user' => '', 'admin_pass' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['install_csrf'], (string) ($_POST['csrf'] ?? ''))) {
        $errors[] = '页面已过期，请刷新后重试。';
    }

    $old['host']       = trim((string) ($_POST['host'] ?? ''));
    $old['port']       = trim((string) ($_POST['port'] ?? '3306'));
    $old['dbname']     = trim((string) ($_POST['dbname'] ?? ''));
    $old['dbuser']     = trim((string) ($_POST['dbuser'] ?? ''));
    $dbpass            = (string) ($_POST['dbpass'] ?? '');
    $old['admin_user'] = trim((string) ($_POST['admin_user'] ?? ''));
    $old['admin_pass'] = (string) ($_POST['admin_pass'] ?? '');
    $adminPass2        = (string) ($_POST['admin_pass2'] ?? '');

    if (!extension_loaded('pdo_mysql')) {
        $errors[] = '服务器没有启用 pdo_mysql 扩展，请联系主机商开启后再装。';
    }
    foreach (['host' => '数据库地址', 'dbname' => '数据库名', 'dbuser' => '数据库用户名'] as $k => $label) {
        if ($old[$k] === '') {
            $errors[] = $label . '不能为空。';
        }
    }
    if (!preg_match('/^\d{1,5}$/', $old['port'])) {
        $errors[] = '端口必须是数字，默认 3306。';
    }
    if (!preg_match('/^[\p{Han}A-Za-z0-9_]{2,16}$/u', $old['admin_user'])) {
        $errors[] = '管理员账号需 2–16 位，可用中文、字母、数字、下划线。';
    }
    if (strlen($old['admin_pass']) < 6) {
        $errors[] = '管理员密码至少 6 位。';
    }
    if ($old['admin_pass'] !== $adminPass2) {
        $errors[] = '两次输入的管理员密码不一致。';
    }

    if (!$errors) {
        try {
            $serverDsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $old['host'], $old['port']);
            $pdo = new PDO($serverDsn, $old['dbuser'], $dbpass, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $mysqlVersion = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
            if (version_compare(preg_replace('/[^0-9.].*$/', '', $mysqlVersion), '5.7.0', '<')) {
                throw new RuntimeException('当前 MySQL 版本是 ' . $mysqlVersion . '，本项目需要 5.7 及以上。');
            }

            // 数据库不存在就尝试创建；没有权限时给出明确提示
            $stmt = $pdo->prepare('SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ?');
            $stmt->execute([$old['dbname']]);
            if (!$stmt->fetch()) {
                try {
                    $pdo->exec('CREATE DATABASE `' . str_replace('`', '', $old['dbname']) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                } catch (PDOException $e) {
                    throw new RuntimeException('数据库「' . $old['dbname'] . '」不存在，且当前账号没有创建权限。请先在主机面板创建一个 utf8mb4 数据库，再回来安装。');
                }
            }

            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $old['host'], $old['port'], $old['dbname']);
            $pdo = new PDO($dsn, $old['dbuser'], $dbpass, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
            $pdo->exec('SET NAMES utf8mb4');

            foreach (schema_statements() as $sql) {
                $pdo->exec($sql);
            }
            seed_default_settings($pdo);
            upgrade_schema($pdo);
            seed_demo_data($pdo);

            // 头像与邮件日志目录
            $uploadDir = __DIR__ . '/uploads/avatars';
            if (!is_dir($uploadDir)) {
                @mkdir($uploadDir, 0755, true);
            }
            if (is_dir($uploadDir)) {
                @file_put_contents($uploadDir . '/.htaccess', "<FilesMatch \"\\.(php|phtml|phar)$\">\nRequire all denied\n</FilesMatch>\n");
                @file_put_contents($uploadDir . '/index.html', '');
            }
            $storageDir = __DIR__ . '/storage';
            if (!is_dir($storageDir)) {
                @mkdir($storageDir, 0755, true);
            }
            @file_put_contents($storageDir . '/.htaccess', "Require all denied\n");
            @file_put_contents($storageDir . '/index.html', '');

            $adminCount = (int) $pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
            if ($adminCount > 0) {
                throw new RuntimeException('这个数据库里已经有管理员账号了。如果是要重装，请先清空 admins 表。');
            }
            $stmt = $pdo->prepare('INSERT INTO admins (username, password_hash, created_at) VALUES (?, ?, ?)');
            $stmt->execute([
                $old['admin_user'],
                password_hash($old['admin_pass'], PASSWORD_DEFAULT),
                date('Y-m-d H:i:s'),
            ]);

            if (!is_file($configFile) || is_writable($configFile) || is_writable(__DIR__)) {
                $configText = "<?php\n"
                    . "/**\n * 数据库配置（install.php 自动生成于 " . date('Y-m-d H:i') . "）\n"
                    . " * 修改数据库密码后记得同步这里。\n */\n\n"
                    . "define('DB_HOST', " . var_export($old['host'], true) . ");\n"
                    . "define('DB_PORT', " . var_export($old['port'], true) . ");\n"
                    . "define('DB_NAME', " . var_export($old['dbname'], true) . ");\n"
                    . "define('DB_USER', " . var_export($old['dbuser'], true) . ");\n"
                    . "define('DB_PASS', " . var_export($dbpass, true) . ");\n"
                    . "define('DB_CHARSET', 'utf8mb4');\n"
                    . "define('SITE_URL', '');\n";

                if (@file_put_contents($configFile, $configText) === false) {
                    $errors[] = 'config.php 写入失败。请把页面下方给出的配置内容，手动保存为根目录 config.php。';
                }
            } else {
                $errors[] = '根目录没有写入权限，无法自动生成 config.php。请把页面下方给出的内容手动保存为 config.php。';
            }

            if (!$errors) {
                $_SESSION['install_csrf'] = bin2hex(random_bytes(24));
                $done = true;
            }
        } catch (PDOException $e) {
            $errors[] = '数据库操作失败：' . $e->getMessage();
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>安装 | 张译 · 译家人</title>
<link rel="icon" type="image/svg+xml" href="assets/img/favicon.svg">
<link rel="stylesheet" href="assets/style.css">
<style>
.install{max-width:720px;margin:0 auto;padding:clamp(26px,6vw,60px) clamp(18px,4vw,24px);}
.install h1{font-family:var(--serif);font-size:clamp(26px,4vw,38px);letter-spacing:.08em;margin-bottom:10px;}
.install .sub{font-size:12.5px;line-height:2;color:#9a938a;margin-bottom:24px;}
.install-box{border:1px solid var(--line);background:var(--panel);padding:clamp(18px,3vw,28px);}
.step{display:flex;gap:12px;align-items:baseline;margin-bottom:14px;}
.step-num{width:22px;height:22px;flex:none;border:1px solid rgba(200,162,69,.5);color:var(--gold-soft);font-size:11px;display:flex;align-items:center;justify-content:center;}
.step-title{font-family:var(--serif);font-size:15px;color:#e6ddc9;letter-spacing:.08em;}
.grid2{display:grid;grid-template-columns:1fr 1fr;gap:0 14px;}
.install label{font-size:10px;letter-spacing:.14em;color:#8b857a;display:block;margin-bottom:5px;}
.install input{width:100%;background:#0d0d0f;border:1px solid rgba(255,255,255,.12);color:var(--ink);font-size:13px;padding:10px 12px;outline:none;margin-bottom:12px;font-family:var(--sans);}
.install input:focus{border-color:rgba(200,162,69,.55);}
.install .hint{font-size:10.5px;line-height:1.8;color:#6f6a62;margin:-6px 0 12px;}
.install .btn-solid{width:100%;margin-top:6px;}
.msg{border:1px solid rgba(196,114,106,.45);background:rgba(143,59,52,.12);padding:12px 14px;margin-bottom:16px;}
.msg p{font-size:12px;line-height:1.9;color:#d8a199;margin:0 0 4px;}
.ok{border-color:rgba(121,168,107,.45);background:rgba(121,168,107,.10);}
.ok p{color:#b9d3ae;}
.note{font-size:11.5px;line-height:1.9;color:#8b857a;margin-top:18px;}
.code-box{margin-top:16px;background:#0d0d0f;border:1px solid var(--line);padding:14px;overflow:auto;max-height:320px;}
.code-box pre{font-size:11.5px;line-height:1.7;color:#cfc7b7;white-space:pre;}
.links{display:flex;gap:12px;flex-wrap:wrap;margin-top:20px;}
@media(max-width:560px){.grid2{grid-template-columns:1fr;}}
</style>
</head>
<body>
<div class="install">
    <h1>安装 · 张译 · 译家人</h1>
    <p class="sub">把一个 MySQL 5.7 数据库交给这个页面，它会自动建表、写入 6 条示例帖子、创建管理员，并生成配置文件。整个过程一分钟。</p>

    <?php if ($done): ?>
        <div class="install-box">
            <div class="msg ok">
                <p><strong>安装完成。</strong>数据库 <?= h($old['dbname']) ?> 已建表并写入示例数据（MySQL <?= h($mysqlVersion) ?>）。</p>
                <p>管理员账号：<?= h($old['admin_user']) ?>，后台地址：<code>/admin/login.php</code>。</p>
                <p>下一步：登录后台 →「邮件 / AI」配置邮件发送（前台注册要收验证码）和 AI 审核接口（可选）。</p>
            </div>
            <p class="note">重要：请立刻删除根目录的 <strong>install.php</strong>，否则别人也能重新安装。config.php 里保存着数据库密码，不要外传。</p>
            <div class="links">
                <a class="btn-solid" href="index.php">进入前台首页</a>
                <a class="btn-line" href="admin/login.php">进入管理员后台</a>
            </div>
        </div>
    <?php elseif ($installed && !$_POST): ?>
        <div class="install-box">
            <div class="msg ok"><p><strong>已经安装过了。</strong>检测到根目录存在 config.php。</p></div>
            <p class="note">如果站点能正常打开，就不用再装。要重新安装，请先删除 config.php（数据不会丢，但需要重新填写管理员信息）；要清空数据，请在数据库里删除所有表。</p>
            <div class="links">
                <a class="btn-solid" href="index.php">进入首页</a>
                <a class="btn-line" href="admin/login.php">管理员登录</a>
            </div>
        </div>
    <?php else: ?>
        <?php if ($errors): ?>
            <div class="msg">
                <?php foreach ($errors as $e): ?><p><?= h($e) ?></p><?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($configText): ?>
            <div class="install-box" style="margin-bottom:16px;">
                <p class="note" style="margin-top:0;">自动写入失败，请把下面内容复制保存为根目录 <strong>config.php</strong>（编码 UTF-8）：</p>
                <div class="code-box"><pre><?= h($configText) ?></pre></div>
            </div>
        <?php endif; ?>

        <form class="install-box" method="post" action="install.php">
            <input type="hidden" name="csrf" value="<?= h($_SESSION['install_csrf']) ?>">

            <div class="step"><span class="step-num">1</span><span class="step-title">数据库信息</span></div>
            <div class="grid2">
                <div>
                    <label for="host">数据库地址</label>
                    <input id="host" name="host" value="<?= h($old['host']) ?>" placeholder="127.0.0.1 或 localhost" required>
                </div>
                <div>
                    <label for="port">端口</label>
                    <input id="port" name="port" value="<?= h($old['port']) ?>" placeholder="3306" required>
                </div>
            </div>
            <div class="grid2">
                <div>
                    <label for="dbname">数据库名</label>
                    <input id="dbname" name="dbname" value="<?= h($old['dbname']) ?>" placeholder="例如 zhangyi" required>
                </div>
                <div>
                    <label for="dbuser">数据库用户名</label>
                    <input id="dbuser" name="dbuser" value="<?= h($old['dbuser']) ?>" placeholder="例如 zhangyi" required>
                </div>
            </div>
            <label for="dbpass">数据库密码</label>
            <input id="dbpass" name="dbpass" type="password" placeholder="留空表示无密码">
            <p class="hint">数据库要先在主机面板创建，字符集选 utf8mb4。没有创建权限也没关系，本页面会尝试自动创建。</p>

            <div class="step" style="margin-top:18px;"><span class="step-num">2</span><span class="step-title">管理员账号（进后台用）</span></div>
            <div class="grid2">
                <div>
                    <label for="admin_user">管理员账号</label>
                    <input id="admin_user" name="admin_user" value="<?= h($old['admin_user']) ?>" placeholder="2–16 位" required>
                </div>
                <div>
                    <label for="admin_pass">管理员密码</label>
                    <input id="admin_pass" name="admin_pass" type="password" placeholder="至少 6 位" required>
                </div>
            </div>
            <label for="admin_pass2">再输一次管理员密码</label>
            <input id="admin_pass2" name="admin_pass2" type="password" placeholder="确认密码" required>

            <button class="btn-solid" type="submit">开始安装</button>
            <p class="note">安装完成后务必删除 install.php。前台用户账号与后台管理员账号互相独立，不共用密码。装完先进后台「邮件 / AI」配好邮件，否则新用户收不到注册验证码。</p>
        </form>
    <?php endif; ?>
</div>
</body>
</html>
