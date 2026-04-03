<?php
// 開啟錯誤報告（開發環境使用）
error_reporting(E_ALL);
ini_set('display_errors', 1);

// 開啟輸出緩衝
ob_start();

// 啟動會話
session_start();

// 清除所有session變數
$_SESSION = array();

// 刪除session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(), 
        '', 
        time() - 42000,
        $params["path"], 
        $params["domain"],
        $params["secure"], 
        $params["httponly"]
    );
}

// 銷毀session
session_destroy();

// 清除輸出緩衝
ob_end_clean();

// 重定向到登入頁面
header("Location: login.php?logout=1");
exit();
?>