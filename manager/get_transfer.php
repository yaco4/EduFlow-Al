<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');

require_once('db_connect.php');
$mysqli = $conn;
if ($mysqli->connect_errno) {
    http_response_code(500);
    echo json_encode(["error" => "連線失敗: " . $mysqli->connect_error]);
    exit;
}
$mysqli->set_charset("utf8");

// 用 IFNULL 確保 tra_inquiry_number 不會是 NULL
$sql = "SELECT 
    IFNULL(tra_inquiry_number, '') AS tra_inquiry_number,
    tra_time,
    tra_member_id,
    tra_name,
    tra_amount,
    tra_transaction_date
FROM transfer
ORDER BY tra_time DESC
LIMIT 100";

$result = $mysqli->query($sql);
if (!$result) {
    http_response_code(500);
    echo json_encode(["error" => "查詢錯誤: " . $mysqli->error]);
    exit;
}

$data = [];
while ($row = $result->fetch_assoc()) {
    $data[] = $row;
}

echo json_encode($data);

$mysqli->close();
