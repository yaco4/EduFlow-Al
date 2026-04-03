<?php
/**
 * 同步已審核訂單到 member_course 表
 * 用途：修復歷史訂單未加入 member_course 的問題
 */

require_once 'db_config.php';

$conn->set_charset("utf8");

echo "=== 開始同步已審核訂單到 member_course ===\n\n";

// 1. 取得所有已審核通過的訂單
$result = $conn->query("
    SELECT mem_ord_id, mem_id, mem_ord_item, mem_ord_datetime
    FROM member_order_records 
    WHERE mem_ord_state = 0 
    AND mem_result = 1
    AND (deleted_at IS NULL OR deleted_at='0000-00-00 00:00:00')
    ORDER BY mem_ord_datetime ASC
");

$addedCount = 0;
$skippedCount = 0;
$errorCount = 0;

while($order = $result->fetch_assoc()) {
    $orderId = $order['mem_ord_id'];
    $memId = $order['mem_id'];
    $items = json_decode($order['mem_ord_item'], true);
    
    if (!is_array($items)) {
        echo "⚠️  訂單 $orderId: 無法解析 JSON\n";
        $errorCount++;
        continue;
    }
    
    foreach($items as $item) {
        $courId = null;
        
        // 提取課程ID（支援字串或數字）
        if (isset($item['id'])) {
            $courId = intval($item['id']);
        } elseif (isset($item['cour_id'])) {
            $courId = intval($item['cour_id']);
        }
        
        if (!$courId) {
            echo "⚠️  訂單 $orderId: 無法提取課程ID\n";
            $errorCount++;
            continue;
        }
        
        // 檢查 member_course 是否已有此記錄
        $stmt = $conn->prepare("SELECT COUNT(*) as cnt FROM member_course WHERE mem_id=? AND cour_id=?");
        $stmt->bind_param("ii", $memId, $courId);
        $stmt->execute();
        $checkResult = $stmt->get_result();
        $row = $checkResult->fetch_assoc();
        $stmt->close();
        
        if ($row['cnt'] > 0) {
            // 已存在，跳過
            $skippedCount++;
            continue;
        }
        
        // 加入 member_course
        $insertStmt = $conn->prepare("INSERT INTO member_course (mem_id, cour_id, m_cour_state) VALUES (?, ?, 0)");
        $insertStmt->bind_param("ii", $memId, $courId);
        
        if ($insertStmt->execute()) {
            $addedCount++;
            echo "✅ 新增：會員 $memId → 課程 $courId (訂單 $orderId)\n";
        } else {
            $errorCount++;
            echo "❌ 失敗：會員 $memId → 課程 $courId (訂單 $orderId) - " . $insertStmt->error . "\n";
        }
        
        $insertStmt->close();
    }
}

echo "\n=== 同步完成 ===\n";
echo "新增記錄: $addedCount 筆\n";
echo "已存在跳過: $skippedCount 筆\n";
echo "錯誤: $errorCount 筆\n";

if ($errorCount > 0) {
    echo "\n⚠️  有錯誤發生，請檢查上方訊息\n";
} else if ($addedCount > 0) {
    echo "\n✅ 同步成功！請重新檢查課程人數。\n";
} else {
    echo "\n✅ 所有記錄都已同步，無需處理。\n";
}

$conn->close();
?>
