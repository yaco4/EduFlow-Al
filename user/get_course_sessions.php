<?php
// 取得指定課程的所有堃次主題與內容
header('Content-Type: application/json; charset=utf-8');
if (!isset($_GET['cour_id']) || !is_numeric($_GET['cour_id'])) {
    echo json_encode(["error" => "缺少或錯誤的 cour_id 參數"]); exit;
}
$cid = intval($_GET['cour_id']);
require_once __DIR__ . '/db_connect.php';
$sql = "SELECT cour_sess_id, cour_id, cour_sess_session_number, cour_sess_topic, cour_sess_content FROM course_sessions WHERE cour_id=? ORDER BY cour_sess_session_number ASC";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    echo json_encode(["error" => "SQL 錯誤: " . $conn->error]); exit;
}
$stmt->bind_param('i', $cid);
if (!$stmt->execute()) {
    echo json_encode(["error" => "查詢失敗: " . $stmt->error]); exit;
}
$res = $stmt->get_result();
$rows = [];
while ($row = $res->fetch_assoc()) {
    $rows[] = $row;
}
$stmt->close();
if (empty($rows)) {
    echo json_encode(["empty" => true, "msg" => "查無課程堂次資料"]);
    exit;
}
echo json_encode($rows, JSON_UNESCAPED_UNICODE);