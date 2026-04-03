<?php
/**
 * add_course_session.php
 * 新增一系列課程時段
 * ✔ 統一 JSON 輸入
 * ✔ 永遠只回 JSON
 * ✔ 不會 Undefined variable
 */

declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
date_default_timezone_set('Asia/Taipei');

/* ===== 關閉錯誤輸出（避免破壞 JSON）===== */
ini_set('display_errors', '0');
error_reporting(E_ALL);

/* ===== DB ===== */
require_once __DIR__ . '/db_connect.php';
$mysqli = $conn;
$mysqli->set_charset('utf8mb4');

/* ===== 只允許 POST ===== */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  echo json_encode(['success' => false, 'message' => 'Method not allowed'], JSON_UNESCAPED_UNICODE);
  exit;
}

/* ===== 解析 payload（JSON / form-data 皆支援）===== */
$payload = [];
$ct = $_SERVER['CONTENT_TYPE'] ?? '';

if (stripos($ct, 'application/json') !== false) {
  $raw = file_get_contents('php://input');
  $payload = json_decode($raw, true);
  if (!is_array($payload)) $payload = [];
} else {
  $payload = $_POST;
}

/* ===== 必填參數 ===== */
$cour_id     = isset($payload['cour_id']) ? (int)$payload['cour_id'] : 0;
$start_date  = trim($payload['start_date'] ?? '');

if ($cour_id <= 0 || !$start_date) {
  echo json_encode(['success' => false, 'message' => '缺少必要參數 cour_id / start_date'], JSON_UNESCAPED_UNICODE);
  exit;
}

/* ===== 其他參數 ===== */
$repeat_mode = $payload['repeat_mode'] ?? 'none';
$end_type    = $payload['end_type'] ?? 'db_total';
$end_count   = isset($payload['end_count']) ? (int)$payload['end_count'] : null;
$end_until   = $payload['end_until'] ?? null;

/* ===== 老師 / 地點（允許為 NULL）===== */
$tea_id = isset($payload['tea_id']) ? (int)$payload['tea_id'] : null;
$pla_id = isset($payload['pla_id']) ? (int)$payload['pla_id'] : null;

/* ===== 時間處理 ===== */
$normTime = function (?string $t): ?string {
  if (!$t) return null;
  if (preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $t)) {
    return strlen($t) === 5 ? $t . ':00' : $t;
  }
  return null;
};

$use_start = $normTime($payload['start_time'] ?? '');
$use_end   = $normTime($payload['end_time'] ?? '');

if (!$use_start || !$use_end) {
  echo json_encode(['success' => false, 'message' => '開始 / 結束時間格式錯誤'], JSON_UNESCAPED_UNICODE);
  exit;
}

/* ===== 讀取課程總堂數 ===== */
$stmt = $mysqli->prepare("SELECT cour_total_sessions FROM course WHERE cour_id = ?");
$stmt->bind_param('i', $cour_id);
$stmt->execute();
$meta = $stmt->get_result()->fetch_assoc();

if (!$meta) {
  echo json_encode(['success' => false, 'message' => '找不到課程資料'], JSON_UNESCAPED_UNICODE);
  exit;
}

$total_sessions = (int)$meta['cour_total_sessions'];

/* ===== 產生日期 ===== */
try {
  $startDT = new DateTime($start_date);
} catch (Exception $e) {
  echo json_encode(['success' => false, 'message' => '起始日期格式錯誤'], JSON_UNESCAPED_UNICODE);
  exit;
}

$dates = [];
$limit = $total_sessions;

if ($end_type === 'count' && $end_count && $end_count > 0) {
  $limit = $end_count;
} elseif ($end_type === 'until' && $end_until) {
  $limit = 9999; // until 用日期截斷
}

$cur = clone $startDT;
while (count($dates) < $limit) {
  if ($end_type === 'until' && $end_until && $cur->format('Y-m-d') > $end_until) break;

  $add = false;
  switch ($repeat_mode) {
    case 'daily':
      $add = true;
      break;
    case 'weekly':
      $add = true;
      break;
    case 'weekdays':
      $w = (int)$cur->format('N');
      $add = ($w >= 1 && $w <= 5);
      break;
    case 'none':
    default:
      $add = true;
      break;
  }

  if ($add) {
    $dates[] = $cur->format('Y-m-d');
  }

  if ($repeat_mode === 'weekly') {
    $cur->modify('+1 week');
  } else {
    $cur->modify('+1 day');
  }

  if ($repeat_mode === 'none') break;
}

/* ===== 寫入 DB ===== */
$mysqli->begin_transaction();
try {
  $stmtIns = $mysqli->prepare("
    INSERT INTO course_time
      (cour_id, course_ti_date, course_ti_week, course_ti_start_time, course_ti_end_time, tea_id, pla_id)
    VALUES (?,?,?,?,?,?,?)
  ");

  $created = 0;
  foreach ($dates as $d) {
    $week = (int)(new DateTime($d))->format('N');
    $stmtIns->bind_param(
      'issssii',
      $cour_id,
      $d,
      $week,
      $use_start,
      $use_end,
      $tea_id,
      $pla_id
    );
    if ($stmtIns->execute()) {
      $created++;
    }
  }

  $mysqli->commit();
  echo json_encode(['success' => true, 'created' => $created], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
  $mysqli->rollback();
  http_response_code(500);
  echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
