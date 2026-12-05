<?php
require __DIR__ . '/inc/bootstrap.php';

$PAGE  = 'honors';
$TITLE = '荣誉簿 | 张译 · 译家人';
require __DIR__ . '/inc/header.php';
?>

<div class="honors wrap">
    <div class="sec-head">
        <span class="sec-num">03</span>
        <h2 class="sec-title">荣誉簿</h2>
        <span class="sec-en">Awards</span>
        <span class="sec-line"></span>
    </div>

    <div class="honor-top">
        <div class="honor-big"><span class="n">大满贯</span><span class="t">金鸡 · 百花 · 华表</span><span class="s">中国电影三大奖最佳男演员全部收入囊中</span></div>
        <div class="honor-big"><span class="n">2 座</span><span class="t">华表奖优秀男演员</span><span class="s">继刘佩琦、李雪健之后第三位“二封”者</span></div>
        <div class="honor-big"><span class="n">1 级</span><span class="t">正高级职称</span><span class="s">2025 年 7 月通过一级演员资格评审</span></div>
    </div>

    <div class="timeline">
        <?php foreach (HONORS as $h): ?>
            <div class="tl-item<?= !empty($h['hot']) ? ' hot' : '' ?>">
                <span class="tl-year"><?= e($h['year']) ?></span>
                <div class="tl-body">
                    <span class="tl-title"><?= e($h['title']) ?></span>
                    <span class="tl-sub"><?= e($h['sub']) ?></span>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<?php require __DIR__ . '/inc/footer.php'; ?>
