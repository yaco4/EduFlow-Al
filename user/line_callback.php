<?php
ob_start();
session_start();

/* 載入 ngrok 統一路徑設定 */
require_once __DIR__ . "/ngrok_config.php";

/* DB */
require_once "db_connect.php"; // 需提供 $pdo

/* ---------------- LINE Developers 設定 ---------------- */
$client_id     = "2007977882";
$client_secret = "43b489f5c2d7e93ba0b7a5c3541968cc";
$redirect_uri  = ngrok_url(BASE_0928 . '/user/line_callback.php');

/* ---------------- 驗證 state ---------------- */
if (!isset($_GET["state"]) || $_GET["state"] !== ($_SESSION["oauth_state"] ?? null)) {
    die("⚠️ state 不一致，可能有 CSRF 攻擊");
}

/* ---------------- 驗證 code ---------------- */
if (!isset($_GET["code"])) {
    die("⚠️ 沒有授權碼 (code)");
}
$code = $_GET["code"];

/* ---------------- STEP 1: 用 code 換 access token (cURL) ---------------- */
$token_url = "https://api.line.me/oauth2/v2.1/token";

$post_data = [
    "grant_type"    => "authorization_code",
    "code"          => $code,
    "redirect_uri"  => $redirect_uri,
    "client_id"     => $client_id,
    "client_secret" => $client_secret
];

$ch = curl_init($token_url);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post_data));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "Content-Type: application/x-www-form-urlencoded"
]);

$response = curl_exec($ch);
if ($response === false) {
    die("⚠️ cURL Token API 錯誤: " . curl_error($ch));
}

// PHP 8.3+ 不再需要 curl_close()
// unset($ch); // 可選，釋放資源

$token_data = json_decode($response, true);
if (!isset($token_data["access_token"])) {
    die("⚠️ 無法取得 access_token: " . $response);
}
$access_token = $token_data["access_token"];

/* ---------------- STEP 2: 取得使用者資料 (cURL) ---------------- */
$profile_url = "https://api.line.me/v2/profile";

$ch = curl_init($profile_url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "Authorization: Bearer " . $access_token
]);

$profile_response = curl_exec($ch);
if ($profile_response === false) {
    die("⚠️ cURL 取得用戶資料錯誤: " . curl_error($ch));
}

// PHP 8.3+ 不再需要 curl_close()
// unset($ch); // 可選，釋放資源

$user_profile = json_decode($profile_response, true);

if (!isset($user_profile["userId"])) {
    die("⚠️ 無法取得用戶資料: " . $profile_response);
}

/* 存 Session */
$_SESSION["line_id"]   = $user_profile["userId"] ?? "";
$_SESSION["line_name"] = $user_profile["displayName"] ?? "";

/* ---------------- STEP 3: 查詢資料庫 ---------------- */
$stmt = $pdo->prepare("SELECT * FROM member WHERE mem_line_id = ?");
$stmt->execute([$_SESSION["line_id"]]);
$user = $stmt->fetch();

/* ---------------- STEP 4: 導向頁面 ---------------- */
if ($user) {
    $_SESSION["login"] = $user;
    $_SESSION["mem_id"]          = $user["mem_id"];
    $_SESSION["mem_parent_name"] = $user["mem_parent_name"];

    $redirect_url = "after_login.php";
} else {
    $redirect_url = "line_register.php";
}

/* Redirect */
header("Location: {$redirect_url}");
exit;
