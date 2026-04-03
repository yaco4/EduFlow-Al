<?php
require_once 'db_config.php';

$mysqli = $conn;

echo "=== 測試 LIKE 查詢 ===\n";

$cour_id = 1;

// 測試不同的 LIKE 模式
$patterns = [
    '"%\"id\":\"1\"%"' => '%"id":"1"%',
    '"%\"id\": \"1\"%"' => '%"id": "1"%',
    '"%id\":\"1\"%"' => '%id":"1"%',
];

foreach($patterns as $label => $pattern) {
    $query = "SELECT COUNT(*) as cnt FROM member_order_records mor 
              WHERE mor.mem_ord_state = 0 
              AND mor.mem_result = 1
              AND mor.mem_ord_item LIKE '$pattern'";
    
    $result = $conn->query($query);
    $row = $result->fetch_assoc();
    echo "Pattern $label: " . $row['cnt'] . " 筆\n";
}

echo "\n=== 用 PREPARE 測試 ===\n";
$stmt = $conn->prepare("
    SELECT COUNT(*) as cnt FROM member_order_records mor
    WHERE mor.mem_ord_state = 0 
    AND mor.mem_result = 1
    AND mor.mem_ord_item LIKE CONCAT('%\"id\":\"', ?, '\"%')
");

$test_ids = [1, 2, 3];
foreach($test_ids as $id) {
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    echo "Course $id: " . $row['cnt'] . " 筆\n";
}
