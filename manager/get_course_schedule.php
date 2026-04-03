
<?php
// get_course_schedule.php
ini_set('display_errors', 1);
error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
date_default_timezone_set('Asia/Taipei');

require_once('db_connect.php');
$mysqli = $conn;
$mysqli->set_charset("utf8mb4");
if ($mysqli->connect_error) { echo json_encode(['success'=>false,'message'=>'資料庫連線失敗']); exit; }

$cour_id = isset($_GET['cour_id']) ? (int)$_GET['cour_id'] : 0;

// 加入 tea_id, pla_id
$sql = "SELECT ct.course_ti_id, ct.cour_id, c.cour_name,
         ct.course_ti_date, ct.course_ti_start_time, ct.course_ti_end_time,
         ct.tea_id, ct.pla_id
  FROM course_time ct
  JOIN course c ON c.cour_id = ct.cour_id";
$params = []; $types  = "";
if ($cour_id > 0) { $sql .= " WHERE ct.cour_id = ?"; $types .= "i"; $params[] = $cour_id; }
$sql .= " ORDER BY ct.course_ti_date ASC, ct.course_ti_start_time ASC";

$stmt = $mysqli->prepare($sql);
if (!$stmt) { echo json_encode(['success'=>false,'message'=>'SQL 準備失敗：'.$mysqli->error]); exit; }
if (!empty($params)) $stmt->bind_param($types, ...$params);
$stmt->execute();
$res = $stmt->get_result();

$sessions = [];
while ($row = $res->fetch_assoc()) {
  $sessions[] = [
    'course_ti_id'        => (int)$row['course_ti_id'],
    'cour_id'             => (int)$row['cour_id'],
    'cour_name'           => $row['cour_name'],
    'course_ti_date'      => $row['course_ti_date'],
    'course_ti_start_time'=> $row['course_ti_start_time'],
    'course_ti_end_time'  => $row['course_ti_end_time'],
    'tea_id'              => isset($row['tea_id']) ? (int)$row['tea_id'] : null,
    'pla_id'              => isset($row['pla_id']) ? (int)$row['pla_id'] : null,
  ];
}
echo json_encode(['success'=>true, 'sessions'=>$sessions], JSON_UNESCAPED_UNICODE);
