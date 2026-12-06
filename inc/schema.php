<?php
/**
 * MySQL 5.7 建表语句与示例数据（安装时调用一次）
 * 所有表统一 InnoDB + utf8mb4，兼容 MySQL 5.7.34。
 */

function schema_statements(): array
{
    return [
        "CREATE TABLE IF NOT EXISTS users (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            username VARCHAR(32) NOT NULL,
            email VARCHAR(120) NULL DEFAULT NULL,
            avatar VARCHAR(255) NOT NULL DEFAULT '',
            password_hash VARCHAR(255) NOT NULL,
            status TINYINT NOT NULL DEFAULT 1 COMMENT '1正常 0封禁',
            banned_until DATETIME NULL DEFAULT NULL COMMENT '封禁到期时间，NULL 表示永久',
            created_at DATETIME NOT NULL,
            last_login DATETIME NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_username (username),
            UNIQUE KEY uniq_email (email),
            KEY idx_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS posts (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id INT UNSIGNED NOT NULL DEFAULT 0,
            author_name VARCHAR(32) NOT NULL,
            topic VARCHAR(32) NOT NULL,
            content TEXT NOT NULL,
            likes INT UNSIGNED NOT NULL DEFAULT 0,
            status TINYINT NOT NULL DEFAULT 1 COMMENT '1正常 0隐藏',
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_topic (topic),
            KEY idx_time (created_at),
            KEY idx_status (status),
            KEY idx_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS site_stats (
            day DATE NOT NULL,
            hits BIGINT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (day)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS post_likes (
            post_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (post_id, user_id),
            KEY idx_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS comments (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            post_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL DEFAULT 0,
            author_name VARCHAR(32) NOT NULL,
            content VARCHAR(300) NOT NULL,
            created_at DATETIME NOT NULL,
            likes INT UNSIGNED NOT NULL DEFAULT 0,
            is_ai TINYINT NOT NULL DEFAULT 0,
            reply_to INT UNSIGNED NOT NULL DEFAULT 0,
            reply_to_name VARCHAR(32) NOT NULL DEFAULT '',
            PRIMARY KEY (id),
            KEY idx_post (post_id),
            KEY idx_user (user_id),
            KEY idx_ai (is_ai)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS poll_votes (
            item VARCHAR(40) NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (item, user_id),
            KEY idx_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS admins (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            username VARCHAR(32) NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            created_at DATETIME NOT NULL,
            last_login DATETIME NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_admin_username (username)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS feedback (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id INT UNSIGNED NOT NULL DEFAULT 0,
            name VARCHAR(32) NOT NULL DEFAULT '',
            email VARCHAR(120) NOT NULL,
            content TEXT NOT NULL,
            page VARCHAR(120) NOT NULL DEFAULT '',
            ip VARCHAR(45) NOT NULL DEFAULT '',
            fingerprint VARCHAR(64) NOT NULL DEFAULT '' COMMENT '设备指纹，用于反馈频率限制',
            status TINYINT NOT NULL DEFAULT 0 COMMENT '0未回复 1已回复 2已关闭',
            reply TEXT NULL,
            replied_at DATETIME NULL,
            replied_by VARCHAR(32) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_status (status),
            KEY idx_created (created_at),
            KEY idx_ip_time (ip, created_at),
            KEY idx_fp_time (fingerprint, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS settings (
            skey VARCHAR(64) NOT NULL,
            svalue TEXT NOT NULL,
            PRIMARY KEY (skey)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS email_codes (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            email VARCHAR(120) NOT NULL,
            code_hash CHAR(64) NOT NULL,
            purpose VARCHAR(16) NOT NULL DEFAULT 'auth',
            ip VARCHAR(45) NOT NULL DEFAULT '',
            attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
            used TINYINT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            expires_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_email_time (email, created_at),
            KEY idx_ip_time (ip, created_at),
            KEY idx_used (used)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS moderation_logs (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id INT UNSIGNED NOT NULL DEFAULT 0,
            username VARCHAR(32) NOT NULL DEFAULT '',
            content TEXT NOT NULL,
            source VARCHAR(24) NOT NULL DEFAULT '',
            category VARCHAR(12) NOT NULL DEFAULT '',
            reason VARCHAR(120) NOT NULL DEFAULT '',
            ip VARCHAR(45) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_time (created_at),
            KEY idx_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];
}

/** 默认设置（安装时写入，已存在不覆盖） */
function seed_default_settings(PDO $pdo): void
{
    $defaults = [
        'mail_mode'       => 'mail',
        'mail_from_name'  => '译家人',
        'mail_from_email' => '',
        'smtp_host'       => '',
        'smtp_port'       => '465',
        'smtp_secure'     => 'ssl',
        'smtp_user'       => '',
        'smtp_pass'       => '',
        'ai_enabled'      => '0',
        'ai_endpoint'     => 'https://api.deepseek.com/chat/completions',
        'ai_model'        => 'deepseek-chat',
        'ai_key'          => '',
        'ai_engage'       => '1',
        'ai_bot_name'     => 'AI 影迷',
        'ai_daily_limit'  => '30',
        'ai_min_len'      => '6',
        'ai_post_enabled' => '1',
        'ai_post_interval'=> '30',
        'ai_post_min'     => '50',
        'ai_post_max'     => '75',
        'ai_post_daily_limit' => '36',
        'ai_post_bot_name'=> '译家人·放映室',
        'auth_secret'     => bin2hex(random_bytes(32)),
    ];
    $stmt = $pdo->prepare('INSERT IGNORE INTO settings (skey, svalue) VALUES (?, ?)');
    foreach ($defaults as $k => $v) {
        $stmt->execute([$k, $v]);
    }
}

/**
 * 兼容旧库升级：补 avatar 字段、把 email 改为可空并加唯一索引、建新表。
 * 返回升级说明，供安装页/后台显示。
 */
function upgrade_schema(PDO $pdo): array
{
    $messages = [];

    foreach (schema_statements() as $sql) {
        try {
            $pdo->exec($sql);
        } catch (Throwable $e) {
            $messages[] = '建表失败：' . $e->getMessage();
        }
    }

    try {
        $cols = $pdo->query("SHOW COLUMNS FROM users LIKE 'avatar'")->fetchAll();
        if (!$cols) {
            $pdo->exec("ALTER TABLE users ADD COLUMN avatar VARCHAR(255) NOT NULL DEFAULT '' AFTER email");
            $messages[] = '已为 users 表补充 avatar 字段。';
        }
    } catch (Throwable $e) {
        $messages[] = 'avatar 字段处理失败：' . $e->getMessage();
    }

    // 评论：点赞数、AI 标记、@来源
    $commentCols = [
        'likes'         => "ALTER TABLE comments ADD COLUMN likes INT UNSIGNED NOT NULL DEFAULT 0 AFTER created_at",
        'is_ai'         => "ALTER TABLE comments ADD COLUMN is_ai TINYINT NOT NULL DEFAULT 0 AFTER likes",
        'reply_to'      => "ALTER TABLE comments ADD COLUMN reply_to INT UNSIGNED NOT NULL DEFAULT 0 AFTER is_ai",
        'reply_to_name' => "ALTER TABLE comments ADD COLUMN reply_to_name VARCHAR(32) NOT NULL DEFAULT '' AFTER reply_to",
    ];
    foreach ($commentCols as $col => $sql) {
        try {
            $has = $pdo->query("SHOW COLUMNS FROM comments LIKE '" . $col . "'")->fetchAll();
            if (!$has) {
                $pdo->exec($sql);
                $messages[] = '已为 comments 表补充 ' . $col . ' 字段。';
            }
        } catch (Throwable $e) {
            $messages[] = 'comments.' . $col . ' 处理失败：' . $e->getMessage();
        }
    }

    try {
        $has = $pdo->query("SHOW COLUMNS FROM users LIKE 'banned_until'")->fetchAll();
        if (!$has) {
            $pdo->exec("ALTER TABLE users ADD COLUMN banned_until DATETIME NULL DEFAULT NULL COMMENT '封禁到期时间，NULL 表示永久' AFTER status");
            $messages[] = '已为 users 表补充 banned_until（封禁到期时间）字段。';
        }
    } catch (Throwable $e) {
        $messages[] = 'banned_until 字段处理失败：' . $e->getMessage();
    }

    try {
        $pdo->exec('ALTER TABLE users MODIFY email VARCHAR(120) NULL DEFAULT NULL');
        $pdo->exec("UPDATE users SET email = NULL WHERE email = ''");
    } catch (Throwable $e) {
        $messages[] = 'email 字段改为可空失败：' . $e->getMessage();
    }

    try {
        $idx = $pdo->query("SHOW INDEX FROM users WHERE Key_name = 'uniq_email'")->fetchAll();
        if (!$idx) {
            $pdo->exec('ALTER TABLE users ADD UNIQUE KEY uniq_email (email)');
            $messages[] = '已为 email 添加唯一索引。';
        }
    } catch (Throwable $e) {
        $messages[] = 'email 唯一索引添加失败（可能已有重复邮箱，请先在用户管理里清理）：' . $e->getMessage();
    }

    try {
        $has = $pdo->query("SHOW COLUMNS FROM feedback LIKE 'fingerprint'")->fetchAll();
        if (!$has) {
            $pdo->exec("ALTER TABLE feedback ADD COLUMN fingerprint VARCHAR(64) NOT NULL DEFAULT '' COMMENT '设备指纹，用于反馈频率限制' AFTER ip");
            $messages[] = '已为 feedback 表补充 fingerprint 字段。';
        }
    } catch (Throwable $e) {
        $messages[] = 'feedback.fingerprint 处理失败：' . $e->getMessage();
    }

    try {
        seed_default_settings($pdo);
    } catch (Throwable $e) {
        $messages[] = '默认设置写入失败：' . $e->getMessage();
    }

    return $messages;
}


/** 写入示例帖子（只在 posts 为空时调用） */
function seed_demo_data(PDO $pdo): void
{
    require_once __DIR__ . '/data.php';

    $count = (int) $pdo->query('SELECT COUNT(*) FROM posts')->fetchColumn();
    if ($count > 0) {
        return;
    }

    $now = time();
    $pdo->beginTransaction();
    try {
        $postStmt = $pdo->prepare(
            'INSERT INTO posts (user_id, author_name, topic, content, likes, status, created_at)
             VALUES (0, ?, ?, ?, ?, 1, ?)'
        );
        $commentStmt = $pdo->prepare(
            'INSERT INTO comments (post_id, user_id, author_name, content, created_at)
             VALUES (?, 0, ?, ?, ?)'
        );
        foreach (SEED_POSTS as $p) {
            $postStmt->execute([
                $p['name'],
                $p['topic'],
                $p['text'],
                (int) $p['likes'],
                date('Y-m-d H:i:s', $now - ((int) $p['minutes']) * 60),
            ]);
            $pid = (int) $pdo->lastInsertId();
            foreach ($p['comments'] as $c) {
                $commentStmt->execute([
                    $pid,
                    $c['name'],
                    $c['text'],
                    date('Y-m-d H:i:s', $now - ((int) $c['minutes']) * 60),
                ]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}


/**
 * 兼容旧库：确保 users.banned_until 存在。
 * 每次请求都查一次 SHOW COLUMNS 太浪费，所以由 bootstrap 用标记文件控制只跑一次。
 */
function zy_ensure_user_ban_column(PDO $pdo): bool
{
    try {
        $has = $pdo->query("SHOW COLUMNS FROM users LIKE 'banned_until'")->fetchAll();
        if ($has) {
            return true;
        }
        $pdo->exec("ALTER TABLE users ADD COLUMN banned_until DATETIME NULL DEFAULT NULL COMMENT '封禁到期时间，NULL 表示永久' AFTER status");
        return true;
    } catch (Throwable $e) {
        error_log('[zhangyi] banned_until 字段创建失败：' . $e->getMessage());
        return false;
    }
}


/**
 * 兼容旧库：确保 feedback.fingerprint 存在（同一 IP + 设备指纹 10 分钟限一条反馈）。
 */
function zy_ensure_feedback_fingerprint(PDO $pdo): bool
{
    try {
        $has = $pdo->query("SHOW COLUMNS FROM feedback LIKE 'fingerprint'")->fetchAll();
        if (!$has) {
            $pdo->exec("ALTER TABLE feedback ADD COLUMN fingerprint VARCHAR(64) NOT NULL DEFAULT '' COMMENT '设备指纹，用于反馈频率限制' AFTER ip");
        }
        return true;
    } catch (Throwable $e) {
        error_log('[zhangyi] feedback.fingerprint 字段创建失败：' . $e->getMessage());
        return false;
    }
}


/**
 * 兼容旧库：确保 site_stats（按天请求统计）存在。
 */
function zy_ensure_site_stats(PDO $pdo): bool
{
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS site_stats (
            day DATE NOT NULL,
            hits BIGINT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (day)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        return true;
    } catch (Throwable $e) {
        error_log('[zhangyi] site_stats 建表失败：' . $e->getMessage());
        return false;
    }
}
