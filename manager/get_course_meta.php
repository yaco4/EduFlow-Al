<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');
date_default_timezone_set('Asia/Taipei');

if (!isset($_GET['cour_id']) || !is_numeric($_GET['cour_id'])) {
    echo json_encode(['success' => false, 'message' => '缺少或錯誤的 cour_id']);
    exit;
}
$cour_id = (int)$_GET['cour_id'];

require_once('db_connect.php');
$mysqli = $conn;
$mysqli->set_charset('utf8mb4');
if ($mysqli->connect_error) {
    echo json_encode(['success' => false, 'message' => '資料庫連線失敗']);
    exit;
}

$stmt = $mysqli->prepare('SELECT cour_id, cour_name, cour_total_sessions FROM course WHERE cour_id=?');
$stmt->bind_param('i', $cour_id);
$stmt->execute();
$result = $stmt->get_result();
if ($row = $result->fetch_assoc()) {
    echo json_encode([
        'success' => true,
        'data' => [
            'cour_id' => $row['cour_id'],
            'cour_name' => $row['cour_name'],
            'cour_total_sessions' => $row['cour_total_sessions']
        ]
    ]);
} else {
    echo json_encode(['success' => false, 'message' => '找不到課程']);
}
$stmt->close();
$mysqli->close();
