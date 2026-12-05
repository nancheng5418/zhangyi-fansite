<?php
/**
 * 后台数据接口（JSON）— 需管理员登录，写操作需 X-CSRF-Token
 *
 * 读取（GET）
 *   action=me                     当前管理员
 *   action=stats                  站点统计
 *   action=users&q=&state=on|off&page=1&per=20
 *   action=posts&q=&status=on|off&topic=&page=1&per=20
 *   action=comments&q=&page=1&per=20
 *   action=moderation&page=1&per=20
 *   action=files                  可编辑文件列表
 *
 * 写入（POST + X-CSRF-Token）
 *   action=hide_post / show_post / delete_post     参数 post_id
 *   action=delete_comment                           参数 comment_id
 *   action=ban_user / unban_user                     参数 user_id
 */

require_once __DIR__ . '/inc.php';

$admin = current_admin();
if (!$admin) {
    json_out(['ok' => false, 'error' => '请先登录后台'], 401);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$input  = request_input();
$action = (string) ($_GET['action'] ?? ($input['action'] ?? ''));
$writes = ['hide_post', 'show_post', 'delete_post', 'delete_comment', 'ban_user', 'unban_user'];

if ($action === '') {
    json_out(['ok' => false, 'error' => '缺少 action 参数'], 400);
}
if (in_array($action, $writes, true)) {
    if ($method !== 'POST') {
        json_out(['ok' => false, 'error' => '该操作需要 POST 请求'], 405);
    }
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($input['csrf'] ?? '');
    if (!csrf_ok(is_string($token) ? $token : null)) {
        json_out(['ok' => false, 'error' => '页面已过期，请刷新后台后重试'], 419);
    }
} elseif ($method !== 'GET') {
    json_out(['ok' => false, 'error' => '该操作需要 GET 请求'], 405);
}

function admin_page_args(int $defaultPer = 20): array
{
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $per  = min(100, max(1, (int) ($_GET['per'] ?? $defaultPer)));
    return [$page, $per, ($page - 1) * $per];
}

try {
    switch ($action) {
        case 'me':
            json_out(['ok' => true, 'admin' => [
                'id'       => (int) $admin['id'],
                'username' => $admin['username'],
                'since'    => $admin['created_at'] ?? '',
            ]]);

        case 'stats':
            json_out(['ok' => true, 'stats' => [
                'users'        => (int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn(),
                'users_banned' => (int) $db->query('SELECT COUNT(*) FROM users WHERE status = 0')->fetchColumn(),
                'posts'        => (int) $db->query('SELECT COUNT(*) FROM posts WHERE status = 1')->fetchColumn(),
                'posts_hidden' => (int) $db->query('SELECT COUNT(*) FROM posts WHERE status = 0')->fetchColumn(),
                'comments'     => (int) $db->query('SELECT COUNT(*) FROM comments')->fetchColumn(),
                'likes'        => (int) $db->query('SELECT COUNT(*) FROM post_likes')->fetchColumn(),
                'moderation'   => (int) $db->query('SELECT COUNT(*) FROM moderation_logs')->fetchColumn(),
                'ai_enabled'   => ai_enabled(),
                'mail_mode'    => mail_mode(),
            ]]);

        case 'users':
            [$page, $per, $off] = admin_page_args();
            $q     = trim(str_param($_GET, 'q', 40));
            $state = (string) ($_GET['state'] ?? '');
            $where = [];
            $args  = [];
            if ($q !== '') {
                $where[] = 'u.username LIKE ?';
                $args[]  = '%' . $q . '%';
            }
            if ($state === 'on' || $state === 'off') {
                $where[] = 'u.status = ?';
                $args[]  = $state === 'on' ? 1 : 0;
            }
            $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
            $totalStmt = $db->prepare('SELECT COUNT(*) FROM users u' . $whereSql);
            $totalStmt->execute($args);
            $total = (int) $totalStmt->fetchColumn();
            $stmt = $db->prepare(
                'SELECT u.id, u.username, u.email, u.avatar, u.status, u.created_at, u.last_login,
                        (SELECT COUNT(*) FROM posts p WHERE p.user_id = u.id) AS post_count,
                        (SELECT COUNT(*) FROM comments c WHERE c.user_id = u.id) AS comment_count
                 FROM users u' . $whereSql . ' ORDER BY u.id DESC LIMIT ' . $per . ' OFFSET ' . $off
            );
            $stmt->execute($args);
            $rows = [];
            foreach ($stmt->fetchAll() as $r) {
                $rows[] = [
                    'id'        => (int) $r['id'],
                    'name'      => $r['username'],
                    'email'     => $r['email'] ?? '',
                    'avatar'    => avatar_url($r['avatar'] ?? ''),
                    'status'    => (int) $r['status'],
                    'posts'     => (int) $r['post_count'],
                    'comments'  => (int) $r['comment_count'],
                    'joined'    => substr((string) $r['created_at'], 0, 10),
                    'last_login'=> $r['last_login'] ?? '',
                ];
            }
            json_out(['ok' => true, 'users' => $rows, 'total' => $total, 'page' => $page, 'per' => $per]);

        case 'posts':
            [$page, $per, $off] = admin_page_args();
            $q      = trim(str_param($_GET, 'q', 40));
            $status = (string) ($_GET['status'] ?? '');
            $topic  = (string) ($_GET['topic'] ?? '');
            $where  = [];
            $args   = [];
            if ($q !== '') {
                $where[] = '(p.content LIKE ? OR p.author_name LIKE ?)';
                $args[]  = '%' . $q . '%';
                $args[]  = '%' . $q . '%';
            }
            if ($status === 'on' || $status === 'off') {
                $where[] = 'p.status = ?';
                $args[]  = $status === 'on' ? 1 : 0;
            }
            if ($topic !== '' && in_array($topic, TOPICS, true)) {
                $where[] = 'p.topic = ?';
                $args[]  = $topic;
            }
            $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
            $totalStmt = $db->prepare('SELECT COUNT(*) FROM posts p' . $whereSql);
            $totalStmt->execute($args);
            $total = (int) $totalStmt->fetchColumn();
            $stmt = $db->prepare(
                'SELECT p.id, p.topic, p.content, p.likes, p.status, p.created_at,
                        COALESCE(u.username, p.author_name) AS username,
                        (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id) AS comment_count
                 FROM posts p LEFT JOIN users u ON u.id = p.user_id'
                . $whereSql . ' ORDER BY p.created_at DESC LIMIT ' . $per . ' OFFSET ' . $off
            );
            $stmt->execute($args);
            $rows = [];
            foreach ($stmt->fetchAll() as $r) {
                $rows[] = [
                    'id'        => (int) $r['id'],
                    'author'    => $r['username'],
                    'topic'     => $r['topic'],
                    'text'      => $r['content'],
                    'likes'     => (int) $r['likes'],
                    'comments'  => (int) $r['comment_count'],
                    'status'    => (int) $r['status'],
                    'created_at'=> $r['created_at'],
                ];
            }
            json_out(['ok' => true, 'posts' => $rows, 'total' => $total, 'page' => $page, 'per' => $per]);

        case 'comments':
            [$page, $per, $off] = admin_page_args();
            $q = trim(str_param($_GET, 'q', 40));
            $where = '';
            $args  = [];
            if ($q !== '') {
                $where = ' WHERE (c.content LIKE ? OR c.author_name LIKE ?)';
                $args  = ['%' . $q . '%', '%' . $q . '%'];
            }
            $totalStmt = $db->prepare('SELECT COUNT(*) FROM comments c' . $where);
            $totalStmt->execute($args);
            $total = (int) $totalStmt->fetchColumn();
            $stmt = $db->prepare(
                'SELECT c.id, c.content, c.created_at, c.post_id,
                        COALESCE(u.username, c.author_name) AS username
                 FROM comments c LEFT JOIN users u ON u.id = c.user_id'
                . $where . ' ORDER BY c.created_at DESC LIMIT ' . $per . ' OFFSET ' . $off
            );
            $stmt->execute($args);
            $rows = [];
            foreach ($stmt->fetchAll() as $r) {
                $rows[] = [
                    'id'         => (int) $r['id'],
                    'author'     => $r['username'],
                    'text'       => $r['content'],
                    'post_id'    => (int) $r['post_id'],
                    'created_at' => $r['created_at'],
                ];
            }
            json_out(['ok' => true, 'comments' => $rows, 'total' => $total, 'page' => $page, 'per' => $per]);

        case 'moderation':
            [$page, $per, $off] = admin_page_args();
            $total = (int) $db->query('SELECT COUNT(*) FROM moderation_logs')->fetchColumn();
            $stmt = $db->query('SELECT id, username, content, source, category, reason, ip, created_at
                                FROM moderation_logs ORDER BY created_at DESC LIMIT ' . $per . ' OFFSET ' . $off);
            $rows = [];
            foreach ($stmt->fetchAll() as $r) {
                $rows[] = [
                    'id'         => (int) $r['id'],
                    'author'     => $r['username'],
                    'text'       => $r['content'],
                    'source'     => $r['source'],
                    'category'   => $r['category'],
                    'reason'     => $r['reason'],
                    'ip'         => $r['ip'],
                    'created_at' => $r['created_at'],
                ];
            }
            json_out(['ok' => true, 'logs' => $rows, 'total' => $total, 'page' => $page, 'per' => $per]);

        case 'files':
            $files = [];
            $base  = dirname(__DIR__);
            $exts  = ['php', 'css', 'js', 'html', 'txt', 'md', 'json', 'svg'];
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS)
            );
            foreach ($it as $f) {
                if (!$f->isFile()) {
                    continue;
                }
                $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($base) + 1));
                if (strpos($rel, 'storage/') === 0 || strpos($rel, 'uploads/') === 0) {
                    continue;
                }
                $ext = strtolower($f->getExtension());
                if (!in_array($ext, $exts, true)) {
                    continue;
                }
                $files[] = ['path' => $rel, 'size' => $f->getSize(), 'mtime' => date('Y-m-d H:i:s', $f->getMTime())];
            }
            usort($files, static fn($a, $b) => strcmp($a['path'], $b['path']));
            json_out(['ok' => true, 'files' => $files, 'total' => count($files)]);

        case 'hide_post':
        case 'show_post':
            $pid = (int) ($input['post_id'] ?? 0);
            if ($pid <= 0) {
                json_out(['ok' => false, 'error' => '缺少 post_id'], 400);
            }
            $status = $action === 'hide_post' ? 0 : 1;
            $db->prepare('UPDATE posts SET status = ? WHERE id = ?')->execute([$status, $pid]);
            json_out(['ok' => true, 'post_id' => $pid, 'status' => $status]);

        case 'delete_post':
            $pid = (int) ($input['post_id'] ?? 0);
            if ($pid <= 0) {
                json_out(['ok' => false, 'error' => '缺少 post_id'], 400);
            }
            $db->beginTransaction();
            $db->prepare('DELETE FROM comments WHERE post_id = ?')->execute([$pid]);
            $db->prepare('DELETE FROM post_likes WHERE post_id = ?')->execute([$pid]);
            $db->prepare('DELETE FROM posts WHERE id = ?')->execute([$pid]);
            $db->commit();
            json_out(['ok' => true, 'message' => '帖子已删除（含回应与点赞）']);

        case 'delete_comment':
            $cid = (int) ($input['comment_id'] ?? 0);
            if ($cid <= 0) {
                json_out(['ok' => false, 'error' => '缺少 comment_id'], 400);
            }
            $db->prepare('DELETE FROM comments WHERE id = ?')->execute([$cid]);
            json_out(['ok' => true, 'message' => '回应已删除']);

        case 'ban_user':
        case 'unban_user':
            $uid = (int) ($input['user_id'] ?? 0);
            if ($uid <= 0) {
                json_out(['ok' => false, 'error' => '缺少 user_id'], 400);
            }
            $status = $action === 'ban_user' ? 0 : 1;
            $db->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$status, $uid]);
            json_out(['ok' => true, 'user_id' => $uid, 'status' => $status]);

        default:
            json_out(['ok' => false, 'error' => '未知的 action：' . $action], 404);
    }
} catch (Throwable $e) {
    error_log('[zhangyi-admin-api] ' . $e->getMessage());
    json_out(['ok' => false, 'error' => '服务器开小差了，请稍后再试'], 500);
}
