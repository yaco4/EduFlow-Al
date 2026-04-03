<?php
require_once 'db_connect.php';

echo "=== 檢查訂單資料結構 ===\n";

// 查看訂單表的前3筆資料
$result = $conn->query("
    SELECT mem_id, mem_ord_state, mem_result, mem_ord_item 
    FROM member_order_records 
    WHERE mem_ord_state = 0 AND mem_result = 1
    LIMIT 3
");

$index = 0;
while($row = $result->fetch_assoc()) {
    $index++;
    echo "\n--- 訂單 $index ---\n";
    echo "mem_id: " . $row['mem_id'] . "\n";
    echo "mem_ord_state: " . $row['mem_ord_state'] . "\n";
    echo "mem_result: " . $row['mem_result'] . "\n";
    echo "mem_ord_item (raw):\n";
    echo $row['mem_ord_item'] . "\n\n";
    
    $items = json_decode($row['mem_ord_item'], true);
    if (is_array($items)) {
        echo "Parsed items:\n";
        foreach($items as $i => $item) {
            echo "  Item $i: id=" . ($item['id'] ?? 'N/A') . ", keys=" . implode(',', array_keys($item)) . "\n";
        }
    }
}
