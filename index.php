<?php
require __DIR__ . '/inc/bootstrap.php';

$PAGE  = 'home';
$TITLE = '张译 · 译家人 | 演员档案与影迷社区';

/* 代表作精选：按片名 + 年份从作品年表里取，保证与作品页一致 */
$pickKeys = [
    ['士兵突击', 2006],
    ['我的团长我的团', 2009],
    ['鸡毛飞上天', 2017],
    ['悬崖之上', 2021],
    ['狂飙', 2023],
    ['三大队', 2023],
];
$picks = [];
foreach ($pickKeys as $k) {
    foreach (WORKS as $w) {
        if ($w['title'] === $k[0] && (int) $w['year'] === (int) $k[1]) {
            $picks[] = $w;
            break;
        }
    }
}

/* 荣誉速览：取荣誉表前三条 */
$topHonors = array_slice(HONORS, 0, 3);

/* 社区此刻：最新 3 条帖子 */
$latestPosts = [];
try {
    $st = $db->query("SELECT id, author_name, topic, content, likes, created_at
                      FROM posts WHERE status = 1 ORDER BY created_at DESC, id DESC LIMIT 3");
    $latestPosts = $st->fetchAll();
} catch (Throwable $e) {
    $latestPosts = [];
}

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
        <a class="entry" href="gallery.php">
            <div class="entry-top"><span class="entry-idx">04 / 张译图集</span><span class="entry-arrow">→</span></div>
            <div><h3>写真与剧照合集</h3><p>写真、剧照、红毯、路演，分类整理，可直接下载原图。</p></div>
        </a>
    </div>
</div>

<section class="home-sec wrap">
    <div class="sec-head">
        <h2 class="sec-title">档案速览</h2>
        <span class="sec-en">Profile</span>
        <span class="sec-line"></span>
        <a class="home-more" href="profile.php">完整档案 →</a>
    </div>
    <div class="info-grid home-facts">
        <div class="info-cell"><span class="k">本名</span><span class="v">张毅</span></div>
        <div class="info-cell"><span class="k">出生</span><span class="v">1978 年 2 月 17 日 · 黑龙江哈尔滨</span></div>
        <div class="info-cell"><span class="k">职业</span><span class="v">演员 · 一级演员（2025 年获评）</span></div>
        <div class="info-cell"><span class="k">出道</span><span class="v">2006 年《士兵突击》饰 史今</span></div>
        <div class="info-cell"><span class="k">代表角色</span><span class="v">史今 · 孟烦了 · 张宪臣 · 安欣 · 程兵</span></div>
        <div class="info-cell"><span class="k">主要荣誉</span><span class="v">金鸡 · 百花 · 华表 三大奖大满贯</span></div>
    </div>
</section>

<section class="home-sec wrap">
    <div class="sec-head">
        <h2 class="sec-title">代表作精选</h2>
        <span class="sec-en">Selected</span>
        <span class="sec-line"></span>
        <a class="home-more" href="works.php">全部作品 →</a>
    </div>
    <div class="work-grid">
        <?php foreach ($picks as $w): ?>
            <article class="work-card">
                <div class="work-meta">
                    <span class="w-year"><?= e($w['year']) ?></span>
                    <span class="w-type"><?= e($w['type']) ?></span>
                </div>
                <h3 class="w-title"><?= e($w['title']) ?></h3>
                <span class="w-role"><?= e($w['role']) ?></span>
                <p class="w-note"><?= e($w['note']) ?></p>
                <?php if (!empty($w['award'])): ?>
                    <span class="w-award"><?= e($w['award']) ?></span>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
</section>

<section class="home-sec wrap">
    <div class="sec-head">
        <h2 class="sec-title">荣誉速览</h2>
        <span class="sec-en">Honors</span>
        <span class="sec-line"></span>
        <a class="home-more" href="honors.php">全部荣誉 →</a>
    </div>
    <div class="honor-top">
        <?php foreach ($topHonors as $h): ?>
            <div class="honor-big">
                <span class="n"><?= e($h['year']) ?></span>
                <span class="t"><?= e($h['title']) ?></span>
                <span class="s"><?= e($h['sub']) ?></span>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<section class="home-sec last wrap">
    <div class="sec-head">
        <h2 class="sec-title">社区此刻</h2>
        <span class="sec-en">Community</span>
        <span class="sec-line"></span>
        <a class="home-more" href="community.php">进社区 →</a>
    </div>
    <?php if (!$latestPosts): ?>
        <p class="home-empty">社区还没有帖子，去写下第一条观后感。</p>
    <?php else: ?>
        <div class="home-posts">
            <?php foreach ($latestPosts as $p): ?>
                <a class="home-post" href="community.php">
                    <div class="home-post-head">
                        <span class="home-post-name"><?= e($p['author_name']) ?></span>
                        <span class="home-post-topic"><?= e($p['topic']) ?></span>
                        <span class="home-post-time"><?= e(time_ago($p['created_at'])) ?></span>
                    </div>
                    <p class="home-post-text"><?= e(mb_substr($p['content'], 0, 80)) ?><?= mb_strlen($p['content']) > 80 ? '…' : '' ?></p>
                    <span class="home-post-likes">♥ <?= (int) $p['likes'] ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/inc/footer.php'; ?>
