<?php
require __DIR__ . '/inc/bootstrap.php';

$PAGE  = 'home';
$TITLE = '张译 · 译家人 | 演员档案与影迷社区';
require __DIR__ . '/inc/header.php';
?>

<section class="hero">
    <div class="hero-grid">
        <div class="hero-copy">
            <p class="eyebrow">中国内地男演员 · 一级演员</p>
            <div class="hero-name">
                <span class="cn">张译</span>
                <span class="py">ZHANG YI</span>
            </div>
            <p class="hero-tag">把小人物的悲喜，<br>演成<em>时代的面孔</em>。</p>
            <div class="hero-quote">
                <span>“每一个有血有肉的小人物，都可能是这个时代的大英雄。”</span>
                1978 年生于哈尔滨，从话剧团的十年舞台走到银幕，用克制、生活流的表演，替沉默的大多数说话。
            </div>
            <div class="hero-stats">
                <div class="stat"><span class="num">2006<i>—</i></span><span class="label">荧幕出道</span></div>
                <div class="stat"><span class="num">3<i>项</i></span><span class="label">金鸡 · 百花 · 华表 大满贯</span></div>
                <div class="stat"><span class="num">2<i>座</i></span><span class="label">华表奖优秀男演员</span></div>
            </div>
        </div>
        <figure class="hero-figure">
            <div class="frame">
                <img src="assets/img/hero.jpg" alt="演员张译黑白写真">
            </div>
            <figcaption class="hero-cap">公开报道图片 · B&amp;W PORTRAIT</figcaption>
        </figure>
    </div>
</section>

<div class="entries wrap">
    <div class="entry-grid">
        <a class="entry" href="profile.php">
            <div class="entry-top"><span class="entry-idx">01 / 演员档案</span><span class="entry-arrow">→</span></div>
            <div><h3>一个演员的二十年</h3><p>哈尔滨、话剧团、十年舞台，以及他如何把自己交给角色。</p></div>
        </a>
        <a class="entry" href="works.php">
            <div class="entry-top"><span class="entry-idx">02 / 作品年表</span><span class="entry-arrow">→</span></div>
            <div><h3>二十余部代表作</h3><p>从史今到安欣、程兵，可按电影与剧集筛选。</p></div>
        </a>
        <a class="entry" href="community.php">
            <div class="entry-top"><span class="entry-idx">03 / 译家人社区</span><span class="entry-arrow">→</span></div>
            <div><h3>和同好聊戏</h3><p>登录后即可发帖、回应、点赞，把看过的戏聊透。</p></div>
        </a>
    </div>
</div>

<?php require __DIR__ . '/inc/footer.php'; ?>
