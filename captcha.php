<?php
/**
 * 图形验证码（SVG，不依赖 GD 扩展）
 * 用法：<img src="captcha.php?scope=email">
 */

declare(strict_types=1);

require __DIR__ . '/inc/bootstrap.php';

$scope = (string) ($_GET['scope'] ?? 'default');
$scope = preg_match('/^[a-z_]{1,20}$/', $scope) ? $scope : 'default';
$code = captcha_generate($scope);

header('Content-Type: image/svg+xml; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

$w = 132;
$h = 44;
$chars = str_split($code);
$alphabetColors = ['#d8c28a', '#c8a245', '#e6ddc9', '#b9a06a'];

$svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $w . '" height="' . $h . '" viewBox="0 0 ' . $w . ' ' . $h . '">';
$svg .= '<rect width="100%" height="100%" fill="#111114"/>';

/* 细干扰线 */
for ($i = 0; $i < 5; $i++) {
    $x1 = random_int(0, 20);
    $y1 = random_int(4, $h - 4);
    $x2 = random_int($w - 20, $w);
    $y2 = random_int(4, $h - 4);
    $opacity = number_format(random_int(8, 22) / 100, 2, '.', '');
    $svg .= '<line x1="' . $x1 . '" y1="' . $y1 . '" x2="' . $x2 . '" y2="' . $y2 . '" stroke="#c8a245" stroke-width="1" opacity="' . $opacity . '"/>';
}

/* 噪点 */
for ($i = 0; $i < 34; $i++) {
    $x = random_int(0, $w);
    $y = random_int(0, $h);
    $r = number_format(random_int(5, 12) / 10, 1, '.', '');
    $svg .= '<circle cx="' . $x . '" cy="' . $y . '" r="' . $r . '" fill="#6f6a5a" opacity="0.16"/>';
}

/* 字符 */
$x = 12;
foreach ($chars as $idx => $ch) {
    $y = random_int(27, 34);
    $angle = random_int(-16, 16);
    $color = $alphabetColors[$idx % count($alphabetColors)];
    $size = random_int(22, 25);
    $svg .= '<text x="' . $x . '" y="' . $y . '" font-family="DejaVu Sans, Arial, Helvetica, sans-serif" font-size="' . $size . '" font-weight="700" fill="' . $color . '" transform="rotate(' . $angle . ' ' . $x . ' ' . $y . ')">' . e($ch) . '</text>';
    $x += random_int(27, 31);
}

$svg .= '</svg>';
echo $svg;
