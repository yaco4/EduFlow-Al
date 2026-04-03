<?php
require_once __DIR__ . '/db_connect.php';

$orderId = $_GET['orderId'] ?? '';

if (!$orderId) {
    echo "0"; // 預設不是 LINE Pay
    exit;
}

// 擷取原始訂單 ID（排除時間戳）
$originalOrderId = explode('_', $orderId)[0];

// 查詢付款方式與付款狀態
$sql = "SELECT mem_ord_payment, mem_ord_state FROM member_order_records WHERE mem_ord_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $originalOrderId);
$stmt->execute();
$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    $paymentMethod = $row['mem_ord_payment'];
    $payState = $row['mem_ord_state'];

    // 假設：LINE Pay 是 3，付款完成狀態為 0
    if ((int)$paymentMethod === 3 && (int)$payState === 0) {
        echo "1"; // 是 LINE Pay 且已付款
        exit;
    }
}

echo "0"; // 非 LINE Pay 或尚未付款
