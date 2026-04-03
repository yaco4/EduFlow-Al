<?php
// get_series_anchor.php
header('Content-Type: application/json; charset=utf-8');
date_default_timezone_set('Asia/Taipei');

$cid = isset($_GET['cour_id']) ? intval($_GET['cour_id']) : 0;
$st  = isset($_GET['start_time']) ? $_GET['start_time'] : '';
$et  = isset($_GET['end_time'])   ? $_GET['end_time']   : '';

function norm_time($t){
  $t = trim((string)$t);
  if (preg_match('/^\d{2}:\d{2}$/',$t)) return $t.':00';
  if (preg_match('/^\d{2}:\d{2}:\d{2}$/',$t)) return $t;
  return null;
}

$st = norm_time($st);
$et = norm_time($et);

if ($cid<=0 || !$st || !$et) {
  echo json_encode(['success'=>false,'message'=>'缺少必要參數']); exit;
}

require_once('db_connect.php');
$mysqli = $conn;
$mysqli->set_charset("utf8mb4");
if ($mysqli->connect_error) { echo json_encode(['success'=>false,'message'=>'資料庫連線失敗']); exit; }

$sql = "SELECT MIN(course_ti_date) AS first_date, COUNT(*) AS total
        FROM course_time
        WHERE cour_id=? AND course_ti_start_time=? AND course_ti_end_time=?";
$stmt = $mysqli->prepare($sql);
$stmt->bind_param('iss', $cid, $st, $et);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();

echo json_encode([
  'success'=>true,
  'data'=>[
    'first_date' => $row['first_date'] ?? null,
    'total'      => intval($row['total'] ?? 0)
  ]
]);
