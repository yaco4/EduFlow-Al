<?php
header('Content-Type: text/plain; charset=utf-8');

require_once 'db_connect.php';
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

// 共用通知函式（與 update_order_status.php 同一套邏輯）
function notifyOrder(string $orderId, string $action): void
{
    $scheme   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host     = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['REQUEST_URI'] ?? '')), '/');
    $url      = $scheme . '://' . $host . $basePath . '/send_order_email.php';

    $postFields = http_build_query([
        'order_id' => $orderId,
        'action'   => $action,
    ], '', '&');

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $postFields);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

    $result   = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err      = curl_error($ch);
    curl_close($ch);

    if ($err || $httpCode < 200 || $httpCode >= 300 || trim((string)$result) !== 'ok') {
        error_log("notifyOrder(刪除) 失敗：order_id={$orderId}, action={$action}, http={$httpCode}, err={$err}, resp={$result}");
    } else {
        error_log("notifyOrder(刪除) 成功：order_id={$orderId}, action={$action}");
    }
}

$stmt = $conn->prepare("
    UPDATE member_order_records 
    SET deleted_at = NOW(),
        mem_result = 3
    WHERE mem_ord_id = ?
");
$stmt->bind_param("s", $orderId);

if ($stmt->execute()) {
    // 刪除 → 通知
    notifyOrder($orderId, '訂單刪除');
    echo "ok";
} else {
    http_response_code(500);
    echo "刪除失敗：" . $conn->error;
}

$stmt->close();
$conn->close();
