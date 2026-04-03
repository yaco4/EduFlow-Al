<?php
require_once 'db_config.php';

$conn = $conn;
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$stmt = $conn->prepare("
    SELECT mem_ord_item 
    FROM member_order_records 
    WHERE mem_ord_item IS NOT NULL
    LIMIT 5
");
$stmt->execute();
$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $items = json_decode($row['mem_ord_item'], true);
    if (!is_array($items)) continue;
    foreach($items as $item) {
        if (isset($item['id']) && $item['id'] == '1') {
            echo "=== Original Time String ===\n";
            echo $item['time'] . "\n\n";
            
            echo "=== After emoji removal ===\n";
            $timeStr = preg_replace('/[\x{1F000}-\x{1FFFF}]/u', '', $item['time']);
            echo $timeStr . "\n\n";
            
            echo "=== Parsing week ===\n";
            if (preg_match('/每週([一二三四五六日])/', $timeStr, $m)) {
                echo "Found: " . $m[1] . "\n";
                $weekMap = ['一'=>1,'二'=>2,'三'=>3,'四'=>4,'五'=>5,'六'=>6,'日'=>7];
                echo "Week number: " . ($weekMap[$m[1]] ?? 0) . "\n";
            } else {
                echo "NOT FOUND\n";
            }
            
            echo "\n=== Parsing time (current regex) ===\n";
            if (preg_match('/(\d{1,2}:\d{2})\s*[–—\-～~]\s*(\d{1,2}:\d{2})/', $timeStr, $m)) {
                echo "Matched: {$m[1]} - {$m[2]}\n";
                var_dump($m);
            } else {
                echo "NOT FOUND\n";
            }
            
            echo "\n=== Testing improved regex ===\n";
            if (preg_match('/課程時間[：:]\s*(\d{1,2}:\d{2})\s*[–—\-～~]\s*(\d{1,2}:\d{2})/', $timeStr, $m)) {
                echo "Matched with prefix: {$m[1]} - {$m[2]}\n";
            } else {
                echo "NOT FOUND with prefix\n";
            }
            
            break;
        }
    }
}
