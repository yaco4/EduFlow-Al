<?php
session_start();

// 取得帳號（假設帳號就是 Email）
$mem_account_number = isset($_GET['mem_account_number']) ? trim($_GET['mem_account_number']) : '';

if ($mem_account_number === '') {
    echo "<!DOCTYPE html>
    <html>
    <head>
        <title>錯誤</title>
        <meta charset='utf-8'>
        <script>
            alert('請提供帳號！');
            window.location.href = 'index.php';
        </script>
    </head>
    <body>
        <p>如果沒有自動跳轉，請<a href='index.php'>點擊這裡</a>。</p>
    </body>
    </html>";
    exit;
}

require_once __DIR__ . '/db_connect.php';

/* ===== 確認 password_reset_requests 表存在，且有 reset_token / token_expires_at 欄位 ===== */
$table_check = $conn->query("SHOW TABLES LIKE 'password_reset_requests'");
if ($table_check->num_rows == 0) {
    $create_table_sql = "CREATE TABLE `password_reset_requests` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `user_id` int(11) NOT NULL,
      `requested_at` datetime NOT NULL,
      `processed_at` datetime DEFAULT NULL,
      `status` enum('pending','completed','cancelled') NOT NULL DEFAULT 'pending',
      `reset_token` varchar(64) NOT NULL,
      `token_expires_at` datetime NOT NULL,
      PRIMARY KEY (`id`),
      KEY `user_id` (`user_id`),
      KEY `reset_token` (`reset_token`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    if (!$conn->query($create_table_sql)) {
        die("創建表失敗: " . $conn->error);
    }
} else {
    // 若表已存在但沒有新欄位，則補上
    $col = $conn->query("SHOW COLUMNS FROM password_reset_requests LIKE 'reset_token'");
    if ($col->num_rows == 0) {
        $alter_sql = "
            ALTER TABLE `password_reset_requests`
            ADD `reset_token` varchar(64) NOT NULL AFTER `status`,
            ADD `token_expires_at` datetime NOT NULL AFTER `reset_token`,
            ADD KEY `reset_token` (`reset_token`)
        ";
        if (!$conn->query($alter_sql)) {
            die('修改 password_reset_requests 結構失敗：' . $conn->error);
        }
    }
}

/* ===== 查詢會員 ===== */
$stmt = $conn->prepare("
    SELECT mem_id, mem_account_number, mem_student_name, mem_parent_name
    FROM member
    WHERE mem_account_number = ?
");
$stmt->bind_param("s", $mem_account_number);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows <= 0) {
    // 帳號不存在
    echo "<!DOCTYPE html>
    <html>
    <head>
        <title>查詢失敗</title>
        <meta charset='utf-8'>
        <script>
            alert('很抱歉，查無您的資料!');
            window.history.back();
        </script>
    </head>
    <body>
        <p>如果沒有自動跳轉，請<a href='javascript:history.back()'>點擊這裡</a>返回上一頁。</p>
    </body>
    </html>";
    $stmt->close();
    exit;
}

$row      = $result->fetch_assoc();
$user_id  = (int)$row['mem_id'];
$name     = !empty($row['mem_student_name']) ? $row['mem_student_name'] : $row['mem_parent_name'];
$userMail = $row['mem_account_number'];

$stmt->close();

/* ===== 檢查是否已有未過期的 pending request ===== */
$check_stmt = $conn->prepare("
    SELECT id
    FROM password_reset_requests
    WHERE user_id = ?
      AND status = 'pending'
      AND token_expires_at > NOW()
");
$check_stmt->bind_param("i", $user_id);
$check_stmt->execute();
$check_result = $check_stmt->get_result();

if ($check_result->num_rows > 0) {
    // 已有尚未失效的連結
    $check_stmt->close();

    echo "<!DOCTYPE html>
    <html>
    <head>
        <title>請求已存在</title>
        <meta charset='utf-8'>
        <script>
            alert('您已申請過密碼重設，請先到信箱內查看重設連結。（若找不到請檢查垃圾信件匣）');
            window.location.href = 'index.php';
        </script>
    </head>
    <body>
        <p>如果沒有自動跳轉，請<a href='index.php'>點擊這裡</a>返回登入頁面。</p>
    </body>
    </html>";
    exit;
}
$check_stmt->close();

/* ===== 建立新 token，過期時間交給 MySQL 計算 ===== */
$token = bin2hex(random_bytes(16)); // 32 字元安全亂數

// 這裡改成：token_expires_at 由 MySQL 的 DATE_ADD(NOW(), INTERVAL 1 HOUR) 計算
$insert_stmt = $conn->prepare("
    INSERT INTO password_reset_requests (user_id, requested_at, status, reset_token, token_expires_at)
    VALUES (?, NOW(), 'pending', ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))
");
$insert_stmt->bind_param("is", $user_id, $token);

if (!$insert_stmt->execute()) {
    $insert_stmt->close();

    echo "<!DOCTYPE html>
    <html>
    <head>
        <title>請求失敗</title>
        <meta charset='utf-8'>
        <script>
            alert('密碼重設請求提交失敗，請稍後再試。');
            window.history.back();
        </script>
    </head>
    <body>
        <p>如果沒有自動跳轉，請<a href='javascript:history.back()'>點擊這裡</a>返回上一頁。</p>
    </body>
    </html>";
    exit;
}
$insert_stmt->close();

/* ===== 準備寄送「含重設連結」的 Email ===== */

// 引入 PHPMailer 類別（與你的 admin_send_reset.php 寫法一致）
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\SMTP;

// 若沒用 Composer，手動引入
require 'PHPMailer/PHPMailer/src/Exception.php';
require 'PHPMailer/PHPMailer/src/PHPMailer.php';
require 'PHPMailer/PHPMailer/src/SMTP.php';

$mailResultMsg = '';

try {
    $mail = new PHPMailer(true);

    $mail->SMTPDebug   = 0;
    $mail->Debugoutput = 'error_log';

    $mail->isSMTP();
    $mail->Host       = 'smtp.gmail.com';
    $mail->SMTPAuth   = true;
    $mail->Username   = '123Testhhh@gmail.com';      // TODO: 改成你的 Gmail
    $mail->Password   = 'xzpx aewr cagf aswl';       // TODO: 改成你的應用程式密碼
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = 587;
    $mail->CharSet    = 'UTF-8';

    $mail->setFrom('123Testhhh@gmail.com', '密碼重設系統');
    $mail->addAddress($userMail, $name);

    $mail->isHTML(true);
    $mail->Subject = '密碼重設連結通知';

    // === 建立重設密碼的網址（自動帶入正確資料夾 + user_id + token） ===
    $host     = $_SERVER['HTTP_HOST'];                         // 例如 localhost
    $basePath = rtrim(dirname($_SERVER['PHP_SELF']), '/');     // 例如 /0928/user
    $resetUrl = "http://{$host}{$basePath}/reset_password.php?token={$token}";

    $body = "
        <h3>親愛的 {$name} 您好：</h3>
        <p>您正在申請重設帳號 <strong>{$userMail}</strong> 的登入密碼。</p>
        <p>請在 1 小時內點擊以下連結，設定新的密碼：</p>
        <p><a href='{$resetUrl}'>{$resetUrl}</a></p>
        <p>若您並未提出此申請，請忽略本信件即可。</p>
        <br>
        <p>此致<br>系統管理團隊</p>
    ";

    $mail->Body    = $body;
    $mail->AltBody = strip_tags(str_replace("<br>", "\n", $body));

    if ($mail->send()) {
        $mailResultMsg = '重設密碼連結已寄出，請至您的信箱收信。';
    } else {
        $mailResultMsg = '已建立重設請求，但郵件寄送失敗，請聯繫管理員協助。';
    }
} catch (Exception $e) {
    error_log("忘記密碼寄信失敗: " . $e->getMessage());
    error_log("忘記密碼寄信失敗: " . $e->getMessage());
    $mailResultMsg = '已建立重設請求，但郵件寄送失敗，請聯繫管理員協助。';
}
/* ===== 回應前端 ===== */
echo "<!DOCTYPE html>
<html>
<head>
    <title>密碼重設申請</title>
    <meta charset='utf-8'>
    <script>
        alert('{$mailResultMsg}');
        window.location.href = 'index.php';
    </script>
</head>
<body>
    <p>如果沒有自動跳轉，請<a href='index.php'>點擊這裡</a>返回登入頁面。</p>
</body>
</html>";
