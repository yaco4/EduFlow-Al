<?php
// update_order_status.php
header('Content-Type: text/plain; charset=utf-8');

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/order_mailer.php';

$conn->set_charset("utf8mb4");

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo 'method not allowed';
    exit;
}

$orderId = $_POST['order_id'] ?? '';
if (!$orderId) {
    http_response_code(400);
    echo "缺少訂單編號";
    exit;
}

// 設為審核通過 + 記錄時間
$stmt = $conn->prepare("
    UPDATE member_order_records
    SET mem_result = 1,
        mem_ord_approved_at = NOW()
    WHERE mem_ord_id = ?
");
$stmt->bind_param("s", $orderId);

if ($stmt->execute()) {
    // 寄「審核通過」通知信（失敗不影響狀態）
    sendOrderEmail($orderId, '審核通過');
    echo "ok";
} else {
    http_response_code(500);
    echo "更新失敗：" . $conn->error;
}

$stmt->close();
$conn->close();
