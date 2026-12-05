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

<script>
window.APP = {
    user: <?= json_encode($u ? ['id' => (int)$u['id'], 'username' => $u['username'], 'avatar' => $meAvatar ?? ''] : null, JSON_UNESCAPED_UNICODE) ?>,
    csrf: <?= json_encode(csrf_token()) ?>,
    page: <?= json_encode($PAGE) ?>
};
</script>
<script src="assets/app.js" defer></script>
</body>
</html>
