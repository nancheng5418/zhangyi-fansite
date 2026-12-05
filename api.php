<?php
/**
 * 译家人开放接口（JSON）— 统一返回 {"ok":true,...} / {"ok":false,"error":"..."}
 *
 * 读取（GET，免登录）
 *   action=site                 站点信息、话题、功能开关
 *   action=stats                帖子 / 用户 / 回应 / 点赞 总数
 *   action=topics               话题及各自帖子数
 *   action=posts                帖子流：topic / sort=new|hot / mine=1 / page / per
 *   action=post&id=N            单帖详情（含全部回应）
 *   action=comments&post_id=N   某帖回应（page / per）
 *   action=search&q=关键词       搜帖子与用户
 *   action=user&id=N|name=昵称   公开用户主页（资料、统计、最近帖子）
 *   action=works&type=电影|剧集   作品年表
 *   action=honors               荣誉列表
 *   action=quotes&random=1      台词（全部或随机一条）
 *   action=gallery              图集分类与图片清单
 *   action=poll                 作品投票结果
 *   action=me                   当前登录用户（未登录返回 null）
 *   action=health               健康检查（数据库、PHP 版本、时间）
 *
 * 写入（POST + X-CSRF-Token 请求头）
 *   action=send_code / verify_code / register / login / logout
 *   action=create_post / comment / like / delete_post / delete_comment
 *   action=update_profile       改昵称 / 头像（avatar 传 data:image/...;base64,...）
 *   action=check_text           发帖前预审，只返回是否通过
 *   action=vote                 作品投票（再投一次取消）
 *
 * 后台另有 admin/api.php（需管理员登录）提供数据接口。
 */

require __DIR__ . '/inc/bootstrap.php';

header('X-Content-Type-Options: nosniff');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$input  = request_input();
$action = (string) ($_GET['action'] ?? ($input['action'] ?? ''));

$writeActions = ['send_code', 'verify_code', 'register', 'login', 'logout', 'create_post', 'like', 'comment', 'delete_post', 'delete_comment', 'update_profile', 'check_text', 'vote', 'feedback_submit'];

try {
    if ($action === '') {
        err('缺少 action 参数');
    }

    if (in_array($action, $writeActions, true)) {
        if ($method !== 'POST') {
            err('该操作需要 POST 请求', 405);
        }
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($input['csrf'] ?? '');
        if (!csrf_ok(is_string($token) ? $token : null)) {
            err('页面已过期，请刷新后重试', 419);
        }
    } elseif ($method !== 'GET') {
        err('该操作需要 GET 请求', 405);
    }

    $ip = security_client_ip();

    /* 登录：IP + 账号双限流，防止换 Cookie 继续爆破 */
    if ($action === 'login') {
        $retry = security_rate_limit('login:ip:' . $ip, 30, 900, 900);
        if ($retry !== null) {
            security_log('rate_limit', 'login ip');
            err('尝试次数过多，请 ' . $retry . ' 秒后再试', 429);
        }
        $loginName = strtolower(str_param($input, 'username', 40));
        if ($loginName !== '') {
            $retry = security_rate_limit('login:user:' . $loginName . ':' . $ip, 10, 900, 900);
            if ($retry !== null) {
                security_log('rate_limit', 'login user');
                err('这个账号尝试次数过多，请 ' . $retry . ' 秒后再试', 429);
            }
        }
    }

    /* 其它写操作按 IP 限流；发帖、回应、点赞再叠加账号维度 */
    $rateLimits = [
        'verify_code'    => [30, 600, 600],
        'register'       => [10, 3600, 3600],
        'create_post'    => [30, 300, 300],
        'comment'        => [60, 300, 300],
        'like'           => [200, 60, 60],
        'delete_post'    => [10, 60, 60],
        'delete_comment' => [20, 60, 60],
        'update_profile' => [10, 3600, 3600],
        'check_text'     => [120, 60, 60],
        'vote'           => [30, 60, 60],
        'feedback_submit'=> [5, 600, 600],
    ];
    if (isset($rateLimits[$action])) {
        [$max, $window, $block] = $rateLimits[$action];
        $retry = security_rate_limit('api:' . $action . ':' . $ip, $max, $window, $block);
        if ($retry !== null) {
            security_log('rate_limit', $action . ' ip');
            err('操作太频繁了，请 ' . $retry . ' 秒后再试', 429);
        }
        $uid = (int) ($_SESSION['uid'] ?? 0);
        if ($uid > 0 && in_array($action, ['create_post', 'comment', 'like'], true)) {
            $userLimits = ['create_post' => [5, 300], 'comment' => [10, 300], 'like' => [60, 60]];
            [$umax, $uwindow] = $userLimits[$action];
            $retry = security_rate_limit('api:' . $action . ':uid:' . $uid, $umax, $uwindow, $uwindow);
            if ($retry !== null) {
                security_log('rate_limit', $action . ' uid');
                err('操作太频繁了，请 ' . $retry . ' 秒后再试', 429);
            }
        }
    }

    switch ($action) {
        /* ---------------- 账号：邮箱验证码 + 密码 ---------------- */
        case 'send_code':
            $email = normalize_email(str_param($input, 'email', 120));
            $captcha = str_param($input, 'captcha', 12);

            if (!zy_valid_email($email)) {
                err('请输入正确的邮箱地址');
            }
            if (!email_domain_allowed($email)) {
                security_log('email_domain_rejected', security_email_domain($email));
                err(email_domain_error(), 400);
            }
            if (!captcha_check('email', $captcha)) {
                err('图形验证码不正确（不区分大小写），请刷新后重试', 400);
            }

            $limit = email_code_limit_error($email, request_ip());
            if ($limit !== null) {
                err($limit, 429);
            }

            $issued = create_email_code($email, request_ip());
            $sent = send_auth_code_email($email, $issued['code']);
            if (!$sent['ok']) {
                revoke_email_code($issued['id']);
                error_log('[zhangyi] 验证码邮件发送失败：' . ($sent['error'] ?? ''));
                err('验证码邮件发送失败，请稍后重试；如果一直收不到，请联系站长检查邮件设置', 500);
            }

            $payload = [
                'message'      => '验证码已发送，请查收邮箱（含垃圾邮件箱）',
                'resend_after' => 60,
                'expires_in'   => 600,
                'mode'         => $sent['mode'],
            ];
            if (($sent['mode'] ?? '') === 'log') {
                $payload['dev_code'] = $issued['code'];
                $payload['message']  = '测试模式：验证码已写入日志，下面是本次验证码';
            }
            json_out(ok($payload));

        case 'verify_code':
            $email = normalize_email(str_param($input, 'email', 120));
            $code  = preg_replace('/\D/', '', str_param($input, 'code', 12));

            if (!zy_valid_email($email)) {
                err('请输入正确的邮箱地址');
            }
            if (!email_domain_allowed($email)) {
                security_log('email_domain_rejected', security_email_domain($email));
                err(email_domain_error(), 400);
            }
            if (strlen($code) !== 6) {
                err('请输入 6 位数字验证码');
            }

            $res = verify_email_code($email, $code);
            if (!$res['ok']) {
                err($res['error'], 400);
            }

            $_SESSION['verified_email'] = $email;
            $_SESSION['verified_at']    = time();

            $row = find_user_by_email($email);
            if ($row) {
                $row = maybe_lift_ban($row);
                if (user_is_banned($row)) {
                    unset($_SESSION['verified_email'], $_SESSION['verified_at']);
                    err(user_ban_notice($row), 403);
                }
                login_as($row);
                json_out(ok([
                    'registered' => true,
                    'user'       => ['id' => (int) $row['id'], 'username' => $row['username'], 'avatar' => avatar_url($row['avatar'])],
                    'message'    => '登录成功',
                ]));
            }

            json_out(ok([
                'registered' => false,
                'email'      => $email,
                'message'    => '邮箱已验证，请设置昵称和密码完成注册',
            ]));

        case 'register':
            $username  = str_param($input, 'username');
            $password  = isset($input['password']) ? (string) $input['password'] : '';
            $password2 = isset($input['password2']) ? (string) $input['password2'] : '';

            $email = (string) ($_SESSION['verified_email'] ?? '');
            $verifiedAt = (int) ($_SESSION['verified_at'] ?? 0);
            if (!zy_valid_email($email) || $verifiedAt === 0 || time() - $verifiedAt > 900) {
                err('请先完成邮箱验证，验证有效期 15 分钟', 400);
            }
            if (!email_domain_allowed($email)) {
                security_log('email_domain_rejected', security_email_domain($email));
                err(email_domain_error(), 400);
            }

            if (!preg_match('/^[\p{Han}A-Za-z0-9_]{2,16}$/u', $username)) {
                err('昵称需 2–16 位，可用中文、字母、数字、下划线');
            }
            if (mb_strlen($password, 'UTF-8') < 6 || mb_strlen($password, 'UTF-8') > 64) {
                err('密码长度需为 6–64 位');
            }
            if ($password !== $password2) {
                err('两次输入的密码不一致');
            }

            $exists = $db->prepare('SELECT id FROM users WHERE username = ?');
            $exists->execute([$username]);
            if ($exists->fetch()) {
                err('这个昵称已经被使用了，换一个试试');
            }

            if (find_user_by_email($email)) {
                err('这个邮箱已经注册过了，请直接登录');
            }

            try {
                $stmt = $db->prepare('INSERT INTO users (username, email, avatar, password_hash, created_at, last_login) VALUES (?, ?, ?, ?, ?, ?)');
                $stmt->execute([
                    $username,
                    $email,
                    '',
                    password_hash($password, PASSWORD_DEFAULT),
                    date('Y-m-d H:i:s'),
                    date('Y-m-d H:i:s'),
                ]);
            } catch (PDOException $e) {
                if (($e->errorInfo[1] ?? 0) === 1062) {
                    err('昵称或邮箱已被占用，换一个昵称试试');
                }
                throw $e;
            }
            $uid = (int) $db->lastInsertId();

            login_as(['id' => $uid, 'username' => $username]);

            json_out(ok([
                'user'    => ['id' => $uid, 'username' => $username, 'avatar' => ''],
                'message' => '注册成功，欢迎加入译家人',
            ]));

        case 'login':
            if (!captcha_check('pwd', str_param($input, 'captcha', 12))) {
                err('图形验证码不正确（不区分大小写），请刷新后重试', 400);
            }
            if (($_SESSION['fail_count'] ?? 0) >= 6 && time() - (int) ($_SESSION['fail_at'] ?? 0) < 600) {
                err('尝试次数过多，请 10 分钟后再试', 429);
            }

            $username = str_param($input, 'username');
            $password = isset($input['password']) ? (string) $input['password'] : '';
            if ($username === '' || $password === '') {
                err('请输入昵称和密码');
            }

            $stmt = $db->prepare('SELECT id, username, avatar, password_hash, status, banned_until FROM users WHERE username = ?');
            $stmt->execute([$username]);
            $row = $stmt->fetch();

            if (!$row || !password_verify($password, $row['password_hash'])) {
                $_SESSION['fail_count'] = (int) ($_SESSION['fail_count'] ?? 0) + 1;
                $_SESSION['fail_at']    = time();
                usleep(400000);
                err('昵称或密码不正确', 401);
            }

            $row = maybe_lift_ban($row);
            if (user_is_banned($row)) {
                err(user_ban_notice($row), 403);
            }

            login_as($row);
            security_rate_reset('login:ip:' . $ip);
            security_rate_reset('login:user:' . strtolower($username) . ':' . $ip);

            json_out(ok([
                'user'    => ['id' => (int) $row['id'], 'username' => $row['username'], 'avatar' => avatar_url($row['avatar'])],
                'message' => '登录成功',
            ]));

        case 'logout':
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $p = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
            }
            session_destroy();
            json_out(ok(['message' => '已退出登录']));

        case 'me':
            $u = current_user();
            if (!$u) {
                json_out(ok(['user' => null]));
            }
            $posts    = (int) $db->query('SELECT COUNT(*) FROM posts WHERE user_id = ' . (int) $u['id'])->fetchColumn();
            $likes    = (int) $db->query('SELECT COUNT(*) FROM post_likes WHERE user_id = ' . (int) $u['id'])->fetchColumn();
            $comments = (int) $db->query('SELECT COUNT(*) FROM comments WHERE user_id = ' . (int) $u['id'])->fetchColumn();
            json_out(ok(['user' => [
                'id'       => (int) $u['id'],
                'username' => $u['username'],
                'email'    => $u['email'],
                'avatar'   => avatar_url($u['avatar'] ?? ''),
                'joined'   => substr($u['created_at'], 0, 10),
                'posts'    => $posts,
                'likes'    => $likes,
                'comments' => $comments,
                'banned'   => user_is_banned($u),
                'status'   => (int) $u['status'],
                'banned_until' => ($u['banned_until'] ?? null) ? date('Y-m-d H:i', (int) strtotime((string) $u['banned_until'])) : null,
                'ban_text' => user_is_banned($u) ? user_ban_text($u) : '',
            ]]));

        /* ---------------- 帖子 ---------------- */
        case 'posts':
            $topic = str_param($_GET, 'topic');
            $sort  = ($_GET['sort'] ?? 'new') === 'hot' ? 'hot' : 'new';
            $mine  = !empty($_GET['mine']);
            $u     = current_user();

            $where = ['p.status = 1'];
            $args  = [];
            if ($topic !== '' && in_array($topic, TOPICS, true)) {
                $where[] = 'p.topic = ?';
                $args[]  = $topic;
            }
            if ($mine) {
                if (!$u) {
                    err('请先登录', 401);
                }
                $where[] = 'p.user_id = ?';
                $args[]  = (int) $u['id'];
            }

            $sql = 'SELECT p.id, p.user_id, p.author_name, p.topic, p.content, p.likes, p.created_at, COALESCE(u.avatar, \'\') AS avatar
                    FROM posts p LEFT JOIN users u ON u.id = p.user_id';
            if ($where) {
                $sql .= ' WHERE ' . implode(' AND ', $where);
            }
            $sql .= $sort === 'hot'
                ? ' ORDER BY p.likes DESC, p.created_at DESC LIMIT 60'
                : ' ORDER BY p.created_at DESC LIMIT 60';

            $stmt = $db->prepare($sql);
            $stmt->execute($args);
            $rows = $stmt->fetchAll();

            $ids = array_map(static fn($r) => (int) $r['id'], $rows);

            $comments = [];
            if ($ids) {
                $ph = implode(',', array_fill(0, count($ids), '?'));
                $cs = $db->prepare("SELECT c.post_id, c.author_name, c.content, c.created_at, c.likes, c.is_ai, c.reply_to_name, COALESCE(u.avatar, '') AS avatar
                                    FROM comments c LEFT JOIN users u ON u.id = c.user_id
                                    WHERE c.post_id IN ($ph) ORDER BY c.created_at ASC");
                $cs->execute($ids);
                foreach ($cs->fetchAll() as $c) {
                    $comments[(int) $c['post_id']][] = [
                        'name'         => $c['author_name'],
                        'text'         => $c['content'],
                        'avatar'       => avatar_url($c['avatar']),
                        'ago'          => time_ago($c['created_at']),
                        'likes'        => (int) $c['likes'],
                        'is_ai'        => (int) $c['is_ai'] === 1,
                        'reply_to_name'=> (string) $c['reply_to_name'],
                    ];
                }
            }

            $liked = [];
            if ($u && $ids) {
                $ph = implode(',', array_fill(0, count($ids), '?'));
                $ls = $db->prepare("SELECT post_id FROM post_likes WHERE user_id = ? AND post_id IN ($ph)");
                $ls->execute(array_merge([(int) $u['id']], $ids));
                foreach ($ls->fetchAll() as $l) {
                    $liked[(int) $l['post_id']] = true;
                }
            }

            $out = [];
            foreach ($rows as $r) {
                $pid = (int) $r['id'];
                $out[] = [
                    'id'         => $pid,
                    'name'       => $r['author_name'],
                    'avatar'     => avatar_url($r['avatar']),
                    'topic'      => $r['topic'],
                    'text'       => $r['content'],
                    'likes'      => (int) $r['likes'],
                    'liked'      => isset($liked[$pid]),
                    'ago'        => time_ago($r['created_at']),
                    'comments'   => $comments[$pid] ?? [],
                    'can_delete' => $u && (int) $r['user_id'] === (int) $u['id'],
                ];
            }

            json_out(ok([
                'posts' => $out,
                'total' => (int) $db->query('SELECT COUNT(*) FROM posts')->fetchColumn(),
                'user'  => $u ? ['id' => (int) $u['id'], 'username' => $u['username'], 'avatar' => avatar_url($u['avatar'] ?? '')] : null,
            ]));

        case 'create_post':
            $u = require_user();
            $topic   = str_param($input, 'topic');
            $content = str_param($input, 'content', 400);

            if (!in_array($topic, TOPICS, true)) {
                err('话题不在允许范围内');
            }
            if (mb_strlen($content, 'UTF-8') < 2) {
                err('内容太短了，多写一点吧');
            }
            if (mb_strlen($content, 'UTF-8') > 400) {
                err('内容最多 400 字');
            }

            $review = moderate_text($content);
            if (!$review['allow']) {
                log_moderation($u, $content, $review);
                $cat = $review['category'] !== '' ? '（' . $review['category'] . '）' : '';
                err('内容未通过审核' . $cat . '：' . $review['reason'] . '。请修改后再发', 422);
            }

            $stmt = $db->prepare('INSERT INTO posts (user_id, author_name, topic, content, likes, created_at) VALUES (?, ?, ?, ?, 0, ?)');
            $stmt->execute([(int) $u['id'], $u['username'], $topic, $content, date('Y-m-d H:i:s')]);
            $pid = (int) $db->lastInsertId();

            json_out(ok(['post' => [
                'id'         => $pid,
                'name'       => $u['username'],
                'avatar'     => avatar_url($u['avatar'] ?? ''),
                'topic'      => $topic,
                'text'       => $content,
                'likes'      => 0,
                'liked'      => false,
                'ago'        => '刚刚',
                'comments'   => [],
                'can_delete' => true,
            ]]));

        case 'like':
            $u = require_user();
            $pid = (int) ($input['post_id'] ?? 0);
            $post = $db->prepare('SELECT id FROM posts WHERE id = ? AND status = 1');
            $post->execute([$pid]);
            if (!$post->fetch()) {
                err('帖子不存在或已被删除', 404);
            }

            $db->beginTransaction();
            $check = $db->prepare('SELECT 1 FROM post_likes WHERE post_id = ? AND user_id = ?');
            $check->execute([$pid, (int) $u['id']]);
            $exists = (bool) $check->fetch();

            if ($exists) {
                $db->prepare('DELETE FROM post_likes WHERE post_id = ? AND user_id = ?')->execute([$pid, (int) $u['id']]);
                $db->prepare('UPDATE posts SET likes = GREATEST(likes - 1, 0) WHERE id = ?')->execute([$pid]);
            } else {
                $db->prepare('INSERT INTO post_likes (post_id, user_id, created_at) VALUES (?, ?, ?)')->execute([$pid, (int) $u['id'], date('Y-m-d H:i:s')]);
                $db->prepare('UPDATE posts SET likes = likes + 1 WHERE id = ?')->execute([$pid]);
            }
            $db->commit();

            $likes = (int) $db->query('SELECT likes FROM posts WHERE id = ' . $pid)->fetchColumn();
            json_out(ok(['liked' => !$exists, 'likes' => $likes]));

        case 'comment':
            $u = require_user();
            $pid     = (int) ($input['post_id'] ?? 0);
            $content = str_param($input, 'content', 200);
            if ($content === '') {
                err('回应内容不能为空');
            }

            $post = $db->prepare('SELECT id FROM posts WHERE id = ? AND status = 1');
            $post->execute([$pid]);
            if (!$post->fetch()) {
                err('帖子不存在或已被删除', 404);
            }

            $review = moderate_text($content);
            if (!$review['allow']) {
                log_moderation($u, $content, $review);
                $cat = $review['category'] !== '' ? '（' . $review['category'] . '）' : '';
                err('回应未通过审核' . $cat . '：' . $review['reason'] . '。请修改后再发', 422);
            }

            $db->prepare('INSERT INTO comments (post_id, user_id, author_name, content, created_at) VALUES (?, ?, ?, ?, ?)')
               ->execute([$pid, (int) $u['id'], $u['username'], $content, date('Y-m-d H:i:s')]);
            $newCommentId = (int) $db->lastInsertId();

            // 正能量评论：AI 点赞 + 回复（失败不影响用户提交结果）
            $engage = ['liked' => false, 'replied' => false, 'reason' => '未触发'];
            try {
                $postRow = $db->prepare('SELECT content FROM posts WHERE id = ?');
                $postRow->execute([$pid]);
                $postText = (string) $postRow->fetchColumn();
                $engage = engage_comment($newCommentId, $pid, (string) $u['username'], $content, $postText);
            } catch (Throwable $e) {
                error_log('[zhangyi] engage_comment 失败：' . $e->getMessage());
            }

            json_out(ok([
                'comment' => [
                    'name'          => $u['username'],
                    'avatar'        => avatar_url($u['avatar'] ?? ''),
                    'text'          => $content,
                    'ago'           => '刚刚',
                    'likes'         => 0,
                    'is_ai'         => false,
                    'reply_to_name' => '',
                ],
                'ai' => [
                    'liked'   => (bool) $engage['liked'],
                    'replied' => (bool) $engage['replied'],
                    'reason'  => $engage['reason'],
                ],
            ]));

        case 'delete_post':
            $u = require_user();
            $pid  = (int) ($input['post_id'] ?? 0);
            $stmt = $db->prepare('SELECT user_id FROM posts WHERE id = ?');
            $stmt->execute([$pid]);
            $row = $stmt->fetch();
            if (!$row) {
                err('帖子不存在或已被删除', 404);
            }
            if ((int) $row['user_id'] !== (int) $u['id']) {
                err('只能删除自己发布的帖子', 403);
            }

            $db->beginTransaction();
            $db->prepare('DELETE FROM comments WHERE post_id = ?')->execute([$pid]);
            $db->prepare('DELETE FROM post_likes WHERE post_id = ?')->execute([$pid]);
            $db->prepare('DELETE FROM posts WHERE id = ?')->execute([$pid]);
            $db->commit();

            json_out(ok(['message' => '已删除']));

        /* ---------------- 投票 ---------------- */
        case 'poll':
            $u     = current_user();
            $counts = array_fill_keys(POLL_ITEMS, 0);
            foreach ($db->query('SELECT item, COUNT(*) AS c FROM poll_votes GROUP BY item')->fetchAll() as $r) {
                if (isset($counts[$r['item']])) {
                    $counts[$r['item']] = (int) $r['c'];
                }
            }
            $mine = [];
            if ($u) {
                $stmt = $db->prepare('SELECT item FROM poll_votes WHERE user_id = ?');
                $stmt->execute([(int) $u['id']]);
                foreach ($stmt->fetchAll() as $r) {
                    $mine[] = $r['item'];
                }
            }
            json_out(ok([
                'items' => array_map(static fn($k, $v) => ['item' => $k, 'votes' => $v], array_keys($counts), array_values($counts)),
                'total' => array_sum($counts),
                'mine'  => $mine,
                'can_vote' => (bool) $u,
            ]));

        case 'vote':
            $u = require_user();
            $item = str_param($input, 'item');
            if (!in_array($item, POLL_ITEMS, true)) {
                err('投票项不存在');
            }

            $check = $db->prepare('SELECT 1 FROM poll_votes WHERE item = ? AND user_id = ?');
            $check->execute([$item, (int) $u['id']]);
            $exists = (bool) $check->fetch();

            if ($exists) {
                $db->prepare('DELETE FROM poll_votes WHERE item = ? AND user_id = ?')->execute([$item, (int) $u['id']]);
            } else {
                $db->prepare('INSERT INTO poll_votes (item, user_id, created_at) VALUES (?, ?, ?)')->execute([$item, (int) $u['id'], date('Y-m-d H:i:s')]);
            }

            json_out(ok(['voted' => !$exists, 'message' => $exists ? '已取消投票' : '投票成功']));

        case 'stats':
            json_out(ok([
                'posts'    => (int) $db->query('SELECT COUNT(*) FROM posts')->fetchColumn(),
                'users'    => (int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn(),
                'comments' => (int) $db->query('SELECT COUNT(*) FROM comments')->fetchColumn(),
            ]));

        /* ---------------- 站点 / 内容读取 ---------------- */
        case 'site':
            json_out(ok([
                'name'       => SITE_NAME,
                'en'         => SITE_EN,
                'tagline'    => SITE_TAGLINE,
                'topics'     => TOPICS,
                'poll_items' => POLL_ITEMS,
                'nav'        => array_values(NAV_ITEMS),
                'ai_enabled' => ai_enabled(),
                'mail_mode'  => mail_mode(),
                'api_version'=> '2.0',
            ]));

        case 'topics':
            $counts = [];
            foreach ($db->query('SELECT topic, COUNT(*) AS c FROM posts WHERE status = 1 GROUP BY topic')->fetchAll() as $r) {
                $counts[(string) $r['topic']] = (int) $r['c'];
            }
            $out = [];
            foreach (TOPICS as $t) {
                $out[] = [
                    'topic' => $t,
                    'label' => mb_substr($t, 1, null, 'UTF-8'),
                    'posts' => $counts[$t] ?? 0,
                ];
            }
            json_out(ok(['topics' => $out, 'total' => array_sum($counts)]));

        case 'post':
            $pid = (int) ($_GET['id'] ?? ($input['id'] ?? 0));
            if ($pid <= 0) {
                err('缺少帖子 id');
            }
            $stmt = $db->prepare("SELECT p.*, COALESCE(u.username, p.author_name) AS username,
                                         COALESCE(u.avatar, '') AS avatar, COALESCE(u.status, 1) AS user_status,
                                         COALESCE(u.created_at, '') AS joined
                                  FROM posts p LEFT JOIN users u ON u.id = p.user_id
                                  WHERE p.id = ?");
            $stmt->execute([$pid]);
            $row = $stmt->fetch();
            if (!$row) {
                err('帖子不存在或已被删除', 404);
            }
            $me = current_user();
            $cStmt = $db->prepare("SELECT c.id, c.user_id, COALESCE(u.username, c.author_name) AS username,
                                          COALESCE(u.avatar, '') AS avatar, c.content, c.created_at
                                   FROM comments c LEFT JOIN users u ON u.id = c.user_id
                                   WHERE c.post_id = ? ORDER BY c.created_at ASC, c.id ASC");
            $cStmt->execute([$pid]);
            $comments = [];
            foreach ($cStmt->fetchAll() as $c) {
                $comments[] = [
                    'id'         => (int) $c['id'],
                    'name'       => $c['username'],
                    'avatar'     => avatar_url($c['avatar']),
                    'text'       => $c['content'],
                    'ago'        => time_ago($c['created_at']),
                    'can_delete' => $me && (int) $c['user_id'] === (int) $me['id'],
                ];
            }
            $liked = false;
            if ($me) {
                $l = $db->prepare('SELECT 1 FROM post_likes WHERE post_id = ? AND user_id = ?');
                $l->execute([$pid, (int) $me['id']]);
                $liked = (bool) $l->fetch();
            }
            json_out(ok(['post' => [
                'id'         => $pid,
                'name'       => $row['username'],
                'avatar'     => avatar_url($row['avatar']),
                'topic'      => $row['topic'],
                'text'       => $row['content'],
                'likes'      => (int) $row['likes'],
                'liked'      => $liked,
                'status'     => (int) $row['status'],
                'ago'        => time_ago($row['created_at']),
                'created_at' => $row['created_at'],
                'can_delete' => $me && (int) $row['user_id'] === (int) $me['id'],
                'comments'   => $comments,
            ]]));

        case 'comments':
            $pid  = (int) ($_GET['post_id'] ?? 0);
            $page = max(1, (int) ($_GET['page'] ?? 1));
            $per  = min(50, max(1, (int) ($_GET['per'] ?? 20)));
            if ($pid <= 0) {
                err('缺少 post_id');
            }
            $total = $db->prepare('SELECT COUNT(*) FROM comments WHERE post_id = ?');
            $total->execute([$pid]);
            $total = (int) $total->fetchColumn();
            $off = ($page - 1) * $per;
            $stmt = $db->prepare("SELECT c.id, COALESCE(u.username, c.author_name) AS username,
                                         COALESCE(u.avatar, '') AS avatar, c.content, c.created_at,
                                         c.likes, c.is_ai, c.reply_to_name
                                  FROM comments c LEFT JOIN users u ON u.id = c.user_id
                                  WHERE c.post_id = ?
                                  ORDER BY c.created_at ASC, c.id ASC
                                  LIMIT " . $per . ' OFFSET ' . $off);
            $stmt->execute([$pid]);
            $out = [];
            foreach ($stmt->fetchAll() as $c) {
                $out[] = [
                    'id'            => (int) $c['id'],
                    'name'          => $c['username'],
                    'avatar'        => avatar_url($c['avatar']),
                    'text'          => $c['content'],
                    'ago'           => time_ago($c['created_at']),
                    'likes'         => (int) $c['likes'],
                    'is_ai'         => (int) $c['is_ai'] === 1,
                    'reply_to_name' => (string) $c['reply_to_name'],
                ];
            }
            json_out(ok(['comments' => $out, 'total' => $total, 'page' => $page, 'per' => $per]));

        case 'search':
            $q = trim(str_param($_GET, 'q', 40));
            $limit = min(30, max(1, (int) ($_GET['limit'] ?? 10)));
            if (mb_strlen($q, 'UTF-8') < 1) {
                err('请输入搜索关键词');
            }
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $pStmt = $db->prepare("SELECT p.id, p.topic, p.content, p.likes, p.created_at,
                                          COALESCE(u.username, p.author_name) AS username
                                   FROM posts p LEFT JOIN users u ON u.id = p.user_id
                                   WHERE p.status = 1 AND (p.content LIKE ? OR p.author_name LIKE ?)
                                   ORDER BY p.created_at DESC LIMIT " . $limit);
            $pStmt->execute([$like, $like]);
            $posts = [];
            foreach ($pStmt->fetchAll() as $r) {
                $posts[] = [
                    'id'   => (int) $r['id'],
                    'name' => $r['username'],
                    'topic'=> $r['topic'],
                    'text' => $r['content'],
                    'likes'=> (int) $r['likes'],
                    'ago'  => time_ago($r['created_at']),
                ];
            }
            $uStmt = $db->prepare('SELECT id, username, avatar, created_at FROM users WHERE status = 1 AND username LIKE ? ORDER BY id ASC LIMIT ' . $limit);
            $uStmt->execute([$like]);
            $users = [];
            foreach ($uStmt->fetchAll() as $r) {
                $users[] = ['id' => (int) $r['id'], 'name' => $r['username'], 'avatar' => avatar_url($r['avatar'])];
            }
            json_out(ok(['q' => $q, 'posts' => $posts, 'users' => $users]));

        case 'user':
            $id   = (int) ($_GET['id'] ?? 0);
            $name = trim(str_param($_GET, 'name', 32));
            if ($id > 0) {
                $stmt = $db->prepare('SELECT id, username, avatar, status, banned_until, created_at FROM users WHERE id = ?');
                $stmt->execute([$id]);
            } elseif ($name !== '') {
                $stmt = $db->prepare('SELECT id, username, avatar, status, banned_until, created_at FROM users WHERE username = ?');
                $stmt->execute([$name]);
            } else {
                err('请提供 id 或 name');
            }
            $u = $stmt->fetch();
            if (!$u) {
                err('用户不存在', 404);
            }
            if (user_is_banned($u)) {
                json_out(ok(['user' => [
                    'id'       => (int) $u['id'],
                    'name'     => $u['username'],
                    'avatar'   => avatar_url($u['avatar']),
                    'joined'   => substr((string) $u['created_at'], 0, 10),
                    'banned'   => true,
                    'ban_text' => user_ban_text($u),
                    'posts'    => 0,
                    'comments' => 0,
                    'likes'    => 0,
                    'recent'   => [],
                ]]));
            }
            $uid = (int) $u['id'];
            $count = static function (string $sql, int $uid) use ($db): int {
                $st = $db->prepare($sql);
                $st->execute([$uid]);
                return (int) $st->fetchColumn();
            };
            $postsStmt = $db->prepare("SELECT id, topic, content, likes, created_at FROM posts
                                       WHERE user_id = ? AND status = 1 ORDER BY created_at DESC LIMIT 10");
            $postsStmt->execute([$uid]);
            $recent = [];
            foreach ($postsStmt->fetchAll() as $r) {
                $recent[] = [
                    'id'    => (int) $r['id'],
                    'topic' => $r['topic'],
                    'text'  => $r['content'],
                    'likes' => (int) $r['likes'],
                    'ago'   => time_ago($r['created_at']),
                ];
            }
            json_out(ok(['user' => [
                'id'       => $uid,
                'name'     => $u['username'],
                'avatar'   => avatar_url($u['avatar']),
                'joined'   => substr((string) $u['created_at'], 0, 10),
                'posts'    => $count('SELECT COUNT(*) FROM posts WHERE user_id = ?', $uid),
                'comments' => $count('SELECT COUNT(*) FROM comments WHERE user_id = ?', $uid),
                'likes'    => $count('SELECT COUNT(*) FROM post_likes WHERE user_id = ?', $uid),
                'recent'   => $recent,
            ]]));

        case 'works':
            $type = trim(str_param($_GET, 'type', 8));
            $list = WORKS;
            if ($type !== '' && in_array($type, ['电影', '剧集'], true)) {
                $list = array_values(array_filter($list, static fn($w) => $w['type'] === $type));
            }
            usort($list, static fn($a, $b) => $b['year'] <=> $a['year']);
            $list = array_map(static function (array $w): array {
                $w['watch'] = watch_links($w);
                return $w;
            }, $list);
            json_out(ok(['works' => $list, 'total' => count($list)]));

        case 'honors':
            json_out(ok(['honors' => HONORS, 'total' => count(HONORS)]));

        case 'quotes':
            if (!empty($_GET['random'])) {
                $q = QUOTES[array_rand(QUOTES)];
                json_out(ok(['quote' => $q]));
            }
            json_out(ok(['quotes' => QUOTES, 'total' => count(QUOTES)]));

        case 'gallery':
            require_once __DIR__ . '/inc/gallery.php';
            $cats  = gallery_data()['cats'];
            $total = gallery_total();
            json_out(ok(['categories' => $cats, 'total' => $total]));

        case 'health':
            $db->query('SELECT 1');
            json_out(ok([
                'status'   => 'ok',
                'php'      => PHP_VERSION,
                'time'     => date('c'),
                'posts'    => (int) $db->query('SELECT COUNT(*) FROM posts')->fetchColumn(),
                'users'    => (int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn(),
            ]));

        /* ---------------- 个人资料 / 回应 / 预审 ---------------- */
        case 'update_profile':
            $u = require_user();
            $username = trim(str_param($input, 'username', 32));
            $avatarData = isset($input['avatar']) ? (string) $input['avatar'] : '';
            $removeAvatar = !empty($input['remove_avatar']);

            if ($username === '') {
                $username = (string) $u['username'];
            }
            if (!preg_match('/^[\p{Han}A-Za-z0-9_]{2,16}$/u', $username)) {
                err('昵称需 2–16 位，可用中文、字母、数字、下划线');
            }

            $oldRel = avatar_url((string) ($u['avatar'] ?? ''));
            $newRel = null;

            if ($avatarData !== '') {
                $saved = api_save_avatar($avatarData);
                if (!$saved['ok']) {
                    err($saved['error'], 400);
                }
                $newRel = $saved['path'];
            } elseif ($removeAvatar) {
                $newRel = '';
            }

            $stmt = $db->prepare('SELECT id FROM users WHERE username = ? AND id <> ?');
            $stmt->execute([$username, (int) $u['id']]);
            if ($stmt->fetch()) {
                if ($newRel !== null && $newRel !== '') {
                    api_delete_avatar($newRel);
                }
                err('这个昵称已经被其他人使用了');
            }

            $avatarRel = $newRel === null ? $oldRel : $newRel;

            $db->beginTransaction();
            try {
                $db->prepare('UPDATE users SET username = ?, avatar = ? WHERE id = ?')
                   ->execute([$username, $avatarRel, (int) $u['id']]);
                if ($username !== (string) $u['username']) {
                    $db->prepare('UPDATE posts SET author_name = ? WHERE user_id = ?')->execute([$username, (int) $u['id']]);
                    $db->prepare('UPDATE comments SET author_name = ? WHERE user_id = ?')->execute([$username, (int) $u['id']]);
                }
                $db->commit();
            } catch (Throwable $e) {
                $db->rollBack();
                if ($newRel !== null && $newRel !== '') {
                    api_delete_avatar($newRel);
                }
                throw $e;
            }

            if ($newRel !== null && $oldRel !== $avatarRel) {
                api_delete_avatar($oldRel);
            }

            json_out(ok([
                'user'    => [
                    'id'       => (int) $u['id'],
                    'username' => $username,
                    'avatar'   => avatar_url($avatarRel),
                ],
                'message' => '资料已更新，历史帖子同步显示新昵称',
            ]));

        case 'delete_comment':
            $u = require_user();
            $cid = (int) ($input['comment_id'] ?? 0);
            $stmt = $db->prepare('SELECT user_id, post_id FROM comments WHERE id = ?');
            $stmt->execute([$cid]);
            $row = $stmt->fetch();
            if (!$row) {
                err('回应不存在或已被删除', 404);
            }
            if ((int) $row['user_id'] !== (int) $u['id']) {
                err('只能删除自己的回应', 403);
            }
            $db->prepare('DELETE FROM comments WHERE id = ?')->execute([$cid]);
            json_out(ok(['message' => '回应已删除']));

        case 'check_text':
            $content = str_param($input, 'content', 400);
            $kind    = str_param($input, 'kind', 10);
            if (mb_strlen($content, 'UTF-8') < 2) {
                json_out(ok(['allow' => false, 'reason' => '内容太短了', 'category' => '']));
            }
            if ($kind === 'comment' && mb_strlen($content, 'UTF-8') > 200) {
                json_out(ok(['allow' => false, 'reason' => '回应最多 200 字', 'category' => '']));
            }
            if ($kind !== 'comment' && mb_strlen($content, 'UTF-8') > 400) {
                json_out(ok(['allow' => false, 'reason' => '内容最多 400 字', 'category' => '']));
            }
            $review = moderate_text($content);
            json_out(ok([
                'allow'    => (bool) $review['allow'],
                'category' => $review['category'],
                'reason'   => $review['allow'] ? '可以通过' : $review['reason'],
            ]));

        /* ---------------- 意见反馈：前台提交，后台回信 ---------------- */
        case 'feedback_submit':
            $fbUid = (int) ($_SESSION['uid'] ?? 0);
            if ($fbUid <= 0) {
                err('反馈需要先用账号登录，登录后会自动带上你的邮箱', 401);
            }

            $meStmt = $db->prepare('SELECT username, email FROM users WHERE id = ? LIMIT 1');
            $meStmt->execute([$fbUid]);
            $meRow = $meStmt->fetch();
            if (!$meRow) {
                err('账号状态异常，请重新登录', 401);
            }

            $fbEmail = normalize_email((string) $meRow['email']);
            if (!zy_valid_email($fbEmail)) {
                err('你的账号还没有绑定邮箱，先去个人中心补上再反馈');
            }

            $fbContent = str_param($input, 'content', 1000);
            $fbPage    = str_param($input, 'page', 120);

            if (mb_strlen($fbContent, 'UTF-8') < 5) {
                err('反馈内容至少写 5 个字，方便我们判断问题');
            }
            if (mb_strlen($fbContent, 'UTF-8') > 1000) {
                err('反馈内容最多 1000 字');
            }

            /* 设备指纹：前端算好带上（32 位十六进制）；缺失或不合法时用 UA + IP 兜底，保证限频不会失效 */
            $fbFpRaw = str_param($input, 'fp', 64);
            $fbFp = preg_match('/^[a-f0-9]{8,64}$/i', $fbFpRaw) ? strtolower($fbFpRaw) : '';
            if ($fbFp === '') {
                $fbFp = substr(sha1((string) ($_SERVER['HTTP_USER_AGENT'] ?? '') . '|' . $ip), 0, 32);
            }

            /* 同一 IP + 同一设备，10 分钟内只能发一条 */
            $ck = $db->prepare('SELECT created_at FROM feedback
                                WHERE ip = ? AND fingerprint = ? AND created_at > ?
                                ORDER BY id DESC LIMIT 1');
            $ck->execute([$ip, $fbFp, date('Y-m-d H:i:s', time() - 600)]);
            $lastFb = $ck->fetch();
            if ($lastFb) {
                $wait = 600 - (time() - strtotime((string) $lastFb['created_at']));
                if ($wait < 1) {
                    $wait = 1;
                }
                $mins = (int) ceil($wait / 60);
                err('同一 IP 和设备 10 分钟只能提交一次反馈，请 ' . $mins . ' 分钟后再来', 429);
            }

            $stmt = $db->prepare('INSERT INTO feedback (user_id, name, email, content, page, ip, fingerprint, status, created_at)
                                  VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?)');
            $stmt->execute([
                $fbUid,
                (string) $meRow['username'],
                $fbEmail,
                $fbContent,
                $fbPage,
                $ip,
                $fbFp,
                date('Y-m-d H:i:s'),
            ]);
            $fbId = (int) $db->lastInsertId();
            security_log('feedback_new', 'id=' . $fbId . ' uid=' . $fbUid . ' fp=' . $fbFp);
            json_out(ok([
                'id'      => $fbId,
                'message' => '反馈已收到，站长回复会发到 ' . mask_email($fbEmail),
            ]));

        default:
            err('未知的 action：' . $action, 404);
    }
} catch (Throwable $e) {
    error_log('[zhangyi] ' . $e->getMessage());
    err('服务器开小差了，请稍后再试', 500);
}

/* ---------------- 接口内部工具 ---------------- */

/**
 * 保存 data:image/...;base64,... 头像，返回相对路径。
 *
 * @return array{ok:bool,error:string,path:string}
 */
function api_save_avatar(string $dataUrl): array
{
    if (!preg_match('#^data:image/(?:jpeg|jpg|png|gif|webp);base64,#i', $dataUrl)) {
        return ['ok' => false, 'error' => '头像格式不对，只支持 JPG / PNG / GIF / WebP', 'path' => ''];
    }
    $raw = substr($dataUrl, strpos($dataUrl, ',') + 1);
    $bin = base64_decode(preg_replace('/\s+/', '', $raw), true);
    if ($bin === false || strlen($bin) > 2 * 1024 * 1024) {
        return ['ok' => false, 'error' => '头像不能超过 2MB', 'path' => ''];
    }

    $tmp = tempnam(sys_get_temp_dir(), 'zyav');
    if ($tmp === false || file_put_contents($tmp, $bin) === false) {
        return ['ok' => false, 'error' => '头像保存失败，请重试', 'path' => ''];
    }
    $info = @getimagesize($tmp);
    $map  = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG  => 'png',
        IMAGETYPE_GIF  => 'gif',
        IMAGETYPE_WEBP => 'webp',
    ];
    $type = (int) ($info[2] ?? 0);
    if (!$info || !isset($map[$type]) || (int) $info[0] > 2000 || (int) $info[1] > 2000) {
        @unlink($tmp);
        return ['ok' => false, 'error' => '请上传 2000 像素以内的 JPG / PNG / GIF / WebP 图片', 'path' => ''];
    }

    $dir = __DIR__ . '/uploads/avatars';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        @unlink($tmp);
        return ['ok' => false, 'error' => '头像目录不可写，请联系站长', 'path' => ''];
    }
    $name = bin2hex(random_bytes(12)) . '.' . $map[$type];
    if (!@rename($tmp, $dir . '/' . $name)) {
        @unlink($tmp);
        return ['ok' => false, 'error' => '头像保存失败，请检查 uploads/avatars 权限', 'path' => ''];
    }
    @chmod($dir . '/' . $name, 0644);
    return ['ok' => true, 'error' => '', 'path' => 'uploads/avatars/' . $name];
}

function api_delete_avatar(string $rel): void
{
    $rel = avatar_url($rel);
    if ($rel === '' || strpos($rel, 'uploads/avatars/') !== 0) {
        return;
    }
    $file = __DIR__ . '/' . $rel;
    if (is_file($file)) {
        @unlink($file);
    }
}
