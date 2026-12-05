<?php
require __DIR__ . '/inc/bootstrap.php';

$PAGE  = 'community';
$TITLE = '译家人社区 | 张译 · 译家人';
$user  = current_user();
require __DIR__ . '/inc/header.php';
?>

<div class="community wrap" data-page="community">
    <div class="sec-head">
        <span class="sec-num">04</span>
        <h2 class="sec-title">译家人社区</h2>
        <span class="sec-en">Fan Community</span>
        <span class="sec-line"></span>
    </div>

    <p class="cm-intro">
        写下观后感、一句台词，或者只是打个卡。<strong>只浏览不用登录</strong>；发帖、回应、点赞需要登录。内容会先过审核，含血腥、色情、暴力或违法信息的内容会被拦下。
    </p>

    <div class="cm-grid">
        <aside class="cm-side">
            <?php if ($user): ?>
                <div class="card" id="composer">
                    <div class="card-head">
                        <span class="card-title">发一条</span>
                        <span class="card-hint"><?= e($user['username']) ?></span>
                    </div>
                    <div class="field">
                        <label>话题</label>
                        <div class="topics" id="topicPicker">
                            <?php foreach (TOPICS as $i => $t): ?>
                                <button type="button" class="topic-btn<?= $i === 0 ? ' on' : '' ?>" data-topic="<?= e($t) ?>"><?= e($t) ?></button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="field">
                        <label for="postInput">内容</label>
                        <textarea id="postInput" maxlength="400" placeholder="今天想聊哪一场戏？"></textarea>
                        <div class="counter"><span id="charCount">0 / 400</span><span>请友善发言</span></div>
                    </div>
                    <button class="publish" id="publishBtn" type="button">发布到社区</button>
                    <p class="form-tip" id="composerTip"></p>
                </div>
            <?php else: ?>
                <div class="card login-cta">
                    <div class="card-head">
                        <span class="card-title">想发一条？</span>
                        <span class="card-hint">NEED LOGIN</span>
                    </div>
                    <p>用邮箱验证一次，就能自动完成登录或注册，之后可发帖、回应和点赞。账号只用于本站社区，不绑定手机号。</p>
                    <div class="cta-row">
                        <a class="btn-solid" href="login.php">用邮箱登录 / 注册</a>
                        <a class="btn-line" href="login.php">已有密码账号</a>
                    </div>
                </div>
            <?php endif; ?>

            <div class="card">
                <div class="card-head">
                    <span class="card-title">最想重温</span>
                    <span class="card-hint" id="pollTotal">— 票</span>
                </div>
                <div id="pollBox" class="poll-box">
                    <p class="loading-line">正在载入投票…</p>
                </div>
                <p class="form-tip" id="pollTip">登录后每个账号每部作品可投一票。</p>
            </div>

        </aside>

        <div class="cm-main">
            <div class="feed-bar">
                <div class="feed-filters" id="feedFilters">
                    <button class="f-filt on" data-f="all">全部</button>
                    <?php foreach (TOPICS as $t): ?>
                        <button class="f-filt" data-f="<?= e($t) ?>"><?= e(mb_substr($t, 1, null, 'UTF-8')) ?></button>
                    <?php endforeach; ?>
                    <?php if ($user): ?><button class="f-filt" data-f="mine">我的</button><?php endif; ?>
                </div>
                <div class="feed-right">
                    <button class="f-filt" id="sortBtn" type="button" data-sort="new">最新优先</button>
                    <span class="feed-stat" id="feedStat">载入中…</span>
                </div>
            </div>

            <div class="feed" id="feed">
                <div class="empty"><span>正在载入社区内容…</span></div>
            </div>

            <noscript>
                <p class="cm-note">当前浏览器关闭了 JavaScript，社区内容与操作无法加载。请开启 JavaScript 后刷新。</p>
            </noscript>

            <p class="cm-note">社区公约：只聊作品与角色，不揣测私生活，不拉踩同行，不传播未经证实的消息。不同意见可以争论，但请对人不带恶意。违规内容可联系站长删除。</p>
        </div>
    </div>
</div>

<?php require __DIR__ . '/inc/footer.php'; ?>
