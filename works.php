<?php
require __DIR__ . '/inc/bootstrap.php';

$PAGE  = 'works';
$TITLE = '作品年表 | 张译 · 译家人';
require __DIR__ . '/inc/header.php';

$list = WORKS;
usort($list, function (array $a, array $b): int {
    return $b['year'] <=> $a['year'];
});
?>

<div class="works wrap">
    <div class="sec-head">
        <span class="sec-num">02</span>
        <h2 class="sec-title">作品年表</h2>
        <span class="sec-en">Selected Works</span>
        <span class="sec-line"></span>
    </div>

    <p class="works-tip">每部作品都可以点「在线观看」跳到官方平台查找正片。B站、央视频常有免费正片，爱奇艺 / 腾讯视频 / 优酷是否免费以平台页面为准；本站不提供片源，也不接盗版站。</p>

    <div class="filters" id="workFilters">
        <button class="filter on" data-type="all">全部</button>
        <button class="filter" data-type="电影">电影</button>
        <button class="filter" data-type="剧集">剧集</button>
    </div>

    <div class="work-grid" id="workGrid">
        <?php foreach ($list as $w): ?>
            <article class="work-card" data-type="<?= e($w['type']) ?>">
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
                <div class="w-watch">
                    <span class="w-watch-label">在线观看</span>
                    <?php foreach (watch_links($w) as $pname => $purl): ?>
                        <a href="<?= e($purl) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= e($pname) ?></a>
                    <?php endforeach; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</div>

<?php require __DIR__ . '/inc/footer.php'; ?>
