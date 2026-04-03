<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'domain' => 'localhost',
    'secure' => false,
    'httponly' => true,
    'samesite' => 'Lax'
]);
session_start();

header("Access-Control-Allow-Origin:  http://localhost/0928/teacher/teacher_audit.php");
header("Access-Control-Allow-Credentials: true");
header("Access-Control-Allow-Headers: Content-Type");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Content-Type: application/json; charset=utf-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if (!isset($_SESSION['mem_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => '會員未登入']);
    exit;
}
$memId = intval($_SESSION['mem_id']);

$input = file_get_contents('php://input');
$data  = json_decode($input, true);

// ✅ 允許體驗課跳過問卷：answers 可不存在或是空陣列
if (!is_array($data) || !isset($data['orderData']) || !is_array($data['orderData'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => '參數錯誤：缺少 orderData']);
    exit;
}

$order   = $data['orderData'];
$answers = (isset($data['answers']) && is_array($data['answers'])) ? $data['answers'] : [];

require_once __DIR__ . '/db_connect.php';

// ✅ 確保 $pdo 存在
if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => '資料庫連線失敗：PDO 未建立']);
    exit;
}

try {
    $pdo->beginTransaction();

    // ===== 基本欄位 =====
    $memOrdId = $order['orderNumber'] ?? null;
    if (!$memOrdId) {
        throw new Exception('缺少訂單編號');
    }

    // 檢查訂單編號是否已存在（避免重複建立）
    $checkStmt = $pdo->prepare("SELECT mem_ord_id FROM member_order_records WHERE mem_ord_id = ? LIMIT 1");
    $checkStmt->execute([$memOrdId]);
    if ($checkStmt->fetch()) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => '訂單編號已存在']);
        exit;
    }

    // ===== 訂單明細 =====
    $orderDetails = $order['orderDetails'] ?? [];
    if (!is_array($orderDetails) || count($orderDetails) === 0) {
        throw new Exception('訂單內容為空');
    }

    // ✅ 判斷是否「全是體驗課」
    $allTrial = true;
    foreach ($orderDetails as $it) {
        if (empty($it['is_trial'])) { // 只要有一個不是體驗課，就不是全體驗
            $allTrial = false;
            break;
        }
    }

    // ✅ 正課（或混單含正課）必須有問卷
    if (!$allTrial && count($answers) === 0) {
        throw new Exception('此訂單包含正課，必須填寫問卷才能送出');
    }

    // 修正付款方式：將字串轉為數字 0 or 1（0=轉帳 1=LINE Pay）
    $payMethodStr = strtolower(trim($order['paymentMethod'] ?? 'transfer'));
    $mem_ord_pay  = ($payMethodStr === 'linepay' || $payMethodStr === 'line pay') ? 1 : 0;

    // JSON 欄位
    $mem_ord_item       = json_encode($orderDetails, JSON_UNESCAPED_UNICODE);
    $mem_ord_couponcode = $order['coupon']['name'] ?? null;
    $mem_ord_discount   = intval($order['discount'] ?? 0);
    $mem_ord_finalamount = intval($order['finalAmount'] ?? 0);

    // ✅ 付款狀態：0=已繳費 1=未繳費（依你的資料表備註）
    // - 0 元訂單：直接視為已繳費
    // - 需付費：未繳費（到「我的訂單」去繳費）
    $mem_ord_state = ($mem_ord_finalamount <= 0) ? 0 : 1;

    // ✅ 審核狀態 mem_result：0未審核 1審核通過 2退回訂單 3回收站
    // - 全體驗課：直接通過（免老師審核）
    // - 含正課：未審核（走老師審核）
    $mem_result = $allTrial ? 1 : 0;

    // ✅ 若體驗課免審核，直接寫入核准時間（可選，但建議）
    $mem_ord_approved_at = $allTrial ? date('Y-m-d H:i:s') : null;

    // ===== 插入訂單（補上 mem_result / mem_ord_approved_at）=====
    $stmt = $pdo->prepare("
        INSERT INTO member_order_records (
            mem_ord_id,
            mem_id,
            mem_ord_pay,
            mem_ord_item,
            mem_ord_couponcode,
            mem_ord_discount,
            mem_ord_finalamount,
            mem_ord_datetime,
            mem_ord_state,
            mem_result,
            mem_ord_approved_at
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?)
    ");

    $stmt->execute([
        $memOrdId,
        $memId,
        $mem_ord_pay,
        $mem_ord_item,
        ($mem_ord_couponcode === '' ? null : $mem_ord_couponcode),
        $mem_ord_discount,
        $mem_ord_finalamount,
        $mem_ord_state,
        $mem_result,
        $mem_ord_approved_at
    ]);

    // ===== 插入問卷答案（只有在有答案時才寫）=====
    if (count($answers) > 0) {
        $ansStmt = $pdo->prepare("
            INSERT INTO survey_answers (mem_ord_id, sur_id, que_id, surv_ans_text, surv_ans_time)
            VALUES (?, ?, ?, ?, NOW())
        ");

        foreach ($answers as $ans) {
            if (!isset($ans['que_id'], $ans['answer'], $ans['sur_id'])) {
                throw new Exception('答案格式錯誤');
            }

            $queId  = intval($ans['que_id']);
            $surId  = intval($ans['sur_id']);
            $answer = is_array($ans['answer'])
                ? json_encode($ans['answer'], JSON_UNESCAPED_UNICODE)
                : (string)$ans['answer'];

            $ansStmt->execute([$memOrdId, $surId, $queId, $answer]);
        }
    }

    // ===== 如果有使用優惠券，更新 coupon_usage 為已使用 =====
    if (!empty($order['coupon']['id'])) {
        $couponId = intval($order['coupon']['id']);
        $cpStmt = $pdo->prepare("
            UPDATE coupon_usage
            SET usage_used_at = NOW(), usage_status = 1
            WHERE mem_id = ? AND coup_id = ? AND usage_status = 0
        ");
        $cpStmt->execute([$memId, $couponId]);

        if ($cpStmt->rowCount() === 0) {
            throw new Exception("找不到對應可用的優惠券或優惠券已被使用");
        }
    }

    $pdo->commit();

    // ✅ 回傳訊息依情境更貼近實際流程
    $msg = '訂單與問卷已送出';
    if ($allTrial) {
        if ($mem_ord_finalamount > 0) $msg = '體驗課訂單已建立（免審核），請至「我的訂單」完成繳費';
        else $msg = '0 元體驗課已完成報名（免審核）';
    }

    echo json_encode([
        'success' => true,
        'message' => $msg,
        'mem_ord_id' => $memOrdId,
        'all_trial' => $allTrial,
        'mem_result' => $mem_result,
        'mem_ord_state' => $mem_ord_state
    ]);

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => '錯誤：' . $e->getMessage()]);
}
