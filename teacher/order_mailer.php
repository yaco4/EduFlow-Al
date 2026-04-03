<?php
// order_mailer.php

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
    // 找不到 PHPMailer，直接中止並提示
    die('找不到 PHPMailer 的 src 目錄，請確認 phpmailer / PHPMailer-master 資料夾位置。');
}

// 載入 PHPMailer 原始碼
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
const SMTP_USERNAME = 'cyut20251202@gmail.com';      // 你的 Gmail
const SMTP_PASSWORD = 'fjcmzetkglkylnrj';            // 應用程式密碼
const SMTP_SECURE   = PHPMailer::ENCRYPTION_STARTTLS;
const SENDER_NAME   = 'AI教學中心';

/**
 * 共用寄信函式
 *
 * @param string $orderId  訂單編號
 * @param string $action   寄信動作：'審核通過'、'審核收回'、'審核退回'、'訂單刪除'、'訂單還原'、'體驗/0元課成立' ...
 * @param string $course   建議換課課程名稱（可空）
 * @param string $reason   退回原因（可空）
 * @return bool            true 成功，false 失敗（會寫入 error_log）
 */
function sendOrderEmail(string $orderId, string $action, string $course = '', string $reason = ''): bool
{
    // 使用全域的 $conn（在外部檔案已 require db_connect.php）
    global $conn;

    // 若尚未建立或不是 mysqli，則在此再載入一次
    if (!isset($conn) || !($conn instanceof mysqli)) {
        require_once __DIR__ . '/db_connect.php';
        if (isset($conn) && $conn instanceof mysqli) {
            $conn->set_charset("utf8mb4");
        } else {
            error_log("sendOrderEmail：無法建立資料庫連線");
            return false;
        }
    }

    // 撈訂單 + 會員
    $stmt = $conn->prepare("
        SELECT 
            mor.mem_ord_id,
            mor.mem_ord_item,
            mor.mem_ord_datetime,
            mor.mem_ord_state,
            mor.mem_result,
            mor.mem_ord_note,
            mor.mem_ord_approved_at,
            mor.mem_ord_finalamount,
            m.mem_parent_name,
            m.mem_account_number
        FROM member_order_records mor
        JOIN member m ON mor.mem_id = m.mem_id
        WHERE mor.mem_ord_id = ?
        LIMIT 1
    ");
    if (!$stmt) {
        error_log("sendOrderEmail prepare 失敗: " . $conn->error);
        return false;
    }

    $stmt->bind_param("s", $orderId);
    $stmt->execute();
    $res = $stmt->get_result();

    if ($res->num_rows === 0) {
        error_log("sendOrderEmail 找不到訂單: {$orderId}");
        $stmt->close();
        return false;
    }

    $order = $res->fetch_assoc();
    $stmt->close();

    $toName  = $order['mem_parent_name'] ?? '家長您好';
    $toEmail = trim($order['mem_account_number'] ?? '');

    // 會員 email 空白 → 改寄到系統信箱，並寫 log
    if ($toEmail === '') {
        error_log("sendOrderEmail 注意：會員 email 空白，改寄給系統信箱，order_id={$orderId}");
        $toEmail = SMTP_USERNAME;
    }

    // fallback 後仍不是合法 email 才放棄
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        error_log("sendOrderEmail 無效 email，order_id={$orderId}, email={$toEmail}");
        return false;
    }

    // 從 mem_ord_item 解析課程名稱
    $items      = json_decode($order['mem_ord_item'] ?? '[]', true);
    $courseName = '';
    if (is_array($items) && !empty($items)) {
        $names = [];
        foreach ($items as $it) {
            if (!empty($it['name'])) {
                $names[] = $it['name'];
            }
        }
        $courseName = implode('、', $names);
    }

    // 組 Email 內容
    $subject = '【AI教學中心】課程訂單狀態通知';
    $lines   = [];

    $lines[] = "親愛的 {$toName} 您好：";
    $lines[] = "";

    switch ($action) {
        case '審核通過':
            $subject = '【AI教學中心】課程訂單審核通過通知';
            $lines[] = "您的課程訂單已審核通過。";
            break;

        case '審核收回': // 收回為未審核
            $subject = '【AI教學中心】課程訂單審核收回通知';
            $lines[] = "原本已審核通過的課程訂單，目前已被管理員收回為「未審核」狀態。";
            $lines[] = "後續審核結果若有更新，將再以 Email 通知您。";
            break;

        case '審核退回':
            $subject = '【AI教學中心】課程訂單審核退回通知';
            $lines[] = "您的課程訂單目前審核結果為「退回 / 建議換課」。";
            if ($course) {
                $lines[] = "建議改選課程：{$course}";
            }
            if ($reason) {
                $lines[] = "退回原因：{$reason}";
            } elseif (!empty($order['mem_ord_note'])) {
                $lines[] = "退回原因：{$order['mem_ord_note']}";
            }
            break;

        case '訂單刪除':
            $subject = '【AI教學中心】課程訂單已刪除通知';
            $lines[] = "您的課程訂單已被管理員刪除並移入回收站。";
            break;

        case '訂單還原':
            $subject = '【AI教學中心】課程訂單已還原通知';
            $lines[] = "先前被刪除的訂單已還原為「未審核」狀態。";
            break;

        case '體驗/0元課成立':
            $subject = '【AI教學中心】體驗 / 0 元課程成立通知';
            $lines[] = "您的體驗 / 0 元課程訂單已成立，學員可直接參與課程。";
            break;

        default:
            $subject = '【AI教學中心】課程訂單狀態更新通知';
            $lines[] = "您的課程訂單狀態已有更新（{$action}）。";
            break;
    }

    $lines[] = "";
    $lines[] = "訂單編號：{$order['mem_ord_id']}";
    if ($courseName) {
        $lines[] = "課程名稱：{$courseName}";
    }
    $lines[] = "訂購時間：" . ($order['mem_ord_datetime'] ?? '');
    $lines[] = "訂單金額：NT$ " . number_format((int)$order['mem_ord_finalamount']);

    // 審核時間 +7 天當作繳費期限（若有）
    if (!empty($order['mem_ord_approved_at'])) {
        $deadlineTs = strtotime($order['mem_ord_approved_at'] . ' +7 days');
        $deadline   = date('Y-m-d H:i:s', $deadlineTs);
        $lines[] = "繳費期限：{$deadline}";
    }

    $lines[] = "";
    $lines[] = "如對本次通知有任何疑問，歡迎與我們聯繫。";
    $lines[] = "";
    $lines[] = "此為系統自動發送信件，請勿直接回覆。";

    $body = implode("\n", $lines);

    // === PHPMailer 寄信 ===
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USERNAME;
        $mail->Password   = SMTP_PASSWORD;
        $mail->Port       = SMTP_PORT;
        $mail->SMTPSecure = SMTP_SECURE;

        $mail->CharSet    = 'UTF-8';
        $mail->Encoding   = 'base64';

        $mail->setFrom(SMTP_USERNAME, SENDER_NAME);
        $mail->addAddress($toEmail, $toName);

        $mail->isHTML(false); // 若要 HTML，可改 true 並改寫 $body 為 HTML
        $mail->Subject = $subject;
        $mail->Body    = $body;

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("sendOrderEmail 寄信失敗: {$mail->ErrorInfo}, action={$action}, order_id={$orderId}");
        return false;
    }
}
