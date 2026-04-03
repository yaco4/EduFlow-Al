<?php
/**
 * 檢查會員是否已購買過該課程
 */
header('Content-Type: application/json; charset=utf-8');

if (!isset($_GET['cour_id']) || !isset($_GET['mem_id'])) {
    echo json_encode(['purchased' => false, 'error' => '缺少參數']);
    exit;
}

$cour_id = intval($_GET['cour_id']);
$mem_id = intval($_GET['mem_id']);

if ($cour_id <= 0 || $mem_id <= 0) {
    echo json_encode(['purchased' => false, 'error' => '無效的參數']);
    exit;
}

try {
    require_once __DIR__ . '/db_connect.php';
    
    // 檢查 member_course 表中是否有此課程記錄
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM member_course WHERE mem_id = ? AND cour_id = ?");
    $stmt->bind_param("ii", $mem_id, $cour_id);
    $stmt->execute();
    $stmt->bind_result($count);
    $stmt->fetch();
    $stmt->close();
    
    $purchased = (intval($count) > 0);
    
    // 如果 member_course 沒有，再檢查 member_order_records 的 mem_ord_item JSON
    if (!$purchased) {
        $stmt = $conn->prepare("
            SELECT mem_ord_item 
            FROM member_order_records 
            WHERE mem_id = ? 
              AND (deleted_at IS NULL OR deleted_at = '0000-00-00 00:00:00')
              AND mem_result = 1
        ");
        $stmt->bind_param("i", $mem_id);
        $stmt->execute();
        $orders = $stmt->get_result();
        
        while ($order = $orders->fetch_assoc()) {
            $items = json_decode($order['mem_ord_item'], true);
            if (is_array($items)) {
                foreach ($items as $item) {
                    // 檢查多種可能的課程ID欄位名稱
                    $itemCourId = $item['id'] ?? $item['cour_id'] ?? $item['course_id'] ?? null;
                    if ($itemCourId && intval($itemCourId) === $cour_id) {
                        $purchased = true;
                        break 2;
                    }
                }
            }
        }
        $stmt->close();
    }
    
    echo json_encode(['purchased' => $purchased]);
    
} catch (Exception $e) {
    echo json_encode(['purchased' => false, 'error' => $e->getMessage()]);
}
