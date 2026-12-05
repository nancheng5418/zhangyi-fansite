<?php
/**
 * 基础 Web 防御：安全响应头、会话加固、限流、邮箱域名白名单。
 * 不依赖数据库，KSWeb / 虚拟主机 / 宝塔都能直接用。
 */

declare(strict_types=1);

/**
 * 允许注册和邮箱验证的常用邮箱域名。
 * 只做精确匹配，避免临时邮箱和伪造子域混进来。
 */
const ZY_ALLOWED_EMAIL_DOMAINS = [
    // 国内常用
    'qq.com', 'foxmail.com', 'vip.qq.com',
    '163.com', '126.com', 'yeah.net', 'vip.163.com', 'vip.126.com',
    'sina.com', 'sina.cn', 'vip.sina.com',
    'sohu.com', '139.com', '189.cn', '21cn.com', 'aliyun.com', 'tom.com',
    // 国际常用
    'gmail.com', 'googlemail.com',
    'outlook.com', 'hotmail.com', 'live.com', 'msn.com',
    'hotmail.co.uk', 'outlook.jp', 'outlook.de', 'outlook.fr',
    'icloud.com', 'me.com',
    'yahoo.com', 'ymail.com', 'yahoo.com.cn',
    'protonmail.com', 'proton.me',
    'aol.com', 'gmx.com', 'gmx.de', 'zoho.com',
    'yandex.com', 'yandex.ru', 'mail.ru',
];

function security_is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

/** 会话开始前调用：只允许 Cookie、HttpOnly、SameSite、HTTPS 时 Secure */
function security_session_setup(): void
{
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    if (security_is_https()) {
        ini_set('session.cookie_secure', '1');
    }
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'secure'   => security_is_https(),
        'samesite' => 'Lax',
    ]);
}

/** 所有页面统一安全响应头；已经输出过内容就跳过，避免 header 警告 */
function security_apply_headers(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-XSS-Protection: 0');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    header('X-Permitted-Cross-Domain-Policies: none');
    header("Content-Security-Policy: default-src 'self'; base-uri 'self'; frame-ancestors 'self'; form-action 'self'; object-src 'none'; img-src 'self' data: https:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; connect-src 'self'; font-src 'self' data:; media-src 'self'");
    if (security_is_https()) {
        header('Strict-Transport-Security: max-age=31536000');
    }
}

function security_client_ip(): string
{
    // 只信任直连地址，不解析 X-Forwarded-For，防止伪造 IP 绕过限流。
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return $ip === '' ? '0.0.0.0' : mb_substr($ip, 0, 45, 'UTF-8');
}

/** 取邮箱域名，统一小写；格式不合法返回空字符串 */
function security_email_domain(string $email): string
{
    $email = strtolower(trim($email));
    $at = strrpos($email, '@');
    if ($at === false || $at === 0 || $at === strlen($email) - 1) {
        return '';
    }
    $domain = substr($email, $at + 1);
    if (filter_var($domain, FILTER_VALIDATE_IP) !== false || strpos($domain, '.') === false) {
        return '';
    }
    return $domain;
}

function email_domain_allowed(string $email): bool
{
    $domain = security_email_domain($email);
    return $domain !== '' && in_array($domain, ZY_ALLOWED_EMAIL_DOMAINS, true);
}

function email_domain_error(): string
{
    return '只支持常用邮箱：QQ、163、126、Gmail、Outlook、iCloud、Yahoo 等；临时邮箱和自定义域名不行。';
}

/**
 * 文件限流：同一 key 在 window 秒内最多 max 次，超过后封 blockSeconds 秒。
 * 返回 null 表示放行；返回整数表示需要等待的秒数。
 */
function security_rate_limit(string $key, int $max, int $window, int $blockSeconds = 0): ?int
{
    if ($key === '' || $max < 1 || $window < 1) {
        return null;
    }
    $dir = dirname(__DIR__) . '/storage/rate';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return null; // 目录不可写时不阻断正常使用
    }
    // 偶尔清理 7 天前的旧计数文件，避免文件越积越多
    if (random_int(1, 100) === 1) {
        foreach ((array) glob($dir . '/*.json') as $oldFile) {
            if (is_file($oldFile) && filemtime($oldFile) < time() - 604800) {
                @unlink($oldFile);
            }
        }
    }
    $file = $dir . '/' . hash('sha256', $key) . '.json';
    $fp = @fopen($file, 'c+');
    if (!$fp) {
        return null;
    }
    if (!flock($fp, LOCK_EX)) {
        fclose($fp);
        return null;
    }

    $now = time();
    $raw = stream_get_contents($fp);
    $data = json_decode($raw ?: '[]', true);
    if (!is_array($data)) {
        $data = [];
    }
    $reset = (int) ($data['reset'] ?? 0);
    $blockedUntil = (int) ($data['blocked_until'] ?? 0);
    $count = (int) ($data['count'] ?? 0);

    if ($blockedUntil > $now) {
        $retry = $blockedUntil - $now;
        flock($fp, LOCK_UN);
        fclose($fp);
        return $retry;
    }
    if ($reset <= $now) {
        $count = 0;
        $reset = $now + $window;
    }

    $count++;
    $retry = null;
    if ($count > $max) {
        $blockedUntil = $now + max(60, $blockSeconds);
        $retry = $blockedUntil - $now;
    }
    $data = ['count' => $count, 'reset' => $reset, 'blocked_until' => $blockedUntil];
    rewind($fp);
    ftruncate($fp, 0);
    fwrite($fp, json_encode($data));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return $retry;
}

/** 登录成功或管理员解除限制时，清掉对应计数 */
function security_rate_reset(string $key): void
{
    $file = dirname(__DIR__) . '/storage/rate/' . hash('sha256', $key) . '.json';
    if (is_file($file)) {
        @unlink($file);
    }
}

/** 简单安全日志：只记事件、IP、时间，不记密码/验证码 */
function security_log(string $event, string $detail = ''): void
{
    $dir = dirname(__DIR__) . '/storage';
    $file = $dir . '/security.log';
    if (!is_dir($dir)) {
        return;
    }
    if (is_file($file) && filesize($file) > 1024 * 1024) {
        @rename($file, $file . '.1');
    }
    $line = date('Y-m-d H:i:s') . "\t" . security_client_ip() . "\t" . $event . "\t" . str_replace(["\r", "\n", "\t"], ' ', $detail) . "\n";
    @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
}
