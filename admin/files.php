<?php
/**
 * 网站文件管理：在后台直接查看 / 编辑文本文件，并在保存前自动备份。
 * 只允许编辑白名单内的文本文件；数据库配置、安装脚本和后台核心文件不开放。
 */
require_once __DIR__ . '/inc.php';
require_admin();

$root      = dirname(__DIR__);
$backupDir = $root . '/storage/backups';

/**
 * 校验相对路径是否允许编辑。
 */
function admin_file_normalize(string $rel): string
{
    $rel = str_replace('\\', '/', trim($rel));
    if ($rel === '' || strpos($rel, "\0") !== false) {
        return '';
    }
    if ($rel[0] === '/' || preg_match('#^[A-Za-z]:#', $rel)) {
        return '';
    }
    $parts = [];
    foreach (explode('/', $rel) as $part) {
        if ($part === '' || $part === '.') {
            continue;
        }
        if ($part === '..') {
            return '';
        }
        $parts[] = $part;
    }
    $rel = implode('/', $parts);
    if ($rel === '' || !preg_match('#^[\p{L}\p{N}_./-]+$#u', $rel)) {
        return '';
    }
    return $rel;
}

function admin_file_allowed(string $rel): bool
{
    $rel = admin_file_normalize($rel);
    if ($rel === '') {
        return false;
    }

    $ext = strtolower((string) pathinfo($rel, PATHINFO_EXTENSION));
    if (!in_array($ext, ['php', 'css', 'js', 'html', 'htm', 'txt', 'md', 'json', 'svg'], true)) {
        return false;
    }

    $deny = [
        'config.php',
        'config.sample.php',
        'install.php',
        'upgrade.php',
        'admin/files.php',
        'admin/inc.php',
        'admin/login.php',
        'admin/logout.php',
        'inc/bootstrap.php',
        'inc/db.php',
        'inc/schema.php',
        'inc/data.php',
        'inc/auth.php',
        'inc/mailer.php',
        'inc/moderation.php',
        'inc/settings.php',
    ];
    if (in_array($rel, $deny, true)) {
        return false;
    }
    if (strpos($rel, 'storage/') === 0 || strpos($rel, 'uploads/') === 0) {
        return false;
    }
    return true;
}

/**
 * 返回真实文件路径；路径必须落在站点根目录内。
 */
function admin_file_abs(string $rel, string $root): string
{
    $rootReal = realpath($root);
    $candidate = $root . '/' . $rel;
    if ($rootReal === false || !is_file($candidate)) {
        return '';
    }
    $real = realpath($candidate);
    if ($real === false || strpos($real, $rootReal . DIRECTORY_SEPARATOR) !== 0) {
        return '';
    }
    return $real;
}

function admin_file_size(int $bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 1) . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 1) . ' KB';
    }
    return $bytes . ' B';
}

function admin_file_backup(string $abs, string $rel, string $backupDir): string
{
    if (!is_dir($backupDir) && !@mkdir($backupDir, 0755, true)) {
        return '';
    }
    $prefix = substr(sha1($rel), 0, 12);
    $name   = $prefix . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.bak';
    if (!@copy($abs, $backupDir . '/' . $name)) {
        return '';
    }
    return $name;
}

/**
 * 收集可编辑文件。
 */
$files = [];
$skipDirs = ['storage', 'uploads', '.git', '.idea', '.vscode'];
try {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($iterator as $item) {
        if (!$item->isFile()) {
            continue;
        }
        $abs = $item->getPathname();
        $rel = str_replace('\\', '/', substr($abs, strlen($root) + 1));
        $first = explode('/', $rel)[0];
        if (in_array($first, $skipDirs, true)) {
            continue;
        }
        if (!admin_file_allowed($rel)) {
            continue;
        }
        $real = realpath($abs);
        if ($real === false || strpos($real, realpath($root) . DIRECTORY_SEPARATOR) !== 0) {
            continue;
        }
        $files[] = [
            'rel'   => $rel,
            'size'  => (int) $item->getSize(),
            'mtime' => (int) $item->getMTime(),
        ];
    }
} catch (Throwable $e) {
    error_log('[zhangyi] 文件列表失败：' . $e->getMessage());
}
usort($files, static fn ($a, $b) => strcmp($a['rel'], $b['rel']));

$groups = [];
foreach ($files as $f) {
    $dir = dirname($f['rel']);
    if ($dir === '.') {
        $dir = '根目录';
    } else {
        $dir .= '/';
    }
    $groups[$dir][] = $f;
}
uksort($groups, static function ($a, $b) {
    if ($a === '根目录') return -1;
    if ($b === '根目录') return 1;
    return strcmp($a, $b);
});

$rawSelected = isset($_GET['file']) ? (string) $_GET['file'] : '';
$selected    = $rawSelected !== '' ? admin_file_normalize($rawSelected) : '';
$error       = '';
$content  = '';
$writable = false;
$fileInfo = null;

if ($rawSelected !== '' && ($selected === '' || !admin_file_allowed($selected))) {
    $error = '这个文件不在可编辑范围内，或路径不合法。';
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $fileRaw = (string) ($_POST['file'] ?? '');
    $file    = admin_file_normalize($fileRaw);
    $action  = (string) ($_POST['action'] ?? '');
    $selected = $file;

    if (!csrf_ok($_POST['csrf'] ?? null)) {
        $error = '页面已过期，请刷新后重试。';
    } elseif ($action === 'create') {
        $newRaw   = (string) ($_POST['newfile'] ?? '');
        $newRel   = admin_file_normalize($newRaw);
        $template = (string) ($_POST['template'] ?? '');
        $rootReal = realpath($root);

        if ($newRel === '' || !admin_file_allowed($newRel)) {
            $error = '文件名不合法。只支持 php / css / js / html / txt / md / json / svg，不能包含中文符号，也不能放到 storage 或 uploads 里。';
        } elseif (file_exists($root . '/' . $newRel)) {
            $error = '同名文件已经存在，直接打开它编辑，或换个名字。';
        } elseif (strlen($template) > 524288) {
            $error = '初始内容最多 512KB。';
        } else {
            $dir     = dirname($root . '/' . $newRel);
            $dirReal = realpath($dir);
            if ($dirReal === false || !is_dir($dirReal) || !is_writable($dirReal)) {
                $error = '目标目录不存在或不可写，请检查路径与权限。';
            } elseif ($rootReal === false || strpos($dirReal . DIRECTORY_SEPARATOR, $rootReal . DIRECTORY_SEPARATOR) !== 0) {
                $error = '目标路径超出了网站目录。';
            } elseif (@file_put_contents($dirReal . '/' . basename($newRel), $template, LOCK_EX) === false) {
                $error = '创建失败，请检查目录权限（目录一般 755，文件 644）。';
            } else {
                @chmod($dirReal . '/' . basename($newRel), 0644);
                admin_redirect('files.php?file=' . urlencode($newRel), 'filecreated');
            }
        }
    } elseif (!admin_file_allowed($file)) {
        $error = '这个文件不在可编辑范围内，或路径不合法。';
    } else {
        $abs = admin_file_abs($file, $root);
        if ($abs === '') {
            $error = '文件不存在，或路径超出了网站目录。';
        } elseif ($action === 'save') {
            $newContent = $_POST['content'] ?? '';
            if (!is_string($newContent)) {
                $error = '文件内容格式不正确。';
            } elseif (strlen($newContent) > 524288) {
                $error = '单个文件最多编辑 512KB，这个文件太大了。';
            } elseif (!is_writable($abs)) {
                $error = '这个文件当前不可写，请检查文件权限（一般设为 644，目录 755）。';
            } else {
                $backup = admin_file_backup($abs, $file, $backupDir);
                if ($backup === '') {
                    $error = '自动备份失败，为了安全没有写入。请检查 storage/backups 目录权限。';
                } else {
                    $written = @file_put_contents($abs, $newContent, LOCK_EX);
                    if ($written === false) {
                        $error = '写入失败，请检查文件权限或磁盘空间。';
                    } else {
                        admin_redirect('files.php?file=' . urlencode($file), 'filesaved');
                    }
                }
            }
        } elseif ($action === 'restore') {
            $backup = basename((string) ($_POST['backup'] ?? ''));
            $prefix = substr(sha1($file), 0, 12) . '-';
            $backupAbs = $backupDir . '/' . $backup;
            if ($backup === '' || strpos($backup, $prefix) !== 0 || !is_file($backupAbs)) {
                $error = '备份文件不存在，或不属于这个文件。';
            } elseif (!is_writable($abs)) {
                $error = '这个文件当前不可写，请先检查文件权限。';
            } else {
                $safety = admin_file_backup($abs, $file, $backupDir);
                if ($safety === '' || !@copy($backupAbs, $abs)) {
                    $error = '恢复失败，当前文件没有被改动。';
                } else {
                    admin_redirect('files.php?file=' . urlencode($file), 'filerestored');
                }
            }
        } elseif ($action === 'delete') {
            if (!is_writable(dirname($abs))) {
                $error = '这个文件所在的目录不可写，删不掉，请检查权限。';
            } else {
                $backup = admin_file_backup($abs, $file, $backupDir);
                if ($backup === '') {
                    $error = '自动备份失败，为了安全没有删除。请检查 storage/backups 目录权限。';
                } elseif (!@unlink($abs)) {
                    $error = '删除失败，请检查文件权限。';
                } else {
                    admin_redirect('files.php', 'filedeleted');
                }
            }
        } else {
            $error = '未知操作。';
        }
    }
}

if ($selected !== '' && $error === '' && admin_file_allowed($selected)) {
    $abs = admin_file_abs($selected, $root);
    if ($abs === '') {
        $error = '文件不存在，或路径超出了网站目录。';
    } else {
        $content  = (string) @file_get_contents($abs);
        $writable = is_writable($abs);
        $fileInfo = [
            'rel'   => $selected,
            'size'  => (int) filesize($abs),
            'mtime' => (int) filemtime($abs),
            'ext'   => strtolower((string) pathinfo($selected, PATHINFO_EXTENSION)),
        ];
    }
} elseif ($selected !== '' && $error !== '' && admin_file_allowed($selected)) {
    $abs = admin_file_abs($selected, $root);
    if ($abs !== '') {
        $content  = (string) @file_get_contents($abs);
        $writable = is_writable($abs);
        $fileInfo = [
            'rel'   => $selected,
            'size'  => (int) filesize($abs),
            'mtime' => (int) filemtime($abs),
            'ext'   => strtolower((string) pathinfo($selected, PATHINFO_EXTENSION)),
        ];
    }
}

$backups = [];
if ($fileInfo && is_dir($backupDir)) {
    $prefix = substr(sha1($fileInfo['rel']), 0, 12) . '-';
    foreach (glob($backupDir . '/' . $prefix . '*.bak') ?: [] as $b) {
        $backups[] = [
            'name'  => basename($b),
            'size'  => (int) filesize($b),
            'mtime' => (int) filemtime($b),
        ];
    }
    usort($backups, static fn ($a, $b) => $b['mtime'] <=> $a['mtime']);
    $backups = array_slice($backups, 0, 20);
}

admin_header('files', '网站文件');
?>
<div class="admin-page-head">
    <div>
        <h1>网站文件</h1>
        <p>直接查看和修改前台页面、后台页面、样式与脚本。保存前会自动备份，改错可以恢复。</p>
        <p class="file-scope">作用域：仅限本站目录 <code><?= e($root) ?></code> 以下，服务器上的其他站点与系统文件既读不到也改不了。</p>
    </div>
</div>

<?php if ($error !== ''): ?>
    <div class="admin-flash bad"><span><?= e($error) ?></span></div>
<?php endif; ?>

<div class="file-manager">
    <aside class="admin-block file-sidebar">
        <div class="block-head"><h2>可编辑文件</h2><span class="block-more"><?= count($files) ?> 个</span></div>
        <details class="file-new">
            <summary>＋ 新建文件</summary>
            <form method="post" action="files.php">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="create">
                <input class="file-new-name" name="newfile" type="text" required
                       placeholder="例如 about.php 或 assets/extra.css" autocomplete="off">
                <textarea class="file-new-body" name="template" rows="3" placeholder="初始内容，可留空"></textarea>
                <button class="btn-solid btn-sm" type="submit">创建文件</button>
                <p class="file-note">目录必须已存在；storage、uploads 和核心配置文件不允许新建。</p>
            </form>
        </details>
        <input id="fileSearch" class="file-search" type="search" placeholder="搜索文件名或路径" autocomplete="off">
        <div class="file-tree" id="fileTree">
            <?php foreach ($groups as $dir => $items): ?>
                <div class="file-group">
                    <h3><?= e($dir) ?></h3>
                    <?php foreach ($items as $f): ?>
                        <a class="file-link<?= $fileInfo && $fileInfo['rel'] === $f['rel'] ? ' active' : '' ?>"
                           data-path="<?= e(strtolower($f['rel'])) ?>"
                           href="files.php?file=<?= e(urlencode($f['rel'])) ?>"
                           title="<?= e($f['rel']) ?>">
                            <span class="file-name"><?= e(basename($f['rel'])) ?></span>
                            <span class="file-size"><?= e(admin_file_size($f['size'])) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <p class="file-note">config.php（数据库密码）、install.php、upgrade.php，以及后台登录/引导核心文件未开放编辑，避免一次改坏后连后台都进不去。</p>
    </aside>

    <section class="admin-block file-editor">
        <?php if (!$fileInfo): ?>
            <div class="editor-empty">
                <span class="editor-empty-mark">⌘</span>
                <h2>选择一个文件开始编辑</h2>
                <p>左侧按目录列出了所有可编辑的 PHP、CSS、JS、HTML、TXT、Markdown、JSON 和 SVG 文件。保存时会自动把旧版本写入 <strong>storage/backups</strong>。</p>
            </div>
        <?php else: ?>
            <div class="editor-head">
                <div>
                    <h2><?= e(basename($fileInfo['rel'])) ?></h2>
                    <p class="editor-path"><?= e($fileInfo['rel']) ?></p>
                </div>
                <div class="editor-actions">
                    <form method="post" action="files.php"
                          onsubmit="return confirm('确定删除这个文件？删除前会自动备份到 storage/backups。');">
                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="file" value="<?= e($fileInfo['rel']) ?>">
                        <button class="btn-mini danger" type="submit">删除文件</button>
                    </form>
                </div>
                <div class="editor-badges">
                    <span><?= e(strtoupper($fileInfo['ext'])) ?></span>
                    <span>UTF-8</span>
                    <span><?= e(admin_file_size($fileInfo['size'])) ?></span>
                    <span><?= e(date('Y-m-d H:i', $fileInfo['mtime'])) ?></span>
                    <span class="<?= $writable ? 'ok' : 'off' ?>"><?= $writable ? '可写' : '只读' ?></span>
                </div>
            </div>

            <form method="post" action="files.php" id="fileForm">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="file" value="<?= e($fileInfo['rel']) ?>">
                <div class="editor-toolbar">
                    <span class="editor-tip">保存会立即覆盖线上文件，系统会先自动备份。</span>
                    <button class="btn-solid btn-sm" type="submit"<?= $writable ? '' : ' disabled' ?>>保存文件</button>
                </div>
                <textarea id="codeArea" class="code-area" name="content" spellcheck="false" wrap="off"<?= $writable ? '' : ' readonly' ?>><?= e($content) ?></textarea>
            </form>

            <div class="backup-box">
                <div class="block-head"><h2>历史备份</h2><span class="block-more">最近 <?= count($backups) ?> 个</span></div>
                <?php if (!$backups): ?>
                    <p class="admin-tip" style="margin:0;">这个文件还没有备份。第一次保存后会自动生成。</p>
                <?php else: ?>
                    <div class="backup-list">
                        <?php foreach ($backups as $b): ?>
                            <div class="backup-row">
                                <div>
                                    <span><?= e(date('Y-m-d H:i:s', $b['mtime'])) ?></span>
                                    <em><?= e(admin_file_size($b['size'])) ?></em>
                                </div>
                                <form method="post" action="files.php" onsubmit="return confirm('用这个备份覆盖当前文件？当前版本也会先备份。');">
                                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="restore">
                                    <input type="hidden" name="file" value="<?= e($fileInfo['rel']) ?>">
                                    <input type="hidden" name="backup" value="<?= e($b['name']) ?>">
                                    <button class="btn-mini" type="submit">恢复此版本</button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<script>
(function () {
    var search = document.getElementById('fileSearch');
    if (search) {
        search.addEventListener('input', function () {
            var q = this.value.trim().toLowerCase();
            document.querySelectorAll('#fileTree .file-group').forEach(function (group) {
                var visible = 0;
                group.querySelectorAll('.file-link').forEach(function (link) {
                    var hit = !q || link.getAttribute('data-path').indexOf(q) !== -1;
                    link.style.display = hit ? '' : 'none';
                    if (hit) visible++;
                });
                group.style.display = visible ? '' : 'none';
            });
        });
    }

    var area = document.getElementById('codeArea');
    if (area) {
        area.addEventListener('keydown', function (e) {
            if (e.key === 'Tab') {
                e.preventDefault();
                var start = this.selectionStart, end = this.selectionEnd;
                this.value = this.value.slice(0, start) + '    ' + this.value.slice(end);
                this.selectionStart = this.selectionEnd = start + 4;
            }
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
                e.preventDefault();
                this.form.submit();
            }
        });
    }
})();
</script>
<?php admin_footer(); ?>
