<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json');

require_once('db_connect.php');
$mysqli = $conn;
if ($mysqli->connect_errno) {
    http_response_code(500);
    echo json_encode(["error" => "資料庫連線失敗: " . $mysqli->connect_error]);
    exit();
}
$mysqli->set_charset("utf8mb4");

$input = json_decode(file_get_contents('php://input'), true);
if (!$input || !is_array($input)) {
    http_response_code(400);
    echo json_encode(["error" => "資料格式錯誤"]);
    exit();
}

$successCount = 0;
$successIndexes = [];
$errors = [];

foreach ($input as $index => $record) {
    $tra_inquiry_number = $mysqli->real_escape_string($record['tra_inquiry_number'] ?? '');
    $tra_time = $mysqli->real_escape_string($record['tra_time'] ?? '');
    $tra_member_id = $mysqli->real_escape_string($record['tra_member_id'] ?? '');
    $tra_amount = intval($record['tra_amount'] ?? 0);
    $tra_transaction_date = $mysqli->real_escape_string($record['tra_transaction_date'] ?? '');
    $tra_name = $mysqli->real_escape_string($record['tra_name'] ?? '');

    if (!$tra_time || !$tra_member_id || !$tra_amount || !$tra_transaction_date) {
        $errors[] = "第 $index 筆資料不完整";
        continue;
    }

    $sql = "INSERT INTO transfer (tra_inquiry_number, tra_time, tra_member_id, tra_amount, tra_transaction_date, tra_name) 
        VALUES ('$tra_inquiry_number', '$tra_time', '$tra_member_id', $tra_amount, '$tra_transaction_date', '$tra_name')";

    if ($mysqli->query($sql)) {
        $successCount++;
        $successIndexes[] = $index;
    } else {
        $errors[] = "第 $index 筆資料寫入錯誤: " . $mysqli->error;
    }
}

echo json_encode([
    "successCount" => $successCount,
    "successIndexes" => $successIndexes,
    "errorCount" => count($errors),
    "errors" => $errors
]);
