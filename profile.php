<?php
require __DIR__ . '/inc/bootstrap.php';

$PAGE  = 'profile';
$TITLE = '演员档案 | 张译 · 译家人';
require __DIR__ . '/inc/header.php';
?>

<div class="profile wrap">
    <div class="sec-head">
        <span class="sec-num">01</span>
        <h2 class="sec-title">演员档案</h2>
        <span class="sec-en">The Actor</span>
        <span class="sec-line"></span>
    </div>

    <div class="profile-grid">
        <figure class="profile-photo">
            <img src="assets/img/suit.jpg" alt="张译 西装写真">
            <span class="badge">一级演员</span>
            <figcaption class="cap">公开报道写真 · 资料整理 2026.11</figcaption>
        </figure>

        <div class="profile-copy">
            <p>张译，原名张毅，1978 年 2 月 17 日出生于黑龙江省哈尔滨市。1997 年至 2006 年服役于北京军区政治部战友话剧团——十年军旅与舞台，给他的表演打下了两样底子：站得住的身体，和收得住的情绪。</p>
            <p>2006 年，他在《士兵突击》里演史今，一个温柔到近乎笨拙的班长，让全国观众记住了这张脸；2009 年《我的团长我的团》里的孟烦了，把战争的荒诞与人的狼狈一起嚼碎，成为一代剧迷的执念。此后他在电影与剧集之间来回奔走：《亲爱的》《山河故人》《追凶者也》《红海行动》《一秒钟》，再到《悬崖之上》《万里归途》《三大队》。</p>
            <p>2021 年，《悬崖之上》的张宪臣让他同时拿下金鸡奖与百花奖最佳男主角；2023 年凭《我和我的祖国》补上华表奖，完成中国电影三大奖“大满贯”；2025 年再凭《三大队》二封华表影帝，同年通过一级演员（正高级职称）评审。2026 年 1 月，他首次以黑龙江省政协委员身份参会，说想重新梳理家乡资源，让影视项目反哺各个行业。</p>
            <div class="pull">
                演员不能离开生活，不然就是纸上谈兵。
                <span>—— 张译，2025 年华表奖后台采访</span>
            </div>
            <p>他不算高产型的“明星”，更像一个长期驻扎在生活里的观察者：收工后去菜市场、坐公交、陪猫，把自己藏进人群，再从人群里带回一个个具体的人。</p>

            <div class="info-grid">
                <div class="info-cell"><span class="k">本名</span><span class="v">张毅</span></div>
                <div class="info-cell"><span class="k">出生</span><span class="v">1978.02.17 · 黑龙江哈尔滨</span></div>
                <div class="info-cell"><span class="k">民族 / 身高</span><span class="v">汉族 · 178cm</span></div>
                <div class="info-cell"><span class="k">职业</span><span class="v">演员 · 一级演员（正高级职称）</span></div>
                <div class="info-cell"><span class="k">出道</span><span class="v">2006 年《士兵突击》</span></div>
                <div class="info-cell"><span class="k">粉丝称号</span><span class="v">译家人</span></div>
            </div>

            <div class="tags">
                <span class="tag">小人物</span>
                <span class="tag">克制</span>
                <span class="tag">生活流</span>
                <span class="tag">军旅底色</span>
                <span class="tag">台词功底</span>
                <span class="tag">眼神戏</span>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/inc/footer.php'; ?>
