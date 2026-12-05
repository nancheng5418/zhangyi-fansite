<?php
/**
 * 邮箱验证码认证：发码限流、哈希落库、一次性校验、登录态写入。
 * 验证码不存明文，数据库泄露也无法直接用来登录。
 */

declare(strict_types=1);

function normalize_email(string $email): string
{
    return strtolower(trim($email));
}

function request_ip(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return mb_substr($ip, 0, 45, 'UTF-8');
}

function email_code_hash(string $email, string $code): string
{
    return hash_hmac('sha256', $code, $email . '|' . auth_secret());
}

/**
 * 限流：同一邮箱 60 秒一次、1 小时 5 次、24 小时 10 次；同一 IP 1 小时 15 次。
 * 返回 null 表示可以发送，否则返回提示语。
 */
function email_code_limit_error(string $email, string $ip): ?string
{
    global $db;
    $now = date('Y-m-d H:i:s');

    $stmt = $db->prepare('SELECT created_at FROM email_codes WHERE email = ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([$email]);
    $last = $stmt->fetchColumn();
    if ($last) {
        $wait = 60 - (time() - strtotime((string) $last));
        if ($wait > 0) {
            return '发送太频繁了，请 ' . $wait . ' 秒后再试';
        }
    }

    $stmt = $db->prepare('SELECT COUNT(*) FROM email_codes WHERE email = ? AND created_at >= ?');
    $stmt->execute([$email, date('Y-m-d H:i:s', time() - 3600)]);
    if ((int) $stmt->fetchColumn() >= 5) {
        return '这个邮箱 1 小时内最多发送 5 次验证码，请稍后再试';
    }

    $stmt = $db->prepare('SELECT COUNT(*) FROM email_codes WHERE email = ? AND created_at >= ?');
    $stmt->execute([$email, date('Y-m-d H:i:s', time() - 86400)]);
    if ((int) $stmt->fetchColumn() >= 10) {
        return '这个邮箱今天发送次数已达上限，请明天再试';
    }

    if ($ip !== '') {
        $stmt = $db->prepare('SELECT COUNT(*) FROM email_codes WHERE ip = ? AND created_at >= ?');
        $stmt->execute([$ip, date('Y-m-d H:i:s', time() - 3600)]);
        if ((int) $stmt->fetchColumn() >= 15) {
            return '当前网络发送验证码过于频繁，请稍后再试';
        }
    }

    return null;
}

/**
 * @return array{id:int,code:string,expires_at:string}
 */
function create_email_code(string $email, string $ip): array
{
    global $db;
    $code = (string) random_int(100000, 999999);
    $now = date('Y-m-d H:i:s');
    $expires = date('Y-m-d H:i:s', time() + 600);

    $stmt = $db->prepare(
        'INSERT INTO email_codes (email, code_hash, purpose, ip, attempts, used, created_at, expires_at)
         VALUES (?, ?, ?, ?, 0, 0, ?, ?)'
    );
    $stmt->execute([$email, email_code_hash($email, $code), 'auth', $ip, $now, $expires]);

    return [
        'id'         => (int) $db->lastInsertId(),
        'code'       => $code,
        'expires_at' => $expires,
    ];
}

function revoke_email_code(int $id): void
{
    global $db;
    try {
        $db->prepare('DELETE FROM email_codes WHERE id = ?')->execute([$id]);
    } catch (Throwable $e) {
        // 忽略
    }
}

/**
 * @return array{ok:bool,error:string}
 */
function verify_email_code(string $email, string $code): array
{
    global $db;

    $stmt = $db->prepare('SELECT * FROM email_codes WHERE email = ? AND used = 0 ORDER BY id DESC LIMIT 1');
    $stmt->execute([$email]);
    $row = $stmt->fetch();

    if (!$row) {
        return ['ok' => false, 'error' => '请先获取邮箱验证码'];
    }
    if ((int) ($row['attempts'] ?? 0) >= 5) {
        return ['ok' => false, 'error' => '这条验证码错误次数过多，请重新获取'];
    }
    if (strtotime((string) $row['expires_at']) < time()) {
        return ['ok' => false, 'error' => '验证码已过期，请重新获取'];
    }

    if (!hash_equals((string) $row['code_hash'], email_code_hash($email, $code))) {
        $attempts = (int) $row['attempts'] + 1;
        $used = $attempts >= 5 ? 1 : 0;
        $db->prepare('UPDATE email_codes SET attempts = ?, used = ? WHERE id = ?')
            ->execute([$attempts, $used, (int) $row['id']]);
        return ['ok' => false, 'error' => $attempts >= 5 ? '错误次数过多，请重新获取验证码' : '验证码不正确，还可以再试 ' . (5 - $attempts) . ' 次'];
    }

    $upd = $db->prepare('UPDATE email_codes SET used = 1 WHERE id = ? AND used = 0');
    $upd->execute([(int) $row['id']]);
    if ($upd->rowCount() !== 1) {
        return ['ok' => false, 'error' => '验证码已经被使用，请重新获取'];
    }
    return ['ok' => true, 'error' => ''];
}

/** 登录成功后的统一处理 */
function login_as(array $user): void
{
    global $db;
    session_regenerate_id(true);
    $_SESSION['uid'] = (int) $user['id'];
    $_SESSION['user_last_seen'] = time();
    $_SESSION['fail_count'] = 0;
    unset($_SESSION['verified_email'], $_SESSION['verified_at']);
    try {
        $db->prepare('UPDATE users SET last_login = ? WHERE id = ?')
            ->execute([date('Y-m-d H:i:s'), (int) $user['id']]);
    } catch (Throwable $e) {
        // 忽略
    }
}

function find_user_by_email(string $email): ?array
{
    global $db;
    $stmt = $db->prepare('SELECT id, username, email, avatar, status, banned_until, created_at, password_hash FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    return maybe_lift_ban($row);
}

/* ---------------- 封禁（支持到期时间） ---------------- */

/** 封禁到期时间戳；null 表示永久封禁 */
function user_ban_until_ts(array $u): ?int
{
    $v = $u['banned_until'] ?? null;
    if ($v === null || $v === '' ) {
        return null;
    }
    $ts = strtotime((string) $v);
    return $ts === false ? null : $ts;
}

/** 当前是否处于封禁中（过期封禁视为已解封） */
function user_is_banned(array $u): bool
{
    if ((int) ($u['status'] ?? 1) !== 0) {
        return false;
    }
    $ts = user_ban_until_ts($u);
    return $ts === null || $ts > time();
}

/** 解封时间文案 */
function user_ban_text(array $u): string
{
    $ts = user_ban_until_ts($u);
    if ($ts === null) {
        return '永久封禁';
    }
    return date('Y-m-d H:i', $ts) . ' 解封';
}

/** 给用户看的封禁提示 */
function user_ban_notice(array $u): string
{
    return '该账号已被封禁（' . user_ban_text($u) . '），期间不能登录、发帖、回应或点赞。';
}

/** 过期自动解封：把 status 改回 1 并清空到期时间 */
function maybe_lift_ban(array $u): array
{
    global $db;
    if ((int) ($u['status'] ?? 1) !== 0) {
        return $u;
    }
    $ts = user_ban_until_ts($u);
    if ($ts === null || $ts > time()) {
        return $u;
    }
    try {
        $db->prepare('UPDATE users SET status = 1, banned_until = NULL WHERE id = ?')->execute([(int) $u['id']]);
        $u['status'] = 1;
        $u['banned_until'] = null;
    } catch (Throwable $e) {
        // 解封失败就当作仍然封禁，避免误放行
    }
    return $u;
}
