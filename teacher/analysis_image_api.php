<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
date_default_timezone_set('Asia/Taipei');

if (session_status() === PHP_SESSION_NONE) session_start();

@ini_set('display_errors', '0');
@ini_set('log_errors', '1');
@ini_set('error_log', __DIR__ . '/php-error.log');

function jsonOut(array $arr, int $code = 200): void {
  http_response_code($code);
  echo json_encode($arr, JSON_UNESCAPED_UNICODE);
  exit;
}

$teacherId = (int)($_SESSION['teacher_id'] ?? 0);
if ($teacherId <= 0) jsonOut(['success'=>false,'message'=>'未登入'], 401);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  jsonOut(['success'=>false,'message'=>'Method not allowed'], 405);
}

$courseId = (int)($_POST['course_id'] ?? 0);
if ($courseId <= 0) jsonOut(['success'=>false,'message'=>'缺少 course_id'], 400);

if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
  jsonOut(['success'=>false,'message'=>'缺少檔案'], 400);
}

$f = $_FILES['file'];

if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
  jsonOut(['success'=>false,'message'=>'上傳失敗（error=' . (int)$f['error'] . '）'], 400);
}

$maxSize = 10 * 1024 * 1024; // 10MB
$size = (int)($f['size'] ?? 0);
if ($size <= 0 || $size > $maxSize) jsonOut(['success'=>false,'message'=>'檔案大小不符合限制'], 400);

$name = (string)($f['name'] ?? '');
$ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
$allowed = ['jpg','jpeg','png','webp','gif'];
if (!in_array($ext, $allowed, true)) jsonOut(['success'=>false,'message'=>'不支援的圖片格式'], 400);

$tmp = (string)($f['tmp_name'] ?? '');
if (!is_uploaded_file($tmp)) jsonOut(['success'=>false,'message'=>'非法上傳來源'], 400);

/**
 * 存放位置：uploads/analysis/teacher_{id}/course_{courseId}/
 * 注意：回傳「相對路徑」，直接可被 <img src="..."> 使用
 */
$baseDir = __DIR__ . "/uploads/analysis/teacher_{$teacherId}/course_{$courseId}/";
if (!is_dir($baseDir)) @mkdir($baseDir, 0777, true);

$filename = 'ai_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
$targetFs = $baseDir . $filename;

// 相對路徑（給前端/授課紀錄存 DB 用）
$targetRel = "uploads/analysis/teacher_{$teacherId}/course_{$courseId}/" . $filename;

if (!move_uploaded_file($tmp, $targetFs)) {
  jsonOut(['success'=>false,'message'=>'儲存圖片失敗'], 500);
}

jsonOut([
  'success' => true,
  'path' => $targetRel
]);
