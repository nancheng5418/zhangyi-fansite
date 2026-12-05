</main>

<footer>
    <div class="wrap foot">
        <div class="foot-brand">
            <span class="f1">译家人</span>
            <span class="f2">A FAN-MADE TRIBUTE SITE · <?= date('Y') ?></span>
        </div>
        <p class="foot-note">
            本页为非官方影迷整理页面，人物经历、作品与奖项信息整理自公开报道及百科资料（截至 2026 年 11 月），仅供交流参考；图片版权归原权利人所有。社区内容由注册用户发布，不代表本站立场。
        </p>
    </div>
</footer>

<!-- 意见反馈：浮标 + 弹层，提交到 api.php?action=feedback_submit -->
<div class="fb-root">
    <button class="fb-fab" id="fbOpen" type="button">
        <span class="fb-fab-dot"></span>意见反馈
    </button>
    <div class="fb-mask" id="fbMask" hidden>
        <div class="fb-card" role="dialog" aria-modal="true" aria-labelledby="fbTitle">
            <button class="fb-close" id="fbClose" type="button" aria-label="关闭">×</button>
            <h3 id="fbTitle">意见反馈</h3>
            <?php if ($u): ?>
                <p class="fb-sub">页面内容有错、社区用得别扭、想要什么功能，都可以说。回复会发到你账号绑定的邮箱。</p>
                <div class="fb-account">
                    <span class="fb-account-k">当前账号</span>
                    <span class="fb-account-v"><?= e($u['username']) ?></span>
                    <span class="fb-account-mail"><?= e(mask_email((string) ($u['email'] ?? ''))) ?></span>
                </div>
                <form id="fbForm" novalidate>
                    <label class="fb-field">
                        <span>反馈内容 <i>5–1000 字</i></span>
                        <textarea name="content" rows="5" maxlength="1000" placeholder="具体一点，方便我们改" required></textarea>
                    </label>
                    <div class="fb-actions">
                        <span class="fb-msg" id="fbMsg"></span>
                        <button class="btn-solid btn-sm" type="submit">发送反馈</button>
                    </div>
                    <p class="fb-tip">同一 IP 与设备 10 分钟内限发 1 条，避免刷屏。</p>
                </form>
            <?php else: ?>
                <p class="fb-sub">反馈只对已登录的译家人开放。登录后会自动使用你账号绑定的邮箱，不用再手填。</p>
                <div class="fb-login">
                    <a class="btn-solid btn-sm" href="login.php">登录后反馈</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
window.APP = {
    user: <?= json_encode($u ? ['id' => (int)$u['id'], 'username' => $u['username'], 'avatar' => $meAvatar ?? ''] : null, JSON_UNESCAPED_UNICODE) ?>,
    csrf: <?= json_encode(csrf_token()) ?>,
    page: <?= json_encode($PAGE) ?>
};
</script>

<script>
(function () {
    var mask = document.getElementById('fbMask');
    var openBtn = document.getElementById('fbOpen');
    var closeBtn = document.getElementById('fbClose');
    var form = document.getElementById('fbForm');
    if (!mask || !openBtn) { return; }

    function openBox() {
        mask.hidden = false;
        document.body.style.overflow = 'hidden';
        var ta = form && form.querySelector('textarea');
        if (ta) { setTimeout(function () { ta.focus(); }, 60); }
    }
    function closeBox() {
        mask.hidden = true;
        document.body.style.overflow = '';
    }

    openBtn.addEventListener('click', openBox);
    if (closeBtn) { closeBtn.addEventListener('click', closeBox); }
    mask.addEventListener('click', function (e) { if (e.target === mask) { closeBox(); } });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !mask.hidden) { closeBox(); }
    });

    if (!form) { return; }

    /* 设备指纹：Canvas + UA + 语言 + 屏幕 + 时区 + 核心数，本地缓存后保持稳定 */
    function deviceFp() {
        var KEY = 'zy_fp_v1';
        try { var cached = localStorage.getItem(KEY); if (cached) { return cached; } } catch (e) {}
        var raw = '';
        try {
            var cv = document.createElement('canvas');
            var cx = cv.getContext('2d');
            cx.textBaseline = 'top';
            cx.font = '14px Arial';
            cx.fillStyle = '#c8a245';
            cx.fillText('译家人·张译', 2, 2);
            cx.strokeStyle = 'rgba(200,162,69,.6)';
            cx.arc(40, 20, 12, 0, Math.PI * 2);
            cx.stroke();
            raw = cv.toDataURL();
        } catch (e) { raw = ''; }
        raw += '|' + navigator.userAgent
             + '|' + (navigator.language || '')
             + '|' + screen.width + 'x' + screen.height + 'x' + (screen.colorDepth || 0)
             + '|' + (new Date()).getTimezoneOffset()
             + '|' + (navigator.hardwareConcurrency || 0)
             + '|' + (navigator.deviceMemory || 0)
             + '|' + (navigator.platform || '');
        var h1 = 0x811c9dc5, h2 = 0x01000193;
        for (var i = 0; i < raw.length; i++) {
            var ch = raw.charCodeAt(i);
            h1 ^= ch; h1 = (h1 * 0x01000193) >>> 0;
            h2 = (h2 * 33 + ch) >>> 0;
        }
        var fp = ('00000000' + h1.toString(16)).slice(-8) + ('00000000' + h2.toString(16)).slice(-8);
        try { localStorage.setItem(KEY, fp); } catch (e) {}
        return fp;
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        var content = form.querySelector('[name="content"]').value.trim();
        var btn = form.querySelector('button[type="submit"]');
        var msg = document.getElementById('fbMsg');

        if (content.length < 5) {
            msg.className = 'fb-msg bad'; msg.textContent = '再写具体一点，至少 5 个字'; return;
        }

        btn.disabled = true;
        msg.className = 'fb-msg'; msg.textContent = '发送中…';

        fetch('api.php?action=feedback_submit', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': (window.APP && window.APP.csrf) || '' },
            body: JSON.stringify({ content: content, page: location.pathname, fp: deviceFp() })
        }).then(function (r) { return r.json(); }).then(function (j) {
            if (j && j.ok) {
                msg.className = 'fb-msg ok';
                msg.textContent = j.message || '已收到，谢谢你的反馈！';
                form.reset();
                setTimeout(closeBox, 1800);
            } else {
                msg.className = 'fb-msg bad';
                msg.textContent = (j && j.error) || '发送失败，请稍后再试';
            }
        }).catch(function () {
            msg.className = 'fb-msg bad';
            msg.textContent = '网络不太顺，请稍后再试';
        }).then(function () { btn.disabled = false; });
    });
})();
</script>
<script src="assets/motion.js?v=20261206c" defer></script>
<script src="assets/app.js?v=20261206d" defer></script>
</body>
</html>
