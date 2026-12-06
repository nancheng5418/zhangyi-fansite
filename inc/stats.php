<?php
/**
 * 站点访问统计：按天累计 PHP 请求次数。
 * 只记一行/天，写入是一条 INSERT ... ON DUPLICATE KEY UPDATE，开销很小。
 */

function stats_hit(): void
{
    try {
        db()->prepare('INSERT INTO site_stats (day, hits) VALUES (CURDATE(), 1)
                       ON DUPLICATE KEY UPDATE hits = hits + 1')->execute();
    } catch (Throwable $e) {
        // 统计失败不影响页面
    }
}

/** 某天请求数，格式 Y-m-d；默认今天 */
function stats_day(?string $day = null): int
{
    $day = $day ?: date('Y-m-d');
    try {
        $st = db()->prepare('SELECT hits FROM site_stats WHERE day = ?');
        $st->execute([$day]);
        return (int) $st->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

function stats_total(): int
{
    try {
        return (int) db()->query('SELECT COALESCE(SUM(hits), 0) FROM site_stats')->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

/** 最近 N 天（含今天），返回 [ ['day'=>'2026-12-07','label'=>'12-07','hits'=>123], ... ] 从早到晚 */
function stats_last_days(int $days = 7): array
{
    $days = max(1, min(31, $days));
    $out  = [];
    $map  = [];
    try {
        $from = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
        $st   = db()->prepare('SELECT day, hits FROM site_stats WHERE day >= ? ORDER BY day ASC');
        $st->execute([$from]);
        foreach ($st->fetchAll() as $r) {
            $map[(string) $r['day']] = (int) $r['hits'];
        }
    } catch (Throwable $e) {
        $map = [];
    }
    for ($i = $days - 1; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime('-' . $i . ' days'));
        $out[] = ['day' => $d, 'label' => date('m-d', strtotime($d)), 'hits' => $map[$d] ?? 0];
    }
    return $out;
}
