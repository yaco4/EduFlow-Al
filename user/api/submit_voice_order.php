<?php
declare(strict_types=1);

ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/../ngrok_config.php';

/* ===== Session 安全設定 ===== */
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'domain'   => 'localhost',
    'secure'   => false,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

/* ===== CORS 與回應類型 ===== */
if (function_exists('cors_allow_ngrok')) {
    cors_allow_ngrok();
}
header("Content-Type: application/json; charset=utf-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

/* ===== 權限檢查 ===== */
if (empty($_SESSION['mem_id'])) {
    echo json_encode(['success' => false, 'message' => '會員未登入'], JSON_UNESCAPED_UNICODE);
    exit;
}
$memId = (int)$_SESSION['mem_id'];

/* ===== 解析輸入 ===== */
$input = file_get_contents('php://input');
$data  = json_decode($input, true);

if (
    !isset($data['answers'], $data['orderData']) ||
    !is_array($data['answers']) ||
    !is_array($data['orderData'])
) {
    echo json_encode(['success' => false, 'message' => '參數錯誤'], JSON_UNESCAPED_UNICODE);
    exit;
}

$answers = $data['answers'];
$order   = $data['orderData'];

require_once __DIR__ . '/../db_connect.php';

try {

    $pdo->beginTransaction();

    /* ==========================================================
     * 1) 直接使用前端送來的訂單編號（以前端為主）
     *    並確保格式為：ORD + yyyyMMddHHmmss（共 17 碼）
     * ========================================================== */
    $memOrdId = isset($order['orderNumber']) ? (string)$order['orderNumber'] : '';
    $memOrdId = trim($memOrdId);

    if ($memOrdId === '') {
        throw new Exception('缺少訂單編號');
    }

    // 若前端不小心傳了舊格式（例如 ORDyyyyMMddHHmmss1234，多了 4 碼），自動截斷為前 17 碼
    if (strpos($memOrdId, 'ORD') === 0 && strlen($memOrdId) > 17) {
        $memOrdId = substr($memOrdId, 0, 17);
    }

    // 若需要嚴格限制格式，可啟用下列檢查（目前只提醒，不擋住）
    // if (!preg_match('/^ORD\d{14}$/', $memOrdId)) {
    //     throw new Exception('訂單編號格式錯誤');
    // }

    /* ==========================================================
     * 2) 付款方式與金額
     * ========================================================== */
    $payMethodStr = strtolower($order['paymentMethod'] ?? 'transfer');
    // mem_ord_pay：0 = 轉帳, 1 = LINE Pay
    $mem_ord_pay  = ($payMethodStr === 'linepay') ? 1 : 0;

    // 訂單明細（前端送來的 orderDetails 陣列）
    $mem_ord_item = json_encode($order['orderDetails'] ?? [], JSON_UNESCAPED_UNICODE);

    // 優惠券資料：前端 confirmCheckout() 送的是 couponMeta 物件
    $couponId   = null;
    $couponName = '';
    if (!empty($order['coupon']) && is_array($order['coupon'])) {
        $couponId   = isset($order['coupon']['id']) ? (int)$order['coupon']['id'] : null;
        $couponName = (string)($order['coupon']['name'] ?? '');
    }

    // 優惠券名稱／描述存入 mem_ord_couponcode
    $mem_ord_couponcode  = $couponName;
    $mem_ord_discount    = (int)($order['discount'] ?? 0);
    $mem_ord_finalamount = (int)($order['finalAmount'] ?? 0);

    if ($mem_ord_finalamount < 0) {
        $mem_ord_finalamount = 0;
    }

    /* ==========================================================
     * 3) 寫入訂單主檔 member_order_records
     * ========================================================== */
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
            mem_ord_state
        ) VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), 1)
    ");
    $stmt->execute([
        $memOrdId,
        $memId,
        $mem_ord_pay,
        $mem_ord_item,
        $mem_ord_couponcode,
        $mem_ord_discount,
        $mem_ord_finalamount,
    ]);

    /* ==========================================================
     * 4) 問卷答案寫入 survey_answers
     *    對應前端 window.surveyAnswers
     * ========================================================== */
    if (!empty($answers)) {
        $stmtAns = $pdo->prepare("
            INSERT INTO survey_answers (
                mem_ord_id,
                sur_id,
                que_id,
                surv_ans_text,
                surv_ans_time
            ) VALUES (?, ?, ?, ?, NOW())
        ");
        foreach ($answers as $ans) {
            if (empty($ans['que_id']) || empty($ans['sur_id'])) {
                continue;
            }
            $queId  = (int)$ans['que_id'];
            $surId  = (int)$ans['sur_id'];
            $answer = is_array($ans['answer'] ?? null)
                ? json_encode($ans['answer'], JSON_UNESCAPED_UNICODE)
                : (string)($ans['answer'] ?? '');

            $stmtAns->execute([$memOrdId, $surId, $queId, $answer]);
        }
    }

    /* ==========================================================
     * 5) 優惠券使用狀態更新 coupon_usage
     * ========================================================== */
    if (!empty($couponId) && $mem_ord_discount > 0) {
        $stmtC = $pdo->prepare("
            UPDATE coupon_usage
               SET usage_used_at = NOW(),
                   usage_status  = 1
             WHERE mem_id       = ?
               AND coup_id      = ?
               AND usage_status = 0
        ");
        $stmtC->execute([$memId, $couponId]);
    }

    $pdo->commit();

    echo json_encode([
        'success'    => true,
        'message'    => '訂單與問卷已送出',
        'mem_ord_id' => $memOrdId,   // 回傳與前端顯示相同的訂單編號（已確保不多四位）
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode([
        'success' => false,
        'message' => '錯誤：' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
