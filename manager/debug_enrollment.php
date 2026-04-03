<?php
require_once 'db_config.php';

$conn = $conn;
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$cour_id = 1; // 測試課程1

echo "=== 課程時段 ===\n";
$stmt = $conn->prepare("SELECT course_ti_week, course_ti_start_time, course_ti_end_time FROM course_time WHERE cour_id=?");
$stmt->bind_param("i", $cour_id);
$stmt->execute();
$result = $stmt->get_result();
while($row = $result->fetch_assoc()) {
    $week = intval($row['course_ti_week']);
    $start = substr($row['course_ti_start_time'], 0, 5);
    $end = substr($row['course_ti_end_time'], 0, 5);
    $key = $week . '|' . $start . '|' . $end;
    echo "Key: $key\n";
}

echo "\n=== 訂單數據 (mem_ord_state=0, mem_result=1) ===\n";
$stmt = $conn->prepare("
    SELECT mem_ord_item 
    FROM member_order_records 
    WHERE mem_ord_state = 0 
    AND mem_result = 1
    AND (deleted_at IS NULL OR deleted_at='0000-00-00 00:00:00')
    LIMIT 5
");
$stmt->execute();
$result = $stmt->get_result();
$count = 0;
while($row = $result->fetch_assoc()) {
    $items = json_decode($row['mem_ord_item'], true);
    if (!is_array($items)) continue;
    foreach($items as $item) {
        if (!is_array($item)) continue;
        $item_cid = isset($item['id']) ? intval($item['id']) : (isset($item['cour_id']) ? intval($item['cour_id']) : 0);
        if ($item_cid == $cour_id) {
            $count++;
            echo "\n訂單 #$count:\n";
            echo "time: " . ($item['time'] ?? 'N/A') . "\n";
            
            // 解析
            $timeStr = $item['time'] ?? '';
            $item_week = 0;
            $item_start = '';
            $item_end = '';
            
            // 星期
            if (preg_match('/星期\s*([一二三四五六日])/', $timeStr, $m)) {
                $weekMap = ['一'=>1,'二'=>2,'三'=>3,'四'=>4,'五'=>5,'六'=>6,'日'=>7];
                $item_week = $weekMap[$m[1]] ?? 0;
            }
            
            // 時間
            if (preg_match('/(\d{1,2}:\d{2}):\d{2}\s*[-–]\s*(\d{1,2}:\d{2}):\d{2}/', $timeStr, $m)) {
                $item_start = $m[1];
                $item_end = $m[2];
            }
            
            $key = $item_week . '|' . $item_start . '|' . $item_end;
            echo "Parsed - week:$item_week, start:$item_start, end:$item_end\n";
            echo "Key: $key\n";
        }
    }
}

echo "\n總共找到 $count 筆課程 $cour_id 的訂單\n";
