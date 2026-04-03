<?php
header('Content-Type: application/json');
require_once('db_connect.php');

if ($conn->connect_errno) {
    echo json_encode(['success'=>false,'message'=>'資料庫連線失敗']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);

if (!$data) {
    echo json_encode(['success'=>false,'message'=>'無效資料']);
    exit;
}

foreach ($data as $item) {
    $id = intval($item['id']);
    $sort = intval($item['cour_sort_order']);
    $stmt = $conn->prepare("UPDATE course SET cour_sort_order=? WHERE cour_id=?");
    $stmt->bind_param("ii", $sort, $id);
    $stmt->execute();
}

echo json_encode(['success'=>true]);
?>
