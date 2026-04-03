<?php
set_time_limit(0);
date_default_timezone_set('Asia/Taipei');

/* ---------- 資料庫連線 ---------- */
$conn = new mysqli("localhost", "202511", "1215cyut", "teachdb");
if ($conn->connect_error) {
    die("DB connect failed: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");

/* ---------- 載入催繳 Email 函式 ---------- */
require_once __DIR__ . '/collection_reminder_email.php'; // 專用催繳 Email

/* ---------- Log 設定 ---------- */
$logDir = __DIR__ . '/logs';
if (!is_dir($logDir)) {
    mkdir($logDir, 0777, true);
}

// 每天一個 log
$logFile = $logDir . '/collection_reminder_' . date('Ymd') . '.log';

function writeLog($msg)
{
    global $logFile;
    file_put_contents(
        $logFile,
        date('Y-m-d H:i:s') . ' ' . $msg . PHP_EOL,
        FILE_APPEND
    );
}

writeLog("=== 催繳排程開始 ===");

/* ---------- 查詢符合條件的訂單 ---------- */
$sql = "
    SELECT 
        mor.mem_ord_id
    FROM member_order_records mor
    WHERE mor.mem_result = 1
      AND mor.mem_ord_state = 1
      AND mor.mem_ord_approved_at IS NOT NULL
";

$result = $conn->query($sql);

if (!$result) {
    writeLog('❌ SQL 錯誤：' . $conn->error);
    exit;
}

writeLog('符合條件訂單數量：' . $result->num_rows);

/* ---------- 逐筆發送催繳 Email ---------- */
while ($order = $result->fetch_assoc()) {

    $orderId = $order['mem_ord_id'];

    if (sendCollectionReminderEmail($orderId)) {
        writeLog("✅ 已發送催繳 Email | 訂單 ID：{$orderId}");
    } else {
        writeLog("❌ 催繳 Email 發送失敗 | 訂單 ID：{$orderId}");
    }
}

writeLog("=== 催繳排程結束 ===");

echo "OK";
