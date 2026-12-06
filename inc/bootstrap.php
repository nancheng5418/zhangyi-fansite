<?php
/**
 * 公共引导：会话、数据库、工具函数。
 * 所有页面第一行都 require 这个文件。
 */

declare(strict_types=1);

/* 不把 PHP 报错细节直接打给用户；需要调试时在 config.php 里 define('ZY_DEBUG', true) */
if (!defined('ZY_DEBUG')) {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
}

require_once __DIR__ . '/security.php';

if (session_status() === PHP_SESSION_NONE) {
    security_session_setup();
    session_name('zyfan_sid');
    session_start();
}

security_apply_headers();

date_default_timezone_set('Asia/Shanghai');

/* 部分虚拟主机没有 mbstring，这里补两个最小实现，保证中文长度计算正常 */
if (!function_exists('mb_strlen')) {
    function mb_strlen($string, $encoding = null) {
        $count = preg_match_all('/./us', (string) $string, $m);
        return $count === false ? strlen((string) $string) : $count;
    }
}
if (!function_exists('mb_substr')) {
    function mb_substr($string, $start, $length = null, $encoding = null) {
        preg_match_all('/./us', (string) $string, $m);
        $chars = $m[0];
        $slice = $length === null ? array_slice($chars, $start) : array_slice($chars, $start, $length);
        return implode('', $slice);
    }
}
if (!function_exists('mb_str_pad')) {
    function mb_str_pad($input, $length, $pad = ' ', $type = STR_PAD_RIGHT) { return str_pad((string) $input, $length, $pad, $type); }
}
if (!function_exists('mb_strtolower')) {
    function mb_strtolower($string, $encoding = null) { return strtolower((string) $string); }
}
if (!function_exists('mb_strpos')) {
    function mb_strpos($haystack, $needle, $offset = 0, $encoding = null) { return strpos((string) $haystack, (string) $needle, (int) $offset); }
}

require_once __DIR__ . '/data.php';
require_once __DIR__ . '/db.php';

$db = db();

require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/moderation.php';
require_once __DIR__ . '/engage.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/stats.php';
require_once __DIR__ . '/ai_post.php';

/* 旧库自动补字段：只用标记文件跑一次，避免每次请求都查表结构 */
try {
    $zySchemaFlag = dirname(__DIR__) . '/storage/.schema_ban_v1';
    if (!is_file($zySchemaFlag)) {
        if (zy_ensure_user_ban_column(db())) {
            @file_put_contents($zySchemaFlag, date('Y-m-d H:i:s'));
        }
    }
} catch (Throwable $e) {
    error_log('[zhangyi] 结构自检失败：' . $e->getMessage());
}

/* 访问统计表：只建一次 */
try {
    $zyStatsFlag = dirname(__DIR__) . '/storage/.schema_stats_v1';
    if (!is_file($zyStatsFlag)) {
        if (zy_ensure_site_stats(db())) {
            @file_put_contents($zyStatsFlag, date('Y-m-d H:i:s'));
        }
    }
} catch (Throwable $e) {
    error_log('[zhangyi] 统计表自检失败：' . $e->getMessage());
}

try {
    $zyFbFlag = dirname(__DIR__) . '/storage/.schema_fb_fp_v1';
    if (!is_file($zyFbFlag)) {
        if (zy_ensure_feedback_fingerprint(db())) {
            @file_put_contents($zyFbFlag, date('Y-m-d H:i:s'));
        }
    }
} catch (Throwable $e) {
    error_log('[zhangyi] 反馈指纹字段自检失败：' . $e->getMessage());
}

/** 当前登录用户，未登录返回 null */
function current_user(): ?array
{
    global $db;
    static $cached = false;
    static $user   = null;

    if ($cached) {
        return $user;
    }
    $cached = true;
    if (empty($_SESSION['uid'])) {
        return null;
    }
    // 前台登录态 7 天不活跃自动失效，降低 Cookie 被长期盗用风险。
    if (time() - (int) ($_SESSION['user_last_seen'] ?? time()) > 604800) {
        unset($_SESSION['uid'], $_SESSION['user_last_seen']);
        return null;
    }
    $_SESSION['user_last_seen'] = time();
    $stmt = $db->prepare('SELECT id, username, email, avatar, status, banned_until, created_at, last_login FROM users WHERE id = ?');
    $stmt->execute([(int) $_SESSION['uid']]);
    $row = $stmt->fetch();
    $user = $row ? maybe_lift_ban($row) : null;
    if (!$user) {
        unset($_SESSION['uid']);
    }
    return $user;
}

/** 必须登录且未被封禁，否则直接返回 JSON 错误 */
function require_user(): array
{
    $u = current_user();
    if (!$u) {
        err('请先登录', 401);
    }
    if (user_is_banned($u)) {
        err(user_ban_notice($u), 403);
    }
    return $u;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['csrf'];
}

function csrf_ok(?string $token): bool
{
    return is_string($token) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
}

/** 生成一次图形验证码，存在 session 对应 scope 里 */
function captcha_generate(string $scope = 'default'): string
{
    $scope = preg_match('/^[a-z_]{1,20}$/', $scope) ? $scope : 'default';
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $code = '';
    for ($i = 0; $i < 4; $i++) {
        $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    $_SESSION['captcha'][$scope] = [
        'code'    => $code,
        'expires' => time() + 300,
    ];
    return $code;
}

/** 校验图形验证码；无论对错都会作废，防止反复尝试 */
function captcha_check(string $scope, ?string $input): bool
{
    $scope = preg_match('/^[a-z_]{1,20}$/', $scope) ? $scope : 'default';
    $saved = $_SESSION['captcha'][$scope] ?? null;
    unset($_SESSION['captcha'][$scope]);

    if (!is_array($saved) || empty($saved['code']) || (int) ($saved['expires'] ?? 0) < time()) {
        return false;
    }
    $input = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $input));
    $savedCode = strtoupper((string) $saved['code']);
    // 字母统一转大写后比较，输入小写也能通过。
    return $input !== '' && hash_equals($savedCode, $input);
}

/** HTML 转义输出 */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/** 邮箱脱敏：nanc@qq.com -> n***@qq.com，仅用于页面展示 */
function mask_email(string $email): string
{
    $email = trim($email);
    if ($email === '' || strpos($email, '@') === false) {
        return '未绑定邮箱';
    }
    [$name, $domain] = explode('@', $email, 2);
    $keep = mb_substr($name, 0, 1, 'UTF-8');
    return $keep . str_repeat('*', max(3, mb_strlen($name, 'UTF-8') - 1)) . '@' . $domain;
}

/** 头像相对路径校验，防止数据库里被写入任意 URL */
function avatar_url(?string $avatar): string
{
    $avatar = (string) $avatar;
    if ($avatar === '') {
        return '';
    }
    return preg_match('#^uploads/avatars/[A-Za-z0-9_-]{8,64}\.(?:jpg|png|webp|gif)$#', $avatar) ? $avatar : '';
}

function user_initial(string $name): string
{
    $name = trim($name);
    return $name === '' ? '译' : mb_substr($name, 0, 1, 'UTF-8');
}

/** 统一 JSON 输出并结束请求 */
function json_out(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** 秒级/分钟级时间显示 */
function time_ago(string $datetime): string
{
    $ts = strtotime($datetime);
    if (!$ts) {
        return '';
    }
    $diff = time() - $ts;
    if ($diff < 60) {
        return '刚刚';
    }
    if ($diff < 3600) {
        return (string) floor($diff / 60) . ' 分钟前';
    }
    if ($diff < 86400) {
        return (string) floor($diff / 3600) . ' 小时前';
    }
    if ($diff < 86400 * 30) {
        return (string) floor($diff / 86400) . ' 天前';
    }
    return date('Y-m-d', $ts);
}

/** 请求体：同时支持 JSON 与普通表单 */
function request_input(): array
{
    $ctype = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($ctype, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        $data = json_decode($raw ?: '[]', true);
        return is_array($data) ? $data : [];
    }
    return $_POST;
}

/** 取字符串参数并 trim */
function str_param(array $src, string $key, int $max = 0): string
{
    $v = isset($src[$key]) && is_scalar($src[$key]) ? (string) $src[$key] : '';
    $v = trim($v);
    if ($max > 0 && mb_strlen($v, 'UTF-8') > $max) {
        $v = mb_substr($v, 0, $max, 'UTF-8');
    }
    return $v;
}

/** 把结果包成统一格式 */
function ok(array $data = []): array
{
    return array_merge(['ok' => true], $data);
}

function err(string $message, int $status = 400): void
{
    json_out(['ok' => false, 'error' => $message], $status);
}


/* 前台请求：按天计数；响应结束后再决定 AI 要不要发帖（后台/CLI 不计） */
if (PHP_SAPI !== 'cli') {
    $zyReqPath = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
    $zyIsAdmin = strpos($zyReqPath, '/admin/') === 0;
    if (!$zyIsAdmin) {
        stats_hit();
        register_shutdown_function('ai_post_shutdown');
    }
}
