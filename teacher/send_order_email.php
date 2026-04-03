<?php
// send_order_email.php
// 接收：POST order_id, action
// 回傳：ok / mail error / 其他錯誤訊息

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require __DIR__ . '/../vendor/autoload.php';

header('Content-Type: text/plain; charset=utf-8');

// ====================== SMTP 設定 ======================

const SMTP_HOST     = 'smtp.gmail.com';
const SMTP_PORT     = 587;
const SMTP_USERNAME = 'cyut20251202@gmail.com';      // 你的 Gmail
const SMTP_PASSWORD = 'fjcmzetkglkylnrj';            // 應用程式密碼
const SMTP_SECURE   = PHPMailer::ENCRYPTION_STARTTLS;
const SENDER_NAME   = 'AI教學中心';

// ====================== 檢查請求方式 ======================
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo 'method not allowed';
    exit;
}

// ====================== 取得參數 ======================
$orderId = $_POST['order_id'] ?? '';
$action  = $_POST['action']  ?? '';

if (!$orderId || !$action) {
    http_response_code(400);
    echo 'missing params';
    exit;
}

// ====================== 資料庫連線 ======================
require_once 'db_connect.php';
$conn->set_charset('utf8mb4');

// ====================== 撈訂單 + 會員資料 ======================
$sql = "
    SELECT 
        mor.*,
        m.mem_parent_name,
        m.mem_account_number
    FROM member_order_records mor
    JOIN member m ON mor.mem_id = m.mem_id
    WHERE mor.mem_ord_id = ?
    LIMIT 1
";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    http_response_code(500);
    echo 'db prepare error';
    error_log('sendOrderEmail prepare error: ' . $conn->error);
    exit;
}
$stmt->bind_param('s', $orderId);
$stmt->execute();
$res   = $stmt->get_result();
$order = $res->fetch_assoc();
$stmt->close();
$conn->close();

if (!$order) {
    http_response_code(404);
    echo 'order not found';
    error_log("sendOrderEmail order not found: {$orderId}");
    exit;
}

$parentName  = $order['mem_parent_name'] ?? '家長您好';
$parentEmail = trim($order['mem_account_number'] ?? '');

// ✅ 1) 會員沒填 email → 改寄到系統信箱，並記 log
if ($parentEmail === '') {
    error_log("sendOrderEmail 注意：會員 email 空白，改寄給系統信箱，order_id={$orderId}");
    $parentEmail = SMTP_USERNAME;
}

// ✅ 2) 如果連 fallback 後也不是合法 email，就放棄
if (!filter_var($parentEmail, FILTER_VALIDATE_EMAIL)) {
    http_response_code(500);
    echo 'invalid email';
    error_log("sendOrderEmail 無效 email，order_id={$orderId}, email={$parentEmail}");
    exit;
}

// 解析商品名稱（第一個課程為主）
$items = json_decode($order['mem_ord_item'] ?? '[]', true);
$courseName = '課程';
if (is_array($items) && !empty($items)) {
    $courseName = $items[0]['name'] ?? '課程';
}

$amount = (int)($order['mem_ord_finalamount'] ?? 0);

// ====================== 依 action 組信件內容 ======================
$subject = '';
$body    = '';

switch ($action) {
    case '審核通過':
        $subject = "【AI教學中心】您的課程訂單已審核通過";
        $body  = "親愛的 {$parentName} 您好：\n\n";
        $body .= "您為孩子報名的課程已由老師審核通過。\n\n";
        $body .= "課程名稱：{$courseName}\n";
        $body .= "訂單編號：{$orderId}\n";
        $body .= "訂單金額：NT$ " . number_format($amount) . "\n\n";
        $body .= "請依照系統繳費說明於期限內完成繳費，以確保名額。\n\n";
        $body .= "此信件由系統自動發送，請勿直接回覆。\n";
        break;

    case '審核收回':
        $subject = "【AI教學中心】您的課程訂單審核狀態已收回為未審核";
        $body  = "親愛的 {$parentName} 您好：\n\n";
        $body .= "您原本「審核通過」的課程訂單，已由老師收回為「未審核」狀態。\n";
        $body .= "目前此訂單將再由老師重新評估。\n\n";
        $body .= "課程名稱：{$courseName}\n";
        $body .= "訂單編號：{$orderId}\n\n";
        $body .= "若有任何疑問，歡迎與我們聯繫。\n\n";
        $body .= "此信件由系統自動發送，請勿直接回覆。\n";
        break;

    case '訂單刪除':
        $subject = "【AI教學中心】您的課程訂單已被移入回收站";
        $body  = "親愛的 {$parentName} 您好：\n\n";
        $body .= "您的課程訂單已被系統標記為刪除，暫時移入回收站。\n";
        $body .= "若這不是您的預期操作，請儘速與我們聯繫。\n\n";
        $body .= "課程名稱：{$courseName}\n";
        $body .= "訂單編號：{$orderId}\n\n";
        $body .= "此信件由系統自動發送，請勿直接回覆。\n";
        break;

    case '訂單還原':
        $subject = "【AI教學中心】您的課程訂單已從回收站還原";
        $body  = "親愛的 {$parentName} 您好：\n\n";
        $body .= "您的課程訂單已由管理者自回收站還原，目前狀態為「未審核」。\n\n";
        $body .= "課程名稱：{$courseName}\n";
        $body .= "訂單編號：{$orderId}\n\n";
        $body .= "此信件由系統自動發送，請勿直接回覆。\n";
        break;

    default:
        $subject = "【AI教學中心】課程訂單通知";
        $body  = "親愛的 {$parentName} 您好：\n\n";
        $body .= "這是一封關於您的課程訂單（編號：{$orderId}）的系統通知。\n";
        $body .= "目前動作：{$action}\n\n";
        $body .= "此信件由系統自動發送，請勿直接回覆。\n";
        break;
}

// ====================== 寄信 ======================
$mail = new PHPMailer(true);

try {
    $mail->isSMTP();
    $mail->Host       = SMTP_HOST;
    $mail->SMTPAuth   = true;
    $mail->Username   = SMTP_USERNAME;
    $mail->Password   = SMTP_PASSWORD;
    $mail->SMTPSecure = SMTP_SECURE;
    $mail->Port       = SMTP_PORT;
    $mail->CharSet    = 'UTF-8';
    $mail->Encoding   = 'base64';

    $mail->setFrom(SMTP_USERNAME, SENDER_NAME);
    $mail->addAddress($parentEmail, $parentName);

    $mail->isHTML(false);
    $mail->Subject = $subject;
    $mail->Body    = $body;

    $mail->send();
    echo 'ok';
} catch (Exception $e) {
    error_log("sendOrderEmail 寄信失敗: {$mail->ErrorInfo}, action={$action}, order_id={$orderId}");
    echo 'mail error';
}
