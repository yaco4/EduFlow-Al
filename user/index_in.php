<?php
session_start();

// 獲取 GET 參數
$mem_account_number = isset($_GET['mem_account_number']) ? $_GET['mem_account_number'] : '';
$mem_password = isset($_GET['mem_password']) ? $_GET['mem_password'] : '';
$remember_me = isset($_GET['remember_me']) ? true : false;

// 如果沒有傳遞參數，顯示提示訊息並提供返回連結
if (empty($mem_account_number) || empty($mem_password)) {
    echo "<!DOCTYPE html>
    <html>
    <head>
        <title>錯誤</title>
        <meta charset='utf-8'>
        <script>
            alert('未提供必要的登入資訊。');
            window.location.href = 'index.html';
        </script>
    </head>
    <body>
        <p>如果沒有自動跳轉，請<a href='index.html'>點擊這裡</a>。</p>
    </body>
    </html>";
    exit;
}

// 資料庫連接
require_once __DIR__ . '/db_connect.php';

if ($conn->connect_error) {
    die("資料庫連線失敗: " . $conn->connect_error);
}

// 查詢使用者資料
$sql = "SELECT * FROM member WHERE mem_account_number = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $mem_account_number);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $row = $result->fetch_assoc();
    
    // 檢查會員狀態（0=啟用，1=停用）
    if ($row["mem_state"] == 1) {
        showError("此帳號已被停用，請聯繫管理員！");
    }
    
    // 假設密碼是使用 password_hash() 加密存儲的
    if (password_verify($mem_password, $row["mem_password"])) {
        // 登入成功
        // 儲存用戶資訊到 SESSION
        $_SESSION["login"] = $row;
        $_SESSION['mem_id'] = (int)$row['mem_id'];

        
        // 處理「記住我」功能
        if ($remember_me) {
            // 生成一個唯一的令牌
            $token = bin2hex(random_bytes(32));
            $user_id = $row["mem_id"]; // 假設您的表中有一個主鍵列叫做 mem_id
            
            // 存儲令牌到資料庫，以便稍後驗證
            $expiry_date = date("Y-m-d H:i:s", strtotime("+30 days"));
            $sql = "INSERT INTO remember_tokens (user_id, token, expiry_date) VALUES (?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("iss", $user_id, $token, $expiry_date);
            $stmt->execute();
            
            // 在用戶的瀏覽器中設置 Cookie，有效期為 30 天
            setcookie("remember_token", $token, time() + 30 * 24 * 60 * 60, "/");
            setcookie("user_id", $user_id, time() + 30 * 24 * 60 * 60, "/");
        }
        
        // 顯示登入成功訊息，然後重定向
        echo "<!DOCTYPE html>
        <html>
        <head>
            <title>登入成功</title>
            <meta charset='utf-8'>
            <script>
                alert('登入成功！');
                window.location.href = 'after_login.php';

            </script>

        </head>
        <body>
            <p>如果沒有自動跳轉，請<a href='index.php'>點擊這裡</a>。</p>
        </body>
        </html>";
        exit;
    } else {
        // 密碼錯誤
        showError("帳號或密碼錯誤！");
    }
} else {
    // 帳號不存在
    showError("帳號或密碼錯誤！");
}

$stmt->close();

// 顯示錯誤訊息的函數
function showError($message) {
    echo "<!DOCTYPE html>
    <html>
    <head>
        <title>登入失敗</title>
        <meta charset='utf-8'>
        <script>
            alert('{$message}');
            window.history.back();
        </script>
    </head>
    <body>
        <p>如果沒有自動跳轉，請<a href='javascript:history.back()'>點擊這裡</a>返回上一頁。</p>
    </body>
    </html>";
    exit;
}
?>