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
            <p class="fb-sub">页面内容有错、社区用得别扭、想要什么功能，都可以说。留下邮箱，站长会直接回信给你。</p>
            <form id="fbForm" novalidate>
                <label class="fb-field">
                    <span>邮箱 <i>必填，用来收回复</i></span>
                    <input type="email" name="email" maxlength="120" placeholder="you@example.com" required>
                </label>
                <label class="fb-field">
                    <span>称呼 <i>选填</i></span>
                    <input type="text" name="name" maxlength="20" placeholder="怎么称呼你">
                </label>
                <label class="fb-field">
                    <span>反馈内容 <i>5–1000 字</i></span>
                    <textarea name="content" rows="5" maxlength="1000" placeholder="具体一点，方便我们改" required></textarea>
                </label>
                <div class="fb-actions">
                    <span class="fb-msg" id="fbMsg"></span>
                    <button class="btn-solid btn-sm" type="submit">发送反馈</button>
                </div>
            </form>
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
    var msg = document.getElementById('fbMsg');
    if (!mask || !openBtn || !form) { return; }

    function openBox() {
        mask.hidden = false;
        document.body.style.overflow = 'hidden';
        var email = form.querySelector('[name="email"]');
        if (email) { setTimeout(function () { email.focus(); }, 60); }
    }
    function closeBox() {
        mask.hidden = true;
        document.body.style.overflow = '';
    }

    openBtn.addEventListener('click', openBox);
    closeBtn.addEventListener('click', closeBox);
    mask.addEventListener('click', function (e) { if (e.target === mask) { closeBox(); } });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !mask.hidden) { closeBox(); }
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        var email = form.querySelector('[name="email"]').value.trim();
        var name = form.querySelector('[name="name"]').value.trim();
        var content = form.querySelector('[name="content"]').value.trim();
        var btn = form.querySelector('button[type="submit"]');

        if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email)) {
            msg.className = 'fb-msg bad'; msg.textContent = '请填写一个能收到回信的邮箱'; return;
        }
        if (content.length < 5) {
            msg.className = 'fb-msg bad'; msg.textContent = '再写具体一点，至少 5 个字'; return;
        }

        btn.disabled = true;
        msg.className = 'fb-msg'; msg.textContent = '发送中…';

        fetch('api.php?action=feedback_submit', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': (window.APP && window.APP.csrf) || '' },
            body: JSON.stringify({ email: email, name: name, content: content, page: location.pathname })
        }).then(function (r) { return r.json(); }).then(function (j) {
            if (j && j.ok) {
                msg.className = 'fb-msg ok';
                msg.textContent = '已收到，谢谢你的反馈！';
                form.reset();
                setTimeout(closeBox, 1400);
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
