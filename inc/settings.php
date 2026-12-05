<?php
/**
 * 站点设置：存放在 settings 表（键值对），后台「邮件 / AI」可改。
 * 读取使用内存缓存，避免一个请求里反复查库。
 */

declare(strict_types=1);

function &settings_cache(): array
{
    if (!isset($GLOBALS['__zy_settings_cache'])) {
        $GLOBALS['__zy_settings_cache'] = [];
    }
    return $GLOBALS['__zy_settings_cache'];
}

function setting(string $key, string $default = ''): string
{
    global $db;
    $cache = &settings_cache();

    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    try {
        $stmt = $db->prepare('SELECT svalue FROM settings WHERE skey = ?');
        $stmt->execute([$key]);
        $row = $stmt->fetch();
        $cache[$key] = $row ? (string) $row['svalue'] : $default;
    } catch (Throwable $e) {
        // 还没安装或表不存在时，不阻断页面
        $cache[$key] = $default;
    }
    return $cache[$key];
}

function set_setting(string $key, string $value): void
{
    global $db;
    $cache = &settings_cache();
    $stmt = $db->prepare(
        'INSERT INTO settings (skey, svalue) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)'
    );
    $stmt->execute([$key, $value]);
    $cache[$key] = $value;
}

/** 验证码签名密钥，首次使用时生成并落库 */
function auth_secret(): string
{
    $secret = setting('auth_secret', '');
    if ($secret === '') {
        $secret = bin2hex(random_bytes(32));
        try {
            set_setting('auth_secret', $secret);
        } catch (Throwable $e) {
            // 忽略，使用本次生成的临时密钥
        }
    }
    return $secret;
}

function mail_mode(): string
{
    $mode = setting('mail_mode', 'mail');
    return in_array($mode, ['mail', 'smtp', 'log'], true) ? $mode : 'mail';
}

function ai_enabled(): bool
{
    return setting('ai_enabled', '0') === '1';
}
