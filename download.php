<?php
/**
 * 图集下载：单张原图 / 分类压缩包。
 *   download.php?f=portrait/p01.jpg&name=张译-写真-01
 *   download.php?zip=stills|portrait|event|bts|all
 * 只允许下载图集目录内的 jpg/png/webp 与预设压缩包，路径做过归属校验。
 */
declare(strict_types=1);

$root = realpath(__DIR__ . '/assets/img/gallery');
if ($root === false) {
    http_response_code(404);
    exit('not found');
}

function send_file(string $path, string $name, string $mime): void
{
    $ascii = preg_replace('/[^\x20-\x7e]/', '_', $name);
    if ($ascii === '' || $ascii === null) {
        $ascii = 'gallery';
    }
    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name));
    header('Content-Length: ' . (string) filesize($path));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=0, must-revalidate');
    readfile($path);
    exit;
}

$zipKey = isset($_GET['zip']) ? strtolower(trim((string) $_GET['zip'])) : '';
if ($zipKey !== '') {
    $allowed = ['all', 'portrait', 'stills', 'event', 'bts'];
    if (!in_array($zipKey, $allowed, true)) {
        http_response_code(404);
        exit('not found');
    }
    $path = $root . '/' . $zipKey . '.zip';
    if (!is_file($path)) {
        http_response_code(404);
        exit('not found');
    }
    $label = [
        'all'      => '全部',
        'portrait' => '写真',
        'stills'   => '剧照',
        'event'    => '活动红毯',
        'bts'      => '幕后路演',
    ][$zipKey];
    send_file($path, '张译图集-' . $label . '.zip', 'application/zip');
}

$rel = isset($_GET['f']) ? (string) $_GET['f'] : '';
if ($rel === '') {
    http_response_code(400);
    exit('missing file');
}

$target = realpath($root . '/' . ltrim($rel, '/'));
if ($target === false || !is_file($target)) {
    http_response_code(404);
    exit('not found');
}
if (strpos($target, $root . DIRECTORY_SEPARATOR) !== 0) {
    http_response_code(403);
    exit('forbidden');
}

$ext = strtolower(pathinfo($target, PATHINFO_EXTENSION));
$mimes = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
if (!isset($mimes[$ext])) {
    http_response_code(403);
    exit('forbidden');
}

$name = isset($_GET['name']) ? trim((string) $_GET['name']) : '';
$name = preg_replace('/[\\\\\\/:*?"<>|\r\n\t]+/u', '', $name);
$name = is_string($name) ? trim($name) : '';
if ($name === '' || mb_strlen($name, 'UTF-8') > 60) {
    $name = '张译图集-' . pathinfo($target, PATHINFO_FILENAME);
}
if (!preg_match('/\.' . $ext . '$/i', $name)) {
    $name .= '.' . $ext;
}

send_file($target, $name, $mimes[$ext]);
