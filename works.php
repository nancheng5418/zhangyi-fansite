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
            </article>
        <?php endforeach; ?>
    </div>
</div>

<?php require __DIR__ . '/inc/footer.php'; ?>
