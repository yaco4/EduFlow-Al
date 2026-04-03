<?php
require_once __DIR__ . '/config.php';

/* 安全圖片代理：有檔回檔，沒有回 default.jpg，永遠 200 */
$baseDir = APP_ROOT_PATH . '/images/';
$default = $baseDir . 'default1.jpg';

$fname = basename($_GET['f'] ?? '');
$path  = $fname ? realpath($baseDir . $fname) : false;

if (!$path || strpos($path, realpath($baseDir)) !== 0 || !is_file($path)) {
  $path = $default;
}

$mime = function_exists('mime_content_type') ? mime_content_type($path) : 'image/jpeg';
header('Content-Type: ' . $mime);
header('Cache-Control: public, max-age=86400');
readfile($path);
exit;
