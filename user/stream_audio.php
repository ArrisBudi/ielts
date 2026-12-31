<?php
session_start();
require_once '../includes/config.php';

if (empty($_SESSION['user_id'])) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Forbidden';
    exit;
}

$f = isset($_GET['f']) && is_string($_GET['f']) ? $_GET['f'] : null;
if ($f === null || $f === '' || strpos($f, "\0") !== false || strpos($f, '..') !== false
    || !preg_match('~^[A-Za-z0-9_-]+(/[A-Za-z0-9_.-]+)*\.(mp3|wav|ogg|m4a|webm)$~i', $f)) {
    http_response_code(404);
    exit;
}

$base = realpath(__DIR__ . '/../uploads/audio');
if ($base === false) {
    http_response_code(404);
    exit;
}

$path = realpath($base . '/' . $f);
if ($path === false || !is_file($path) || !is_readable($path)
    || strpos($path, $base . DIRECTORY_SEPARATOR) !== 0) {
    http_response_code(404);
    exit;
}

$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$mimeTypes = [
    'mp3' => 'audio/mpeg',
    'wav' => 'audio/wav',
    'ogg' => 'audio/ogg',
    'm4a' => 'audio/mp4',
    'webm' => 'audio/webm',
];
if (!isset($mimeTypes[$ext])) {
    http_response_code(404);
    exit;
}

$size = filesize($path);
if ($size === false) {
    http_response_code(404);
    exit;
}

$start = 0;
$end = $size - 1;
$status = 200;

if (!empty($_SERVER['HTTP_RANGE'])) {
    $range = trim((string)$_SERVER['HTTP_RANGE']);
    if (!preg_match('/^bytes=(\d*)-(\d*)$/i', $range, $m)
        || ($m[1] === '' && $m[2] === '')
        || $size === 0) {
        http_response_code(416);
        header('Content-Range: bytes */' . $size);
        header('Content-Length: 0');
        exit;
    }

    if ($m[1] === '') {
        $suffix = (int)$m[2];
        if ($suffix <= 0) {
            http_response_code(416);
            header('Content-Range: bytes */' . $size);
            header('Content-Length: 0');
            exit;
        }
        $start = max(0, $size - $suffix);
        $end = $size - 1;
    } else {
        $start = (int)$m[1];
        $end = $m[2] === '' ? $size - 1 : (int)$m[2];
        if ($end >= $size) {
            $end = $size - 1;
        }
    }

    if ($start < 0 || $start > $end || $start >= $size) {
        http_response_code(416);
        header('Content-Range: bytes */' . $size);
        header('Content-Length: 0');
        exit;
    }
    $status = 206;
}

$length = $size === 0 ? 0 : ($end - $start + 1);

session_write_close();

http_response_code($status);
header('Content-Type: ' . $mimeTypes[$ext]);
header('Content-Length: ' . $length);
header('Accept-Ranges: bytes');
header('Cache-Control: private, max-age=3600');
header('X-Content-Type-Options: nosniff');
if ($status === 206) {
    header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD' || $length === 0) {
    exit;
}

while (ob_get_level() > 0) {
    ob_end_clean();
}

$fp = fopen($path, 'rb');
if ($fp === false) {
    http_response_code(500);
    exit;
}

fseek($fp, $start);
$remaining = $length;
while ($remaining > 0 && !feof($fp)) {
    $chunk = fread($fp, min(65536, $remaining));
    if ($chunk === false || $chunk === '') {
        break;
    }
    echo $chunk;
    flush();
    $remaining -= strlen($chunk);
}
fclose($fp);
exit;
