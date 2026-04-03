<?php
// get_available_coupons.php
// 結帳可用券：未使用 + 未過期 + 已生效 + 未到期（以 MySQL NOW() 為準）

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/db_connect.php';

$mem_id = isset($_SESSION['mem_id']) ? (int)$_SESSION['mem_id'] : 0;
if ($mem_id <= 0) {
  echo json_encode([], JSON_UNESCAPED_UNICODE);
  exit;
}

$sql = "
SELECT
  c.coup_id,
  c.coup_name,
  c.coup_random_number,
  c.coup_discount_type,
  c.coup_discount_value,
  c.coup_effective_time,
  c.coup_expiration_time
FROM coupon_usage cu
JOIN coupon c ON cu.coup_id = c.coup_id
WHERE cu.mem_id = ?
  AND cu.usage_status = 0
  AND c.coup_state = 0
  AND c.coup_effective_time <= NOW()
  AND c.coup_expiration_time >= NOW()
ORDER BY c.coup_expiration_time ASC, c.coup_id DESC
";

$stmt = $conn->prepare($sql);
if (!$stmt) {
  http_response_code(500);
  echo json_encode([
    'success' => false,
    'message' => 'prepare failed',
    'error'   => $conn->error
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

$stmt->bind_param("i", $mem_id);
$stmt->execute();

$result = $stmt->get_result();
$coupons = [];

while ($row = $result->fetch_assoc()) {
  $coupons[] = [
    'coup_id' => (int)$row['coup_id'],
    'coup_name' => $row['coup_name'],
    'coup_random_number' => $row['coup_random_number'],
    'coup_discount_type' => $row['coup_discount_type'],
    'coup_discount_value' => is_numeric($row['coup_discount_value']) ? (float)$row['coup_discount_value'] : 0,
  ];
}

$stmt->close();
echo json_encode($coupons, JSON_UNESCAPED_UNICODE);
