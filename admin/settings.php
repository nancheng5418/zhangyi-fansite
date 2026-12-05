<?php
require_once __DIR__ . '/inc.php';
$admin = require_admin();

$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!csrf_ok($_POST['csrf'] ?? null)) {
        $error = '页面已过期，请刷新后重试。';
    } else {
        $current = (string) ($_POST['current'] ?? '');
        $new     = (string) ($_POST['new'] ?? '');
        $confirm = (string) ($_POST['confirm'] ?? '');

        $stmt = $db->prepare('SELECT password_hash FROM admins WHERE id = ?');
        $stmt->execute([(int) $admin['id']]);
        $hash = (string) $stmt->fetchColumn();

        if (!password_verify($current, $hash)) {
            $error = '当前密码不正确。';
        } elseif (strlen($new) < 6) {
            $error = '新密码至少 6 位。';
        } elseif ($new !== $confirm) {
            $error = '两次输入的新密码不一致。';
        } else {
            $db->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), (int) $admin['id']]);
            admin_redirect('settings.php', 'password');
        }
    }
}

admin_header('settings', '账号设置');
?>
<div class="admin-page-head">
    <div>
        <h1>账号设置</h1>
        <p>修改你的后台密码。前台用户密码不受影响，两者完全独立。</p>
    </div>
</div>

<div class="admin-cols" style="grid-template-columns:minmax(0,460px) minmax(0,1fr);">
    <section class="admin-block">
        <div class="block-head"><h2>修改密码</h2></div>
        <?php if ($error): ?><div class="admin-flash bad"><span><?= e($error) ?></span></div><?php endif; ?>
        <form method="post" action="settings.php" class="admin-filter" style="flex-direction:column;align-items:stretch;">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <div>
                <label for="current" class="field-label">当前密码</label>
                <input id="current" name="current" type="password" autocomplete="current-password" required style="width:100%;max-width:none;">
            </div>
            <div>
                <label for="new" class="field-label">新密码（至少 6 位）</label>
                <input id="new" name="new" type="password" autocomplete="new-password" required style="width:100%;max-width:none;">
            </div>
            <div>
                <label for="confirm" class="field-label">再输一次新密码</label>
                <input id="confirm" name="confirm" type="password" autocomplete="new-password" required style="width:100%;max-width:none;">
            </div>
            <button class="btn-solid btn-sm" type="submit" style="align-self:flex-start;">保存新密码</button>
        </form>
    </section>

    <aside class="admin-side">
        <section class="admin-block">
            <div class="block-head"><h2>当前账号</h2></div>
            <ul class="info-list">
                <li><span>管理员</span><strong><?= e($admin['username']) ?></strong></li>
                <li><span>创建时间</span><strong><?= e($admin['created_at']) ?></strong></li>
                <li><span>上次登录</span><strong><?= $admin['last_login'] ? e($admin['last_login']) : '—' ?></strong></li>
                <li><span>数据库</span><strong><?= e(defined('DB_NAME') ? DB_NAME : '—') ?></strong></li>
            </ul>
            <p class="admin-tip">建议把密码改成不少于 8 位、同时含字母和数字的组合，并且不要与前台账号共用。</p>
        </section>

        <section class="admin-block">
            <div class="block-head"><h2>安全提醒</h2></div>
            <p class="admin-tip" style="margin-top:0;">安装完成后应删除根目录的 install.php 与 check.php；config.php 含有数据库密码，不要外传或上传到公开仓库。</p>
        </section>
    </aside>
</div>
<?php admin_footer(); ?>
