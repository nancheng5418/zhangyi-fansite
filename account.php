<?php
require __DIR__ . '/inc/bootstrap.php';

$user = current_user();
if (!$user) {
    header('Location: login.php');
    exit;
}

$PAGE  = 'account';
$TITLE = '个人中心 | 张译 · 译家人';
$error = '';
$newAvatarFile = '';

$flashMap = [
    'profile'  => '资料已保存，社区里的历史帖子和回应也已同步为新昵称。',
    'password' => '密码已更新，下次请用新密码登录。',
    'avatar'   => '头像已更新。',
];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!csrf_ok($_POST['csrf'] ?? null)) {
        $error = '页面已过期，请刷新后重试。';
    } elseif (user_is_banned($user)) {
        $error = '账号封禁期间不能修改资料或密码，' . user_ban_text($user) . '。';
    } else {
        $action = (string) ($_POST['action'] ?? 'profile');

        if ($action === 'password') {
            $current  = (string) ($_POST['current'] ?? '');
            $new      = (string) ($_POST['new'] ?? '');
            $confirm  = (string) ($_POST['confirm'] ?? '');
            $stmt = $db->prepare('SELECT password_hash FROM users WHERE id = ?');
            $stmt->execute([(int) $user['id']]);
            $hash = (string) $stmt->fetchColumn();

            if (!password_verify($current, $hash)) {
                $error = '当前密码不正确。';
            } elseif (mb_strlen($new, 'UTF-8') < 6 || mb_strlen($new, 'UTF-8') > 64) {
                $error = '新密码需 6–64 位。';
            } elseif ($new !== $confirm) {
                $error = '两次输入的新密码不一致。';
            } else {
                $db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                   ->execute([password_hash($new, PASSWORD_DEFAULT), (int) $user['id']]);
                header('Location: account.php?msg=password');
                exit;
            }
        } else {
            $username = trim((string) ($_POST['username'] ?? ''));
            if (!preg_match('/^[\p{Han}A-Za-z0-9_]{2,16}$/u', $username)) {
                $error = '昵称需 2–16 位，可用中文、字母、数字、下划线。';
            }

            $oldAvatar = avatar_url($user['avatar'] ?? '');
            $avatar    = $oldAvatar;

            $file = $_FILES['avatar'] ?? null;
            if ($error === '' && is_array($file) && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $upload = account_store_avatar($file);
                if (!$upload['ok']) {
                    $error = $upload['error'];
                } else {
                    $avatar = $upload['path'];
                    $newAvatarFile = $avatar;
                }
            }
            if ($error === '' && $avatar === $oldAvatar && !empty($_POST['remove_avatar'])) {
                $avatar = '';
            }

            if ($error === '') {
                $stmt = $db->prepare('SELECT id FROM users WHERE username = ? AND id <> ?');
                $stmt->execute([$username, (int) $user['id']]);
                if ($stmt->fetch()) {
                    $error = '这个昵称已经被其他人使用了。';
                    if ($newAvatarFile !== '') {
                        account_delete_avatar($newAvatarFile);
                        $newAvatarFile = '';
                        $avatar = $oldAvatar;
                    }
                }
            }

            if ($error === '') {
                try {
                    $db->beginTransaction();
                    $db->prepare('UPDATE users SET username = ?, avatar = ? WHERE id = ?')
                       ->execute([$username, $avatar, (int) $user['id']]);
                    $db->prepare('UPDATE posts SET author_name = ? WHERE user_id = ?')
                       ->execute([$username, (int) $user['id']]);
                    $db->prepare('UPDATE comments SET author_name = ? WHERE user_id = ?')
                       ->execute([$username, (int) $user['id']]);
                    $db->commit();
                } catch (Throwable $e) {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                    if ($newAvatarFile !== '') {
                        account_delete_avatar($newAvatarFile);
                        $newAvatarFile = '';
                    }
                    error_log('[zhangyi] 个人资料保存失败：' . $e->getMessage());
                    $error = '保存失败，请稍后再试。';
                }
            }

            if ($error === '' && $avatar !== $oldAvatar) {
                // 删除旧头像（换新图或恢复默认时）
                account_delete_avatar($oldAvatar);
            }

            if ($error === '') {
                header('Location: account.php?msg=' . ($newAvatarFile !== '' ? 'avatar' : 'profile'));
                exit;
            }
        }
    }
}

/**
 * 校验并保存头像文件。
 *
 * @return array{ok:bool,error:string,path:string}
 */
function account_store_avatar(array $file): array
{
    $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err !== UPLOAD_ERR_OK) {
        $map = [
            UPLOAD_ERR_INI_SIZE   => '图片超过服务器允许的上传大小，请压缩后再传。',
            UPLOAD_ERR_FORM_SIZE  => '图片太大，请控制在 2MB 以内。',
            UPLOAD_ERR_PARTIAL    => '上传中断了，请重试。',
            UPLOAD_ERR_NO_FILE    => '没有选择图片。',
            UPLOAD_ERR_NO_TMP_DIR => '服务器缺少临时目录，请联系主机商。',
            UPLOAD_ERR_CANT_WRITE => '服务器无法写入文件，请检查目录权限。',
            UPLOAD_ERR_EXTENSION  => '上传被服务器扩展拦截。',
        ];
        return ['ok' => false, 'error' => $map[$err] ?? '上传失败，请重试。', 'path' => ''];
    }
    if ((int) ($file['size'] ?? 0) > 2 * 1024 * 1024) {
        return ['ok' => false, 'error' => '头像不能超过 2MB。', 'path' => ''];
    }

    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => '上传文件无效，请重试。', 'path' => ''];
    }

    $mime = '';
    if (class_exists('finfo')) {
        $fi = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $fi->file($tmp);
    }
    $info = @getimagesize($tmp);
    if (!$info || empty($info[0]) || empty($info[1])) {
        return ['ok' => false, 'error' => '这个文件不是有效图片。', 'path' => ''];
    }
    $w = (int) $info[0];
    $h = (int) $info[1];
    if ($w > 5000 || $h > 5000) {
        return ['ok' => false, 'error' => '图片尺寸太大，请缩小到 5000 像素以内。', 'path' => ''];
    }

    $byInfo = [
        IMAGETYPE_JPEG => ['ext' => 'jpg', 'mime' => 'image/jpeg'],
        IMAGETYPE_PNG  => ['ext' => 'png', 'mime' => 'image/png'],
        IMAGETYPE_GIF  => ['ext' => 'gif', 'mime' => 'image/gif'],
        IMAGETYPE_WEBP => ['ext' => 'webp', 'mime' => 'image/webp'],
    ];
    $type = (int) ($info[2] ?? 0);
    if (!isset($byInfo[$type])) {
        return ['ok' => false, 'error' => '只支持 JPG、PNG、GIF、WebP 图片。', 'path' => ''];
    }
    if ($mime !== '' && $mime !== $byInfo[$type]['mime'] && !($mime === 'image/jpg' && $type === IMAGETYPE_JPEG)) {
        return ['ok' => false, 'error' => '图片类型不匹配，请换一张图。', 'path' => ''];
    }

    $dir = __DIR__ . '/uploads/avatars';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return ['ok' => false, 'error' => '头像目录不存在且创建失败，请联系站长。', 'path' => ''];
    }
    $name = bin2hex(random_bytes(12)) . '.' . $byInfo[$type]['ext'];
    $dest = $dir . '/' . $name;
    if (!@move_uploaded_file($tmp, $dest)) {
        return ['ok' => false, 'error' => '保存头像失败，请检查 uploads/avatars 目录是否可写。', 'path' => ''];
    }
    @chmod($dest, 0644);
    return ['ok' => true, 'error' => '', 'path' => 'uploads/avatars/' . $name];
}

function account_delete_avatar(string $path): void
{
    $path = avatar_url($path);
    if ($path === '') {
        return;
    }
    $file = __DIR__ . '/' . $path;
    if (is_file($file)) {
        @unlink($file);
    }
}

$stats = [
    'posts'    => 0,
    'comments' => 0,
    'likes'    => 0,
];
try {
    $stmt = $db->prepare('SELECT COUNT(*) FROM posts WHERE user_id = ?');
    $stmt->execute([(int) $user['id']]);
    $stats['posts'] = (int) $stmt->fetchColumn();
    $stmt = $db->prepare('SELECT COUNT(*) FROM comments WHERE user_id = ?');
    $stmt->execute([(int) $user['id']]);
    $stats['comments'] = (int) $stmt->fetchColumn();
    $stmt = $db->prepare('SELECT COUNT(*) FROM post_likes WHERE user_id = ?');
    $stmt->execute([(int) $user['id']]);
    $stats['likes'] = (int) $stmt->fetchColumn();
} catch (Throwable $e) {
    // 忽略统计失败
}

$meAvatar = avatar_url($user['avatar'] ?? '');
if ($meAvatar !== '' && !is_file(__DIR__ . '/' . $meAvatar)) {
    $meAvatar = '';
}

require __DIR__ . '/inc/header.php';
?>

<div class="account-page wrap" data-page="account">
    <div class="sec-head">
        <span class="sec-num">05</span>
        <h2 class="sec-title">个人中心</h2>
        <span class="sec-en">My Account</span>
        <span class="sec-line"></span>
    </div>

    <?php if ($error !== ''): ?>
        <div class="form-msg bad account-flash"><?= e($error) ?></div>
    <?php elseif (isset($_GET['msg'], $flashMap[$_GET['msg']])): ?>
        <div class="form-msg good account-flash"><?= e($flashMap[$_GET['msg']]) ?></div>
    <?php endif; ?>

    <?php if (user_is_banned($user)): ?>
        <div class="ban-card">
            <div class="ban-card-head"><span>账号状态</span><em>BANNED</em></div>
            <p class="ban-card-main">账号已被封禁，<?= e(user_ban_text($user)) ?>。</p>
            <p class="ban-card-sub">封禁期间不能登录、发帖、回应或点赞，已发布的内容保留。到期后自动解封，无需操作。</p>
        </div>
    <?php endif; ?>

    <div class="account-grid">
        <section class="card account-card">
            <div class="card-head">
                <span class="card-title">昵称与头像</span>
                <span class="card-hint">PROFILE</span>
            </div>

            <form method="post" action="account.php" enctype="multipart/form-data" class="account-form">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="profile">

                <div class="account-avatar-row">
                    <div class="avatar-preview<?= $meAvatar !== '' ? ' has-img' : '' ?>">
                        <?php if ($meAvatar !== ''): ?>
                            <img src="<?= e($meAvatar) ?>" alt="当前头像">
                        <?php else: ?>
                            <span><?= e(user_initial($user['username'])) ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="account-avatar-side">
                        <label class="upload-btn" for="avatarInput">选择新头像</label>
                        <input id="avatarInput" class="upload-input" type="file" name="avatar" accept="image/jpeg,image/png,image/gif,image/webp">
                        <p class="upload-hint">JPG / PNG / GIF / WebP，建议正方形，2MB 以内。</p>
                        <?php if ($meAvatar !== ''): ?>
                            <label class="remove-avatar"><input type="checkbox" name="remove_avatar" value="1"> 恢复默认文字头像</label>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="field">
                    <label for="accountName">昵称</label>
                    <input id="accountName" name="username" type="text" value="<?= e($user['username']) ?>" maxlength="16" autocomplete="nickname" required>
                    <div class="counter"><span>2–16 位，可用中文、字母、数字、下划线</span><span>改完后历史帖子同步显示新昵称</span></div>
                </div>

                <div class="field">
                    <label for="accountEmail">邮箱</label>
                    <input id="accountEmail" type="email" value="<?= e((string) ($user['email'] ?? '')) ?>" disabled>
                    <div class="counter"><span>邮箱在注册时已验证，用于登录，不可在此修改</span></div>
                </div>

                <button class="btn-solid" type="submit">保存资料</button>
            </form>
        </section>

        <aside class="account-side">
            <section class="card">
                <div class="card-head">
                    <span class="card-title">我的社区</span>
                    <span class="card-hint">SINCE <?= e(date('Y.m', strtotime($user['created_at']))) ?></span>
                </div>
                <div class="account-stats">
                    <div><strong><?= $stats['posts'] ?></strong><span>帖子</span></div>
                    <div><strong><?= $stats['comments'] ?></strong><span>回应</span></div>
                    <div><strong><?= $stats['likes'] ?></strong><span>点赞</span></div>
                </div>
                <div class="cta-row" style="margin-top:14px;">
                    <a class="btn-line btn-sm" href="community.php#mine">看我的帖子</a>
                    <a class="btn-line btn-sm" href="community.php">去社区</a>
                </div>
            </section>

            <section class="card">
                <div class="card-head">
                    <span class="card-title">修改密码</span>
                    <span class="card-hint">SECURITY</span>
                </div>
                <form method="post" action="account.php" class="account-form">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="password">
                    <div class="field">
                        <label for="pwdCurrent">当前密码</label>
                        <input id="pwdCurrent" name="current" type="password" autocomplete="current-password" required>
                    </div>
                    <div class="field">
                        <label for="pwdNew">新密码</label>
                        <input id="pwdNew" name="new" type="password" autocomplete="new-password" placeholder="6–64 位" required>
                    </div>
                    <div class="field">
                        <label for="pwdConfirm">确认新密码</label>
                        <input id="pwdConfirm" name="confirm" type="password" autocomplete="new-password" required>
                    </div>
                    <button class="btn-solid btn-sm" type="submit">更新密码</button>
                </form>
            </section>

            <section class="card account-note">
                <span class="card-hint">CONTENT RULE</span>
                <p>发帖与回应会先经过内容审核，含血腥、色情、暴力、自残、仇恨或违法交易的内容会被拦下，并记录在后台。正常讨论剧情与角色不受影响。</p>
            </section>
        </aside>
    </div>
</div>

<?php require __DIR__ . '/inc/footer.php'; ?>
