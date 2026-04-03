<?php
require_once 'db_connect.php';

echo "=== 比較各課程的人數統計 ===\n";

// 方法1: LIKE 查詢 (管理者現在用的)
echo "\n方法1: LIKE 查詢\n";
$result = $conn->query("
    SELECT cour_id, COUNT(*) as cnt
    FROM (
        SELECT DISTINCT mor.mem_id, JSON_UNQUOTE(JSON_EXTRACT(mor.mem_ord_item, '$[*].id')) as cour_id
        FROM member_order_records mor
        WHERE mor.mem_ord_state = 0 
        AND mor.mem_result = 1
    ) t
    GROUP BY cour_id
    ORDER BY cour_id
");

while($row = $result->fetch_assoc()) {
    echo "  Course " . $row['cour_id'] . ": " . $row['cnt'] . " 人\n";
}

// 方法2: 用 member_course (使用者那邊用的)
echo "\nmethod2: member_course 計數\n";
$result = $conn->query("
    SELECT cour_id, COUNT(*) as cnt
    FROM member_course
    WHERE m_cour_state = 0
    GROUP BY cour_id
    ORDER BY cour_id
");

while($row = $result->fetch_assoc()) {
    echo "  Course " . $row['cour_id'] . ": " . $row['cnt'] . " 人\n";
}

// 方法3: 合併兩者
echo "\n方法3: 合併 member_course + 訂單\n";
$result = $conn->query("
    SELECT cour_id, COUNT(*) as cnt
    FROM (
        SELECT cour_id FROM member_course WHERE m_cour_state = 0
        UNION ALL
        SELECT DISTINCT JSON_UNQUOTE(JSON_EXTRACT(mor.mem_ord_item, '$[*].id')) as cour_id
        FROM member_order_records mor
        WHERE mor.mem_ord_state = 0 
        AND mor.mem_result = 1
    ) t
    GROUP BY cour_id
    ORDER BY cour_id
");

while($row = $result->fetch_assoc()) {
    echo "  Course " . $row['cour_id'] . ": " . $row['cnt'] . " 人\n";
}
