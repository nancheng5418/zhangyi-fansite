<?php
/** 公共头部：$PAGE 标记当前页，$TITLE 为页面标题 */
$PAGE   = $PAGE  ?? 'home';
$TITLE  = $TITLE ?? SITE_NAME;
$u      = current_user();
$meName = $u['username'] ?? '';
$meAvatar = $u ? avatar_url($u['avatar'] ?? '') : '';
if ($meAvatar !== '' && !is_file(__DIR__ . '/../' . $meAvatar)) {
    $meAvatar = '';
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($TITLE) ?></title>
<meta name="description" content="演员张译的非官方影迷整理页面：演员档案、作品年表、荣誉与译家人社区。">
<link rel="icon" type="image/svg+xml" href="assets/img/favicon.svg">
<link rel="stylesheet" href="assets/style.css?v=20261206f">
<link rel="stylesheet" href="assets/motion.css?v=20261206e">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<script>document.documentElement.classList.add('js');setTimeout(function(){document.documentElement.classList.add('js-fallback')},2500);</script>
</head>
<body>

<header class="topbar">
<div class="topbar-inner">
    <a class="brand" href="index.php">
        <span class="brand-cn">张译</span>
        <span class="brand-dot"></span>
        <span class="brand-en">ZHANG YI</span>
    </a>

    <nav class="nav">
        <?php foreach (NAV_ITEMS as $key => $item): ?>
            <a href="<?= e($item['file']) ?>" class="<?= $PAGE === $key ? 'active' : '' ?>"><?= e($item['label']) ?></a>
        <?php endforeach; ?>
    </nav>

    <div class="account">
        <?php if ($u): ?>
            <a class="who" href="account.php" title="个人中心：修改昵称与头像">
                <span class="who-avatar<?= $meAvatar !== '' ? ' has-img' : '' ?>">
                    <?php if ($meAvatar !== ''): ?>
                        <img src="<?= e($meAvatar) ?>" alt="<?= e($meName) ?>">
                    <?php else: ?>
                        <?= e(mb_substr($meName, 0, 1, 'UTF-8')) ?>
                    <?php endif; ?>
                </span>
                <span class="who-name"><?= e($meName) ?></span>
            </a>
            <form class="logout-form" method="post" action="logout.php">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <button type="submit" class="link-btn">退出</button>
            </form>
        <?php else: ?>
            <a class="btn-ghost" href="login.php">登录 / 注册</a>
        <?php endif; ?>
    </div>
</div>
</header>

<?php if ($u && user_is_banned($u)): ?>
<div class="ban-banner wrap" role="status">
    <strong>账号已被封禁</strong>
    <span><?= e(user_ban_text($u)) ?>，期间不能发帖、回应和点赞，已发布的内容不受影响。</span>
</div>
<?php endif; ?>

<main>
