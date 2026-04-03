<?php
ob_start(); // 避免多餘輸出干擾 JSON
session_start();
header('Content-Type: application/json');
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);

if (!isset($_SESSION['mem_id'])) {
    echo json_encode(['status' => 'error', 'message' => '請先登入']);
    exit;
}

$mem_id = $_SESSION['mem_id'];
$item_id = $_POST['item_id'] ?? null;

if (!$item_id) {
    echo json_encode(['status' => 'error', 'message' => '缺少兵換項目']);
    exit;
}

require_once __DIR__ . '/db_connect.php';

try {
    // 取得 redeem_items 資料
    $stmt = $conn->prepare("SELECT item_points_required, item_name, item_value FROM redeem_items WHERE item_id = ?");
    $stmt->bind_param("i", $item_id);
    $stmt->execute();
    $stmt->bind_result($points_required, $item_name, $item_value);
    if (!$stmt->fetch()) {
        $stmt->close();
        echo json_encode(['status' => 'error', 'message' => '兌換項目不存在']);
        exit;
    }
    $stmt->close();

    // 取得會員目前點數
    $stmt = $conn->prepare("SELECT IFNULL(SUM(points_change),0) FROM points_history WHERE mem_id = ?");
    $stmt->bind_param("i", $mem_id);
    $stmt->execute();
    $stmt->bind_result($current_points);
    $stmt->fetch();
    $stmt->close();

    if ($current_points < $points_required) {
        echo json_encode(['status' => 'error', 'message' => '點數不足，無法兌換']);
        exit;
    }

    // 開始交易
    $conn->begin_transaction();

    // 扣除點數
    $stmt = $conn->prepare("INSERT INTO points_history (mem_id, points_change, reason) VALUES (?, ?, ?)");
    $deduction = -$points_required;
    $reason = "兌換 $item_name";
    $stmt->bind_param("iis", $mem_id, $deduction, $reason);
    $stmt->execute();
    $stmt->close();

    // 生成新的優惠券
    $stmt = $conn->prepare("
        INSERT INTO coupon 
        (coup_name, coup_description, coup_discount_type, coup_discount_value, coup_effective_time, coup_expiration_time, coup_random_number, coup_state) 
        VALUES (?, ?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL 30 DAY), ?, 0)
    ");
    $coupon_name = $item_name;
    $coupon_desc = "兌換 $item_name";
    $discount_type = 'cash';
    $discount_value = $item_value;
    $random_code = strtoupper(uniqid('C'));
    $stmt->bind_param("sssds", $coupon_name, $coupon_desc, $discount_type, $discount_value, $random_code);
    $stmt->execute();
    $coup_id = $stmt->insert_id;
    $stmt->close();

    // 將優惠券加入會員
    $stmt = $conn->prepare("
        INSERT INTO coupon_usage 
        (mem_id, coup_id, usage_status, usage_used_at, usage_alert_new_shown, usage_alert_expiring_shown, usage_alert_expired_shown)
        VALUES (?, ?, 0, NULL, 0, 0, 0)
    ");
    $stmt->bind_param("ii", $mem_id, $coup_id);
    $stmt->execute();
    $stmt->close();

    $conn->commit();

    echo json_encode([
        'status' => 'success',
        'message' => "成功兌換【$item_name】，已扣除 $points_required 點，優惠券已加入帳號"
    ]);

} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['status' => 'error', 'message' => '兌換失敗，請稍後再試：' . $e->getMessage()]);
}
ob_end_flush();
