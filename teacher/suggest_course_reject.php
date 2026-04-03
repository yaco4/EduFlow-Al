<?php
// 訂單退回 / 建議換課 API
header('Content-Type: text/plain; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo 'method not allowed';
    exit;
}

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/order_mailer.php';

$conn->set_charset("utf8mb4");

$orderId = $_POST['order_id'] ?? '';
$course  = trim($_POST['course'] ?? '');
$reason  = trim($_POST['reason'] ?? '');

if ($orderId === '' || $course === '' || $reason === '') {
    http_response_code(400);
    echo '缺少參數';
    exit;
}

// 組成備註內容（讓 teacher_audit 那邊也會顯示一致內容）
$note = "建議換課：{$course}\n退回原因：{$reason}";

$stmt = $conn->prepare("
    UPDATE member_order_records
    SET mem_result = 2,
        mem_ord_note = ?
    WHERE mem_ord_id = ?
");
if (!$stmt) {
    http_response_code(500);
    echo '資料庫錯誤：' . $conn->error;
    exit;
}

$stmt->bind_param("ss", $note, $orderId);

if ($stmt->execute()) {
    // 直接呼叫共用寄信函式，發送「審核退回」通知
    // 第 3、4 個參數分別為建議換課課程與退回原因
    sendOrderEmail($orderId, '審核退回', $course, $reason);
    echo 'ok';
} else {
    http_response_code(500);
    echo '更新失敗：' . $stmt->error;
}

$stmt->close();
$conn->close();
