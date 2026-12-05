<?php
/**
 * 数据库连接（MySQL 5.7）
 * 配置来自站点根目录的 config.php，地址与账号密码由 install.php 生成。
 */

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $configFile = dirname(__DIR__) . '/config.php';
    if (!is_file($configFile)) {
        fail_page('站点还没有安装', '请先在浏览器打开站点根目录的 install.php，填写数据库信息并完成安装。');
    }

    require_once $configFile;

    if (!defined('DB_HOST') || !defined('DB_NAME') || !defined('DB_USER')) {
        fail_page('数据库配置不完整', 'config.php 缺少 DB_HOST / DB_NAME / DB_USER 等配置，请对照 config.sample.php 补齐。');
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        defined('DB_PORT') ? DB_PORT : '3306',
        DB_NAME,
        defined('DB_CHARSET') ? DB_CHARSET : 'utf8mb4'
    );

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec('SET NAMES utf8mb4');
    } catch (PDOException $e) {
        fail_page(
            '数据库连接失败',
            '请检查 config.php 里的数据库地址、库名、用户名和密码；如果主机商改了数据库密码，也要同步修改。'
            . ' 原始报错：' . $e->getMessage()
        );
    }

    try {
        $tables = $pdo->query("SHOW TABLES LIKE 'posts'")->fetchAll();
    } catch (PDOException $e) {
        $tables = [];
    }
    if (!$tables) {
        fail_page('数据表还没有创建', '数据库能连上，但表不存在。请打开站点根目录的 install.php 完成建表。');
    }

    return $pdo;
}

/** 出错时给普通用户看得懂的一页提示，而不是白屏 */
function fail_page(string $title, string $detail): void
{
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $title . ': ' . $detail . PHP_EOL);
        exit(1);
    }
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width,initial-scale=1"><title>站点初始化失败</title>';
    echo '<style>body{background:#0b0b0c;color:#e8e2d6;font-family:-apple-system,"PingFang SC","Microsoft YaHei",sans-serif;';
    echo 'display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:24px;}';
    echo '.box{max-width:580px;border:1px solid rgba(200,162,69,.35);padding:28px;line-height:1.9;}';
    echo 'h1{font-size:20px;margin:0 0 12px;color:#c8a245;}p{margin:0;color:#b9b2a5;font-size:14px;word-break:break-word;}';
    echo 'a{color:#e0c27d;}</style></head><body>';
    echo '<div class="box"><h1>站点初始化失败：' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h1>';
    echo '<p>' . htmlspecialchars($detail, ENT_QUOTES, 'UTF-8') . '</p>';
    echo '<p style="margin-top:14px;color:#7f7a71;">处理完环境问题后，刷新本页即可；首次部署请访问 <a href="install.php">install.php</a>。</p></div></body></html>';
    exit;
}
