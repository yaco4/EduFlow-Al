<?php
// 啟動 session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 清除所有 Session 變數（包含權限、登入資訊等）
$_SESSION = [];
session_unset();

// 銷毀 Session
session_destroy();

// 清除 session cookie（確保瀏覽器端也失效）
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, 
        $params["path"], 
        $params["domain"], 
        $params["secure"], 
        $params["httponly"]
    );
}

// 🔒 額外安全清除：防止快取殘留（部分伺服器會快取舊頁面）
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

// 導回登入頁並顯示登出提示
header("Location: login.php?logout=1");
exit();
?>
