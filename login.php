<?php
require __DIR__ . '/inc/bootstrap.php';

$PAGE  = 'login';
$TITLE = '登录 / 注册 | 张译 · 译家人';
$user  = current_user();

if ($user) {
    header('Location: community.php');
    exit;
}

require __DIR__ . '/inc/header.php';
?>

<div class="auth wrap" data-page="login">
    <figure class="auth-side">
        <img src="assets/img/dark.jpg" alt="张译 写真">
        <figcaption>
            <span class="auth-quote">“这个世界上每一个有血有肉的小人物，都有可能是这个时代的大英雄。”</span>
            <span class="auth-from">—— 张译，2012 年访谈</span>
        </figcaption>
    </figure>

    <div class="auth-panel">
        <span class="auth-en">MEMBER AREA</span>
        <h1 class="auth-title">登录 / 注册</h1>
        <p class="auth-sub">不用再区分登录和注册：先验证邮箱，已注册的直接进入，新邮箱继续设置昵称和密码。全程不绑定手机号。<br>仅支持 QQ、163、126、Gmail、Outlook、iCloud、Yahoo 等常用邮箱，临时邮箱和自定义域名会被拒绝。</p>

        <div class="auth-flow" id="emailStep">
            <div class="field">
                <label for="authEmail">邮箱</label>
                <input id="authEmail" name="email" type="email" inputmode="email" placeholder="你常用的邮箱，用来收 6 位验证码" autocomplete="email" required>
            </div>

            <div class="field">
                <label for="authCaptcha">人机验证（不分大小写）</label>
                <div class="captcha-row">
                    <input id="authCaptcha" name="captcha" type="text" maxlength="4" placeholder="输入图中 4 位字符" autocomplete="off" autocapitalize="off" spellcheck="false" required>
                    <img id="captchaEmail" class="captcha-img" src="captcha.php?scope=email" width="132" height="44" alt="图形验证码" title="点击换一张">
                    <button type="button" class="captcha-refresh" id="refreshEmail">换一张</button>
                </div>
            </div>

            <button class="btn-solid btn-block" id="sendCodeBtn" type="button">发送 6 位验证码</button>

            <div class="auth-code-box" id="codeBox" hidden>
                <div class="field">
                    <label for="authCode">邮箱验证码</label>
                    <input id="authCode" name="code" type="text" inputmode="numeric" maxlength="6" placeholder="输入邮件里的 6 位数字" autocomplete="one-time-code">
                </div>
                <button class="btn-solid btn-block" id="verifyBtn" type="button">验证并继续</button>
                <p class="resend-line">
                    <span id="resendHint">没收到？可以重新发送</span>
                    <button type="button" class="link-btn" id="resendBtn" disabled>重新发送</button>
                </p>
            </div>

            <p class="form-msg" id="authMsg"></p>
        </div>

        <div class="auth-flow" id="completeStep" hidden>
            <p class="auth-verified">邮箱已验证：<strong id="verifiedEmail"></strong></p>
            <div class="field">
                <label for="regUser">昵称</label>
                <input id="regUser" name="username" type="text" placeholder="2–16 位，可用中文、字母、数字、下划线" autocomplete="username" required>
            </div>
            <div class="field">
                <label for="regPass">密码</label>
                <input id="regPass" name="password" type="password" placeholder="至少 6 位" autocomplete="new-password" required>
            </div>
            <div class="field">
                <label for="regPass2">确认密码</label>
                <input id="regPass2" name="password2" type="password" placeholder="再输一次" autocomplete="new-password" required>
            </div>
            <button class="btn-solid btn-block" id="registerBtn" type="button">完成注册并登录</button>
            <p class="form-msg" id="registerMsg"></p>
        </div>

        <div class="auth-alt">
            <span>已有密码账号？</span>
            <button type="button" id="pwdToggle">改用昵称 + 密码登录</button>
        </div>

        <form class="auth-form" id="passwordForm" autocomplete="on" hidden>
            <div class="field">
                <label for="loginUser">昵称</label>
                <input id="loginUser" name="username" type="text" placeholder="你的昵称" autocomplete="username" required>
            </div>
            <div class="field">
                <label for="loginPass">密码</label>
                <input id="loginPass" name="password" type="password" placeholder="至少 6 位" autocomplete="current-password" required>
            </div>
            <div class="field">
                <label for="loginCaptcha">人机验证（不分大小写）</label>
                <div class="captcha-row">
                    <input id="loginCaptcha" name="captcha" type="text" maxlength="4" placeholder="输入图中 4 位字符" autocomplete="off" autocapitalize="off" spellcheck="false" required>
                    <img id="captchaPwd" class="captcha-img" src="captcha.php?scope=pwd" width="132" height="44" alt="图形验证码" title="点击换一张">
                    <button type="button" class="captcha-refresh" id="refreshPwd">换一张</button>
                </div>
            </div>
            <button class="btn-solid btn-block" type="submit">登录</button>
            <p class="form-msg" id="loginMsg"></p>
        </form>

        <p class="auth-foot">注册即表示同意：社区只聊作品，不发广告，不攻击他人；发帖会经过内容审核。恶意账号会被直接停用。</p>
    </div>
</div>

<?php require __DIR__ . '/inc/footer.php'; ?>
