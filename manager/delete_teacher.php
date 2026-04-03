<?php 
header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once 'db_config.php';

$teacher_id = $_POST['tea_id'] ?? null;
if (!$teacher_id) {
    echo json_encode(['success' => false, 'message' => '缺少教師ID'], JSON_UNESCAPED_UNICODE);
    exit;
}

$stmt = $conn->prepare("DELETE FROM teacher WHERE tea_id = ?");
$stmt->bind_param("i", $teacher_id);

if ($stmt->execute()) {
    echo json_encode(['success' => true, 'message' => '✅ 老師已刪除'], JSON_UNESCAPED_UNICODE);
} else {
    echo json_encode(['success' => false, 'message' => '刪除失敗：' . $stmt->error], JSON_UNESCAPED_UNICODE);
}

$stmt->close();
$conn->close();
?>
