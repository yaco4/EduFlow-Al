<?php
session_start();

// 刪除「記住我」的 Cookie 和資料庫中的令牌記錄
if (isset($_COOKIE["remember_token"]) && isset($_COOKIE["user_id"])) {
    // 連接資料庫
    require_once __DIR__ . '/db_connect.php';

    if (!$conn->connect_error) {
        // 從資料庫中刪除令牌
        $token = $_COOKIE["remember_token"];
        $user_id = $_COOKIE["user_id"];
        
        $sql = "DELETE FROM remember_tokens WHERE user_id = ? AND token = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("is", $user_id, $token);
        $stmt->execute();
        
        $stmt->close();
    }
    
    // 刪除 Cookie
    setcookie("remember_token", "", time() - 3600, "/");
    setcookie("user_id", "", time() - 3600, "/");
}

// 清除所有會話變數
$_SESSION = array();

// 如果要徹底銷毀會話，還要刪除會話cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// 最後，銷毀會話
session_destroy();

// 重定向到首頁
header("Location: index.php");
exit;
?>