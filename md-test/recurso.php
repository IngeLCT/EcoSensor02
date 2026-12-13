<?php
$files = [
    'png' => ['mime.png', 'image/png'],
    'mp4' => ['clip.mp4', 'video/mp4'],
];
$key = $_GET['tipo'] ?? '';
if (!is_string($key) || !isset($files[$key])) {
    http_response_code(404);
    exit;
}
[$name, $type] = $files[$key];
$path = __DIR__ . '/media/' . $name;
$size = filesize($path);
$start = 0;
$end = $size - 1;
header("Content-Type: $type");
header('X-Content-Type-Options: nosniff');
if ($key === 'mp4') {
    header('Accept-Ranges: bytes');
    $range = $_SERVER['HTTP_RANGE'] ?? '';
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $range !== '') {
        if (preg_match('/^bytes=(\d*)-(\d*)$/iD', trim($range), $m)) {
            if ($m[1] === '') {
                $start = max(0, $size - (int)$m[2]);
            } else {
                $start = (int)$m[1];
                if ($m[2] !== '') {
                    $end = min($end, (int)$m[2]);
                }
            }
        } else {
            $start = $size;
        }
        if ($start > $end) {
            http_response_code(416);
            header("Content-Range: bytes */$size");
            header('Content-Length: 0');
            exit;
        }
        http_response_code(206);
        header("Content-Range: bytes $start-$end/$size");
    }
}
$length = $end - $start + 1;
header("Content-Length: $length");
if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') {
    $stream = fopen($path, 'rb');
    fseek($stream, $start);
    echo fread($stream, $length);
    fclose($stream);
}
