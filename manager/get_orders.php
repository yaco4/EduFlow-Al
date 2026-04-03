<?php
header('Content-Type: application/json; charset=utf-8');

// 使用統一的資料庫連線
require_once('db_connect.php');

// 這裡假設 db_connect.php 內已建立 $conn，為 mysqli 物件
$mysqli = $conn;

if (!$mysqli instanceof mysqli) {
    http_response_code(500);
    echo json_encode(['error' => '資料庫連線物件未正確建立'], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($mysqli->connect_errno) {
    http_response_code(500);
    echo json_encode(['error' => '資料庫連線失敗: ' . $mysqli->connect_error], JSON_UNESCAPED_UNICODE);
    exit;
}

$mysqli->set_charset('utf8mb4');

// 查詢訂單與學生姓名與家長姓名
$sql = "
SELECT 
    mor.mem_ord_id,
    mor.mem_id,
    m.mem_student_name,
    m.mem_parent_name,
    mor.mem_ord_item,
    mor.mem_ord_finalamount,
    mor.mem_ord_datetime,
    mor.mem_ord_state,
    mor.mem_result
FROM member_order_records mor
JOIN member m ON mor.mem_id = m.mem_id
WHERE mor.deleted_at IS NULL
ORDER BY mor.mem_ord_datetime DESC
";

$result = $mysqli->query($sql);
if (!$result) {
    http_response_code(500);
    echo json_encode(['error' => '查詢失敗: ' . $mysqli->error], JSON_UNESCAPED_UNICODE);
    exit;
}

$orders = [];

while ($row = $result->fetch_assoc()) {
    // 只抓 mem_ord_item 中的 name
    $courseNames = [];
    $items = json_decode($row['mem_ord_item'], true);

    if (is_array($items)) {
        foreach ($items as $item) {
            if (!empty($item['name'])) {
                $courseNames[] = $item['name'];
            }
        }
    }

    // mem_result 轉文字
    $memResult = (int)$row['mem_result'];
    switch ($memResult) {
        case 0:
            $memResultText = '未審核';
            break;
        case 1:
            $memResultText = '審核通過';
            break;
        case 2:
            $memResultText = '退回訂單';
            break;
        case 3:
            $memResultText = '回收站';
            break;
        default:
            $memResultText = '未知';
            break;
    }

    // mem_ord_state 轉文字
    // ※ 如你的定義是 0=未繳費、1=已繳費，就改成相反
    $memOrdState = (int)$row['mem_ord_state'];
    $memOrdStateText = ($memOrdState === 0) ? '已繳費' : '未繳費';

    $orders[] = [
        'mem_ord_id'           => $row['mem_ord_id'],
        'mem_student_name'     => $row['mem_student_name'],
        'mem_parent_name'      => $row['mem_parent_name'],          // 家長姓名
        'courses'              => implode('、', $courseNames),       // 課程名稱串起來
        'mem_ord_finalamount'  => $row['mem_ord_finalamount'],
        'mem_ord_datetime'     => $row['mem_ord_datetime'],
        'mem_ord_state'        => $memOrdStateText,
        'mem_result'           => $memResultText,
    ];
}

echo json_encode($orders, JSON_UNESCAPED_UNICODE);
