<?php
require_once __DIR__ . '/inc.php';
require_admin();

$error = '';
$testResult = null;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!csrf_ok($_POST['csrf'] ?? null)) {
        $error = '页面已过期，请刷新后重试。';
    } else {
        $form = (string) ($_POST['form'] ?? '');

        if ($form === 'mail') {
            $mode     = (string) ($_POST['mail_mode'] ?? 'mail');
            $fromName = trim((string) ($_POST['mail_from_name'] ?? ''));
            $fromMail = trim((string) ($_POST['mail_from_email'] ?? ''));
            $host     = trim((string) ($_POST['smtp_host'] ?? ''));
            $port     = (int) ($_POST['smtp_port'] ?? 465);
            $secure   = (string) ($_POST['smtp_secure'] ?? 'ssl');
            $user     = trim((string) ($_POST['smtp_user'] ?? ''));
            $pass     = (string) ($_POST['smtp_pass'] ?? '');

            if (!in_array($mode, ['mail', 'smtp', 'log'], true)) {
                $error = '邮件发送方式无效。';
            }
            if (mb_strlen($fromName, 'UTF-8') > 60) {
                $error = '发件人名称最多 60 字。';
            }
            if ($fromMail !== '' && !zy_valid_email($fromMail)) {
                $error = '发件邮箱格式不正确。';
            }
            if (!in_array($secure, ['ssl', 'tls', 'none'], true)) {
                $error = 'SMTP 加密方式无效。';
            }
            if ($mode === 'smtp') {
                if ($host === '') {
                    $error = 'SMTP 模式下必须填写服务器地址。';
                }
                if ($port < 1 || $port > 65535) {
                    $error = 'SMTP 端口需在 1–65535 之间。';
                }
            }

            if ($error === '') {
                set_setting('mail_mode', $mode);
                set_setting('mail_from_name', $fromName !== '' ? $fromName : '译家人');
                set_setting('mail_from_email', $fromMail);
                set_setting('smtp_host', $host);
                set_setting('smtp_port', (string) $port);
                set_setting('smtp_secure', $secure);
                set_setting('smtp_user', $user);
                if ($pass !== '') {
                    set_setting('smtp_pass', $pass);
                }
                admin_redirect('config.php', 'config');
            }
        }

        if ($form === 'ai') {
            $enabled  = !empty($_POST['ai_enabled']) ? '1' : '0';
            $endpoint = trim((string) ($_POST['ai_endpoint'] ?? ''));
            $model    = trim((string) ($_POST['ai_model'] ?? ''));
            $key      = trim((string) ($_POST['ai_key'] ?? ''));
            $clearKey = !empty($_POST['ai_key_clear']);

            if ($enabled === '1' && !preg_match('#^https?://#i', $endpoint)) {
                $error = 'AI 审核接口地址必须以 http:// 或 https:// 开头。';
            }
            if ($enabled === '1' && $model === '') {
                $error = '启用 AI 审核时必须填写模型名。';
            }

            $engageOn  = !empty($_POST['ai_engage']) ? '1' : '0';
            $botName   = trim((string) ($_POST['ai_bot_name'] ?? ''));
            $dailyMax  = (int) ($_POST['ai_daily_limit'] ?? 30);
            $minLen    = (int) ($_POST['ai_min_len'] ?? 6);

            if ($botName === '') {
                $botName = 'AI 影迷';
            }
            $botName  = mb_substr($botName, 0, 16, 'UTF-8');
            $dailyMax = max(0, min(500, $dailyMax));
            $minLen   = max(2, min(100, $minLen));

            /* 社区 AI 自动发帖 */
            $apOn       = !empty($_POST['ai_post_enabled']) ? '1' : '0';
            $apInterval = (int) ($_POST['ai_post_interval'] ?? 30);
            $apMin      = (int) ($_POST['ai_post_min'] ?? 50);
            $apMax      = (int) ($_POST['ai_post_max'] ?? 75);
            $apDaily    = (int) ($_POST['ai_post_daily_limit'] ?? 36);
            $apBot      = trim((string) ($_POST['ai_post_bot_name'] ?? ''));
            $apInterval = max(5, min(1440, $apInterval));
            $apMin      = max(0, min(100, $apMin));
            $apMax      = max(0, min(100, $apMax));
            if ($apMax < $apMin) {
                $apMax = $apMin;
            }
            $apDaily = max(0, min(500, $apDaily));
            if ($apBot === '') {
                $apBot = '译家人·放映室';
            }
            $apBot = mb_substr($apBot, 0, 16, 'UTF-8');

            if ($error === '') {
                set_setting('ai_enabled', $enabled);
                set_setting('ai_endpoint', $endpoint);
                set_setting('ai_model', $model);
                if ($clearKey) {
                    set_setting('ai_key', '');
                } elseif ($key !== '') {
                    set_setting('ai_key', $key);
                }
                set_setting('ai_engage', $engageOn);
                set_setting('ai_bot_name', $botName);
                set_setting('ai_daily_limit', (string) $dailyMax);
                set_setting('ai_min_len', (string) $minLen);
                set_setting('ai_post_enabled', $apOn);
                set_setting('ai_post_interval', (string) $apInterval);
                set_setting('ai_post_min', (string) $apMin);
                set_setting('ai_post_max', (string) $apMax);
                set_setting('ai_post_daily_limit', (string) $apDaily);
                set_setting('ai_post_bot_name', $apBot);
                admin_redirect('config.php', 'config');
            }
        }

        if ($form === 'test_mail') {
            $to = trim((string) ($_POST['test_to'] ?? ''));
            if (!zy_valid_email($to)) {
                $error = '测试收件邮箱格式不正确。';
            } else {
                $res = send_mail_message($to, '【译家人】测试邮件', "这是一封来自译家人后台的测试邮件。\n\n收到它说明邮件发送配置可用。\n时间：" . date('Y-m-d H:i:s'));
                $testResult = [
                    'good' => $res['ok'],
                    'text' => $res['ok']
                        ? '测试邮件已通过「' . $res['mode'] . '」方式发出，请查收（含垃圾邮件箱）。'
                        : '发送失败：' . $res['error'],
                ];
            }
        }

        if ($form === 'test_ai') {
            $sample = "今天看完《狂飙》，安欣这个角色太让人心疼了，张译演得真好。";
            $res = ai_moderate_text($sample);
            if ($res === null) {
                $testResult = [
                    'good' => false,
                    'text' => '调用失败：请检查接口地址、模型名、API Key、服务器是否能访问外网；如果接口要求特定路径或模型 ID，请按服务商文档填写。注意测试会真实消耗一次 token。',
                ];
            } else {
                $testResult = [
                    'good' => $res['allow'],
                    'text' => $res['allow']
                        ? '调用成功，正常影评通过审核。'
                        : '调用成功，但正常影评被误判为「' . $res['category'] . '」：' . $res['reason'] . '。建议调整提示词或换模型。',
                ];
            }
        }
    }
}

$mailConfigured = setting('mail_from_email', '') !== '' || setting('smtp_user', '') !== '';
$keyConfigured  = setting('ai_key', '') !== '';

admin_header('config', '邮件 / AI 设置');
?>
<div class="admin-page-head">
    <div>
        <h1>邮件 / AI 设置</h1>
        <p>配置注册验证码邮件与发帖 AI 审核。保存后立即生效，前台无需重启。</p>
    </div>
</div>

<?php if ($error !== ''): ?>
    <div class="admin-flash bad"><span><?= e($error) ?></span></div>
<?php endif; ?>
<?php if ($testResult): ?>
    <div class="admin-flash <?= $testResult['good'] ? 'ok' : 'bad' ?>"><span><?= e($testResult['text']) ?></span></div>
<?php endif; ?>

<div class="config-grid">
    <section class="admin-block">
        <div class="block-head"><h2>邮件发送（登录验证码）</h2></div>
        <p class="admin-tip" style="margin-top:0;">前台现在用「邮箱 + 6 位验证码」登录和注册。这里没配好，新用户就收不到验证码。</p>

        <form method="post" action="config.php" class="config-form">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="form" value="mail">

            <div class="config-field">
                <span class="field-label">发送方式</span>
                <?php $modeNow = mail_mode(); ?>
                <div class="config-radio-group">
                    <label class="config-radio"><input type="radio" name="mail_mode" value="mail" <?= $modeNow === 'mail' ? 'checked' : '' ?>><span>PHP mail()</span></label>
                    <label class="config-radio"><input type="radio" name="mail_mode" value="smtp" <?= $modeNow === 'smtp' ? 'checked' : '' ?>><span>SMTP（推荐）</span></label>
                    <label class="config-radio"><input type="radio" name="mail_mode" value="log" <?= $modeNow === 'log' ? 'checked' : '' ?>><span>测试模式</span></label>
                </div>
                <p class="config-hint">测试模式不发邮件，验证码会直接显示在登录页，仅限本地调试；上线前改成 mail 或 SMTP。</p>
            </div>

            <div class="config-row">
                <div class="config-field">
                    <label class="field-label" for="mail_from_name">发件人名称</label>
                    <input id="mail_from_name" name="mail_from_name" value="<?= e(setting('mail_from_name', '译家人')) ?>" maxlength="60">
                </div>
                <div class="config-field">
                    <label class="field-label" for="mail_from_email">发件邮箱</label>
                    <input id="mail_from_email" name="mail_from_email" type="email" value="<?= e(setting('mail_from_email', '')) ?>" placeholder="例如 no-reply@你的域名">
                </div>
            </div>

            <div class="config-sub">SMTP 参数（选 SMTP 时填写）</div>
            <div class="config-row">
                <div class="config-field">
                    <label class="field-label" for="smtp_host">服务器</label>
                    <input id="smtp_host" name="smtp_host" value="<?= e(setting('smtp_host', '')) ?>" placeholder="smtp.qq.com / smtp.163.com">
                </div>
                <div class="config-field config-narrow">
                    <label class="field-label" for="smtp_port">端口</label>
                    <input id="smtp_port" name="smtp_port" type="number" min="1" max="65535" value="<?= e(setting('smtp_port', '465')) ?>">
                </div>
                <div class="config-field config-wide">
                    <span class="field-label">加密方式</span>
                    <?php $secureNow = setting('smtp_secure', 'ssl'); ?>
                    <div class="config-radio-group">
                        <label class="config-radio"><input type="radio" name="smtp_secure" value="ssl" <?= $secureNow === 'ssl' ? 'checked' : '' ?>><span>SSL 465</span></label>
                        <label class="config-radio"><input type="radio" name="smtp_secure" value="tls" <?= $secureNow === 'tls' ? 'checked' : '' ?>><span>STARTTLS 587</span></label>
                        <label class="config-radio"><input type="radio" name="smtp_secure" value="none" <?= $secureNow === 'none' ? 'checked' : '' ?>><span>不加密</span></label>
                    </div>
                </div>
            </div>
            <div class="config-row">
                <div class="config-field">
                    <label class="field-label" for="smtp_user">SMTP 账号</label>
                    <input id="smtp_user" name="smtp_user" value="<?= e(setting('smtp_user', '')) ?>" placeholder="通常是完整邮箱地址">
                </div>
                <div class="config-field">
                    <label class="field-label" for="smtp_pass">SMTP 密码 / 授权码</label>
                    <input id="smtp_pass" name="smtp_pass" type="password" value="" placeholder="<?= setting('smtp_pass', '') !== '' ? '已保存，留空表示不修改' : 'QQ / 163 请填授权码，不是登录密码' ?>" autocomplete="new-password">
                </div>
            </div>
            <p class="config-hint"><?= $mailConfigured ? '当前已填写发件账号。' : '当前还没有填写发件账号。' ?>若用 QQ 邮箱：服务器 smtp.qq.com、端口 465、SSL、账号填完整 QQ 邮箱、密码填「授权码」。</p>

            <button class="btn-solid btn-sm" type="submit">保存邮件设置</button>
        </form>

        <form method="post" action="config.php" class="config-test">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="form" value="test_mail">
            <label class="field-label" for="test_to">发一封测试邮件到</label>
            <div class="config-test-row">
                <input id="test_to" name="test_to" type="email" placeholder="你的邮箱" required>
                <button class="btn-mini" type="submit">发送测试</button>
            </div>
            <p class="config-hint">先保存，再测试。测试会使用上面已保存的配置。</p>
        </form>
    </section>

    <section class="admin-block">
        <div class="block-head"><h2>AI 内容审核</h2></div>
        <p class="admin-tip" style="margin-top:0;">发帖与回应会先过本地敏感词，再调用 OpenAI 兼容接口。接口不可用时会自动退回本地规则，不会阻断正常发帖。</p>

        <form method="post" action="config.php" class="config-form">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="form" value="ai">

            <label class="config-check">
                <input type="checkbox" name="ai_enabled" value="1" <?= ai_enabled() ? 'checked' : '' ?>>
                <span>启用 AI 审核（关闭后只用本地敏感词）</span>
            </label>

            <div class="config-field">
                <label class="field-label" for="ai_endpoint">接口地址（OpenAI 兼容 chat/completions）</label>
                <input id="ai_endpoint" name="ai_endpoint" value="<?= e(setting('ai_endpoint', 'https://api.deepseek.com/chat/completions')) ?>" placeholder="https://api.deepseek.com/chat/completions">
            </div>
            <div class="config-row">
                <div class="config-field">
                    <label class="field-label" for="ai_model">模型名</label>
                    <input id="ai_model" name="ai_model" value="<?= e(setting('ai_model', 'deepseek-chat')) ?>" placeholder="deepseek-chat / gpt-4o-mini / 豆包接入点 ID">
                </div>
                <div class="config-field">
                    <label class="field-label" for="ai_key">API Key</label>
                    <input id="ai_key" name="ai_key" type="password" value="" placeholder="<?= $keyConfigured ? '已保存，留空表示不修改' : 'sk-...' ?>" autocomplete="new-password">
                </div>
            </div>
            <?php if ($keyConfigured): ?>
                <label class="config-check config-check-small">
                    <input type="checkbox" name="ai_key_clear" value="1">
                    <span>清除已保存的 API Key</span>
                </label>
            <?php endif; ?>
            <p class="config-hint">支持 DeepSeek、OpenAI、硅基流动、火山方舟等 OpenAI 兼容接口。部分服务商需要把「模型名」填成接入点 ID。API Key 保存在数据库 settings 表，请勿外传数据库备份。</p>

            <div class="config-divider"></div>
            <h3 class="config-subtitle">社区互动（点赞 + 回复）</h3>
            <p class="config-hint" style="margin-top:0;">
                只对正能量评论动手：先过内容审核，再用正面词表判断（必须出现正面词、且不能出现负面词、不能是嘲讽或反问）。
                判定通过后给这条评论点一个赞，并以社区成员身份回一句。骂人的、阴阳怪气的、引战的一律不点赞不回复。
                配上上面的 AI 接口后，判定和回复都交给模型，更自然；不配就用内置话术。
            </p>

            <label class="config-check">
                <input type="checkbox" name="ai_engage" value="1" <?= setting('ai_engage', '1') === '1' ? 'checked' : '' ?>>
                <span>启用：正能量评论自动点赞 + 回复</span>
            </label>

            <div class="config-row">
                <div class="config-field">
                    <label class="field-label" for="ai_bot_name">回复人昵称</label>
                    <input id="ai_bot_name" name="ai_bot_name" value="<?= e(setting('ai_bot_name', 'AI 影迷')) ?>" maxlength="16" placeholder="AI 影迷">
                </div>
                <div class="config-field">
                    <label class="field-label" for="ai_daily_limit">每天最多回复（0 = 不限）</label>
                    <input id="ai_daily_limit" name="ai_daily_limit" type="number" min="0" max="500" value="<?= e(setting('ai_daily_limit', '30')) ?>">
                </div>
                <div class="config-field">
                    <label class="field-label" for="ai_min_len">少于多少字不互动</label>
                    <input id="ai_min_len" name="ai_min_len" type="number" min="2" max="100" value="<?= e(setting('ai_min_len', '6')) ?>">
                </div>
            </div>

            <div class="config-divider"></div>
            <h3 class="config-subtitle">社区 AI 自动发帖</h3>
            <p class="config-hint" style="margin-top:0;">按设定间隔掷概率决定发不发：每次检查都会抽一个 50%–75% 之间的值，命中才发一条。发帖走页面访问触发，不需要服务器 cron。</p>
            <div class="config-grid">
                <div class="config-field">
                    <label class="field-label">自动发帖</label>
                    <label class="check"><input type="checkbox" name="ai_post_enabled" value="1" <?= setting('ai_post_enabled', '1') === '1' ? 'checked' : '' ?>> 开启社区 AI 发帖</label>
                </div>
                <div class="config-field">
                    <label class="field-label" for="ai_post_interval">检查间隔（分钟）</label>
                    <input id="ai_post_interval" name="ai_post_interval" type="number" min="5" max="1440" value="<?= e(setting('ai_post_interval', '30')) ?>">
                </div>
                <div class="config-field">
                    <label class="field-label" for="ai_post_min">概率下限（%）</label>
                    <input id="ai_post_min" name="ai_post_min" type="number" min="0" max="100" value="<?= e(setting('ai_post_min', '50')) ?>">
                </div>
                <div class="config-field">
                    <label class="field-label" for="ai_post_max">概率上限（%）</label>
                    <input id="ai_post_max" name="ai_post_max" type="number" min="0" max="100" value="<?= e(setting('ai_post_max', '75')) ?>">
                </div>
                <div class="config-field">
                    <label class="field-label" for="ai_post_daily_limit">每天最多发（0 = 不限）</label>
                    <input id="ai_post_daily_limit" name="ai_post_daily_limit" type="number" min="0" max="500" value="<?= e(setting('ai_post_daily_limit', '36')) ?>">
                </div>
                <div class="config-field">
                    <label class="field-label" for="ai_post_bot_name">发帖人昵称</label>
                    <input id="ai_post_bot_name" name="ai_post_bot_name" value="<?= e(setting('ai_post_bot_name', '译家人·放映室')) ?>" maxlength="16" placeholder="译家人·放映室">
                </div>
            </div>
            <p class="config-hint">内容优先用上面的 AI 接口生成；接口没配或超时失败，就自动从本地影评文案池里挑一条，不会发空帖。强烈建议昵称里带上「AI」或「放映室」，让访客一眼看出是机器人。</p>

            <button class="btn-solid btn-sm" type="submit">保存 AI 设置</button>
        </form>

        <form method="post" action="config.php" class="config-test">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="form" value="test_ai">
            <p class="config-hint" style="margin-top:0;">用一句正常影评测试接口是否可用，并检查会不会误杀。</p>
            <button class="btn-mini" type="submit">测试 AI 接口</button>
        </form>
    </section>
</div>

<section class="admin-block" style="margin-top:18px;">
    <div class="block-head"><h2>上线检查</h2></div>
    <ul class="info-list">
        <li><span>邮件方式</span><strong><?= e(mail_mode()) ?><?= mail_mode() === 'log' ? '（测试模式，上线前请改掉）' : '' ?></strong></li>
        <li><span>AI 审核</span><strong><?= ai_enabled() ? '已启用' : '未启用（仅本地敏感词）' ?></strong></li>
        <li><span>注册入口</span><strong><a href="../login.php" target="_blank" rel="noopener">打开前台登录 / 注册页</a></strong></li>
        <li><span>头像目录</span><strong><?= is_writable(dirname(__DIR__) . '/uploads/avatars') ? '可写' : '不可写，请把 uploads/avatars 设为 755/775' ?></strong></li>
    </ul>
</section>
<?php admin_footer(); ?>
