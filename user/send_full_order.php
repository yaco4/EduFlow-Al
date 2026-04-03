<?php
// 顯示錯誤訊息
ini_set('display_errors', 1);
error_reporting(E_ALL);

// 取得 JSON 資料
$input = json_decode(file_get_contents('php://input'), true);

// 檢查是否有資料
if (!isset($input['orderId']) || !isset($input['action'])) {
    echo json_encode(['success' => false, 'message' => '缺少必要參數']);
    exit;
}

// 設置資料庫連線
require_once __DIR__ . '/db_connect.php';

// 防止 SQL Injection
$orderIdEscaped = $conn->real_escape_string($input['orderId']);
$action = $conn->real_escape_string($input['action']);

// 查詢訂單資料
$sql = "SELECT * FROM member_order_records WHERE mem_ord_id = '$orderIdEscaped'";
$result = $conn->query($sql);

if ($row = $result->fetch_assoc()) {
    // 準備發送資料到 Make Webhook
    $webhookUrl = 'https://hook.us2.make.com/iqtl8s5s891jfkl7pajer5zjhiojiaun';
    $ch = curl_init($webhookUrl);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($row)); // 記得發送資料
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $response = curl_exec($ch);
    curl_close($ch);

    // 回傳成功
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'message' => '查無訂單']);
}
