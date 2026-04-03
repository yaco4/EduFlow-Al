<?php
// revert_order_status.php
header('Content-Type: text/plain; charset=utf-8');

// 載入資料庫連線與共用寄信程式
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/order_mailer.php';

// 設定連線編碼
$conn->set_charset("utf8mb4");

// 僅允許 POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo 'method not allowed';
    exit;
}

// 取得訂單編號
$orderId = $_POST['order_id'] ?? '';
if (!$orderId) {
    http_response_code(400);
    echo '缺少訂單編號';
    exit;
}

// 收回：改回未審核
// 若之後想同時清空退回原因，可改成：
//   SET mem_result = 0, mem_ord_note = NULL
$stmt = $conn->prepare("
    UPDATE member_order_records
    SET mem_result = 0
    WHERE mem_ord_id = ?
");
if (!$stmt) {
    http_response_code(500);
    echo '資料庫錯誤：' . $conn->error;
    exit;
}

$stmt->bind_param("s", $orderId);

if ($stmt->execute()) {
    // 寄「審核收回」通知信（失敗只記 log，不影響 API 回應）
    sendOrderEmail($orderId, '審核收回');
    echo 'ok';
} else {
    http_response_code(500);
    echo '更新失敗：' . $conn->error;
}

$stmt->close();
$conn->close();
