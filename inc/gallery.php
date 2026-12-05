<?php
/**
 * 图集数据读取：assets/img/gallery/index.json 由构建脚本生成，
 * 图片与缩略图同目录存放，页面、接口、下载脚本共用这一份清单。
 */
declare(strict_types=1);

function gallery_data(): array
{
    static $cache = null;
    if (is_array($cache)) {
        return $cache;
    }
    $file = __DIR__ . '/../assets/img/gallery/index.json';
    $raw  = is_file($file) ? file_get_contents($file) : '';
    $data = $raw !== '' ? json_decode($raw, true) : null;
    $cache = is_array($data) && isset($data['cats']) ? $data : ['cats' => []];
    return $cache;
}

function gallery_total(): int
{
    $n = 0;
    foreach (gallery_data()['cats'] as $c) {
        $n += count($c['items'] ?? []);
    }
    return $n;
}

/** 取某个分类的下标序号，用于文件名：张译-写真-03 */
function gallery_no(string $catKey, int $index): string
{
    static $map = null;
    if ($map === null) {
        $map = [];
        foreach (gallery_data()['cats'] as $c) {
            $map[$c['key']] = $c['label'];
        }
    }
    $label = preg_replace('#\s*[·/].*$#u', '', $map[$catKey] ?? '图集');
    return '张译-' . trim((string) $label) . '-' . str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT);
}
