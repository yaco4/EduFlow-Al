<?php
session_start();

date_default_timezone_set('Asia/Taipei');

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/db_connect.php';

/* 1️⃣ 接收資料 */
$mem_id  = intval($_POST['mem_id'] ?? 0);
$cour_id = intval($_POST['cour_id'] ?? 0);
$ref_reason = trim($_POST['ref_reason'] ?? '');
$ref_bank_account = trim($_POST['ref_bank_account'] ?? '');
$ref_date = date('Y-m-d H:i:s');
$ref_state = 1;

/* 2️⃣ 驗證銀行帳號格式 */
if (!preg_match('/^\d{3}-\d{8,14}$/', $ref_bank_account)) {
    echo json_encode(['success' => false, 'error' => '銀行帳號格式錯誤']);
    exit;
}

/* 3️⃣ 取得課程資料 */
$sql = "SELECT cour_name, cour_price, cour_total_sessions 
        FROM course WHERE cour_id = ?";
$stmt = $pdo->prepare($sql);
$stmt->execute([$cour_id]);
$course = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$course) {
    echo json_encode(['success' => false, 'error' => '課程不存在']);
    exit;
}

$cour_price       = (int)$course["cour_price"];
$total_sessions   = (int)$course["cour_total_sessions"];

/* 4️⃣ 計算已上堂數 */
$sql = "SELECT COUNT(*) 
        FROM student_attendance 
        WHERE mem_id = ? AND cour_id = ?";
$stmt = $pdo->prepare($sql);
$stmt->execute([$mem_id, $cour_id]);
$attended = (int)$stmt->fetchColumn();

/* 5️⃣ 計算剩餘堂數 */
$remaining = max($total_sessions - $attended, 0);

/* 6️⃣ 計算費用 */
$fee = round($cour_price * 0.05);
$refund_amount = round(($cour_price / $total_sessions) * $remaining - $fee);
if ($refund_amount < 0) $refund_amount = 0;

/* 7️⃣ 寫入 refund_request */
$sql = "INSERT INTO refund_request (
    mem_id, cour_id, ref_reason,
    ref_attended_sessions, ref_remaining_sessions,
    ref_fees, ref_actual_amount,
    ref_date, ref_state, ref_bank_account
) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

$stmt = $pdo->prepare($sql);

$success = $stmt->execute([
    $mem_id,
    $cour_id,
    $ref_reason,
    $attended,
    $remaining,
    $fee,
    $refund_amount,
    $ref_date,
    $ref_state,
    $ref_bank_account
]);

echo json_encode([
    'success' => $success,
    'refund_amount' => $refund_amount
]);

