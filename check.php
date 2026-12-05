<?php
/**
 * 环境自检（MySQL 版）：上传后先打开这个页面，绿点全亮再对外。
 * 检查完建议删除本文件，避免暴露服务器信息。
 */
date_default_timezone_set('Asia/Shanghai');
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}
function h($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

$checks = [];
$configFile = __DIR__ . '/config.php';
$configExists = is_file($configFile);
$mysqlVersion = '';
$tableState   = '未检测';
$adminState   = '未检测';
$connError    = '';
$mailState    = '未检测';
$mailPass     = true;
$uploadState  = '未检测';
$uploadPass   = false;

$checks[] = [
    'label' => 'PHP 版本',
    'value' => PHP_VERSION,
    'pass'  => version_compare(PHP_VERSION, '7.4.0', '>='),
    'hint'  => '需要 PHP 7.4 或更高，推荐 8.0–8.3。',
];
$checks[] = [
    'label' => 'PDO MySQL 扩展',
    'value' => extension_loaded('pdo_mysql') ? '已启用' : '未启用',
    'pass'  => extension_loaded('pdo_mysql'),
    'hint'  => '没有 pdo_mysql 就连不上数据库，请在主机面板的 PHP 扩展里勾选 pdo_mysql。',
];
$checks[] = [
    'label' => 'config.php 配置',
    'value' => $configExists ? '已生成' : '不存在',
    'pass'  => $configExists,
    'hint'  => $configExists ? '数据库账号密码写在这个文件里，不要外传。' : '请先访问 install.php 完成安装。',
];

if ($configExists && extension_loaded('pdo_mysql')) {
    require_once $configFile;
    if (!defined('DB_HOST') || !defined('DB_NAME') || !defined('DB_USER')) {
        $connError = 'config.php 缺少 DB_HOST / DB_NAME / DB_USER / DB_PASS';
    } else {
        try {
            $pdo = new PDO(
                sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, defined('DB_PORT') ? DB_PORT : '3306', DB_NAME),
                DB_USER,
                DB_PASS,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]
            );
            $mysqlVersion = (string) $pdo->query('SELECT VERSION()')->fetchColumn();

            $tables = $pdo->query("SHOW TABLES LIKE 'posts'")->fetchAll();
            $featureTables = $pdo->query("SHOW TABLES LIKE 'email_codes'")->fetchAll()
                && $pdo->query("SHOW TABLES LIKE 'settings'")->fetchAll()
                && $pdo->query("SHOW TABLES LIKE 'moderation_logs'")->fetchAll();
            $tableState = ($tables && $featureTables) ? '已建表' : '缺少数据表';

            if ($tables) {
                $adminCount = (int) $pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
                $adminState = $adminCount > 0 ? '已有 ' . $adminCount . ' 个管理员' : '没有管理员';

                if ($featureTables) {
                    $mailMode = (string) $pdo->query("SELECT svalue FROM settings WHERE skey = 'mail_mode'")->fetchColumn();
                    $smtpHost = (string) $pdo->query("SELECT svalue FROM settings WHERE skey = 'smtp_host'")->fetchColumn();
                    $mailFrom = (string) $pdo->query("SELECT svalue FROM settings WHERE skey = 'mail_from_email'")->fetchColumn();
                    if ($mailMode === 'log') {
                        $mailState = '测试模式（上线前请改成 mail 或 SMTP）';
                        $mailPass = false;
                    } elseif ($mailMode === 'smtp' && $smtpHost === '') {
                        $mailState = 'SMTP 未填写服务器';
                        $mailPass = false;
                    } elseif ($mailMode === 'mail' && $mailFrom === '') {
                        $mailState = 'PHP mail()（还没有填发件邮箱）';
                        $mailPass = false;
                    } else {
                        $mailState = $mailMode === 'smtp' ? 'SMTP 已配置（建议发测试邮件）' : 'PHP mail() 已填发件邮箱';
                        $mailPass = true;
                    }
                }
            }
        } catch (Throwable $e) {
            $connError = $e->getMessage();
        }
    }
}

$verOk = $mysqlVersion !== '' && version_compare(preg_replace('/[^0-9.].*$/', '', $mysqlVersion), '5.7.0', '>=');
$uploadDir = __DIR__ . '/uploads/avatars';
if (!is_dir($uploadDir)) {
    $uploadState = '目录不存在';
} elseif (!is_writable($uploadDir)) {
    $uploadState = '目录不可写';
} else {
    $uploadState = '可写';
    $uploadPass = true;
}
$checks[] = [
    'label' => 'MySQL 版本',
    'value' => $connError !== '' ? '连接失败' : ($mysqlVersion !== '' ? $mysqlVersion : '未检测'),
    'pass'  => $verOk,
    'hint'  => $connError !== ''
        ? '报错：' . $connError . '（检查 config.php 的地址、库名、账号密码）'
        : '本项目按 MySQL 5.7.34 编写，5.7 及以上均可。',
];
$checks[] = [
    'label' => '数据表结构',
    'value' => $tableState,
    'pass'  => $tableState === '已建表',
    'hint'  => '需要 users / posts / comments / post_likes / poll_votes / admins / settings / email_codes / moderation_logs；缺表就重新运行一次 install.php。',
];
$checks[] = [
    'label' => '管理员账号',
    'value' => $adminState,
    'pass'  => strpos($adminState, '已有') === 0,
    'hint'  => '没有管理员就进不了后台，请重新运行 install.php 创建。',
];
$checks[] = [
    'label' => '头像上传目录',
    'value' => $uploadState,
    'pass'  => $uploadPass,
    'hint'  => '需要 uploads/avatars 目录且 PHP 可写。虚拟主机可在文件管理里把权限改成 755 或 775。',
];
$checks[] = [
    'label' => '邮件发送方式',
    'value' => $mailState,
    'pass'  => $mailPass,
    'hint'  => '在后台「邮件 / AI」里配置。上线前不要留在测试模式，否则登录页会直接显示验证码。',
];
$checks[] = [
    'label' => 'OpenSSL（SMTP SSL）',
    'value' => extension_loaded('openssl') ? '已启用' : '未启用',
    'pass'  => true,
    'hint'  => '只有 SMTP 465 / STARTTLS 需要 openssl；用 PHP mail() 不受影响。',
];
$checks[] = [
    'label' => 'cURL（AI 审核）',
    'value' => function_exists('curl_init') ? '已启用' : '未启用（用内置流请求兜底）',
    'pass'  => true,
    'hint'  => 'AI 审核优先用 cURL；没有时会用 file_get_contents 发请求，可能受 allow_url_fopen 限制。',
];
$checks[] = [
    'label' => 'Session 会话',
    'value' => session_status() === PHP_SESSION_ACTIVE ? '正常' : '异常',
    'pass'  => session_status() === PHP_SESSION_ACTIVE,
    'hint'  => '登录状态依赖会话，异常时请检查 session.save_path 是否可写。',
];
$checks[] = [
    'label' => 'mbstring 扩展',
    'value' => extension_loaded('mbstring') ? '已启用' : '未启用（已内置替代函数）',
    'pass'  => true,
    'hint'  => '没有 mbstring 也能运行，站内已做中文长度计算的兼容处理。',
];
$checks[] = [
    'label' => 'install.php / upgrade.php 是否删除',
    'value' => (is_file(__DIR__ . '/install.php') || is_file(__DIR__ . '/upgrade.php')) ? '仍存在（建议删除）' : '已删除',
    'pass'  => !is_file(__DIR__ . '/install.php') && !is_file(__DIR__ . '/upgrade.php'),
    'hint'  => '安装或升级完成后应删除 install.php 与 upgrade.php，防止他人重装、改表或覆盖管理员。',
];

$allPass = true;
foreach ($checks as $c) {
    if (!$c['pass']) {
        $allPass = false;
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>环境自检 | 张译 · 译家人</title>
<link rel="icon" type="image/svg+xml" href="assets/img/favicon.svg">
<link rel="stylesheet" href="assets/style.css">
<style>
.check-wrap{max-width:760px;margin:0 auto;padding:clamp(28px,6vw,64px) clamp(18px,4vw,24px);}
.check-title{font-family:var(--serif);font-size:clamp(24px,4vw,34px);letter-spacing:.08em;margin-bottom:10px;}
.check-sub{font-size:12.5px;line-height:1.9;color:#9a938a;margin-bottom:28px;}
.check-list{border:1px solid var(--line);}
.check-row{display:flex;align-items:flex-start;gap:14px;padding:16px 18px;border-bottom:1px solid rgba(255,255,255,.08);background:#121214;}
.check-row:last-child{border-bottom:none;}
.dot{width:9px;height:9px;border-radius:50%;flex:none;margin-top:6px;}
.dot.ok{background:#79a86b;}
.dot.bad{background:#c4726a;}
.check-main{display:flex;flex-direction:column;gap:5px;}
.check-name{font-size:13px;color:#ded7c9;}
.check-val{font-family:var(--serif);font-size:12px;color:#a9a294;word-break:break-word;}
.check-hint{font-size:11px;line-height:1.8;color:#7d776d;}
.check-result{margin-top:24px;padding:16px 18px;border:1px solid rgba(200,162,69,.3);font-size:13px;line-height:1.9;color:#ded7c9;}
.check-result.bad{border-color:rgba(196,114,106,.5);}
.check-links{display:flex;gap:12px;flex-wrap:wrap;margin-top:18px;}
</style>
</head>
<body>
<div class="check-wrap">
    <h1 class="check-title">环境自检</h1>
    <p class="check-sub">每项都显示绿点，说明站点可以直接运行。检查完建议删除 check.php。</p>

    <div class="check-list">
        <?php foreach ($checks as $c): ?>
            <div class="check-row">
                <span class="dot <?= $c['pass'] ? 'ok' : 'bad' ?>"></span>
                <div class="check-main">
                    <span class="check-name"><?= h($c['label']) ?></span>
                    <span class="check-val"><?= h($c['value']) ?></span>
                    <span class="check-hint"><?= h($c['hint']) ?></span>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="check-result <?= $allPass ? '' : 'bad' ?>">
        <?php if ($allPass): ?>
            全部通过。前台首页、注册登录、影迷社区和 /admin/ 后台都可以用了。
        <?php elseif (!$configExists): ?>
            站点还没安装。先打开 <a href="install.php" style="color:var(--gold-soft)">install.php</a>，填数据库信息完成安装。
        <?php elseif ($tableState === '缺少数据表'): ?>
            数据库连上了，但表还没建。重新运行 install.php 即可建表。
        <?php else: ?>
            还有项目没通过，请按上面提示逐条处理。
        <?php endif; ?>
    </div>

    <div class="check-links">
        <a class="btn-solid" href="index.php">进入首页</a>
        <?php if ($configExists): ?><a class="btn-line" href="admin/login.php">管理员后台</a><?php endif; ?>
        <?php if (!$configExists): ?><a class="btn-line" href="install.php">去安装</a><?php endif; ?>
    </div>
</div>
</body>
</html>
