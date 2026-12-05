<?php
require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/gallery.php';

$PAGE  = 'gallery';
$TITLE = '张译图集 | 写真 · 剧照 · 红毯 · 路演';
$cats  = gallery_data()['cats'];
$total = gallery_total();

require __DIR__ . '/inc/header.php';
?>

<section class="gal-hero wrap">
    <p class="eyebrow">Gallery · 图集</p>
    <h1 class="gal-title">张译图集</h1>
    <p class="gal-intro">
        写真、剧照、红毯与路演现场，共 <strong><?= $total ?></strong> 张，按 <?= count($cats) ?> 个分类整理。
        点开看压缩预览（省流量、开得快），要收藏再点下载拿原图，也可以按分类打包带走。
    </p>
    <div class="gal-stats">
        <span><b><?= count($cats) ?></b> 个分类</span>
        <span><b><?= $total ?></b> 张照片</span>
        <span><b>原图</b> 下载</span>
    </div>
</section>

<section class="wrap gal-body">
    <div class="gal-toolbar">
        <div class="gal-filter" id="galFilter">
            <button type="button" class="chip is-on" data-filter="all">全部 <i><?= $total ?></i></button>
            <?php foreach ($cats as $c): ?>
                <button type="button" class="chip" data-filter="<?= e($c['key']) ?>">
                    <?= e($c['label']) ?> <i><?= count($c['items']) ?></i>
                </button>
            <?php endforeach; ?>
        </div>
        <a class="gal-zip" href="download.php?zip=all">打包下载全部 ↓</a>
    </div>

    <p class="gal-hint">点击图片看压缩预览，右上角「下载原图 ↓」拿到的才是未压缩文件；分类右侧可整包下载。图片来自公开报道与官方剧照，版权归原权利方，仅供影迷收藏。</p>

    <div class="gal-grid" id="galGrid">
        <?php foreach ($cats as $c): ?>
            <div class="gal-group" data-group="<?= e($c['key']) ?>">
                <div class="gal-group-head">
                    <h2 class="gal-group-title"><?= e($c['label']) ?><span><?= e($c['en']) ?></span></h2>
                    <p class="gal-group-desc"><?= e($c['desc']) ?></p>
                    <a class="gal-group-zip" href="download.php?zip=<?= e($c['key']) ?>"><?= e($c['label']) ?> 打包下载 ↓</a>
                </div>
                <div class="gal-cards">
                    <?php foreach ($c['items'] as $i => $p):
                        $no   = gallery_no($c['key'], $i);
                        $file = e($p['file']);
                        $name = rawurlencode($no);
                    ?>
                    <div class="gal-card"
                         data-cat="<?= e($c['key']) ?>"
                         data-src="assets/img/gallery/<?= e($p['preview'] ?? $p['thumb']) ?>"
                         data-orig="assets/img/gallery/<?= $file ?>"
                         data-title="<?= e($p['title']) ?>"
                         data-meta="<?= e($p['meta']) ?>"
                         data-dl="download.php?f=<?= $file ?>&amp;name=<?= $name ?>"
                         data-count="<?= e($no) ?>">
                        <button type="button" class="gal-open" aria-label="查看大图：<?= e($p['title']) ?>">
                            <img src="assets/img/gallery/<?= e($p['thumb']) ?>"
                                 width="<?= (int) $p['w'] ?>" height="<?= (int) $p['h'] ?>"
                                 alt="<?= e($p['title']) ?>" loading="lazy" decoding="async">
                        </button>
                        <div class="gal-cap">
                            <span class="gal-name"><?= e($p['title']) ?></span>
                            <span class="gal-meta"><?= e($p['meta']) ?></span>
                        </div>
                        <a class="gal-dl" href="download.php?f=<?= $file ?>&amp;name=<?= $name ?>" title="下载原图" aria-label="下载原图">↓</a>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <p class="gal-empty" id="galEmpty" hidden>这个分类还没有图片。</p>

    <div class="gal-note">
        <p>图片来源：公开报道、影片官方剧照与活动新闻图，版权归原权利方所有，本站仅作影迷收藏与非商业展示；如有侵权请联系站长删除。</p>
        <p>打包文件为分类合集，解压后即原图；单张下载会保留「张译-分类-序号」的中文文件名。前端展示用压缩预览（最大 1600px、质量 78），下载到的仍是原图。</p>
    </div>
</section>

<div class="lb" id="lb" hidden>
    <div class="lb-bar">
        <div class="lb-info">
            <span class="lb-count"></span>
            <span class="lb-title"></span>
            <span class="lb-meta"></span>
        </div>
        <div class="lb-actions">
            <a class="lb-dl" href="#">下载原图 ↓</a>
            <button type="button" class="lb-close" aria-label="关闭">×</button>
        </div>
    </div>
    <div class="lb-stage">
        <button type="button" class="lb-nav lb-prev" aria-label="上一张">‹</button>
        <img class="lb-img" alt="">
        <button type="button" class="lb-nav lb-next" aria-label="下一张">›</button>
    </div>
</div>

<script src="assets/gallery.js?v=20261206c"></script>
<?php require __DIR__ . '/inc/footer.php'; ?>
