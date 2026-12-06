<?php
/**
 * 社区 AI 自动发帖（懒触发，不依赖 cron）。
 *
 * 规则：
 *   - 每 30 分钟检查一次（可在后台改间隔），每次按 50%–75% 的概率发一条；
 *   - 触发在页面响应结束之后执行（fastcgi_finish_request），不拖慢访客；
 *   - 配了 AI 接口就让模型写，没配/调用失败就从本地文案池里挑，保证不会发空帖；
 *   - 有状态锁，多个请求同时到达也只发一条；每天有上限。
 */

function ai_post_settings(): array
{
    return [
        'enabled'  => setting('ai_post_enabled', '1') === '1',
        'interval' => max(5, min(1440, (int) setting('ai_post_interval', '30'))),
        'pmin'     => max(0, min(100, (int) setting('ai_post_min', '50'))),
        'pmax'     => max(0, min(100, (int) setting('ai_post_max', '75'))),
        'daily'    => max(0, min(500, (int) setting('ai_post_daily_limit', '36'))),
        'bot'      => trim((string) setting('ai_post_bot_name', '译家人·放映室')) ?: '译家人·放映室',
    ];
}

/** 本地文案池：按话题分组，都是影迷口吻的短帖 */
function ai_post_local_pool(): array
{
    return [
        ['#观后感', '重看《悬崖之上》，张宪臣在雪地里被按住那一停，眼睛里没有求饶，只有“到此为止”的平静。',
         '《三大队》最后程兵说“任务完成”，声音轻得像怕吵醒谁。十二年就压在这四个字里。'],
        ['#角色打卡', '史今班长退伍那段，他坐在车里看天安门，笑了一下又低头。这个镜头我记了十几年。',
         '安欣在《狂飙》里从派出所出来，头发白了一半，走路还是那个略微前倾的姿势。'],
        ['#台词收藏', '“不抛弃，不放弃。”小时候当口号听，现在听出的是一个人对另一个人的托付。',
         '“演员不能离开生活，不然就是纸上谈兵。”写在剧本扉页上，越看越像一句自省。'],
        ['#资料整理', '拉了一遍年表：2006 史今、2009 孟烦了、2017 陈江河、2021 张宪臣、2023 安欣和程兵。二十年，几乎每年换一个人活一遍。',
         '《鸡毛飞上天》和《红海行动》前后脚上映，造型气质完全两个人，这种反差最能说明问题。'],
        ['#路演现场', '西安站的大合影里，观众席的灯牌一层层亮到最后一排。戏里那么冷的人，戏外站在台上笑得挺软。',
         '路演最能看出一个演员的状态：不抢话，接得住观众，也接得住同组演员的梗。'],
    ];
}

function ai_post_pick_local(array $recent = []): array
{
    $pool = ai_post_local_pool();
    $flat = [];
    foreach ($pool as $group) {
        $topic = $group[0];
        for ($i = 1; $i < count($group); $i++) {
            $flat[] = ['topic' => $topic, 'text' => $group[$i]];
        }
    }
    // 过滤最近发过的（按文本哈希）
    $fresh = array_values(array_filter($flat, static function (array $p) use ($recent): bool {
        return !in_array(substr(md5($p['text']), 0, 12), $recent, true);
    }));
    $pick = $fresh ?: $flat;
    return $pick[array_rand($pick)];
}

/**
 * 有 AI 接口时让模型写一条；失败返回 null。
 */
function ai_post_generate(): ?array
{
    $endpoint = trim((string) setting('ai_endpoint', ''));
    $model    = trim((string) setting('ai_model', ''));
    $key      = trim((string) setting('ai_key', ''));
    if ($endpoint === '' || $model === '' || $key === '' || !preg_match('#^https?://#i', $endpoint)) {
        return null;
    }

    $topics = ['#观后感', '#角色打卡', '#台词收藏', '#资料整理', '#路演现场'];
    $system = "你在中文影迷社区「译家人」发一条短帖，社区只聊演员张译的作品与角色。\n"
        . "要求：50–110 字，第一人称，像真实影迷随手写的，具体到某部作品/某个镜头/某句台词；\n"
        . "不要标题，不要话题标签，不要表情符号，不要“作为AI”，不要空泛吹捧，不要编造没发生的事。\n"
        . "只输出 JSON：{\"topic\":\"#观后感或#角色打卡或#台词收藏或#资料整理或#路演现场\",\"text\":\"正文\"}";
    $user = '请写一条新的，不要和“不抛弃不放弃”“任务完成”这些常见句子重复。';

    $body = [
        'model'       => $model,
        'temperature' => 0.9,
        'max_tokens'  => 300,
        'messages'    => [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $user],
        ],
    ];

    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_POSTFIELDS     => json_encode($body, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $key,
        ],
    ]);
    $raw  = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($raw === false || $code < 200 || $code >= 300) {
        return null;
    }
    $data = json_decode((string) $raw, true);
    $text = (string) ($data['choices'][0]['message']['content'] ?? '');
    if ($text === '') {
        return null;
    }
    $text = trim(preg_replace('/^```(?:json)?|```$/m', '', $text));
    $obj  = json_decode($text, true);
    if (!is_array($obj) || empty($obj['text'])) {
        return null;
    }
    $topic = in_array($obj['topic'] ?? '', $topics, true) ? $obj['topic'] : $topics[array_rand($topics)];
    $body  = trim((string) $obj['text']);
    $body  = preg_replace('/\s+/u', ' ', $body);
    $body  = mb_substr($body, 0, 160, 'UTF-8');
    if (mb_strlen($body, 'UTF-8') < 20) {
        return null;
    }
    return ['topic' => $topic, 'text' => $body];
}

/**
 * 发帖决策：读状态 → 判断是否到时间 → 掷概率 → 占用下一次时间 → 生成内容 → 写库。
 * 决策与写状态在锁内完成，生成内容放在锁外，避免卡住其它请求。
 */
function ai_post_tick(): void
{
    $cfg = ai_post_settings();
    if (!$cfg['enabled']) {
        return;
    }
    $file = dirname(__DIR__) . '/storage/ai_post_state.json';
    $fp   = @fopen($file, 'c+');
    if (!$fp) {
        return;
    }
    if (!flock($fp, LOCK_EX)) {
        fclose($fp);
        return;
    }

    $raw   = stream_get_contents($fp);
    $state = json_decode((string) $raw, true);
    if (!is_array($state)) {
        $state = [];
    }
    $now  = time();
    $next = (int) ($state['next'] ?? 0);
    if ($next > $now) {
        flock($fp, LOCK_UN);
        fclose($fp);
        return;
    }

    $pmin = $cfg['pmin'];
    $pmax = max($pmin, $cfg['pmax']);
    $prob = random_int($pmin, $pmax);
    $roll = random_int(0, 99);

    $state['next']       = $now + $cfg['interval'] * 60;
    $state['last_check'] = $now;
    $state['last_prob']  = $prob;
    $shouldPost          = $roll < $prob;

    if ($shouldPost && $cfg['daily'] > 0) {
        try {
            $st = db()->prepare('SELECT COUNT(*) FROM posts WHERE author_name = ? AND created_at >= ?');
            $st->execute([$cfg['bot'], date('Y-m-d') . ' 00:00:00']);
            if ((int) $st->fetchColumn() >= $cfg['daily']) {
                $shouldPost = false;
            }
        } catch (Throwable $e) {
            $shouldPost = false;
        }
    }

    if (!$shouldPost) {
        rewind($fp);
        ftruncate($fp, 0);
        fwrite($fp, json_encode($state, JSON_UNESCAPED_UNICODE));
        fflush($fp);
        flock($fp, LOCK_UN);
        fclose($fp);
        return;
    }

    $recent = array_values(array_filter((array) ($state['recent'] ?? []), 'is_string'));
    rewind($fp);
    ftruncate($fp, 0);
    fwrite($fp, json_encode($state, JSON_UNESCAPED_UNICODE));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);

    $post = ai_post_generate();
    if ($post === null) {
        $post = ai_post_pick_local($recent);
    }

    try {
        db()->prepare('INSERT INTO posts (user_id, author_name, topic, content, likes, status, created_at)
                       VALUES (0, ?, ?, ?, 0, 1, ?)')
            ->execute([$cfg['bot'], $post['topic'], $post['text'], date('Y-m-d H:i:s')]);
    } catch (Throwable $e) {
        error_log('[zhangyi] AI 发帖失败：' . $e->getMessage());
        return;
    }

    // 记录最近文本，避免短期重复
    $fp = @fopen($file, 'c+');
    if ($fp && flock($fp, LOCK_EX)) {
        $state = json_decode((string) stream_get_contents($fp), true) ?: [];
        $recent = array_values(array_filter((array) ($state['recent'] ?? []), 'is_string'));
        array_unshift($recent, substr(md5($post['text']), 0, 12));
        $state['recent']    = array_slice(array_unique($recent), 0, 12);
        $state['last_post'] = time();
        $state['last_text'] = $post['text'];
        rewind($fp);
        ftruncate($fp, 0);
        fwrite($fp, json_encode($state, JSON_UNESCAPED_UNICODE));
        fflush($fp);
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}

/** 页面响应结束后再跑，不占访客等待时间 */
function ai_post_shutdown(): void
{
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }
    try {
        ai_post_tick();
    } catch (Throwable $e) {
        error_log('[zhangyi] ai_post_tick：' . $e->getMessage());
    }
}
