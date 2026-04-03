<?php
// collection_reminder_email.php

set_time_limit(0);
date_default_timezone_set('Asia/Taipei');

/* =========================================
 *  1. 動態尋找 PHPMailer 的 src 目錄
 * ========================================= */
$phpmailerBase = null;

// 情況 1：C:\wamp64\www\0928\phpmailer\src\*
if (is_dir(__DIR__ . '/../phpmailer/src')) {
    $phpmailerBase = __DIR__ . '/../phpmailer';
}
// 情況 2：C:\wamp64\www\0928\phpmailer\PHPMailer-master\src\*
elseif (is_dir(__DIR__ . '/../phpmailer/PHPMailer-master/src')) {
    $phpmailerBase = __DIR__ . '/../phpmailer/PHPMailer-master';
}
// 情況 3：C:\wamp64\www\0928\PHPMailer-master\src\*
elseif (is_dir(__DIR__ . '/../PHPMailer-master/src')) {
    $phpmailerBase = __DIR__ . '/../PHPMailer-master';
}

if ($phpmailerBase === null) {
    die('找不到 PHPMailer 的 src 目錄，請確認 phpmailer / PHPMailer-master 資料夾位置。');
}

// 載入 PHPMailer
require $phpmailerBase . '/src/Exception.php';
require $phpmailerBase . '/src/PHPMailer.php';
require $phpmailerBase . '/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

/* =========================================
 *  2. SMTP 設定
 * ========================================= */
const SMTP_HOST     = 'smtp.gmail.com';
const SMTP_PORT     = 587;
const SMTP_USERNAME = 'cyut20251202@gmail.com';
const SMTP_PASSWORD = 'fjcmzetkglkylnrj';
const SMTP_SECURE   = PHPMailer::ENCRYPTION_STARTTLS;
const SENDER_NAME   = 'AI教學中心';

/**
 * 催繳 Email 函式
 * @param string $orderId 訂單編號
 * @return bool 成功 true / 失敗 false
 */
function sendCollectionReminderEmail(string $orderId): bool
{
    global $conn;

    if (!isset($conn) || !($conn instanceof mysqli)) {
        require_once __DIR__ . '/db_connect.php';
        if (isset($conn) && $conn instanceof mysqli) {
            $conn->set_charset("utf8mb4");
        } else {
            error_log("sendCollectionReminderEmail：無法建立資料庫連線");
            return false;
        }
    }

    // 取訂單 + 會員
    $stmt = $conn->prepare("
        SELECT 
            mor.mem_ord_id,
            mor.mem_ord_item,
            mor.mem_ord_datetime,
            mor.mem_ord_finalamount,
            mor.mem_ord_approved_at,
            m.mem_parent_name,
            m.mem_account_number
        FROM member_order_records mor
        JOIN member m ON mor.mem_id = m.mem_id
        WHERE mor.mem_ord_id = ?
        LIMIT 1
    ");
    if (!$stmt) {
        error_log("sendCollectionReminderEmail prepare 失敗: " . $conn->error);
        return false;
    }

    $stmt->bind_param("s", $orderId);
    $stmt->execute();
    $res = $stmt->get_result();

    if ($res->num_rows === 0) {
        error_log("sendCollectionReminderEmail 找不到訂單: {$orderId}");
        $stmt->close();
        return false;
    }

    $order = $res->fetch_assoc();
    $stmt->close();

    $toName  = $order['mem_parent_name'] ?? '家長您好';
    $toEmail = trim($order['mem_account_number'] ?? '');
    if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        error_log("sendCollectionReminderEmail 無效 email，order_id={$orderId}, email={$toEmail}");
        $toEmail = SMTP_USERNAME; // fallback
    }

    // 解析課程名稱
    $items      = json_decode($order['mem_ord_item'] ?? '[]', true);
    $courseName = '';
    if (is_array($items) && !empty($items)) {
        $names = [];
        foreach ($items as $it) {
            if (!empty($it['name'])) $names[] = $it['name'];
        }
        $courseName = implode('、', $names);
    }

    // Email 內容
    $subject = '【AI教學中心】課程訂單催繳通知';
    $lines   = [];
    $lines[] = "親愛的 {$toName} 您好：";
    $lines[] = "";
    $lines[] = "您的課程訂單尚未完成付款，請於繳費期限前完成付款。";
    $lines[] = "";
    $lines[] = "訂單編號：{$order['mem_ord_id']}";
    if ($courseName) $lines[] = "課程名稱：{$courseName}";
    $lines[] = "訂單金額：NT$ " . number_format((int)$order['mem_ord_finalamount']);
    if (!empty($order['mem_ord_approved_at'])) {
        $deadlineTs = strtotime($order['mem_ord_approved_at'] . ' +7 days');
        $deadline   = date('Y-m-d H:i:s', $deadlineTs);
        $lines[] = "繳費期限：{$deadline}";
    }
    $lines[] = "";
    $lines[] = "請盡快完成付款，如已付款請忽略此信件。";
    $lines[] = "";
    $lines[] = "此為系統自動發送信件，請勿直接回覆。";

    $body = implode("\n", $lines);

    // PHPMailer 寄信
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USERNAME;
        $mail->Password   = SMTP_PASSWORD;
        $mail->Port       = SMTP_PORT;
        $mail->SMTPSecure = SMTP_SECURE;

        $mail->CharSet  = 'UTF-8';
        $mail->Encoding = 'base64';

        $mail->setFrom(SMTP_USERNAME, SENDER_NAME);
        $mail->addAddress($toEmail, $toName);

        $mail->isHTML(false);
        $mail->Subject = $subject;
        $mail->Body    = $body;

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("sendCollectionReminderEmail 寄信失敗: {$mail->ErrorInfo}, order_id={$orderId}");
        return false;
    }
}
