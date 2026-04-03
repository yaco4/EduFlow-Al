<?php
require_once('db_connect.php');
$mysqli = $conn;

$now = new DateTime('now', new DateTimeZone('Asia/Taipei'));
$startDate = $now->format('Y-m-01 00:00:00');
$endDate = $now->format('Y-m-t 23:59:59');
$month = $now->format('n');

// 1. 檢查是否已發過
$checkStmt = $mysqli->prepare("
  SELECT 1 FROM coupon 
  WHERE coup_name = CONCAT(YEAR(NOW()), '年', ?, '月生日禮') 
    AND coup_effective_time = ?
");
$checkStmt->bind_param("ss", $month, $startDate);
$checkStmt->execute();
$checkStmt->store_result();

if ($checkStmt->num_rows > 0) {
    echo "⚠️ 本月生日優惠券已存在，略過。\n";
    exit;
}

// 2. 建立生日券
$random_code = strtoupper(substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 6));
$coup_name = date('Y') . "年{$month}月生日禮";
$description = "{$month}月壽星專屬優惠券";

$insertCoupon = $mysqli->prepare("
  INSERT INTO coupon 
  (coup_name, coup_random_number, coup_description, coup_discount_type, coup_discount_value, coup_effective_time, coup_expiration_time)
  VALUES (?, ?, ?, 'fixed', 100.00, ?, ?)
");
$insertCoupon->bind_param("sssss", $coup_name, $random_code, $description, $startDate, $endDate);

if ($insertCoupon->execute()) {
    $coupon_id = $insertCoupon->insert_id;
    echo "✅ 已建立優惠券 #{$coupon_id}\n";
} else {
    die("❌ 建立優惠券失敗：" . $insertCoupon->error);
}

// 3. 找出會員（mem_state 欄位視你的資料庫為主）
$memberStmt = $mysqli->prepare("
  SELECT mem_id FROM member 
  WHERE mem_state != 1 
    AND MONTH(mem_date_of_birth) = ?
");
$memberStmt->bind_param("i", $month);
$memberStmt->execute();
$memberResult = $memberStmt->get_result();

if ($memberResult->num_rows === 0) {
    echo "⚠️ 沒有找到本月生日會員\n";
    exit;
}

// 4. 發送 usage
$usageStmt = $mysqli->prepare("
  INSERT INTO coupon_usage (mem_id, coup_id, usage_status) VALUES (?, ?, 0)
");

$count = 0;
while ($member = $memberResult->fetch_assoc()) {
    $usageStmt->bind_param("ii", $member['mem_id'], $coupon_id);
    $usageStmt->execute();
    $count++;
}

echo "🎁 發送優惠券給 {$count} 位會員\n";
?>
