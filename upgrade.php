<?php
/**
 * 数据库结构升级（不重装、不丢数据）
 * 适用于：已经装过旧版（users 没有 avatar、没有 email_codes/settings/moderation_logs 表），
 * 把新版文件覆盖上来后，先打开本页点一次「升级数据库结构」，再删除本文件。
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
$messages   = [];
$error      = '';
$done       = false;

if (empty($_SESSION['upgrade_csrf'])) {
    $_SESSION['upgrade_csrf'] = bin2hex(random_bytes(24));
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $installed) {
    if (!hash_equals($_SESSION['upgrade_csrf'], (string) ($_POST['csrf'] ?? ''))) {
        $error = '页面已过期，请刷新后重试。';
    } else {
        try {
            require_once $configFile;
            $pdo = new PDO(
                sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, defined('DB_PORT') ? DB_PORT : '3306', DB_NAME),
                DB_USER,
                defined('DB_PASS') ? DB_PASS : '',
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]
            );
            $messages = upgrade_schema($pdo);
            $done = true;

            $dirs = [__DIR__ . '/uploads/avatars', __DIR__ . '/storage'];
            foreach ($dirs as $dir) {
                if (!is_dir($dir)) {
                    @mkdir($dir, 0755, true);
                }
            }
            @file_put_contents(__DIR__ . '/uploads/avatars/.htaccess', "<FilesMatch \"\\.(php|phtml|phar)$\">\nRequire all denied\n</FilesMatch>\n");
            @file_put_contents(__DIR__ . '/uploads/avatars/index.html', '');
            @file_put_contents(__DIR__ . '/storage/.htaccess', "Require all denied\n");
            @file_put_contents(__DIR__ . '/storage/index.html', '');
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>数据库升级 | 张译 · 译家人</title>
<link rel="stylesheet" href="assets/style.css">
<style>
.up{max-width:720px;margin:0 auto;padding:clamp(28px,6vw,64px) clamp(18px,4vw,24px);}
.up h1{font-family:var(--serif);font-size:clamp(26px,4vw,38px);letter-spacing:.08em;margin-bottom:10px;}
.up .sub{font-size:12.5px;line-height:2;color:#9a938a;margin-bottom:22px;}
.up-box{border:1px solid var(--line);background:var(--panel);padding:24px;}
.up-msg{border:1px solid rgba(196,114,106,.45);background:rgba(143,59,52,.12);padding:12px 14px;margin-bottom:16px;font-size:12px;line-height:1.9;color:#d8a199;}
.up-ok{border-color:rgba(121,168,107,.45);background:rgba(121,168,107,.10);color:#b9d3ae;}
.up-list{list-style:none;padding:0;margin:0;font-size:12px;line-height:2;color:#cfc7b7;}
.up-list li::before{content:"·";color:var(--gold);margin-right:8px;}
.up-note{font-size:11.5px;line-height:1.9;color:#8b857a;margin-top:16px;}
.up-actions{display:flex;gap:12px;flex-wrap:wrap;margin-top:20px;}
</style>
</head>
<body>
<div class="up">
    <h1>数据库升级</h1>
    <p class="sub">把旧版数据升级到新版结构：补充头像字段、邮箱唯一索引、验证码 / 设置 / 审核记录表。只增加结构，不删除任何帖子、用户或管理员。</p>

    <?php if (!$installed): ?>
        <div class="up-box">
            <div class="up-msg">根目录没有 config.php，说明站点还没安装。请先访问 <a href="install.php" style="color:var(--gold-soft)">install.php</a>。</div>
        </div>
    <?php elseif ($error !== ''): ?>
        <div class="up-box">
            <div class="up-msg">升级失败：<?= h($error) ?></div>
            <p class="up-note">请确认 config.php 里的数据库信息正确，并先备份数据库再重试。</p>
        </div>
    <?php elseif ($done): ?>
        <div class="up-box">
            <div class="up-msg up-ok">升级完成。</div>
            <ul class="up-list">
                <?php if (!$messages): ?>
                    <li>数据库结构已经是最新，没有需要变更的项目。</li>
                <?php endif; ?>
                <?php foreach ($messages as $m): ?><li><?= h($m) ?></li><?php endforeach; ?>
            </ul>
            <p class="up-note">请立刻删除根目录的 upgrade.php，然后打开 check.php 自检。旧用户如果邮箱为空，仍可用「昵称 + 密码」登录；绑定邮箱后可用验证码登录。</p>
            <div class="up-actions">
                <a class="btn-solid" href="check.php">打开自检</a>
                <a class="btn-line" href="admin/login.php">进入后台</a>
            </div>
        </div>
    <?php else: ?>
        <div class="up-box">
            <p class="up-note" style="margin-top:0;">建议先备份数据库（mysqldump 或在主机面板导出）。升级过程可重复执行，不会清空数据。</p>
            <form method="post" action="upgrade.php">
                <input type="hidden" name="csrf" value="<?= h($_SESSION['upgrade_csrf']) ?>">
                <button class="btn-solid" type="submit">升级数据库结构</button>
            </form>
        </div>
    <?php endif; ?>
</div>
</body>
</html>
