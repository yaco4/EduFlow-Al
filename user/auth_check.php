<?php
// auth_check.php — 統一負責啟動 session，其他檔案只需 require_once 這支
// 注意：此檔必須在任何輸出(HTML/echo/空白/BOM)之前被 include

// 僅在尚未啟動 Session 時，才允許設定 ini / cookie params 並啟動
if (session_status() !== PHP_SESSION_ACTIVE) {

    // ✅ 安全性建議：必須在 session_start() 前設定，且 session 未啟動時才能設定
    ini_set('session.use_strict_mode', 1);

    // 視情況調整 cookie 設定（也必須在 session_start() 前）
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,         // 關閉瀏覽器即失效
        'path'     => '/',
        'secure'   => $isHttps,  // 本機 http 會是 false
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

// 初始化登入狀態
$is_logged_in = isset($_SESSION["login"]);
$mem_id       = $_SESSION["mem_id"] ?? null;

// 若尚未登入但有 remember_token 與 user_id 的 Cookie，嘗試自動登入
if (!$is_logged_in && isset($_COOKIE["remember_token"], $_COOKIE["user_id"])) {

    $token        = (string)$_COOKIE["remember_token"];
    $user_id      = (int)$_COOKIE["user_id"];
    $current_date = date("Y-m-d H:i:s");

    require_once __DIR__ . '/db_connect.php';

    $sql = "SELECT m.*
            FROM member m
            JOIN remember_tokens rt ON m.mem_id = rt.user_id
            WHERE rt.user_id = ? AND rt.token = ? AND rt.expiry_date > ?";

    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("iss", $user_id, $token, $current_date);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($row = $result->fetch_assoc()) {
            $_SESSION["login"]  = $row;
            $_SESSION["mem_id"] = (int)$row["mem_id"];
            $is_logged_in = true;

            // 自動登入成功：刷新畫面以更新狀態
            // （避免使用者看到舊狀態）
            echo "<script>location.reload();</script>";
            exit;
        }

        $stmt->close();
    }

    // 令牌失效：刪除 Cookie（本機 http 不建議強制 secure/httponly 參數不一致）
    setcookie("remember_token", "", time() - 3600, "/");
    setcookie("user_id", "", time() - 3600, "/");
}

// 若仍未登入，可以選擇轉導回首頁或繼續匿名瀏覽
// 若需要限制未登入不得訪問，請取消下行註解：
// if (!$is_logged_in) { header("Location: index.php"); exit; }
