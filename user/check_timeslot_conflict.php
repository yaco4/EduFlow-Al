<?php
/**
 * 檢查時段衝突
 * 規則：同一時段（相同日期+相同時間範圍）只能購買一門課程
 * 即：同課程不同時段可購買，但同時段不同課程或同課程都不能購買
 */
header('Content-Type: application/json; charset=utf-8');

$mem_id = isset($_GET['mem_id']) ? intval($_GET['mem_id']) : 0;
$course_ti_date = isset($_GET['course_ti_date']) ? trim($_GET['course_ti_date']) : '';
$course_ti_start_time = isset($_GET['course_ti_start_time']) ? trim($_GET['course_ti_start_time']) : '';
$course_ti_end_time = isset($_GET['course_ti_end_time']) ? trim($_GET['course_ti_end_time']) : '';
$cour_id = isset($_GET['cour_id']) ? intval($_GET['cour_id']) : 0;

if ($mem_id <= 0 || empty($course_ti_date) || empty($course_ti_start_time) || empty($course_ti_end_time)) {
  echo json_encode([
    'conflict' => false,
    'reason' => '參數不完整',
    'debug' => [
      'mem_id' => $mem_id,
      'course_ti_date' => $course_ti_date,
      'course_ti_start_time' => $course_ti_start_time,
      'course_ti_end_time' => $course_ti_end_time
    ]
  ]);
  exit;
}

try {
  $conn = new mysqli('localhost', 'root', '', 'teachdb');
  $conn->set_charset('utf8mb4');
  if ($conn->connect_error) throw new Exception('資料庫連線失敗');

  // 檢查邏輯：
  // 1. 先確認這個時段確實存在於資料庫中
  // 2. 檢查該會員是否已在此時段購買任何課程（包含不同課程）
  
  // 首先驗證傳入的時段是否有效
  $validateStmt = $conn->prepare("
    SELECT COUNT(*) as cnt FROM course_time 
    WHERE course_ti_date = ? 
      AND course_ti_start_time = ? 
      AND course_ti_end_time = ?
  ");
  $validateStmt->bind_param('sss', $course_ti_date, $course_ti_start_time, $course_ti_end_time);
  $validateStmt->execute();
  $validateResult = $validateStmt->get_result();
  $validateRow = $validateResult->fetch_assoc();
  $validateStmt->close();

  // 如果該時段根本不存在，說明資料有問題，但不該阻擋
  if (intval($validateRow['cnt']) === 0) {
    echo json_encode([
      'conflict' => false,
      'reason' => '時段資訊異常，請重新選擇'
    ]);
    $conn->close();
    exit;
  }

  // 檢查該會員在此時段是否已購買任何課程
  // 排除當前正在購買的課程（cour_id）
  $stmt = $conn->prepare("
    SELECT DISTINCT
      c.cour_name,
      c.cour_id,
      ct.course_ti_date,
      ct.course_ti_start_time,
      ct.course_ti_end_time
    FROM member_course mc
    INNER JOIN course c ON mc.cour_id = c.cour_id
    INNER JOIN course_time ct ON c.cour_id = ct.cour_id
    WHERE mc.mem_id = ?
      AND ct.course_ti_date = ?
      AND ct.course_ti_start_time = ?
      AND ct.course_ti_end_time = ?
      AND c.cour_id != ?
  ");
  
  $stmt->bind_param('isssi', $mem_id, $course_ti_date, $course_ti_start_time, $course_ti_end_time, $cour_id);
  $stmt->execute();
  $result = $stmt->get_result();
  $conflicts = [];
  
  while ($row = $result->fetch_assoc()) {
    $conflicts[] = [
      'cour_id' => $row['cour_id'],
      'cour_name' => $row['cour_name'],
      'course_ti_date' => $row['course_ti_date'],
      'course_ti_start_time' => $row['course_ti_start_time'],
      'course_ti_end_time' => $row['course_ti_end_time']
    ];
  }
  $stmt->close();

  if (count($conflicts) > 0) {
    $conflictCourse = $conflicts[0];
    $dateFormatted = date('Y/m/d', strtotime($conflictCourse['course_ti_date']));
    $timeFormatted = substr($conflictCourse['course_ti_start_time'], 0, 5) . '-' . substr($conflictCourse['course_ti_end_time'], 0, 5);
    
    // 取得當前要購買的課程名稱
    $currentStmt = $conn->prepare("SELECT cour_name FROM course WHERE cour_id = ?");
    $currentStmt->bind_param('i', $cour_id);
    $currentStmt->execute();
    $currentResult = $currentStmt->get_result();
    $currentCourseName = $currentResult->fetch_assoc()['cour_name'] ?? '此課程';
    $currentStmt->close();
    
    echo json_encode([
      'conflict' => true,
      'reason' => "❌ 違反購買規則：同時段不可購買不同課程\n\n您想購買：「{$currentCourseName}」\n時段：{$dateFormatted} {$timeFormatted}\n\n但此時段已購買：「{$conflictCourse['cour_name']}」\n\n⚠️ 系統不允許在相同時段購買不同課程，避免課程衝突。\n\n💡 提示：您可以選擇「{$currentCourseName}」的其他時段購買。",
      'conflicts' => $conflicts
    ]);
  } else {
    echo json_encode([
      'conflict' => false,
      'reason' => '無衝突'
    ]);
  }

  $conn->close();
} catch (Exception $e) {
  echo json_encode([
    'conflict' => false,
    'reason' => '伺服器錯誤',
    'error' => $e->getMessage()
  ]);
}