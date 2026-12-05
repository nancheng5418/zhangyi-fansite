<?php
/**
 * 邮件发送：支持 PHP mail()、SMTP（465 SSL / 587 STARTTLS）、测试日志三种方式。
 * 所有参数都存在 settings 表，由后台「邮件 / AI」维护。
 */

declare(strict_types=1);

function zy_valid_email(string $email): bool
{
    return $email !== '' && strlen($email) <= 120 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function zy_header_safe(string $value): string
{
    return str_replace(["\r", "\n", "%0a", "%0d"], '', $value);
}

function zy_mail_from_email(): string
{
    $from = trim(setting('mail_from_email', ''));
    if (zy_valid_email($from)) {
        return $from;
    }
    $user = trim(setting('smtp_user', ''));
    if (zy_valid_email($user)) {
        return $user;
    }
    $host = preg_replace('/[^A-Za-z0-9.\-]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $host = preg_replace('/:\d+$/', '', $host);
    if ($host === '' || strpos($host, '.') === false) {
        $host = 'localhost.localdomain';
    }
    return 'no-reply@' . $host;
}

function zy_mail_from_header(): string
{
    $name = zy_header_safe(setting('mail_from_name', '译家人'));
    $email = zy_mail_from_email();
    return $name === ''
        ? '<' . $email . '>'
        : '=?UTF-8?B?' . base64_encode($name) . '?= <' . $email . '>';
}

/**
 * @return array{ok:bool,error:string,mode:string}
 */
function send_mail_message(string $to, string $subject, string $body): array
{
    $mode = mail_mode();

    if (!zy_valid_email($to)) {
        return ['ok' => false, 'error' => '收件邮箱格式不正确', 'mode' => $mode];
    }
    $subject = zy_header_safe($subject);
    $from    = zy_mail_from_header();

    if ($mode === 'log') {
        $dir = dirname(__DIR__) . '/storage';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $line = '[' . date('Y-m-d H:i:s') . "] TO: {$to}\nSUBJECT: {$subject}\n{$body}\n" . str_repeat('-', 60) . "\n";
        $ok = @file_put_contents($dir . '/mail.log', $line, FILE_APPEND | LOCK_EX) !== false;
        return ['ok' => $ok, 'error' => $ok ? '' : '测试日志写入失败，请检查 storage 目录权限', 'mode' => 'log'];
    }

    if ($mode === 'smtp') {
        $res = zy_smtp_send(
            trim(setting('smtp_host', '')),
            (int) setting('smtp_port', '465'),
            setting('smtp_secure', 'ssl'),
            trim(setting('smtp_user', '')),
            setting('smtp_pass', ''),
            zy_mail_from_email(),
            $from,
            $to,
            $subject,
            $body
        );
        $res['mode'] = 'smtp';
        return $res;
    }

    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
        'From: ' . $from,
        'Reply-To: ' . zy_mail_from_email(),
        'X-Mailer: ZhangYi-FanMail',
    ];
    $subjectEncoded = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $payload = chunk_split(base64_encode($body), 76, "\r\n");
    $ok = @mail($to, $subjectEncoded, $payload, implode("\r\n", $headers), '-f' . zy_mail_from_email());
    return [
        'ok'    => (bool) $ok,
        'error' => $ok ? '' : 'PHP mail() 发送失败。多数虚拟主机需要配置 SMTP，请到后台「邮件 / AI」改用 SMTP。',
        'mode'  => 'mail',
    ];
}

function zy_smtp_read($fp): array
{
    $lines = [];
    while (!feof($fp)) {
        $line = fgets($fp, 515);
        if ($line === false) {
            break;
        }
        $lines[] = rtrim($line, "\r\n");
        if (strlen($line) >= 4 && $line[3] === ' ') {
            break;
        }
    }
    $last = $lines ? (string) end($lines) : '';
    return [(int) substr($last, 0, 3), implode(' | ', $lines)];
}

function zy_smtp_cmd($fp, string $cmd, array $expect): array
{
    if ($cmd !== '') {
        fwrite($fp, $cmd . "\r\n");
    }
    [$code, $text] = zy_smtp_read($fp);
    return [in_array($code, $expect, true), $code, $text];
}

/**
 * 纯 socket SMTP 客户端，避免依赖第三方库和 allow_url_fopen。
 *
 * @return array{ok:bool,error:string}
 */
function zy_smtp_send(
    string $host,
    int $port,
    string $secure,
    string $user,
    string $pass,
    string $fromEmail,
    string $fromHeader,
    string $to,
    string $subject,
    string $body
): array {
    if ($host === '') {
        return ['ok' => false, 'error' => 'SMTP 服务器地址没有填写'];
    }
    if ($port <= 0 || $port > 65535) {
        $port = $secure === 'ssl' ? 465 : 587;
    }
    $secure = in_array($secure, ['ssl', 'tls', 'none'], true) ? $secure : 'ssl';

    $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $context = stream_context_create([
        'ssl' => [
            'verify_peer'       => true,
            'verify_peer_name'  => true,
            'allow_self_signed' => false,
            'SNI_enabled'       => true,
        ],
    ]);

    $fp = @stream_socket_client($remote, $errno, $errstr, 12, STREAM_CLIENT_CONNECT, $context);
    if (!$fp) {
        return ['ok' => false, 'error' => '连接 SMTP 失败：' . ($errstr !== '' ? $errstr : ('错误码 ' . $errno))];
    }
    stream_set_timeout($fp, 12);

    try {
        [$ok, $code, $text] = zy_smtp_cmd($fp, '', [220]);
        if (!$ok) {
            throw new RuntimeException('服务器未就绪：' . $text);
        }

        $ehloHost = preg_replace('/[^A-Za-z0-9.\-]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
        $ehloHost = $ehloHost !== '' ? $ehloHost : 'localhost';
        [$ok, $code, $text] = zy_smtp_cmd($fp, 'EHLO ' . $ehloHost, [250]);
        if (!$ok) {
            [$ok, $code, $text] = zy_smtp_cmd($fp, 'HELO ' . $ehloHost, [250]);
            if (!$ok) {
                throw new RuntimeException('EHLO/HELO 失败：' . $text);
            }
        }

        if ($secure === 'tls') {
            [$ok, $code, $text] = zy_smtp_cmd($fp, 'STARTTLS', [220]);
            if (!$ok) {
                throw new RuntimeException('STARTTLS 失败：' . $text);
            }
            if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('TLS 加密握手失败，请确认端口与加密方式匹配（587 用 STARTTLS，465 用 SSL）');
            }
            [$ok, $code, $text] = zy_smtp_cmd($fp, 'EHLO ' . $ehloHost, [250]);
            if (!$ok) {
                throw new RuntimeException('TLS 后 EHLO 失败：' . $text);
            }
        }

        if ($user !== '') {
            [$ok, $code, $text] = zy_smtp_cmd($fp, 'AUTH LOGIN', [334]);
            if (!$ok) {
                throw new RuntimeException('服务器不支持 AUTH LOGIN：' . $text);
            }
            [$ok, $code, $text] = zy_smtp_cmd($fp, base64_encode($user), [334]);
            if (!$ok) {
                throw new RuntimeException('SMTP 用户名被拒绝：' . $text);
            }
            [$ok, $code, $text] = zy_smtp_cmd($fp, base64_encode($pass), [235]);
            if (!$ok) {
                throw new RuntimeException('SMTP 密码被拒绝：' . $text);
            }
        }

        [$ok, $code, $text] = zy_smtp_cmd($fp, 'MAIL FROM:<' . $fromEmail . '>', [250]);
        if (!$ok) {
            throw new RuntimeException('MAIL FROM 被拒绝：' . $text);
        }
        [$ok, $code, $text] = zy_smtp_cmd($fp, 'RCPT TO:<' . $to . '>', [250, 251]);
        if (!$ok) {
            throw new RuntimeException('收件地址被拒绝：' . $text);
        }
        [$ok, $code, $text] = zy_smtp_cmd($fp, 'DATA', [354]);
        if (!$ok) {
            throw new RuntimeException('DATA 被拒绝：' . $text);
        }

        $headers = [
            'Date: ' . date('r'),
            'From: ' . $fromHeader,
            'To: <' . $to . '>',
            'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            'Message-ID: <' . bin2hex(random_bytes(8)) . '@' . $ehloHost . '>',
        ];
        $payload = implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($body), 76, "\r\n");
        $payload = preg_replace('/^\./m', '..', $payload);
        fwrite($fp, $payload . "\r\n.\r\n");
        [$code, $text] = zy_smtp_read($fp);
        if ($code !== 250) {
            throw new RuntimeException('邮件内容被拒绝：' . $text);
        }

        zy_smtp_cmd($fp, 'QUIT', [221]);
        fclose($fp);
        return ['ok' => true, 'error' => ''];
    } catch (Throwable $e) {
        @fclose($fp);
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

function send_auth_code_email(string $email, string $code): array
{
    $site = setting('mail_from_name', '译家人');
    $body = "你好，\n\n"
        . "你正在 {$site} 登录或注册，邮箱验证码是：\n\n"
        . "    {$code}\n\n"
        . "验证码 10 分钟内有效，只能使用一次，请勿转发给他人。\n"
        . "如果这不是你本人的操作，忽略这封邮件即可，你的账号不会受到影响。\n\n"
        . "—— {$site}\n";
    return send_mail_message($email, "【{$site}】登录/注册验证码 {$code}", $body);
}
