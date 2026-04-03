<?php 
header('Content-Type: application/json; charset=utf-8');
require_once 'db_config.php';

$member_id = $_POST['mem_id'] ?? null;
if (!$member_id) {
    echo json_encode(['success' => false, 'message' => '缺少會員 ID']);
    exit;
}

// 查詢目前狀態
$sql_get = "SELECT mem_state FROM member WHERE mem_id = ?";
$stmt_get = $conn->prepare($sql_get);
if (!$stmt_get) {
    echo json_encode(['success' => false, 'message' => '資料庫錯誤']);
    exit;
}
$stmt_get->bind_param('i', $member_id);
$stmt_get->execute();
$result = $stmt_get->get_result();
$current = $result->fetch_assoc();

if (!$current) {
    echo json_encode(['success' => false, 'message' => '會員不存在']);
    exit;
}

$new_state = $current['mem_state'] == 0 ? 1 : 0;

$sql = "UPDATE member SET mem_state = ? WHERE mem_id = ?";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    echo json_encode(['success' => false, 'message' => '資料庫錯誤']);
    exit;
}
$stmt->bind_param('ii', $new_state, $member_id);

if ($stmt->execute()) {
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'message' => '更新失敗']);
}

$stmt->close();
$stmt_get->close();
$conn->close();
?>

