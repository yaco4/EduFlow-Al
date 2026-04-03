<?php
header('Content-Type: application/json; charset=utf-8');

// 連線資料庫
require_once('db_connect.php');
$mysqli = $conn;
if ($mysqli->connect_errno) {
    http_response_code(500);
    echo json_encode(['error' => '連線失敗: ' . $mysqli->connect_error], JSON_UNESCAPED_UNICODE);
    exit;
}
$mysqli->set_charset("utf8mb4");

// 查詢需要的欄位
$sql = "SELECT 
            line_tra_id, 
            line_tra_order_id, 
            line_tra_transaction_date, 
            line_tra_amount,
            line_tra_status
        FROM linepay_transactions
        ORDER BY line_tra_transaction_date DESC";

$result = $mysqli->query($sql);

if (!$result) {
    http_response_code(500);
    echo json_encode(['error' => '查詢失敗: ' . $mysqli->error], JSON_UNESCAPED_UNICODE);
    exit;
}

// 整理資料
$rows = [];
while ($row = $result->fetch_assoc()) {
    $rows[] = [
        'line_tra_id' => (int)$row['line_tra_id'],
        'line_tra_order_id' => $row['line_tra_order_id'],
        'line_tra_transaction_date' => $row['line_tra_transaction_date'],
        'line_tra_amount' => (int)$row['line_tra_amount'],
        'line_tra_status' => (strtoupper($row['line_tra_status']) === 'SUCCESS') ? '成功' : '失敗',
    ];
}

// 輸出 JSON
echo json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

$mysqli->close();
exit;
