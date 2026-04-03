<?php
require_once 'db_connect.php';

$today = date("Y-m-d");

// 查詢：通過審核但未繳費，且訂單成立已超過 7 天
$sql = "SELECT mor.*, m.mem_account_number, m.mem_parent_name
        FROM member_order_records mor
        JOIN member m ON mor.mem_id = m.mem_id
        WHERE mor.mem_result = 1
          AND mor.mem_ord_state = 1
          AND DATE_ADD(mor.mem_ord_datetime, INTERVAL 7 DAY) <= NOW()";

$result = $conn->query($sql);

// ✅ 正確 webhook URL（Make 給的網址）
$makeUrl = "https://hook.us2.make.com/cfd101lecg5d74lfqjoyc7j5to3ke3p7";

while ($order = $result->fetch_assoc()) {
    // 解析課程 JSON 欄位
    $items = json_decode($order['mem_ord_item'], true);
    $courseNames = [];

    if (is_array($items)) {
        foreach ($items as $item) {
            $courseNames[] = $item['name'];
        }
    }

    $data = [
        "type" => "reminder",
        "order_id" => $order['mem_ord_id'],
        "email" => $order['mem_account_number'],
        "parent_name" => $order['mem_parent_name'],
        "order_date" => $order['mem_ord_datetime'],
        "course_names" => implode('、', $courseNames), // 課程名稱用頓號分隔
        "final_amount" => $order['mem_ord_finalamount'] // 總金額
    ];

    $options = [
        'http' => [
            'header'  => "Content-Type: application/json",
            'method'  => 'POST',
            'content' => json_encode($data),
            'ignore_errors' => true
        ]
    ];
    $context = stream_context_create($options);
    $response = @file_get_contents($makeUrl, false, $context);

    if ($response === false) {
        error_log("❌ 無法發送訂單通知，訂單 ID：" . $order['mem_ord_id']);
    }
}

echo "✅ 催繳檢查完成";
