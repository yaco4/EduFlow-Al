<?php
header('Content-Type: application/json; charset=utf-8');

$mem_id = isset($_GET['mem_id']) ? intval($_GET['mem_id']) : 0;
$cour_id = isset($_GET['cour_id']) ? intval($_GET['cour_id']) : 0;
if ($mem_id <= 0 || $cour_id <= 0) {
  echo json_encode(['allowed'=>false, 'reason'=>'缺少或無效的參數']);
  exit;
}

require_once __DIR__ . '/db_connect.php';

try {

  // 1) 檢查是否尚有未開始的時段；若所有時段都已開始則視為已開課
  // 取得最早的課程日期與開始時間
  $stmt = $conn->prepare("SELECT course_ti_date, course_ti_start_time FROM course_time WHERE cour_id=? ORDER BY course_ti_date ASC, course_ti_start_time ASC LIMIT 1");
  $stmt->bind_param('i', $cour_id);
  $stmt->execute();
  $res = $stmt->get_result();
  $row = $res->fetch_assoc();
  $stmt->close();
  $today = date('Y-m-d');
  $nowTime = date('H:i:s');
  $alreadyStarted = false;
  if ($row && !empty($row['course_ti_date'])) {
    $firstDate = $row['course_ti_date'];
    $firstStart = $row['course_ti_start_time'] ?: '00:00:00';
    // 最早時段已過 => 可能已開課，但需確認是否仍存在未來時段
    if ($firstDate < $today || ($firstDate === $today && $nowTime >= $firstStart)) {
      $alreadyStarted = true;
    }
  }
  if ($alreadyStarted) {
    // 檢查是否還有尚未開始的未來時段，若有則允許（補報名邏輯）；若無則禁止
    $stmt = $conn->prepare("SELECT COUNT(*) FROM course_time WHERE cour_id=? AND (course_ti_date > ? OR (course_ti_date = ? AND course_ti_start_time > ?))");
    $stmt->bind_param('isss', $cour_id, $today, $today, $nowTime);
    $stmt->execute();
    $stmt->bind_result($futureCnt);
    $stmt->fetch();
    $stmt->close();
    if (intval($futureCnt) === 0) {
      echo json_encode(['allowed'=>false, 'reason'=>'此課程已開課']);
      exit;
    }
  }

  // 2) 是否已購買：先查 member_course
  $stmt = $conn->prepare("SELECT COUNT(*) FROM member_course WHERE mem_id=? AND cour_id=?");
  $stmt->bind_param('ii', $mem_id, $cour_id);
  $stmt->execute();
  $stmt->bind_result($cnt);
  $stmt->fetch();
  $stmt->close();
  if (intval($cnt) > 0) {
    echo json_encode(['allowed'=>false, 'reason'=>'您已購買過此課程']);
    exit;
  }

  // 3) 再檢查 member_order_records 的 mem_ord_item JSON（通過審核的）
  $stmt = $conn->prepare("SELECT mem_ord_item FROM member_order_records WHERE mem_id=? AND (deleted_at IS NULL OR deleted_at='0000-00-00 00:00:00') AND mem_result=1");
  $stmt->bind_param('i', $mem_id);
  $stmt->execute();
  $orders = $stmt->get_result();
  while ($o = $orders->fetch_assoc()) {
    $items = json_decode($o['mem_ord_item'], true);
    if (is_array($items)) {
      foreach ($items as $it) {
        $itemCourId = $it['id'] ?? $it['cour_id'] ?? $it['course_id'] ?? null;
        if ($itemCourId && intval($itemCourId) === $cour_id) {
          echo json_encode(['allowed'=>false, 'reason'=>'您已購買過此課程']);
          $stmt->close();
          exit;
        }
      }
    }
  }
  $stmt->close();

  echo json_encode(['allowed'=>true]);
} catch (Exception $e) {
  echo json_encode(['allowed'=>false, 'reason'=>'伺服器錯誤']);
}
