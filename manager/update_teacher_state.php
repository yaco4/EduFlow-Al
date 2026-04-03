<?php
header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once 'db_config.php';

$teacher_id = $_POST['tea_id'] ?? null;
if (!$teacher_id || !is_numeric($teacher_id)) {
    echo json_encode(['success' => false, 'message' => '缺少或無效的老師 ID'], JSON_UNESCAPED_UNICODE);
    exit;
}

// 查詢目前狀態
$sql = "SELECT tea_state FROM teacher WHERE tea_id = ?";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    echo json_encode(['success' => false, 'message' => '查詢錯誤：' . $conn->error], JSON_UNESCAPED_UNICODE);
    exit;
}

$stmt->bind_param('i', $teacher_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => '查無此老師'], JSON_UNESCAPED_UNICODE);
    exit;
}

$row = $result->fetch_assoc();
$current_state = (int)$row['tea_state'];

// 切換狀態（0→1 停用，1→0 啟用）
$new_state = $current_state === 0 ? 1 : 0;
$today = date('Y-m-d');

// 根據狀態更新離職日期
if ($new_state === 1) {
    // 停用 → 設定離職日期
    $update_sql = "UPDATE teacher SET tea_state = 1, tea_resignation_date = ? WHERE tea_id = ?";
    $stmt2 = $conn->prepare($update_sql);
    $stmt2->bind_param('si', $today, $teacher_id);
} else {
    // 啟用 → 清空離職日期
    $update_sql = "UPDATE teacher SET tea_state = 0, tea_resignation_date = NULL WHERE tea_id = ?";
    $stmt2 = $conn->prepare($update_sql);
    $stmt2->bind_param('i', $teacher_id);
}

// 執行更新
if ($stmt2->execute()) {
    echo json_encode([
        'success' => true,
        'message' => '狀態已切換',
        'new_state' => $new_state
    ], JSON_UNESCAPED_UNICODE);
} else {
    echo json_encode(['success' => false, 'message' => '更新失敗：' . $stmt2->error], JSON_UNESCAPED_UNICODE);
}

// 關閉連線
$stmt->close();
$stmt2->close();
$conn->close();
?>
